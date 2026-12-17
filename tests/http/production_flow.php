<?php
declare(strict_types=1);
// Direct production over real HTTP: request in the assistant → plan with honest engine
// status → confirmation → order with live status → blocked deliverables explain why;
// roles, CSRF, escaping, tenant isolation of orders, status API and files.
require __DIR__.'/lib.php';
require_once TEST_ROOT.'/src/DirectProduction.php';

$db = test_db_fresh();
$A = test_tenant($db, 'Cliente A');
$B = test_tenant($db, 'Cliente B');
$pwA = http_user($db, $A, 'editor-a@example.test', 'editor');
$pwB = http_user($db, $B, 'owner-b@example.test');
$pwV = http_user($db, $A, 'viewer-a@example.test', 'viewer');
$db->prepare('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)')->execute([$A, 'Sakura Ramen', 'Restaurante japonés']); $brand = (int)$db->lastInsertId();
$env = new HttpEnv($db);

$v = new HttpClient($env); $v->login('viewer-a@example.test', $pwV);
check($v->get('assistant.php')['status'] === 403, 'viewer cannot use the producing assistant');

$a = new HttpClient($env); $a->login('editor-a@example.test', $pwA);
$r = $a->get('assistant.php');
check($r['status'] === 200 && str_contains($r['body'], 'value="plan"') && str_contains($r['body'], 'Sakura Ramen'), 'assistant offers direct production');
check(str_contains($r['headers'], "default-src 'self'"), 'CSP on assistant');
$request = 'Una story de 10 segundos de un restaurante japonés <script>alert(1)</script> con sonido ambiente y un meme "cuando pides ramen / y llega volando"';
check($a->request('POST', 'assistant.php', ['action' => 'plan', 'brand' => (string)$brand, 'question' => $request])['status'] === 403, 'plan without CSRF rejected');
$r = $a->post('assistant.php', ['action' => 'plan', 'brand' => (string)$brand, 'question' => $request]);
check($r['status'] === 302 && str_contains($r['headers'], 'assistant.php#plan'), 'plan created');
$r = $a->get('assistant.php');
check(str_contains($r['body'], 'Revisa lo que vamos a crear') && str_contains($r['body'], 'Story en vídeo') && str_contains($r['body'], 'Meme'), 'plan lists the deliverables');
check(!str_contains($r['body'], '<script>alert(1)</script>') && str_contains($r['body'], '&lt;script&gt;'), 'request escaped');
check(str_contains($r['body'], 'no es vídeo neuronal') && str_contains($r['body'], 'Modo gratuito activo'), 'plan shows honest motion label and free-mode audio blocker');
check(str_contains($r['body'], 'value="cuando pides ramen"'), 'meme caption prefilled from quotes');
preg_match('/name="plan_token" value="([a-f0-9]{32})"/', $r['body'], $m);
check(isset($m[1]), 'plan token present');
check($a->post('assistant.php', ['action' => 'produce', 'plan_token' => str_repeat('0', 32)])['status'] === 200, 'forged plan token refused');
$r = $a->post('assistant.php', ['action' => 'produce', 'plan_token' => $m[1], 'caption_top' => [1 => 'cuando pides ramen'], 'caption_bottom' => [1 => 'y llega volando']]);
check($r['status'] === 302 && preg_match('/order=(\d+)/', $r['headers'], $om), 'order confirmed');
$order = (int)$om[1];
// Advancing has side effects: a GET only reads, the CSRF-protected POST advances.
$st = json_decode($a->get('production-status.php?advance=1&order='.$order)['body'], true);
check(($st['items'][0]['status'] ?? '') === 'pending', 'a GET never advances production');
check($a->request('POST', 'production-status.php?order='.$order, ['advance' => '1', 'csrf' => str_repeat('0', 64)])['status'] === 403, 'advance without a valid CSRF token is refused');
$st = json_decode($a->post('production-status.php?order='.$order, ['advance' => '1'])['body'], true);
check($st['items'][0]['status'] === 'blocked' && str_contains((string)$st['items'][0]['error'], 'Imagen'), 'without engines the story is blocked with its reason');
$r = $a->get('assistant.php?order='.$order);
check(str_contains($r['body'], 'Encargo #'.$order) && str_contains($r['body'], 'Bloqueado') && str_contains($r['body'], 'value="retry"'), 'order page shows blocked pieces and retry');
check(!$db->query('SELECT COUNT(*) FROM brand_resources')->fetchColumn(), 'nothing fabricated');

$b = new HttpClient($env); $b->login('owner-b@example.test', $pwB);
check($b->get('production-status.php?order='.$order)['status'] === 404, 'tenant B cannot read A order status');
check(!str_contains($b->get('assistant.php?order='.$order)['body'], 'Encargo #'.$order), 'tenant B cannot open A order');
$item = (int)$db->query("SELECT id FROM production_items WHERE order_id=$order ORDER BY position LIMIT 1")->fetchColumn();
$r = $b->post('assistant.php', ['action' => 'item', 'item' => (string)$item, 'op' => 'retry']);
check($r['status'] === 200 && str_contains($r['body'], 'Pieza no encontrada'), 'tenant B cannot act on A items');
$r = $a->post('assistant.php', ['action' => 'item', 'item' => (string)$item, 'op' => 'without_audio']);
check($r['status'] === 302 && $db->query("SELECT status FROM production_items WHERE id=$item")->fetchColumn() === 'pending', 'owner can retry without audio');
check(str_contains((string)$db->query("SELECT spec FROM production_items WHERE id=$item")->fetchColumn(), 'audio_declined'), 'declined audio recorded');
$env->stop();
echo 'HTTP production flow OK ('.test_checks()." checks)\n";
