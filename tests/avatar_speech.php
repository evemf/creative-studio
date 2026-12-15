<?php
declare(strict_types=1);
require __DIR__.'/../src/NeuralJobs.php';
function as_check(bool $v):void{if(!$v)throw new RuntimeException('Avatar speech contract failed');}
as_check(neural_capability(AVATAR_SPEECH_ENGINE)==='speech_video'&&neural_timeout('standard',AVATAR_SPEECH_ENGINE)===900);
as_check(avatar_speech_duration('echo',8)===8.0&&avatar_speech_duration('wan',12)===12.0);
try{avatar_speech_duration('echo',9);throw new LogicException('Expected validation');}catch(InvalidArgumentException){}
$d=avatar_speech_document(42,5.2,[['start'=>.5,'end'=>2.0,'text'=>'Hola'],['start'=>2.5,'end'=>4.5,'text'=>'Bon dia']],'tiktok');
as_check($d['platform']==='tiktok'&&$d['aspect']==='9:16'&&$d['subtitles']===true);
as_check(array_column($d['scenes'],'sourceStart')===[0,0.5,2,2.5,4.5]||array_map('floatval',array_column($d['scenes'],'sourceStart'))===[0.0,0.5,2.0,2.5,4.5]);
as_check(array_sum(array_column($d['scenes'],'duration'))===5.0||array_sum(array_column($d['scenes'],'duration'))===5);
as_check(count(array_filter($d['scenes'],fn($s)=>$s['text']!==''))===2);
as_check(avatar_speech_document(42,4,[],'instagram')['subtitles']===false);
echo "Avatar speech contracts OK\n";

avatar_speech_assert_transport(['audio'=>'small']);
try{avatar_speech_assert_transport(['audio'=>str_repeat('a',10*1024*1024)]);throw new LogicException('Oversized payload accepted');}catch(InvalidArgumentException){}
require_once __DIR__.'/../src/ModelOperations.php';
as_check(model_operations_specs()['speech_video']['units']===AVATAR_SPEECH_TIMEOUT);

// The dedicated avatar endpoint controls must reach both Coolify services (shared environment).
$compose=file_get_contents(__DIR__.'/../compose.coolify.yml');
$config=file_get_contents(__DIR__.'/../deployment/runtime/config.coolify.php');
foreach(['COMMERCIAL_APPROVED','RUNTIME_CONFIRMED','MODEL','ENDPOINT'] as $suffix){
    $key='STUDIO_AVATAR_SPEECH_'.$suffix;
    as_check(str_contains($compose,$key.':')&&str_contains($config,"getenv('".$key."')"));
}
