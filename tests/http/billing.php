<?php
declare(strict_types=1);
// Facturación sandbox por HTTP real: webhook firmado, aislamiento de facturas, permisos y límite de campañas.
require __DIR__.'/lib.php';
require_once TEST_ROOT.'/src/Billing.php';

$db = test_db_fresh();
$A = test_tenant($db, 'Cliente A');
$B = test_tenant($db, 'Cliente B');
$pwA = http_user($db, $A, 'owner-a@example.test');
$pwB = http_user($db, $B, 'owner-b@example.test');
$pwV = http_user($db, $A, 'viewer-a@example.test', 'viewer');
$pwR = http_user($db, $A, 'root@example.test', 'owner', true);
$db->prepare("INSERT INTO brands(tenant_id,name,context) VALUES(?,?,'')")->execute([$A, 'Marca A']);
$brandA = (int)$db->lastInsertId();
$secret = bin2hex(random_bytes(24));
$env = new HttpEnv($db, ['billing_mode' => 'sandbox', 'billing_webhook_secret' => $secret, 'billing_enforce' => true, 'billing_due_days' => 5,
    'billing_issuer' => ['legal_name' => 'Eveliax Studio (prueba)', 'tax_id' => 'X0000000X', 'address' => 'Barcelona']]);

$v = new HttpClient($env); $v->login('viewer-a@example.test', $pwV);
check($v->get('billing.php')['status'] === 403, 'viewer cannot open billing');

$root = new HttpClient($env); $root->login('root@example.test', $pwR);
$root->post('billing.php', ['action' => 'tax', 'code' => 'ES_IVA21', 'label' => 'IVA 21 %', 'rate' => '21', 'note' => '']);
$r = $root->post('billing.php', ['action' => 'plan', 'code' => 'starter', 'name' => 'Starter', 'currency' => 'EUR', 'price' => '49', 'interval' => '1', 'ent_campaigns_per_month' => '1', 'ent_brands' => '2']);
check(str_contains($r['body'], 'Plan creado'), 'root creates plan');

$a = new HttpClient($env); $a->login('owner-a@example.test', $pwA);
$r = $a->post('billing.php', ['action' => 'plan', 'code' => 'free', 'name' => 'Gratis', 'currency' => 'EUR', 'price' => '0', 'interval' => '1']);
check(str_contains($r['body'], 'Solo la superadministración') && (int)$db->query('SELECT COUNT(*) FROM billing_plans')->fetchColumn() === 1, 'client cannot create plans');
// Campaign creation blocked without an active plan (enforcement on).
$r = $a->post('index.php', ['action' => 'job', 'formats' => ['carousel'], 'language' => 'es', 'brand' => (string)$brandA, 'brief' => 'Campaña de prueba']);
check($r['status'] === 402 && (int)$db->query('SELECT COUNT(*) FROM jobs')->fetchColumn() === 0, 'no plan, no campaign');
$a->get('billing.php');
$a->post('billing.php', ['action' => 'profile', 'legal_name' => 'Agencia A SL', 'tax_id' => 'B00000000', 'country' => 'ES', 'email' => 'fact@a.test', 'address' => 'Sabadell', 'tax_code' => 'ES_IVA21']);
$r = $a->post('billing.php', ['action' => 'subscribe', 'plan' => 'starter']);
check(str_contains($r['body'], 'Suscripción creada') && str_contains($r['body'], 'SBX-'), 'subscription and invoice listed');
$inv = $db->query("SELECT * FROM billing_invoices WHERE tenant_id=$A")->fetch();
$r = $a->get('invoice.php?id='.(int)$inv['id']);
check($r['status'] === 200 && str_contains($r['body'], 'SIN VALIDEZ FISCAL') && str_contains($r['body'], '59,29 EUR'), 'printable sandbox invoice with VAT');

// Other client cannot read it.
$b = new HttpClient($env); $b->login('owner-b@example.test', $pwB);
check($b->get('invoice.php?id='.(int)$inv['id'])['status'] === 404, 'invoice isolated per client');

// Webhook through the web server: unsigned, wrong signature, valid, replay.
$post = function (string $body, string $sig) use ($env): array {
    $ch = curl_init($env->base.'/billing-webhook.php');
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true, CURLOPT_PROXY => '', CURLOPT_NOPROXY => '*',
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Studio-Signature: '.$sig]]);
    $out = (string)curl_exec($ch); $st = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
    return [$st, json_decode($out, true)];
};
$body = json_encode(['id' => 'evt_http_0001', 'type' => 'payment.succeeded', 'data' => ['invoice' => Billing::invoiceNumber($inv), 'payment_ref' => 'pay_http_1', 'amount_micros' => (int)$inv['total_micros'], 'currency' => 'EUR']]);
check($post($body, '')[0] === 400, 'unsigned webhook rejected');
check($post($body, billing_sandbox_sign(str_repeat('z', 48), $body, time()))[0] === 400, 'forged webhook rejected');
check($db->query('SELECT status FROM billing_invoices WHERE id='.(int)$inv['id'])->fetchColumn() === 'open', 'forged webhooks change nothing');
[$st, $res] = $post($body, billing_sandbox_sign($secret, $body, time()));
check($st === 200 && $res['result'] === 'paid', 'signed webhook pays invoice');
check($post($body, billing_sandbox_sign($secret, $body, time()))[1]['result'] === 'duplicate', 'replay is idempotent');

// Entitlement: 1 campaign per month.
$a->get('index.php');
$r = $a->post('index.php', ['action' => 'job', 'formats' => ['carousel'], 'language' => 'es', 'brand' => (string)$brandA, 'brief' => 'Primera campaña']);
check($r['status'] < 400 && (int)$db->query('SELECT COUNT(*) FROM jobs')->fetchColumn() === 1, 'first campaign allowed by plan');
$r = $a->post('index.php', ['action' => 'job', 'formats' => ['carousel'], 'language' => 'es', 'brand' => (string)$brandA, 'brief' => 'Segunda campaña']);
check($r['status'] === 402 && str_contains($r['body'], 'límite') && (int)$db->query('SELECT COUNT(*) FROM jobs')->fetchColumn() === 1, 'second campaign blocked by plan limit');
$brandCount = fn() => (int)$db->query("SELECT COUNT(*) FROM brands WHERE tenant_id=$A")->fetchColumn();
$r = $a->post('index.php', ['action' => 'brand', 'name' => 'Segunda marca', 'context' => '']);
check(in_array($r['status'], [302, 303], true) && $brandCount() === 2, 'second brand allowed by plan (2)');
$r = $a->post('index.php', ['action' => 'brand', 'name' => 'Tercera marca', 'context' => '']);
check($r['status'] === 402 && str_contains($r['body'], 'límite de marcas') && $brandCount() === 2, 'third brand blocked by plan limit');
check(str_contains(visible_text($a->get('billing.php')['body']), 'Marcas: 2 de 2 · límite alcanzado'), 'plan usage shown to the client');
check(!str_contains($env->log(), 'Fatal'), 'no fatal errors: '.substr($env->log(), -300));
echo 'HTTP billing OK ('.test_checks()." checks)\n";
