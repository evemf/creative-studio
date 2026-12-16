<?php
declare(strict_types=1);
// Public health endpoint used by the Coolify healthcheck and the deploy workflow: no login, no details.
require __DIR__.'/lib.php';
$db=test_db_fresh();$env=new HttpEnv($db);$c=new HttpClient($env);
$r=$c->get('health.php');
check($r['status']===200&&json_decode($r['body'],true)===['status'=>'ok'],'healthy database and schema: '.$r['status'].' '.$r['body']);
check(stripos($r['headers'],'application/json')!==false&&stripos($r['headers'],'no-store')!==false&&stripos($r['headers'],'nosniff')!==false,'JSON, not cached, no sniffing');
// A pending migration makes the instance unavailable, and the answer names only the failed check.
$db->exec("DELETE FROM schema_migrations ORDER BY version DESC LIMIT 1");
$r=$c->get('health.php');
check($r['status']===503&&json_decode($r['body'],true)===['status'=>'unavailable','check'=>'migrations'],'pending migration reported as 503: '.$r['status'].' '.$r['body']);
check(!preg_match('/PDO|SQL|Exception|\/app\/|\/home\//i',$r['body']),'no internal details in the answer');
check(stripos($c->get('version.php')['headers'],'nosniff')!==false,'version endpoint keeps nosniff');
$env->stop();
echo "HTTP health OK\n";
