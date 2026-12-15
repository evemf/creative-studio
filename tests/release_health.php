<?php
require __DIR__.'/../src/OpenResearch.php';require __DIR__.'/../src/MediaGeneration.php';require __DIR__.'/../src/ReleaseHealth.php';
$c=['searxng_url'=>'http://localhost:8080'];
$r=release_health($c,fn($url)=>'{"results":[{"url":"https://example.org","title":"Barcelona"}]}');
if($r['SearXNG']!=='search_verified'||$r['ComfyUI']!=='not_configured')throw new RuntimeException('Health classification');
$r=release_health($c,fn($url)=>false);if($r['SearXNG']!=='blocked')throw new RuntimeException('False positive');
echo "Health classification OK (fixtures)\n";

$identity=release_runtime_identity(['public_url'=>'https://secret:password@studio-dev.example.org/private?token=hidden','ai_execution_policy'=>'auto','generation_free_only'=>false,'allow_api'=>true],static fn($k)=>['SOURCE_COMMIT'=>str_repeat('a',40),'COOLIFY_BRANCH'=>'develop'][$k]??false);
if($identity['source_commit']!==str_repeat('a',40)||$identity['branch']!=='develop'||$identity['host']!=='studio-dev.example.org'||$identity['generation_free_only']||!$identity['allow_api']||str_contains(json_encode($identity),'secret')||str_contains(json_encode($identity),'hidden'))throw new RuntimeException('Deployment identity contract');
$unknown=release_runtime_identity([],static fn($k)=>'invalid value');if($unknown['source_commit']!==null||$unknown['branch']!==null)throw new RuntimeException('Invalid deploy metadata accepted');
echo "Deployment identity and safe configuration summary OK\n";

$report=release_neural_summary([],['routes'=>['video'=>['registered'=>true,'blockers'=>[],'health_http'=>200,'workers'=>['ready'=>0]]]]);
if($report['owned_comfyui']['state']!=='optional_not_configured'||$report['runpod_comfyui']['state']!=='ready_for_test'||$report['runpod_comfyui']['inference_verified']||!$report['ready_for_test'])throw new RuntimeException('RunPod worker must not require owned gateway');
$blocked=release_neural_summary([],['routes'=>['video'=>['registered'=>true,'blockers'=>['No tariff'],'health_http'=>200]]]);
if($blocked['ready_for_test']||$blocked['runpod_comfyui']['state']!=='blocked')throw new RuntimeException('HTTP 200 does not override tariffs');
$empty=release_neural_summary([],[]);if($empty['runpod_comfyui']['state']!=='not_configured')throw new RuntimeException('Missing endpoint classified as available');
echo "Independent owned and RunPod ComfyUI readiness OK\n";
// External deployment probe: classifies the usual Coolify/Traefik failures without network.
$tlsDefault=fn($h)=>['subject'=>'TRAEFIK DEFAULT CERT','issuer'=>'TRAEFIK DEFAULT CERT','san'=>'','valid_to'=>time()+86400];
$tlsGood=fn($h)=>['subject'=>$h,'issuer'=>'YR2','san'=>'DNS:'.$h,'valid_to'=>time()+86400];
$p=release_public_probe('https://localhost',null,$tlsDefault,fn($u)=>['status'=>503,'body'=>'','error'=>'']);
if($p['ok']||count($p['findings'])<2||!str_contains(implode(' ',$p['findings']),'certificado por defecto'))throw new RuntimeException('Default Traefik certificate not explained');
$p=release_public_probe('https://localhost',null,$tlsGood,fn($u)=>str_ends_with($u,'version.php')?['status'=>404,'body'=>'','error'=>'']:['status'=>200,'body'=>'ok','error'=>'']);
if($p['ok']||!str_contains(implode(' ',$p['findings']),'versión anterior'))throw new RuntimeException('Stale deployment not detected');
$build=fn($commit)=>fn($u)=>str_ends_with($u,'version.php')?['status'=>200,'body'=>json_encode(['commit'=>$commit,'branch'=>'main','secret'=>'x']),'error'=>'']:['status'=>200,'body'=>'ok','error'=>''];
$p=release_public_probe('https://localhost',str_repeat('b',40),$tlsGood,$build(str_repeat('a',40)));
if($p['ok']||!str_contains(implode(' ',$p['findings']),'no es el esperado'))throw new RuntimeException('Commit mismatch not detected');
$p=release_public_probe('https://localhost',str_repeat('a',12),$tlsGood,$build(str_repeat('a',40)));
if(!$p['ok']||$p['findings']||isset($p['build']['secret']))throw new RuntimeException('Healthy deployment misreported or build fields leaked');
try{release_public_probe('http://localhost');throw new LogicException('accepted http');}catch(InvalidArgumentException){}
echo "release public probe OK\n";
