<?php
declare(strict_types=1);
// Independent voices: separate corpora and versions, corpus restart without deletion, restore,
// full-corpus training request (dev/test also trained, flagged as not held out). No GPU, no spend.
require __DIR__.'/bootstrap.php';
require_once TEST_ROOT.'/src/PersonalVoice.php';
require_once TEST_ROOT.'/src/VoiceFinetune.php';
$db=test_db_fresh();
$O=test_tenant($db,'Eve');$X=test_tenant($db,'Altre');
$db->prepare("INSERT INTO users(tenant_id,email,password,role,platform_admin) VALUES(?,?,?,?,1)")->execute([$O,'eve@test','x','owner']);$owner=(int)$db->lastInsertId();
$db->prepare("INSERT INTO brands(tenant_id,name,context) VALUES(?,?,'')")->execute([$O,'Veu']);$ob=(int)$db->lastInsertId();
$db->prepare("INSERT INTO brands(tenant_id,name,context) VALUES(?,?,'')")->execute([$X,'Altra']);$xb=(int)$db->lastInsertId();
@mkdir(voice_root(),0700,true);$tmp=sys_get_temp_dir().'/vi-'.getmypid();@mkdir($tmp);
exec("ffmpeg -v error -y -f lavfi -i \"aevalsrc='if(between(t,0.4,9.6),0.1*sin(2*PI*190*t)*(0.65+0.35*sin(2*PI*4*t)),0)+0.0003*(random(0)-0.5)':s=24000\" -t 10 -ac 1 -ar 24000 $tmp/take.wav");
$m=catalan_audio_metrics(catalan_audio_pcm("$tmp/take.wav"));
$add=function(int $i,?int $identity)use($db,$O,$ob,$tmp,$m):int{$name=bin2hex(random_bytes(24));copy("$tmp/take.wav",voice_root().'/'.$name);
 // Distinct content per take (unique hash) so no take is excluded as a duplicate.
 file_put_contents(voice_root().'/'.$name,"\n".$i,FILE_APPEND);
 $db->prepare("INSERT INTO voice_samples(tenant_id,brand_id,filename,mime,bytes,transcript,language,register,duration_ms,sha256,metrics,identity_id) VALUES(?,?,?,?,?,?,'ca',?,?,?,?,?)")
  ->execute([$O,$ob,$name,'audio/wav',filesize(voice_root().'/'.$name),CATALAN_PROMPTS[$i%count(CATALAN_PROMPTS)],'narracio',(int)($m['duration']*1000),hash_file('sha256',voice_root().'/'.$name),json_encode(['original'=>$m,'normalized'=>$m]),$identity]);
 return (int)$db->lastInsertId();};
