<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';

$db = test_db_fresh();
$cost = new CostEngine($db);
$tenant = test_tenant($db, 'Provider quotas');
$other = test_tenant($db, 'Other tenant');
$first = test_model($db, 'free_quota', ['provider'=>'openrouter','model'=>'first:free','priority'=>99]);
$second = test_model($db, 'free_quota', ['provider'=>'openrouter','model'=>'second:free','priority'=>98]);
$groq = test_model($db, 'free_quota', ['provider'=>'groq','model'=>'fallback','priority'=>1]);
$config = ['generation_free_only'=>false,'provider_keys'=>['openrouter'=>'test','groq'=>'test'],'provider_free_daily_limits'=>['openrouter'=>1]];
$calls = [];
$transport = function ($endpoint,$payload) use (&$calls) {
    $calls[] = $payload['model'];
    return $payload['model'] === 'first:free'
        ? ['status'=>429,'body'=>[]]
        : ['status'=>200,'body'=>['choices'=>[['message'=>['content'=>'{"ok":true}']]]]];
};
$engine = new IntelligenceEngine($db,$cost,$config,$transport);
$validate = static fn(array $o): array => $o;
check($engine->run($tenant,'copy',['brief'=>'a'],'quota:1','sys',$validate)['ok'] === true,'fallback result');
check($calls === ['first:free','fallback'],'shared cap prevents second OpenRouter model');
check((int)$db->query("SELECT requests FROM free_usage_provider_daily WHERE provider='openrouter'")->fetchColumn() === 1,'429 still consumes one reservation');
check(!in_array($first['id'],array_column($engine->candidates($tenant,'copy'),'id')),'429 route cools down immediately');
$calls = [];
$engine->run($other,'copy',['brief'=>'b'],'quota:2','sys',$validate);
check($calls === ['fallback'],'provider ceiling shared across tenants');

