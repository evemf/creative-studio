<?php
declare(strict_types=1);
// Credential diagnosis: source priority, decryption, invalid vs insufficient permissions,
// endpoint mismatch, network; never leaks a key; free read-only calls only.
require __DIR__.'/bootstrap.php';
require_once TEST_ROOT.'/src/CredentialDiagnostics.php';
$db=test_db_fresh();
$cfg=['oauth_encryption_key'=>base64_encode(random_bytes(32)),'dsn'=>'mysql:host=db;port=3306;dbname=studio','public_url'=>'https://studio.example.test'];
$panelKey='rpa_PANEL'.bin2hex(random_bytes(20));$envKey='rpa_ENVIR'.bin2hex(random_bytes(20));
$db->exec("INSERT INTO ai_models(provider,model,label,cost_class,enabled,kind,capability,endpoint_ref) VALUES('runpod','gpu:abc123def','Vídeo','pay_per_use',1,'gpu','video','abc123def'),('runpod','gpu:zzz999yyy','Voz','pay_per_use',1,'gpu','tts','zzz999yyy')");
$calls=[];
// Simulated RunPod: behaviour per key. Records every call to prove nothing but reads happen.
$rp=function(array $behaviour)use(&$calls){return function(string $m,string $url,string $key,?array $body)use($behaviour,&$calls){$calls[]=[$m,$url];$b=$behaviour[$key]??['acct'=>401,'ep'=>401];
 if(str_contains($url,'graphql'))return match($b['acct']){200=>['status'=>200,'body'=>['data'=>['myself'=>['id'=>'u1']]]],403=>['status'=>403,'body'=>[]],0=>['status'=>0,'body'=>[]],default=>['status'=>401,'body'=>['error'=>[]]]};
 $ep=is_array($b['ep'])?($b['ep'][preg_replace('#.*/v2/([^/]+)/health#','$1',$url)]??401):$b['ep'];
 return match($ep){200=>['status'=>200,'body'=>['workers'=>['idle'=>0,'running'=>0]]],404=>['status'=>404,'body'=>[]],403=>['status'=>403,'body'=>[]],0=>['status'=>0,'body'=>[]],default=>['status'=>401,'body'=>['detail'=>'invalid api key']]};};};
