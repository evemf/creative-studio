<?php
declare(strict_types=1);
// Team production feed reads only the requesting tenant's real queues.
require __DIR__.'/../src/ProductionActivity.php';
$db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$db->exec('CREATE TABLE brands(id INTEGER PRIMARY KEY, tenant_id INT, name TEXT)');
$db->exec('CREATE TABLE audio_jobs(id INTEGER PRIMARY KEY, tenant_id INT, brand_id INT, engine TEXT, seconds REAL, status TEXT, error TEXT, estimated_micros INT, cost_micros INT, result_resource_id INT, updated_at TEXT)');
$db->exec("INSERT INTO brands VALUES (1,1,'A'),(2,2,'B')");
$db->exec("INSERT INTO audio_jobs VALUES (1,1,1,'music',30,'done',NULL,91960,61237,7,'2026-12-10 10:00:00'),(2,2,2,'sfx',10,'running',NULL,90000,NULL,NULL,'2026-12-10 11:00:00'),(3,1,1,'sfx',10,'running',NULL,90915,NULL,NULL,'2026-12-10 12:00:00')");
$a = production_activity($db, 1);
if (count($a['items']) !== 2 || array_filter($a['items'], fn($i) => $i['brand'] !== 'A')) throw new RuntimeException('tenant isolation');
if ($a['spent_micros'] !== 61237 || $a['reserved_micros'] !== 90915) throw new RuntimeException('cost totals');
if ($a['items'][0]['id'] !== 'aud3' || $a['items'][0]['role'] !== 'media' || $a['items'][1]['model'] !== 'ACE-Step/ACE-Step-v1-3.5B') throw new RuntimeException('mapping');
echo "Production activity OK\n";

$db->exec("INSERT INTO brands VALUES (3,1,'C')");
$db->exec("INSERT INTO audio_jobs VALUES (4,1,3,'music',15,'running',NULL,1000,NULL,NULL,'2026-12-10 13:00:00')");
$scoped=production_activity($db,1,20,1);
if(count($scoped['items'])!==2||array_filter($scoped['items'],fn($i)=>$i['brand_id']!==1))throw new RuntimeException('brand isolation');
if(production_activity($db,1,20,2)['items'])throw new RuntimeException('cross tenant brand isolation');
if(count(production_activity($db,1,20,3)['items'])!==1)throw new RuntimeException('second brand visibility');
echo "Production brand isolation OK\n";

$GLOBALS['__brand_access']=[1=>'viewer'];
$restricted=production_activity($db,1);
if(count($restricted['items'])!==2||array_filter($restricted['items'],fn($i)=>$i['brand_id']!==1))throw new RuntimeException('restricted office activity without brand filter');
if(production_activity($db,1,20,3)['items'])throw new RuntimeException('restricted office activity explicit brand');
$GLOBALS['__brand_access']=[];
if(production_activity($db,1)['items'])throw new RuntimeException('empty grants office isolation');
unset($GLOBALS['__brand_access']);
echo "Office restricted grants OK\n";
