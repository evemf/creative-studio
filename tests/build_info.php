<?php
declare(strict_types=1);
// Deployed build identity: validated, minimal and source-ordered. No database.
require __DIR__.'/../src/BuildInfo.php';
function bi_check(bool $ok,string $m):void{if(!$ok)throw new RuntimeException('FAIL: '.$m);}
$root=sys_get_temp_dir().'/studio-build-'.bin2hex(random_bytes(4));mkdir($root);
foreach(['STUDIO_BUILD_COMMIT','SOURCE_COMMIT','STUDIO_BUILD_BRANCH','COOLIFY_BRANCH'] as $k)putenv($k);
$i=studio_build_info($root);bi_check($i['commit']===''&&$i['source']==='unknown'&&$i['version']==='dev','unknown build stays explicit');
putenv('SOURCE_COMMIT=0123456789abcdef0123456789abcdef01234567');putenv('COOLIFY_BRANCH=main');
$i=studio_build_info($root);bi_check($i['commit']==='0123456789abcdef0123456789abcdef01234567'&&$i['branch']==='main'&&$i['source']==='environment','environment fallback');
file_put_contents("$root/build-info.json",json_encode(['commit'=>'fedcba9876543210fedcba9876543210fedcba98','branch'=>'production','built_at'=>'2026-12-15T08:30:00+00:00']));
$i=studio_build_info($root);bi_check($i['commit']==='fedcba9876543210fedcba9876543210fedcba98'&&$i['branch']==='production'&&$i['built_at']==='2026-12-15T08:30:00Z'&&$i['version']==='2026.12.15+fedcba9'&&$i['source']==='build','build stamp wins');
bi_check(array_keys($i)===['version','commit','branch','built_at','source'],'only five public fields');
file_put_contents("$root/build-info.json",json_encode(['commit'=>'<script>','branch'=>"main\nX-Header: 1",'built_at'=>'not a date']));putenv('SOURCE_COMMIT');putenv('COOLIFY_BRANCH');
$i=studio_build_info($root);bi_check($i['commit']===''&&$i['branch']===''&&$i['built_at']==='','invalid values never echoed');
unlink("$root/build-info.json");rmdir($root);
echo "Build identity OK\n";