$db->exec('UPDATE ai_models SET enabled=0');
$fakeFree = test_model($db,'free_quota',['provider'=>'openai','model'=>'fake-free']);
$fakeZero = test_model($db,'paid',['provider'=>'openai','model'=>'fake-zero','input_micros_per_mtok'=>0,'output_micros_per_mtok'=>0]);
$paidOpenAI = test_model($db,'paid',['provider'=>'openai','model'=>'test-paid','input_micros_per_mtok'=>100000,'output_micros_per_mtok'=>200000]);
$openConfig = array_replace($config,['provider_keys'=>['openai'=>'fake']]);
$called = false;
$open = new IntelligenceEngine($db,$cost,$openConfig,function () use (&$called) { $called=true; throw new RuntimeException('must not send'); });
check(array_column($open->candidates($tenant,'copy'),'id') === [$paidOpenAI['id']],'OpenAI only positive paid pricing');
expect(RuntimeException::class,fn()=>$open->run($tenant,'copy',['brief'=>'paid'],'quota:openai','sys',$validate),'OpenAI blocked without spend grant');
check(!$called,'no OpenAI request without authorization');
check(intelligence_routes(['ai_routes'=>[['ai_provider'=>'openai','api_key'=>'fake','model'=>'test','free'=>true,'enabled'=>true]]],'copy')===[],'legacy free route cannot use OpenAI');
$db->exec('UPDATE ai_models SET enabled=0');
$ids = [];
for ($i=0;$i<6;$i++) {
    $m = test_model($db,'free_quota',['provider'=>'groq','model'=>'candidate-'.$i,'priority'=>10-$i]);
    $ids[] = $m['id'];
}
$calls = [];
$engine = new IntelligenceEngine($db,$cost,$config,function ($endpoint,$payload) use (&$calls) {
    $calls[] = $payload['model'];
    return $payload['model'] === 'candidate-5'
        ? ['status'=>200,'body'=>['choices'=>[['message'=>['content'=>'{"ok":true}']]]]]
        : ['status'=>503,'body'=>[]];
});
check($engine->run($tenant,'copy',['brief'=>'c'],'quota:3','sys',$validate)['ok'] === true,'fallback beyond four candidates');
check($calls === ['candidate-0','candidate-1','candidate-2','candidate-3','candidate-4','candidate-5'],'each candidate called once');
check((int)$cost->budget($tenant)['spent_micros'] === 0,'no paid usage');
// A large free catalogue or exhausted quota must never hide an authorized paid route.
$db->exec('UPDATE ai_models SET enabled=0');
for ($i=0;$i<13;$i++) test_model($db,'free_quota',['provider'=>'groq','model'=>'exhausted-'.$i,'priority'=>30-$i,'daily_request_limit'=>0]);
$lastFree = test_model($db,'free_quota',['provider'=>'groq','model'=>'available-last','priority'=>0]);
$paid = test_model($db,'paid',['provider'=>'openai','model'=>'hybrid-paid','input_micros_per_mtok'=>100000,'output_micros_per_mtok'=>200000,'priority'=>100]);
$hybridConfig = array_replace($config,['provider_keys'=>['groq'=>'fake','openai'=>'fake']]);
$calls = [];
$hybrid = new IntelligenceEngine($db,$cost,$hybridConfig,function ($endpoint,$payload) use (&$calls) {
    $calls[] = $payload['model'];
    return ['status'=>200,'body'=>['choices'=>[['message'=>['content'=>'{"ok":true}']]]]];
});
check(count($hybrid->candidates($tenant,'copy'))===15,'no catalogue truncation');
check($hybrid->run($tenant,'copy',['brief'=>'large'],'quota:large','sys',$validate)['ok']===true,'free fallback survives exhausted catalogue');
check($calls===['available-last'],'blocked quotas do not consume outbound attempts');
$explicit = array_column($hybrid->candidates($tenant,'copy','',[$paid['id'],$lastFree['id']]),'id');
check(array_map('intval',$explicit)=== [(int)$lastFree['id'],(int)$paid['id']],'explicit selection still prefers free within permitted models');
$freeOnly = new IntelligenceEngine($db,$cost,array_replace($hybridConfig,['generation_free_only'=>true]));
check(!in_array($paid['id'],array_column($freeOnly->candidates($tenant,'copy'),'id')),'strict free-only excludes paid');
$db->exec("UPDATE ai_models SET enabled=0 WHERE model='available-last'");
$calls=[];
expect(RuntimeException::class,fn()=>$hybrid->run($tenant,'copy',['brief'=>'no-free'],'quota:hybrid','sys',$validate),'paid still needs grant after exhausted free routes');
check($calls===[],'no unapproved paid request');
check((int)$db->query("SELECT COUNT(*) FROM ai_calls WHERE task_ref='quota:hybrid' AND provider='openai' AND error_class='spend_not_authorized'")->fetchColumn()===1,'paid fallback evaluated despite exhausted free catalogue');
echo "Provider quota routing OK (".test_checks()." checks)\n";

// Valid JSON without an editorial-quality candidate is not a successful inference.
require_once TEST_ROOT.'/src/ProposalEditorial.php';
$db->exec('UPDATE ai_models SET enabled=0');
test_model($db,'free_quota',['provider'=>'groq','model'=>'generic-first','priority'=>10]);
test_model($db,'free_quota',['provider'=>'groq','model'=>'editorial-second','priority'=>1]);
$slots=['piece_1'=>['kind'=>'post']];$memory=['name'=>'Example','language'=>'es'];
$good=proposal_editorial_library('technology','es')[0];$bad=$good;$bad['title']='Descubre Example';
$calls=[];
$editor=new IntelligenceEngine($db,$cost,$config,static function($endpoint,$payload)use(&$calls,$good,$bad){
 $calls[]=$payload['model'];$candidate=$payload['model']==='generic-first'?$bad:$good;
 return ['status'=>200,'body'=>['choices'=>[['message'=>['content'=>json_encode(['items'=>[['slot'=>'piece_1','kind'=>'post']+$candidate]],JSON_THROW_ON_ERROR)]]]]];
});
$out=$editor->run($tenant,'copy',['language'=>'es','no_cache'=>true],'editorial:quality','sys',static fn($r)=>proposal_editorial_validate_response($r,$slots,$memory,[]));
check($calls===['generic-first','editorial-second']&&$out['items'][0]['title']===$good['title'],'editorial rejection triggers authorized free-first provider fallback');
echo "Editorial router fallback OK\n";
