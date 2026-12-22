<?php
declare(strict_types=1);
// Autorizaciones de gasto por HTTP real: permisos, CSRF, aislamiento entre clientes, XSS y flujo completo.
require __DIR__.'/lib.php';

$db = test_db_fresh();
$A = test_tenant($db, 'Cliente A');
$B = test_tenant($db, 'Cliente B');
$pwA = http_user($db, $A, 'owner-a@example.test');
$pwB = http_user($db, $B, 'owner-b@example.test');
$pwE = http_user($db, $A, 'editor-a@example.test', 'editor');
$pwR = http_user($db, $A, 'root@example.test', 'owner', true);
$env = new HttpEnv($db, ['billing_currency' => 'USD']);
$today = gmdate('Y-m-d');

$e = new HttpClient($env); $e->login('editor-a@example.test', $pwE);
check($e->get('spend.php')['status'] === 403, 'editor cannot open spend page');

$a = new HttpClient($env); $a->login('owner-a@example.test', $pwA);
$r = $a->get('spend.php');
check($r['status'] === 200 && str_contains($r['body'], 'Autorizaciones de gasto') && !str_contains($r['body'], 'Tarifas verificadas'), 'client admin sees client view only');
check(str_contains($r['headers'], 'no-store'), 'spend page not cached');
check($a->request('POST', 'spend.php', ['action' => 'stop', 'provider' => '*', 'reason' => 'x'])['status'] === 403, 'POST without CSRF rejected');
$r = $a->post('spend.php', ['action' => 'stop', 'provider' => '*', 'reason' => 'x']);
check(str_contains($r['body'], 'Solo la superadministración') && !$db->query('SELECT COUNT(*) FROM spend_switches')->fetchColumn(), 'client cannot trigger platform stop');
$r = $a->post('spend.php', ['action' => 'profile', 'provider' => 'runpod', 'model' => 'gpu:abc123', 'operation' => 'tts']);
check(str_contains($r['body'], 'Solo la superadministración') && !$db->query('SELECT COUNT(*) FROM spend_price_profiles')->fetchColumn(), 'client cannot set tariffs');

$root = new HttpClient($env); $root->login('root@example.test', $pwR);
$r = $root->post('spend.php', ['action' => 'profile', 'provider' => 'elevenlabs', 'model' => 'eleven_v3', 'operation' => 'tts', 'currency' => 'USD', 'unit' => 'character',
    'price' => '0,0003', 'startup' => '0', 'idle' => '0', 'overhead' => '0', 'retries' => '0', 'storage' => '0', 'transfer' => '0', 'tax' => '21', 'max_units' => '5000',
    'source' => 'https://elevenlabs.io/pricing/api', 'verified_at' => $today]);
check(str_contains($r['body'], 'Tarifa verificada guardada'), 'root saves tariff');
$p = json_decode((string)$db->query("SELECT profile FROM spend_price_profiles WHERE provider='elevenlabs'")->fetchColumn(), true);
check($p['micros_per_munit'] === 300_000_000 && $p['tax_rate_bp'] === 2100, 'decimal tariff stored exactly');

// Client A requests a grant for its own ElevenLabs account (forced to payer client, tenant A).
$xss = 'Créditos prepago <script>alert(1)</script> sin recarga';
$r = $a->post('spend.php', ['action' => 'request', 'payer' => 'platform', 'tenant' => (string)$B, 'provider' => 'elevenlabs', 'model' => 'eleven_v3', 'operation' => 'tts',
    'sample_units' => '1000', 'max_total' => '5', 'max_request' => '1', 'basis' => 'prepaid_no_autoreload', 'ceiling' => '20', 'evidence' => $xss,
    'attested_at' => $today, 'expires_at' => gmdate('Y-m-d', time() + 20 * 86400)]);
