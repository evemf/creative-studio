<?php
declare(strict_types=1);
// Podcast page over HTTP: roles, creation, escaping, CSRF and tenant isolation.
require __DIR__.'/lib.php';
$db = test_db_fresh();
$A = test_tenant($db, 'A'); $B = test_tenant($db, 'B');
$pwA = http_user($db, $A, 'ed-a@example.test', 'editor'); $pwV = http_user($db, $A, 'vi-a@example.test', 'viewer'); $pwB = http_user($db, $B, 'ed-b@example.test', 'editor');
$db->prepare('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)')->execute([$A, 'Sakura', '']); $brand = (int)$db->lastInsertId();
$env = new HttpEnv($db);
$v = new HttpClient($env); $v->login('vi-a@example.test', $pwV);
check($v->get('podcasts.php')['status'] === 403, 'viewer blocked');
$a = new HttpClient($env); $a->login('ed-a@example.test', $pwA);
check(str_contains($a->get('podcasts.php')['body'], 'Ona y Pau'), 'voices listed');
check($a->request('POST', 'podcasts.php', ['action' => 'create', 'topic' => 'x'])['status'] === 403, 'CSRF required');
$r = $a->post('podcasts.php', ['action' => 'create', 'topic' => 'El caldo <b>tonkotsu</b>', 'brand' => (string)$brand, 'language' => 'ca', 'minutes' => '3', 'grounded' => '1']);
check($r['status'] === 302 && preg_match('/id=(\d+)/', $r['headers'], $m), 'podcast created');
$page = $a->get('podcasts.php?id='.$m[1])['body'];
check(str_contains($page, 'Escribiendo guion') && str_contains($page, '&lt;b&gt;tonkotsu') && !str_contains($page, '<b>tonkotsu'), 'status shown, topic escaped');
$b = new HttpClient($env); $b->login('ed-b@example.test', $pwB);
check(!str_contains($b->get('podcasts.php?id='.$m[1])['body'], 'tonkotsu'), 'tenant B cannot see A podcast');
$r = $b->post('podcasts.php', ['action' => 'create', 'topic' => 'Intrusión en la marca A', 'brand' => (string)$brand, 'language' => 'ca', 'minutes' => '3']);
check(str_contains($r['body'], 'Marca no disponible'), 'tenant B cannot use A brand');
$env->stop();
echo 'HTTP podcasts OK ('.test_checks()." checks)\n";
