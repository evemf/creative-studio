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

// Root: emergency stop suspends; reconciliation flags an unexplained charge.
$r = $root->post('spend.php', ['action' => 'stop', 'provider' => 'elevenlabs', 'reason' => 'Prueba']);
check(str_contains($r['body'], 'Parada activada') && $db->query('SELECT status FROM spend_grants WHERE id='.(int)$g['id'])->fetchColumn() === 'suspended', 'stop suspends grants');
check(str_contains($root->get('spend.php')['body'], 'Parada de emergencia activa'), 'stop visible');
$r = $root->post('spend.php', ['action' => 'charges', 'provider' => 'elevenlabs', 'source' => 'invoice', 'csv' => "inv-7/1,,1.25,USD,$today"]);
check(str_contains($r['body'], 'sin explicar: 1') && str_contains($r['body'], 'Cargos sin explicar'), 'unexplained charge reported');
check(!str_contains($r['body'], 'Fatal') && !str_contains($env->log(), 'Fatal'), 'no fatal errors: '.substr($env->log(), -300));
echo 'HTTP spend OK ('.test_checks()." checks)\n";