$g = $db->query("SELECT * FROM spend_grants ORDER BY id DESC LIMIT 1")->fetch();
check($g && $g['payer'] === 'client' && (int)$g['tenant_id'] === $A, 'client request forced to own tenant and payer');
check(str_contains($r['body'], 'Presupuesto desglosado') && str_contains($r['body'], '0,3630 USD'), 'itemised maximum shown (1 000 chars + 21 % VAT)');
check(!str_contains($r['body'], '<script>alert(1)</script>') && str_contains($r['body'], '&lt;script&gt;'), 'evidence escaped');
check(!str_contains($r['body'], '"components"'), 'no JSON in the interface');

// Client B cannot see or approve A's grant.
$b = new HttpClient($env); $b->login('owner-b@example.test', $pwB);
$r = $b->get('spend.php');
check(!str_contains($r['body'], 'eleven_v3'), 'B does not see A grants');
$r = $b->post('spend.php', ['action' => 'approve', 'grant' => (string)$g['id'], 'quote_hash' => $g['quote_hash']]);
check($db->query('SELECT status FROM spend_grants WHERE id='.(int)$g['id'])->fetchColumn() === 'pending', 'B cannot approve A grant');

// A approves exactly the shown quote.
$r = $a->post('spend.php', ['action' => 'approve', 'grant' => (string)$g['id'], 'quote_hash' => str_repeat('a', 64)]);
check($db->query('SELECT status FROM spend_grants WHERE id='.(int)$g['id'])->fetchColumn() === 'pending', 'tampered quote hash refused');
$page = $a->get('spend.php')['body'];
check(preg_match('/name="quote_hash" value="([a-f0-9]{64})"/', $page, $m) === 1, 'approval form carries the quote hash');
$r = $a->post('spend.php', ['action' => 'approve', 'grant' => (string)$g['id'], 'quote_hash' => $m[1]]);
check(str_contains($r['body'], 'Autorización aprobada') && $db->query('SELECT status FROM spend_grants WHERE id='.(int)$g['id'])->fetchColumn() === 'approved', 'client admin approves own grant');

// Monthly budget: preview shows the itemised example, approval needs the shown quote and confirmation.
$bud = ['payer' => 'platform', 'tenant' => (string)$B, 'provider' => 'elevenlabs', 'model' => 'eleven_v3', 'operation' => 'tts', 'sample_model' => '', 'sample_operation' => '',
    'sample_units' => '1000', 'monthly' => '3', 'per_request' => '0,50', 'basis' => 'prepaid_no_autoreload', 'evidence' => 'Panel ElevenLabs: créditos prepago <b>sin</b> recarga', 'valid_until' => gmdate('Y-m-d', strtotime('+2 months'))];
$r = $a->post('spend.php', ['action' => 'budget_preview'] + $bud);
check(str_contains($r['body'], 'Revisa y aprueba') && str_contains($r['body'], '0,3630 USD') && str_contains($r['body'], 'caben como mínimo 8 generaciones'), 'budget preview itemised');
check(!$db->query('SELECT COUNT(*) FROM spend_budgets')->fetchColumn(), 'preview creates nothing');
check(preg_match('/name="action" value="budget_create"><input type="hidden" name="quote_hash" value="([a-f0-9]{64})"/', $r['body'], $bm) === 1, 'approval form carries the budget quote');
$r = $a->post('spend.php', ['action' => 'budget_create', 'quote_hash' => $bm[1]] + $bud);
check(str_contains($r['body'], 'Confirma el presupuesto') && !$db->query('SELECT COUNT(*) FROM spend_budgets')->fetchColumn(), 'unconfirmed budget refused');
$r = $a->post('spend.php', ['action' => 'budget_create', 'quote_hash' => $bm[1], 'confirmed' => '1'] + $bud);
$sb = $db->query('SELECT * FROM spend_budgets')->fetch();
check(str_contains($r['body'], 'Presupuesto mensual aprobado') && $sb['payer'] === 'client' && (int)$sb['tenant_id'] === $A, 'client budget forced to own tenant and payer');
check((int)$db->query('SELECT COUNT(*) FROM spend_grants WHERE status=\'approved\' AND budget_id='.(int)$sb['id'])->fetchColumn() === 1, 'this month opened without a separate approval');
check(str_contains($r['body'], 'Presupuestos mensuales') && str_contains($r['body'], 'Usado este mes') && !str_contains($r['body'], '<b>sin</b>'), 'budget listed and escaped');
check(!str_contains($b->get('spend.php')['body'], 'Usado este mes'), 'B does not see A budgets');
$b->post('spend.php', ['action' => 'budget_status', 'budget' => (string)$sb['id'], 'status' => 'paused', 'reason' => 'x']);
check($db->query('SELECT status FROM spend_budgets WHERE id='.(int)$sb['id'])->fetchColumn() === 'active', 'B cannot pause A budget');
$r = $a->post('spend.php', ['action' => 'budget_status', 'budget' => (string)$sb['id'], 'status' => 'paused', 'reason' => 'Revisión']);
check(str_contains($r['body'], 'Presupuesto pausado') && $db->query('SELECT status FROM spend_budgets WHERE id='.(int)$sb['id'])->fetchColumn() === 'paused', 'A pauses its budget');

