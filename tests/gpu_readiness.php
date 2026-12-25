<?php
declare(strict_types=1);
require __DIR__.'/../src/ModelRegistry.php';
function gpu_check(bool $ok):void{if(!$ok)throw new RuntimeException('GPU readiness assertion failed');}
$rows=[['enabled'=>0,'price_micros_per_second'=>null]];
gpu_check(model_gpu_readiness([],true,false,false,false)['state']==='not_configured');
$r=model_gpu_readiness($rows,true,true,false,false);
gpu_check($r['state']==='protected'&&str_contains($r['detail'],'1 registrado')&&!$r['ok']);
$rows=[['enabled'=>1,'price_micros_per_second'=>null]];
gpu_check(!model_gpu_readiness($rows,false,true,true,false)['ok']);
$rows[0]['price_micros_per_second']=500;
gpu_check(model_gpu_readiness($rows,false,true,true,false)['state']==='configured');
gpu_check(!model_gpu_readiness($rows,true,true,true,false)['ok']);
gpu_check(!model_gpu_readiness($rows,false,true,true,true)['ok']);
gpu_check(!model_gpu_readiness($rows,false,false,true,false)['ok']);
gpu_check(!model_gpu_readiness($rows,false,true,false,false)['ok']);
foreach([200,503] as $status){
 $calls=[];
 $rp=new RunPod('test-key',static function($method,$url,$key,$body)use(&$calls,$status){$calls[]=[$method,$url];return ['status'=>$status,'body'=>[]];});
 $msg=gpu_cancel_pending($rp,'endpoint123','job123456');
 gpu_check(count($calls)===1&&str_ends_with($calls[0][1],'/cancel/job123456')&&str_contains($msg,$status===200?'aceptada':'no confirmada')&&str_contains($msg,'No reenviar'));
}
echo "GPU readiness and cancellation contracts OK (no remote calls)\n";

gpu_check(isset(model_registry()['zipvoice-ca'])&&model_registry()['zipvoice-ca']['status']==='integrated');

foreach(model_registry() as $id=>$model)gpu_check(in_array($model['status'],['integrated','candidate'],true));
foreach(['flux2-klein-9b','flux1-dev','rmbg2','hunyuanvideo','xtts-v2','f5-tts','stable-audio-open','musicgen','ltx-video','liveportrait'] as $id)gpu_check(!isset(model_registry()[$id]));


require_once __DIR__.'/../src/ImageAcceptance.php';
gpu_check(image_acceptance_model_keys('cloudflare',CF_KLEIN)===['flux2-klein-4b']);
gpu_check(image_acceptance_model_keys('cloudflare',CF_SCHNELL)===['flux1-schnell']);
gpu_check(image_acceptance_model_keys('worker',CF_KLEIN)===['isnet','realesrgan']);
gpu_check(image_acceptance_model_keys('local',CF_KLEIN)===[]);

require_once __DIR__.'/../src/ModelOperations.php';
$specs=model_operations_specs();foreach($specs as $cap=>$spec){gpu_check(is_file(__DIR__.'/../public/'.explode('?',$spec['url'])[0]));gpu_check(in_array($spec['table'],['voice_jobs','audio_jobs','neural_jobs',null],true));gpu_check($spec['units']===null||$spec['units']>0);}
gpu_check($specs['tts']['payer']==='platform'&&$specs['video']['payer']==='client');

require_once __DIR__.'/../src/ModelAcceptanceGuard.php';
$ep=['id'=>1,'endpoint_ref'=>'endpoint123'];$quote=['currency'=>'USD','max_total'=>100];$test=['model_id'=>1,'endpoint_ref'=>'endpoint123','currency'=>'USD','max_micros'=>100,'quote_hash'=>spend_quote_hash($quote)];gpu_check(model_acceptance_quote_matches($test,$ep,$quote));gpu_check(!model_acceptance_quote_matches($test,['id'=>2,'endpoint_ref'=>'endpoint123'],$quote));gpu_check(!model_acceptance_quote_matches($test,$ep,['currency'=>'USD','max_total'=>101]));

 // FLUX.1 Schnell's live REST schema rejects seed and size fields.
 $calls=0;
 $bytes=image_cf_execute(['account_id'=>str_repeat('a',32)],'test-token',CF_SCHNELL,'generate','Synthetic test',['width'=>512,'height'=>512,'seed'=>7],null,[],static function($method,$url,$headers,$body)use(&$calls){
     ++$calls;
     gpu_check($method==='POST'&&str_ends_with($url,CF_SCHNELL));
     gpu_check(json_decode($body,true)===['prompt'=>'Synthetic test','steps'=>4]);
     return [200,json_encode(['result'=>['image'=>base64_encode('synthetic')]])];
 });
 gpu_check($calls===1&&$bytes==='synthetic');

