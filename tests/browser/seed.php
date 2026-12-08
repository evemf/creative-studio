<?php
require __DIR__.'/../integration/bootstrap.php';
$db=test_db_fresh();$t=test_tenant($db,'Browser test');
$db->prepare('INSERT INTO users(tenant_id,email,password,platform_admin) VALUES(?,?,?,1)')->execute([$t,getenv('STUDIO_EMAIL'),password_hash(getenv('STUDIO_PASS'),PASSWORD_DEFAULT)]);
$db->prepare('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)')->execute([$t,'Test brand','Synthetic browser fixtures']);