// A saved auto-recharge attestation survives GETs; its lifetime is independent of the balance snapshot.
$accountCheckbox = '/name="autoreload_off" value="1" required checked/';
$db->exec("UPDATE provider_account_caps SET autoreload_disabled=0, autoreload_attested_at=NULL WHERE provider='runpod' AND currency='USD'");
check(!preg_match($accountCheckbox, $root->get('spend.php')['body']), 'unconfirmed recharge checkbox is initially unchecked');
$r = $root->post('spend.php', ['action'=>'account_verify','provider'=>'runpod','balance'=>'9,94','note'=>'Prueba de saldo prepago','autoreload_off'=>'1']);
check(str_contains($r['body'], 'Saldo registrado manualmente'), 'root records recharge attestation');
check(preg_match($accountCheckbox, $root->get('spend.php')['body']) === 1, 'saved recharge attestation displayed on reload');
$db->exec("UPDATE provider_account_caps SET verified_at=UTC_TIMESTAMP()-INTERVAL 25 HOUR WHERE provider='runpod' AND currency='USD'");
check(preg_match($accountCheckbox, $root->get('spend.php')['body']) === 1, 'stale balance does not erase current recharge attestation');
$db->exec("UPDATE provider_account_caps SET autoreload_attested_at=UTC_TIMESTAMP()-INTERVAL 31 DAY WHERE provider='runpod' AND currency='USD'");
check(preg_match($accountCheckbox, $root->get('spend.php')['body']) === 1, 'recharge attestation holds until the operator changes it (no monthly re-confirmation)');

// RunPod through the real page: request, approve, revoke, request the equivalent again, approve.
$root->post('spend.php', ['action' => 'profile', 'provider' => 'runpod', 'model' => 'gpu:tts123', 'operation' => 'tts', 'currency' => 'USD', 'unit' => 'second',
    'price' => '0,00019', 'startup' => '60', 'idle' => '5', 'overhead' => '0,00019', 'retries' => '0', 'storage' => '0', 'transfer' => '0', 'tax' => '21', 'max_units' => '600',
    'source' => 'https://www.runpod.io/pricing', 'verified_at' => $today]);
$rq = ['action' => 'request', 'payer' => 'platform', 'tenant' => '0', 'provider' => 'runpod', 'model' => 'gpu:tts123', 'operation' => 'tts', 'sample_units' => '60',
    'max_total' => '2', 'max_request' => '0,50', 'basis' => 'prepaid_no_autoreload', 'ceiling' => '9,94', 'evidence' => 'Saldo prepago RunPod sin recarga automática',
    'attested_at' => $today, 'expires_at' => gmdate('Y-m-d', time() + 30 * 86400)];