$recent=gmdate('Y-m-d H:i:s');
$pass=['id'=>1,'created_at'=>$recent,'metric'=>'technical_inference_v1','passed'=>1];
$fail=['id'=>2,'created_at'=>$recent,'metric'=>'technical_inference_v1','passed'=>0];
gpu_check(model_evidence_state([])==='pending');
gpu_check(model_evidence_state([$pass,$fail])==='failed');
gpu_check(model_evidence_state([array_replace($pass,['created_at'=>gmdate('Y-m-d H:i:s',time()-90000)])])==='passed');
gpu_check(model_evidence_summary(['a'=>'A','b'=>'B'],['a'=>[$pass],'b'=>[$fail]])['state']==='partial');
gpu_check(model_evidence_summary(['a'=>'A','b'=>'B'],['a'=>[$pass],'b'=>[$pass]])['state']==='verified');
require_once __DIR__.'/../src/OllamaAcceptance.php';
gpu_check(ollama_acceptance_targets()===['qwen3.5:9b','qwen3.5:4b','qwen3.5:2b','qwen3.5:0.8b','qwen3-embedding:0.6b','qwen3-embedding:4b']);
gpu_check(!ollama_model_allowed('qwen3.5:2b',[],true));
gpu_check(!ollama_model_allowed('qwen3.5:0.8b',[],true));
echo "Per-model inference evidence and Ollama acceptance contracts OK\n";

// A historical failure cannot be re-admitted merely because 24 hours elapsed.
gpu_check(!ollama_model_allowed('qwen3.5:4b',['qwen35-4b'=>['passed'=>0]],true));
gpu_check(!ollama_model_allowed('qwen3.5:9b',[],true));
gpu_check(ollama_model_allowed('qwen3.5:9b',['qwen35-9b'=>['passed'=>1]],true));
gpu_check(ollama_model_allowed('studio/explicit-custom:v1',[],true));
$t=ollama_timing(['load_duration'=>1000000000,'eval_duration'=>2000000000,'eval_count'=>8],3.2,200);
gpu_check($t['load_duration_seconds']===1.0&&$t['tokens_per_second']===4.0&&$t['http']===200);
gpu_check(ollama_timing([],180,0,28)['curl_errno']===28);
echo "Ollama quarantine and inference telemetry OK\n";

require_once __DIR__.'/../src/SpendOverview.php';
gpu_check(model_health_label(['state'=>'optional','ok'=>false])==='OPCIONAL');
$remote=runpod_endpoint_config('fake',static fn($body)=>['data'=>['myself'=>['endpoints'=>[
 ['id'=>'valid','name'=>'Valid','gpuIds'=>'GPU','workersMin'=>0,'workersMax'=>1,'idleTimeout'=>5],
 ['id'=>'incomplete','name'=>'Incomplete','gpuIds'=>'GPU','workersMin'=>0,'workersMax'=>1,'idleTimeout'=>null]
]]]]);
gpu_check(isset($remote['valid'])&&$remote['valid']['idle_timeout']===5&&!isset($remote['incomplete']));
gpu_check(is_file(__DIR__.'/../bin/runpod-tariffs.php'));
echo "Grouped runtime diagnostics and remote configuration checks OK\n";


$account=['cap'=>10000000,'verified'=>true,'remaining'=>9000000,'balance_after_verification'=>9000000];
$ep=['enabled'=>1,'endpoint_ref'=>'endpoint123','price_micros_per_second'=>373];
$profile=['currency'=>'USD','unit'=>'second','micros_per_munit'=>373000000,'startup_max_seconds'=>420,'idle_seconds'=>300,'overhead_micros_per_second'=>373,'provider_retries'=>0,'storage_micros_per_request'=>0,'transfer_micros_per_request'=>0,'tax_rate_bp'=>0,'max_units'=>900];
gpu_check(model_gpu_primary_readiness([$ep],false,true,$account,false,$profile)['ok']);
gpu_check(!model_gpu_primary_readiness([$ep],false,true,$account,false,null)['ok']);
gpu_check(!model_gpu_primary_readiness([$ep],true,true,$account,false,$profile)['ok']);
gpu_check(!model_gpu_primary_readiness([$ep],false,true,array_replace($account,['verified'=>false]),false,$profile)['ok']);
gpu_check(!model_gpu_primary_readiness([array_replace($ep,['price_micros_per_second'=>null]),$ep],false,true,$account,false,$profile)['ok']);
$voicePass=['id'=>1,'task'=>'voice:ca:ca-ona','metric'=>'roundtrip_wer_v4','created_at'=>$recent,'passed'=>1];
$voiceFail=['id'=>2,'task'=>'voice:es:es-dave','metric'=>'roundtrip_wer_v4','created_at'=>$recent,'passed'=>0];
$ev=['piper'=>[$voicePass,$voiceFail]];
gpu_check(model_evidence_state(model_speech_voice_evidence($ev,'ca-ona'),'roundtrip_wer_v4')==='passed');
gpu_check(model_evidence_state(model_speech_voice_evidence($ev,'es-dave'),'roundtrip_wer_v4')==='failed');
gpu_check(model_evidence_state(model_speech_voice_evidence($ev,'ca-pau'),'roundtrip_wer_v4')==='pending');
gpu_check(model_speech_summary($ev)['state']==='partial');
$obsolete=array_replace($voicePass,['metric'=>'roundtrip_wer_v3']);
gpu_check(model_speech_voice_evidence(['piper'=>[$obsolete]],'ca-ona')===[]);
gpu_check(model_evidence_state([array_replace($fail,['created_at'=>gmdate('Y-m-d H:i:s',time()-90000)])])==='failed');
gpu_check(runpod_endpoint_rows(['data'=>['myself'=>['endpoints'=>[['id'=>'abc','name'=>'x','gpuIds'=>['AMPERE_24','ADA_24'],'gpuCount'=>1,'workersMin'=>0,'workersMax'=>1,'idleTimeout'=>300]]]]])['abc']['pools']===['AMPERE_24','ADA_24']);
echo "Primary endpoint safety, independent voice evidence and remote pool parsing OK\n";