// 1. No credential at all.
$d=credential_runpod_diagnose($db,$cfg,$rp([]));check($d['effective']==='none'&&$d['verdict']==='missing'&&!$calls,'no key: no provider call');
// 2. Environment only, valid.
$d=credential_runpod_diagnose($db,$cfg+['runpod_api_key'=>$envKey],$rp([$envKey=>['acct'=>200,'ep'=>200]]));
check($d['effective']==='environment'&&$d['verdict']==='ok'&&count($d['sources'][0]['endpoints'])===2,'environment key works');
// 3. Stale panel key overrides a working environment key.
service_store_key($db,$cfg,'runpod',$panelKey,1);
$calls=[];$d=credential_runpod_diagnose($db,$cfg+['runpod_api_key'=>$envKey],$rp([$envKey=>['acct'=>200,'ep'=>200]]));
check($d['effective']==='panel'&&$d['verdict']==='invalid_key','stale panel key detected as not recognised');
check((bool)array_filter($d['notes'],fn($n)=>str_contains($n,'prioridad'))&&(bool)array_filter($d['notes'],fn($n)=>str_contains($n,'anula')),'priority conflict explained');
check($d['sources'][0]['fingerprint']===credential_fingerprint($panelKey)&&$d['sources'][1]['fingerprint']===credential_fingerprint($envKey)&&$d['sources'][0]['hint']==='…'.substr($panelKey,-4),'fingerprints and hints identify each key');
$json=json_encode($d,JSON_UNESCAPED_UNICODE);check(!str_contains($json,$panelKey)&&!str_contains($json,$envKey)&&!str_contains($json,substr($panelKey,4,20)),'no key material in the result');
check(!array_filter($calls,fn($c)=>preg_match('#/(run|runsync|cancel|purge-queue)#',$c[1])||($c[0]==='POST'&&!str_contains($c[1],'graphql'))),'only read-only calls');
// 4. Valid key without endpoint permission (restricted key).
$d=credential_runpod_diagnose($db,$cfg,$rp([$panelKey=>['acct'=>200,'ep'=>403]]));check($d['verdict']==='insufficient_permissions','valid key without endpoint permission');
// 5. Endpoints work, account read denied.
$d=credential_runpod_diagnose($db,$cfg,$rp([$panelKey=>['acct'=>403,'ep'=>200]]));check($d['verdict']==='restricted_scope','endpoint-only key cannot read balance');
// 6. One endpoint belongs to another account.
$d=credential_runpod_diagnose($db,$cfg,$rp([$panelKey=>['acct'=>200,'ep'=>['abc123def'=>200,'zzz999yyy'=>404]]]));check($d['verdict']==='endpoint_mismatch','endpoint from another account');
// 7. Network down.
$d=credential_runpod_diagnose($db,$cfg,$rp([$panelKey=>['acct'=>0,'ep'=>0]]));check($d['verdict']==='network','network failure is not a key problem');
// 8. Same key in both sources.
$d=credential_runpod_diagnose($db,$cfg+['runpod_api_key'=>$panelKey],$rp([$panelKey=>['acct'=>200,'ep'=>200]]));check($d['verdict']==='ok'&&(bool)array_filter($d['notes'],fn($n)=>str_contains($n,'misma clave')),'same key recognised');
// 9. Panel key sealed with another encryption key: decryption error, not "invalid key", and no call with garbage.
$other=$cfg;$other['oauth_encryption_key']=base64_encode(random_bytes(32));
$calls=[];$d=credential_runpod_diagnose($db,$other+['runpod_api_key'=>$envKey],$rp([$envKey=>['acct'=>200,'ep'=>200]]));
check($d['verdict']==='decrypt_error'&&$d['sources'][0]['account']===null,'decryption failure classified');
check((bool)array_filter($d['notes'],fn($n)=>str_contains($n,'descifrar')),'decryption note');
$inv=credential_panel_inventory($db,$other);check($inv[0]['service']==='runpod'&&$inv[0]['decrypt']==='error'&&$inv[0]['effective']==='panel','inventory shows undecryptable credential');
check(credential_environment($db,$cfg)['database']!==''&&!str_contains(json_encode(credential_environment($db,$cfg)),'password'),'environment without secrets');
// Status is credential presence, not successful connectivity; unused alternatives are not failures.
$services=array_column(services_overview($db,$other+['runpod_api_key'=>$envKey,'provider_keys'=>['groq'=>'example-groq','cloudflare_ai'=>'example-cf']]),null,'id');
check($services['runpod']['state']==='invalid'&&!$services['runpod']['configured']&&$services['runpod']['has_server_fallback'],'unreadable panel key does not claim configured');
check($services['groq']['state']==='saved'&&$services['groq']['group']==='selected','Groq key saved without claiming connection');
check($services['cloudflare_ai']['state']==='incomplete','Cloudflare account ID required');
check($services['openrouter']['state']==='optional'&&$services['openrouter']['group']==='optional','unused optional provider is not an error');
check(!str_contains(json_encode($services),$envKey)&&!str_contains(json_encode($services),'example-groq'),'overview never returns raw keys');
check(SERVICE_ENV_NAMES['runpod']==='STUDIO_RUNPOD_API_KEY','actual Coolify variable name');
$readiness=credential_service_readiness($db,$other,array_values($services),[],[]);
check(in_array('Falta registrar un modelo del proveedor.',$readiness['groq']['issues'],true),'stored LLM credential with no model is distinguished');
check($readiness['openrouter']['state']==='optional'&&!$readiness['openrouter']['issues'],'unused optional service not treated as blocked');
check(str_contains(implode(' ',$readiness['cloudflare_ai']['issues']),'ID de cuenta'),'image engine account setting checked independently of environment');
check(!str_contains(json_encode($readiness),$envKey),'readiness never exposes keys');
// Grants untouched.
check((int)$db->query('SELECT COUNT(*) FROM spend_grants')->fetchColumn()===0,'no spend grant created');
echo "Credential diagnostics OK (".test_checks()." checks)\n";
