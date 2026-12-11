<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';

$db = test_db_fresh();
$a = test_tenant($db, 'A');
$b = test_tenant($db, 'B');
$db->prepare("INSERT INTO users(tenant_id,email,password,role,platform_admin) VALUES(?,?,?,?,?)")->execute([$a, 'owner@a.test', password_hash('x', PASSWORD_DEFAULT), 'owner', 1]);
$admin = (int)$db->lastInsertId();
$db->prepare("INSERT INTO users(tenant_id,email,password,role) VALUES(?,?,?,?)")->execute([$b, 'editor@b.test', password_hash('x', PASSWORD_DEFAULT), 'editor']);
$editor = (int)$db->lastInsertId();

$sessionFor = function(int $id) use ($db): array { $q=$db->prepare('SELECT password FROM users WHERE id=?'); $q->execute([$id]); return ['uid'=>$id,'password_version'=>hash('sha256',(string)$q->fetchColumn())]; };
auth_forget(); $_SESSION = ['uid'=>$editor];
check(auth_effective_tenant($db) === 0, 'session without password version rejected');
auth_forget(); $_SESSION = $sessionFor($editor);
check(auth_tenant_statement($db)->fetchColumn() == $b, 'user resolves own tenant');
check(auth_effective_tenant($db) === $b, 'effective tenant');
auth_forget(); $_SESSION = $sessionFor($editor) + ['acting_tenant' => $a];
check(auth_effective_tenant($db) === $b, 'non-admin cannot act on other tenant');

auth_forget(); $_SESSION = $sessionFor($admin);
auth_switch_tenant($db, $b);
check(auth_effective_tenant($db) === $b && auth_context($db)['acting'] === true, 'admin acts on tenant B');
check((int)$db->query("SELECT COUNT(*) FROM audit_log WHERE action='admin.enter_tenant' AND tenant_id=$b")->fetchColumn() === 1, 'tenant switch audited');
check(str_contains(auth_banner($db), 'B'), 'visible banner while acting');

$db->exec("UPDATE users SET active=0 WHERE id=$editor");
auth_forget(); $_SESSION = $sessionFor($editor);
check(auth_tenant_statement($db)->fetchColumn() === false, 'deactivated user rejected');
$db->exec("UPDATE users SET active=1 WHERE id=$editor");
$db->exec("UPDATE tenants SET active=0 WHERE id=$b");
auth_forget(); $_SESSION = $sessionFor($editor);
check(auth_effective_tenant($db) === 0, 'suspended tenant rejected');

// Legacy page query pattern (derived tenant table) honours the effective tenant.
$db->exec("UPDATE tenants SET active=1 WHERE id=$b");
$db->prepare("INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)")->execute([$a, 'MarcaA', '']);
auth_forget(); $_SESSION = $sessionFor($editor);
$s = $db->prepare('SELECT b.id FROM brands b JOIN (SELECT id, id AS tenant_id FROM tenants) u ON u.tenant_id=b.tenant_id JOIN tenants t ON t.id=b.tenant_id AND t.active=1 WHERE u.id=?');
$s->execute([auth_effective_tenant($db)]);
check($s->fetchAll() === [], 'tenant B cannot see brands of tenant A');

// First access is not a full session; admin keeps own identity in client workspace.
$db->exec("UPDATE users SET must_change_password=1,temporary_password_expires_at=UTC_TIMESTAMP()+INTERVAL 48 HOUR WHERE id=$editor");
auth_forget();$_SESSION=$sessionFor($editor);check(auth_context($db)===null,'temporary user cannot obtain full session even with password version');
auth_forget();$_SESSION=['initial_access'=>['id'=>$editor,'expires'=>time()+900]];check(auth_effective_tenant($db)===0,'restricted session cannot access client data');
auth_forget();$_SESSION=$sessionFor($admin);auth_switch_tenant($db,$b);
check(auth_context($db)['user']['id']===$admin&&auth_effective_tenant($db)===$b,'admin uses own identity for pending client');
auth_switch_tenant($db,0);check(auth_effective_tenant($db)===$a,'admin returns to own workspace');
$db->exec("UPDATE users SET must_change_password=0,temporary_password_expires_at=NULL WHERE id=$editor");
auth_forget();$_SESSION=$sessionFor($editor);check(auth_effective_tenant($db)===$b,'client can access only own workspace after change');
// Persistent login throttling: 5 failures lock the email regardless of session.
for ($i = 0; $i < 5; $i++) login_register_failure($db, 'victim@a.test', '10.0.0.'.$i);
check(login_is_locked($db, 'victim@a.test', '10.9.9.9'), 'email locked after 5 failures');
check(!login_is_locked($db, 'other@a.test', '10.9.9.9'), 'other accounts unaffected');
login_register_success($db, 'victim@a.test');
check(!login_is_locked($db, 'victim@a.test', '10.9.9.9'), 'success clears email lock');

echo "Auth integration OK (".test_checks()." checks)\n";