// Legacy takes without a voice are adopted by the first voice.
$legacy=$add(0,null);$main=voice_identity_current($db,$O,$ob);
check(count(catalan_samples($db,$O,$ob))===1&&(int)$db->query("SELECT identity_id FROM voice_samples WHERE id=$legacy")->fetchColumn()===$main,'legacy take belongs to «Veu principal»');
check(voice_identities($db,$O,$ob)[0]['name']==='Veu principal','default voice named');
for($i=1;$i<60;$i++)$add($i,$main);
// A second, independent voice: nothing mixed.
$ad=voice_identity_create($db,$O,$ob,$owner,'Publicitat','Locucions curtes');
check(voice_identity_current($db,$O,$ob)===$ad&&catalan_samples($db,$O,$ob)===[],'new voice starts with an empty corpus');
$a1=$add(70,$ad);check(count(catalan_samples($db,$O,$ob))===1&&count(catalan_samples($db,$O,$ob,$main))===60,'each voice keeps its own takes');
$ref=voice_model_create_reference($db,$O,$ob,$a1,$owner);check((int)$db->query("SELECT identity_id FROM voice_models WHERE id=$ref")->fetchColumn()===$ad,'reference version belongs to its voice');
check(count(voice_models_list($db,$O,$ob,$ad))===1&&voice_models_list($db,$O,$ob,$main)===[],'versions listed per voice');
expect(InvalidArgumentException::class,fn()=>voice_identity_create($db,$O,$ob,$owner,'x'),'name validated');
expect(InvalidArgumentException::class,fn()=>voice_identity_select($db,$X,$xb,$main),'another tenant cannot select the voice');
// Full-corpus vs held-out training request on the main voice.
voice_identity_select($db,$O,$ob,$main);
$hold=voice_finetune_readiness($db,$O,$ob);$full=voice_finetune_readiness($db,$O,$ob,null,true);
check(!$hold['ready']&&$full['ready']&&$full['train']===60&&$full['train']===$hold['train']+$hold['dev']+$hold['test']&&$full['held_out']===false&&$hold['held_out']===true,'10 min of takes: only full mode reaches the training minimum');
$req=voice_finetune_request($db,$O,$ob,$owner,['mode'=>'full']);$row=$db->query("SELECT * FROM voice_models WHERE id={$req['id']}")->fetch();
$corpus=json_decode($row['corpus'],true)['samples'];$params=json_decode($row['params'],true);
check((int)$row['identity_id']===$main&&$params['corpus_mode']==='full'&&str_contains($row['label'],'corpus complet'),'request records voice and mode');
check(count($corpus)===60&&count(array_unique(array_column($corpus,'id')))===60&&count(array_filter($corpus,fn($c)=>!empty($c['also_train'])))===$hold['dev']+$hold['test'],'each take once; dev and test also trained');
expect(InvalidArgumentException::class,fn()=>voice_finetune_request($db,$O,$ob,$owner),'held-out request refused below the minimum');
for($i=80;$i<92;$i++)$add($i,$main);
$req2=voice_finetune_request($db,$O,$ob,$owner);check(json_decode($db->query("SELECT params FROM voice_models WHERE id={$req2['id']}")->fetchColumn(),true)['corpus_mode']==='holdout','default keeps held-out evaluation');
// Restart the corpus: archived, nothing deleted, a new empty corpus with the same name; restorable.
voice_model_activate($db,$O,$ob,$ref,$owner);
expect(InvalidArgumentException::class,fn()=>voice_identity_reset($db,$O,$ob,$owner,$ad),'cannot restart the corpus of the active version');
$files=(int)$db->query('SELECT COUNT(*) FROM voice_samples')->fetchColumn();
$new=voice_identity_reset($db,$O,$ob,$owner,$main);
check($new!==$main&&voice_identity_current($db,$O,$ob)===$new&&catalan_samples($db,$O,$ob)===[],'restart gives an empty corpus in use');
check((int)$db->query('SELECT COUNT(*) FROM voice_samples')->fetchColumn()===$files&&count(catalan_samples($db,$O,$ob,$main))===72,'no take deleted; archived corpus intact');
$list=voice_identities($db,$O,$ob);$names=array_column($list,'name','id');check($names[$new]==='Veu principal'&&array_column($list,'status','id')[$main]==='archived','same name, old one archived');
expect(InvalidArgumentException::class,fn()=>voice_identity_select($db,$O,$ob,$main),'archived voice cannot be used until restored');
voice_identity_archive($db,$O,$ob,$owner,$main,true);voice_identity_select($db,$O,$ob,$main);check(count(catalan_samples($db,$O,$ob))===72,'restored corpus usable again');
check((int)$db->query("SELECT COUNT(*) FROM audit_log WHERE action IN ('voice.identity_created','voice.corpus_reset','voice.identity_restored')")->fetchColumn()===3,'voice changes audited');
check((int)$db->query('SELECT COUNT(*) FROM spend_operations')->fetchColumn()===0,'no GPU spend');
echo "Voice identities OK (".test_checks()." checks)\n";