$remoteConfig=['pools'=>['AMPERE_24','ADA_24'],'gpu_count'=>1,'workers_min'=>0,'workers_max'=>1,'idle_timeout'=>300];
$terms=['startup_max_seconds'=>420,'provider_retries'=>0,'storage_micros_per_request'=>0,'transfer_micros_per_request'=>0,'tax_rate_bp'=>2100,'max_units'=>900];
$confirmed=runpod_confirmed_batch_profile($terms,$remoteConfig,373,300);
gpu_check($confirmed['idle_seconds']===300&&$confirmed['micros_per_munit']===373000000&&$confirmed['tax_rate_bp']===2100);
foreach([[$terms,$remoteConfig,200,300],[$terms,array_replace($remoteConfig,['workers_min'=>1]),373,300],[array_diff_key($terms,['provider_retries'=>1]),$remoteConfig,373,300],[$terms,$remoteConfig,373,901]] as [$t,$e,$r,$u]){
 try{runpod_confirmed_batch_profile($t,$e,$r,$u);throw new LogicException('Unsafe batch tariff admitted');}catch(InvalidArgumentException){}
}
echo "Grouped RunPod tariff confirmation, maximum quote inputs and scaling safety OK\n";

// Transport identity is enforced before submission or polling.
$transport = new RunPod('offline-test');
gpu_check($transport instanceof GpuTransport && $transport->provider() === 'runpod');
gpu_assert_transport($transport, ['provider'=>'runpod']);
try {
    gpu_assert_transport($transport, ['provider'=>'other']);
    throw new LogicException('Provider mismatch accepted');
} catch (InvalidArgumentException) {}
echo "GPU transport identity contract OK\n";

$ready=gpu_runpod_capacity(['status'=>200,'body'=>['workers'=>['idle'=>2],'jobs'=>['inQueue'=>0]]]);gpu_check($ready['capacity']==='ready');
gpu_check(gpu_runpod_capacity(['status'=>503])['capacity']==='unknown');
gpu_check(gpu_runpod_capacity(['status'=>200,'body'=>['workers'=>['idle'=>0]]])['capacity']==='cold');
$ranked=gpu_pool_rank([['endpoint'=>['id'=>1,'priority'=>99],'quote'=>['max_total'=>10],'capacity'=>'cold','queued'=>2],['endpoint'=>['id'=>2,'priority'=>1],'quote'=>['max_total'=>20],'capacity'=>'ready','queued'=>0],['endpoint'=>['id'=>3],'quote'=>['max_total'=>15],'capacity'=>'unknown','queued'=>0]]);
gpu_check(array_column(array_column($ranked,'endpoint'),'id')===[2,3,1]);

gpu_check(gpu_gateway_capacity(['busy'=>false,'queued'=>0])['capacity']==='ready');
gpu_check(gpu_gateway_capacity(['busy'=>true,'queued'=>3])===['capacity'=>'cold','queued'=>3]);
gpu_check(gpu_gateway_capacity([])['capacity']==='unknown');

// The production queue must retain capacity for both polling and dispatch.
$gpuQueueSource=file_get_contents(__DIR__.'/../src/GpuJobs.php');gpu_check(str_contains($gpuQueueSource,'PARTITION BY j.status,j.tenant_id')&&str_contains($gpuQueueSource,"foreach(['running','queued'] as \$phase)"));
