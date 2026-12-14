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
echo "Provider quota routing OK (".test_checks()." checks)\n";