$approveLast = function () use ($db, $root): array {
    $g = $db->query("SELECT * FROM spend_grants WHERE provider='runpod' AND budget_id IS NULL ORDER BY id DESC LIMIT 1")->fetch();
    $r = $root->post('spend.php', ['action' => 'approve', 'grant' => (string)$g['id'], 'quote_hash' => $g['quote_hash']]);
    return [$g, $r];
};
$r = $root->post('spend.php', $rq);
check(str_contains($r['body'], 'Autorización solicitada'), 'root requests RunPod authorization: '.(preg_match('/role="alert">([^<]+)/', $r['body'], $em) ? $em[1] : ''));
[$rg1, $r] = $approveLast();
check(str_contains($r['body'], 'Autorización aprobada'), 'RunPod authorization approved');
$r = $root->post('spend.php', ['action' => 'revoke', 'grant' => (string)$rg1['id']]);
check(str_contains($r['body'], 'Autorización revocada'), 'RunPod authorization revoked');
$r = $root->post('spend.php', $rq);
check(str_contains($r['body'], 'Autorización solicitada'), 'equivalent RunPod authorization requested after revoking: '.(preg_match('/role="alert">([^<]+)/', $r['body'], $em) ? $em[1] : ''));
[$rg2, $r] = $approveLast();
check((int)$rg2['id'] !== (int)$rg1['id'] && str_contains($r['body'], 'Autorización aprobada'), 'and approved');

// Edit it in place from the card: amounts and expiry, no revocation.
check(str_contains($r['body'], 'Editar importes y caducidad') && str_contains($r['body'], 'name="action" value="amend"'), 'authorization card offers editing');
$exp = gmdate('Y-m-d', time() + 60 * 86400);
$r = $root->post('spend.php', ['action' => 'amend', 'grant' => (string)$rg2['id'], 'max_total' => '3,50', 'max_request' => '0,75', 'expires_at' => $exp]);
$row = $db->query('SELECT * FROM spend_grants WHERE id='.(int)$rg2['id'])->fetch();
check(str_contains($r['body'], 'Autorización actualizada') && $row['status'] === 'approved' && (int)$row['max_total_micros'] === 3_500_000 && (int)$row['max_per_request_micros'] === 750_000 && str_starts_with((string)$row['expires_at'], $exp), 'authorization amended without revoking');
check(str_contains($r['body'], 'value="3,50"') && str_contains($r['body'], 'value="0,75"'), 'edit form shows exact current amounts');

// Shared RunPod monthly budget prefill: 10 USD a month, 2 USD per generation, every RunPod engine.
$db->exec("INSERT INTO ai_models(provider,model,kind,capability,label,cost_class,enabled,endpoint_ref) VALUES('runpod','gpu:tts123','gpu','tts','Voz GPU','paid',1,'tts123')");
$r = $root->get('spend.php?runpod_monthly=1');
check(str_contains($r['body'], 'name="monthly" inputmode="decimal" required placeholder="5,00" value="10,00"') && str_contains($r['body'], 'value="2,00"')
    && preg_match('/name="model" placeholder="gpu:abc123 o \* para todos" value="\*"/', $r['body']) === 1, 'shared RunPod budget prefilled: '.(preg_match('/role="alert">([^<]+)/', $r['body'], $em) ? $em[1] : ''));

// Root: emergency stop suspends; reconciliation flags an unexplained charge.
$r = $root->post('spend.php', ['action' => 'stop', 'provider' => 'elevenlabs', 'reason' => 'Prueba']);
check(str_contains($r['body'], 'Parada activada') && $db->query('SELECT status FROM spend_grants WHERE id='.(int)$g['id'])->fetchColumn() === 'suspended', 'stop suspends grants');
check(str_contains($root->get('spend.php')['body'], 'Parada de emergencia activa'), 'stop visible');
$r = $root->post('spend.php', ['action' => 'charges', 'provider' => 'elevenlabs', 'source' => 'invoice', 'csv' => "inv-7/1,,1.25,USD,$today"]);
check(str_contains($r['body'], 'sin explicar: 1') && str_contains($r['body'], 'Cargos sin explicar'), 'unexplained charge reported');
check(!str_contains($r['body'], 'Fatal') && !str_contains($env->log(), 'Fatal'), 'no fatal errors: '.substr($env->log(), -300));
echo 'HTTP spend OK ('.test_checks()." checks)\n";
