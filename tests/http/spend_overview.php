<?php
declare(strict_types=1);
// Money overview: operator sees ledger, grants, rates and next-job maxima; clients do not;
// the pre-filled request only fills a form (no grant is created by viewing it).
require __DIR__.'/lib.php';
require_once TEST_ROOT.'/src/SpendGuard.php';
$db = test_db_fresh();
$A = test_tenant($db, 'Cliente A');
$pwR = http_user($db, $A, 'root@example.test', 'owner', true);
$pwO = http_user($db, $A, 'owner@example.test', 'owner');
$env = new HttpEnv($db);
$g = new SpendGuard($db);
$g->setProfile('runpod', 'gpu:vid123', 'video', ['currency' => 'USD', 'unit' => 'second', 'micros_per_munit' => 209_000_000, 'startup_max_seconds' => 300, 'idle_seconds' => 5,
    'overhead_micros_per_second' => 209, 'provider_retries' => 0, 'storage_micros_per_request' => 0, 'transfer_micros_per_request' => 0, 'tax_rate_bp' => 0, 'max_units' => 1200], 'https://www.runpod.io/pricing', gmdate('Y-m-d'), 1);
$db->exec("INSERT INTO ai_models(provider,kind,capability,model,endpoint_ref,enabled,priority) VALUES('runpod','gpu','video','gpu:vid123','vid123',1,1)");
$r = new HttpClient($env); $r->login('root@example.test', $pwR);
$page = $r->get('spend.php');
check($page['status'] === 200 && str_contains($page['body'], 'Saldo y actividad de RunPod'), 'operator sees the money overview');
check(str_contains($page['body'], 'Simulaciones de coste y estimaciones de cola') && str_contains($page['body'], 'Simulación de clip Wan 2.2') && !str_contains($page['body'], 'Siguientes generaciones pendientes'), 'example quotes explicitly distinguished from pending jobs');
check(str_contains($page['body'], 'Sin operaciones registradas en Studio'), 'configured GPU is not usage');
check(str_contains($page['body'], 'Ninguna autorización aprobada'), 'no grant means nothing billable');
check(str_contains($page['body'],'Conexiones GPU registradas')&&str_contains($page['body'],'runpod-refresh')&&str_contains($page['body'],'Tarifa pendiente'),'registered GPU and refresh controls visible without provider data');
$pre = $r->get('spend.php?pre=video');
check(str_contains($pre['body'], 'value="gpu:vid123"') && str_contains($pre['body'], 'Formulario preparado'), 'request form pre-filled for video');
$shared=$r->get('spend.php?runpod_budget=1');
check($shared['status']===200&&str_contains($shared['body'],'Presupuesto mensual')&&str_contains($shared['body'],'name="model" placeholder="gpu:abc123 o * para todos" value="*"')&&str_contains($shared['body'],'name="sample_model" value="gpu:vid123"'),'shared RunPod authorization form uses wildcard and verified sample');
check((int)$db->query('SELECT COUNT(*) FROM spend_grants')->fetchColumn() === 0, 'viewing the form creates no grant');
$o = new HttpClient($env); $o->login('owner@example.test', $pwO);
$c = $o->get('spend.php');
check(!str_contains($c['body'], 'Saldo y actividad de RunPod'), 'clients do not see the platform account');
$live=$r->get('spend.php?live=runpod');$j=json_decode($live['body'],true);
check($live['status']===200&&is_array($j)&&$j['provider_available']===false&&$j['balance']==='—'&&$j['rate']==='—','live snapshot keeps unavailable amounts unknown');
check($o->get('spend.php?live=runpod')['status']===403,'client cannot read live provider balance');
echo 'HTTP spend overview OK ('.test_checks()." checks)\n";
