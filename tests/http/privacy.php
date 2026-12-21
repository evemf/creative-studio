<?php
declare(strict_types=1);
// RGPD por HTTP real: exportación personal y del espacio sin secretos, aislamiento entre clientes, supresión por anonimización.
require __DIR__.'/lib.php';

$db = test_db_fresh();
$A = test_tenant($db, 'Cliente A');
$B = test_tenant($db, 'Cliente B');
$pwA = http_user($db, $A, 'owner-a@example.test');
$pwE = http_user($db, $A, 'editor-a@example.test', 'editor');
$pwB = http_user($db, $B, 'owner-b@example.test');
$editorId = (int)$db->query("SELECT id FROM users WHERE email='editor-a@example.test'")->fetchColumn();
$ownerId = (int)$db->query("SELECT id FROM users WHERE email='owner-a@example.test'")->fetchColumn();
$db->prepare("INSERT INTO brands(tenant_id,name,context) VALUES(?,'Forn de Sabadell','Pa de massa mare')")->execute([$A]);
$db->prepare("INSERT INTO brands(tenant_id,name,context) VALUES(?,'Secreto de B','Contexto privado de B')")->execute([$B]);
$db->prepare("INSERT INTO social_connections(tenant_id,brand_id,platform,credential) SELECT tenant_id,id,'instagram','CIPHERTEXT-SHOULD-NOT-LEAK' FROM brands WHERE tenant_id=?")->execute([$A]);
audit($db, $editorId, $A, 'client.user_invite', 'user:'.$editorId, ['owner' => 'editor-a@example.test']);
$env = new HttpEnv($db);

$e = new HttpClient($env); $e->login('editor-a@example.test', $pwE);
$r = $e->get('privacy.php');
check($r['status'] === 200 && str_contains($r['body'], 'Descargar mis datos') && !str_contains($r['body'], 'Descargar datos del espacio'), 'editor sees personal export only');
$r = $e->post('privacy.php', ['action' => 'export_me']);
$j = json_decode($r['body'], true);
check($r['status'] === 200 && str_contains($r['headers'], 'attachment') && ($j['user']['email'] ?? '') === 'editor-a@example.test', 'personal export downloads');
check(!str_contains($r['body'], '"password"') && !str_contains($r['body'], '$2y$'), 'no password hash in personal export');
$r = $e->post('privacy.php', ['action' => 'export_workspace']);
check($r['status'] === 200 && str_contains($r['body'], 'Solo la cuenta propietaria') && !str_contains($r['body'], 'Forn de Sabadell'), 'editor cannot export workspace');

$o = new HttpClient($env); $o->login('owner-a@example.test', $pwA);
$r = $o->post('privacy.php', ['action' => 'export_workspace']);
$j = json_decode($r['body'], true);
check(is_array($j) && str_contains($r['body'], 'Forn de Sabadell') && isset($j['records']['brands']), 'owner exports workspace data');
check(!str_contains($r['body'], 'Secreto de B') && !str_contains($r['body'], 'owner-b@example.test'), 'workspace export isolated from other clients');
check(!str_contains($r['body'], 'CIPHERTEXT-SHOULD-NOT-LEAK') && !str_contains($r['body'], '$2y$'), 'no credentials or password hashes in workspace export');

// Erasure: wrong confirmation refused; other tenant's user unreachable; last owner protected.
$r = $o->post('privacy.php', ['action' => 'erase', 'user' => (string)$editorId, 'confirm' => 'otro@example.test']);
check(str_contains($r['body'], 'correo exacto') && (int)$db->query("SELECT COUNT(*) FROM users WHERE email='editor-a@example.test'")->fetchColumn() === 1, 'erasure needs exact email');
$bId = (int)$db->query("SELECT id FROM users WHERE email='owner-b@example.test'")->fetchColumn();
$r = $o->post('privacy.php', ['action' => 'erase', 'user' => (string)$bId, 'confirm' => 'owner-b@example.test']);
check((int)$db->query("SELECT active FROM users WHERE id=$bId")->fetchColumn() === 1, 'cannot erase another client user');
$r = $o->post('privacy.php', ['action' => 'erase', 'user' => (string)$ownerId, 'confirm' => 'owner-a@example.test']);
check(str_contains($r['body'], 'única cuenta propietaria') && (int)$db->query("SELECT active FROM users WHERE id=$ownerId")->fetchColumn() === 1, 'last owner protected');
$r = $o->post('privacy.php', ['action' => 'erase', 'user' => (string)$editorId, 'confirm' => 'EDITOR-A@example.test']);
$row = $db->query("SELECT email,active FROM users WHERE id=$editorId")->fetch();
check($row['email'] === "erased-$editorId@erased.invalid" && (int)$row['active'] === 0 && str_contains($r['body'], 'Cuenta suprimida'), 'user anonymized');
check((int)$db->query("SELECT COUNT(*) FROM audit_log WHERE detail LIKE '%editor-a@example.test%' OR (actor_user_id=$editorId AND ip IS NOT NULL)")->fetchColumn() === 0, 'email and IP scrubbed from audit trail');
check((int)$db->query("SELECT COUNT(*) FROM audit_log WHERE action='privacy.erase_user'")->fetchColumn() === 1, 'erasure audited');
check($e->get('home.php')['status'] !== 200 || !str_contains($e->get('home.php')['body'], 'editor-a@example.test'), 'erased session no longer valid');
$e2 = new HttpClient($env);
$e2->get('index.php');
$r = $e2->post('index.php', ['action' => 'login', 'email' => 'editor-a@example.test', 'password' => $pwE]);
check(!str_contains($e2->get('privacy.php')['body'], 'Descargar mis datos'), 'erased user cannot log in');

check(!str_contains($env->log(), 'Fatal'), 'no fatal errors: '.substr($env->log(), -300));
echo 'HTTP privacy OK ('.test_checks()." checks)\n";
