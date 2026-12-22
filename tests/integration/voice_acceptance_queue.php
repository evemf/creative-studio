<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';
require_once TEST_ROOT.'/src/VoiceAcceptance.php';

$db=test_db_fresh();
$tenant=test_tenant($db,'Voice acceptance test');
$add=$db->prepare('INSERT INTO users(tenant_id,email,password,role,platform_admin) VALUES(?,?,?,?,?)');
$add->execute([$tenant,'admin@example.test','not-a-login','owner',1]);$admin=(int)$db->lastInsertId();
$add->execute([$tenant,'owner@example.test','not-a-login','owner',0]);$owner=(int)$db->lastInsertId();
$config=['speech_url'=>'http://speech:8000','speech_token'=>str_repeat('a',32)];
expect(InvalidArgumentException::class,fn()=>voice_acceptance_enqueue($db,$config,$owner,['speech:ca-pau']),'client cannot enqueue platform inference');
expect(InvalidArgumentException::class,fn()=>voice_acceptance_enqueue($db,$config,$admin,['speech:fake']),'only real catalogue voices');
expect(RuntimeException::class,fn()=>voice_acceptance_enqueue($db,[],$admin,['speech:ca-pau']),'missing service prevents enqueue');
$ids=voice_acceptance_enqueue($db,$config,$admin,['speech:ca-pau','speech:es-dave','speech:en-joe']);
check(count($ids)===3,'enqueue returns a run per requested voice');
check(voice_acceptance_enqueue($db,$config,$admin,['speech:ca-pau'])['speech:ca-pau']===$ids['speech:ca-pau'],'duplicate submission deduplicates');
$latest=voice_acceptance_latest($db);
check($latest['speech:ca-pau']['status']==='queued' && str_contains(voice_acceptance_label($latest['speech:ca-pau']),'En cola'),'attempt persisted before any inference');
check(voice_acceptance_tick($db,$config,function($target,$actor,$progress)use($db,$admin){
    check($target==='speech:ca-pau'&&$actor===$admin,'FIFO and verified actor');
    $progress('transcribe',2);
    $r=voice_acceptance_latest($db)[$target];
    check($r['status']==='running'&&(int)$r['samples_done']===2,'running and live progress persisted');
    throw new SpeechRuntimeException(503,'inference_memory');
}),'technical failure handled');
$r=voice_acceptance_latest($db)['speech:ca-pau'];
check($r['status']==='error'&&$r['wer']===null&&str_contains($r['error'],'HTTP 503'),'technical error distinct from measured WER');
voice_acceptance_tick($db,$config,static fn()=>['wer'=>0.127,'passed'=>false]);
$r=voice_acceptance_latest($db)['speech:es-dave'];
check($r['status']==='failed'&&abs((float)$r['wer']-.127)<.00001,'measured WER failure persists');
$db->prepare("UPDATE voice_acceptance_runs SET status='running' WHERE id=?")->execute([$ids['speech:en-joe']]);
$retry=voice_acceptance_enqueue($db,$config,$admin,['speech:ca-pau']);
check($retry['speech:ca-pau']!==$ids['speech:ca-pau'],'failed attempt can be retried');
voice_acceptance_tick($db,$config,static fn()=>['wer'=>0.013,'passed'=>true]);
$latest=voice_acceptance_latest($db);
check($latest['speech:en-joe']['status']==='interrupted'&&$latest['speech:en-joe']['wer']===null,'orphaned running attempt becomes interrupted');
check($latest['speech:ca-pau']['status']==='passed'&&abs((float)$latest['speech:ca-pau']['wer']-.013)<.00001,'new attempt can pass, history retained');
check((int)$db->query('SELECT COUNT(*) FROM voice_acceptance_runs')->fetchColumn()===4,'previous attempt retained');

check(!voice_acceptance_tick($db,$config),'empty queue does not run inference');
// Exercise the real evaluation code against a deterministic local test transport.
voice_acceptance_enqueue($db,$config,$admin,['speech:en-lj']);
voice_acceptance_tick($db,$config,function($target,$actor,$progress)use($db,$config){
    $text='';$calls=0;
    $transport=static function($method,$url,$headers,$body,$timeout)use(&$text,&$calls){
        $calls++;
        if(str_ends_with($url,'/tts')){
            $request=json_decode($body,true);$text=$request['text'];
            return [200,json_encode(['voice'=>$request['voice'],'audio_b64'=>base64_encode("RIFF0000WAVE"),'duration'=>2,'synthesis_profile'=>'test-profile','segments'=>[]])];
        }
        return [200,json_encode(['segments'=>[['start'=>0,'end'=>2,'text'=>$text]],'language'=>'en'])];
    };
    $result=model_evaluate_speech($db,$config,$actor,$transport,'en','en-lj',$progress)['en'];
    check($calls===16&&$result['wer']===0.0,'real evaluator processes eight syntheses and eight transcriptions');
    return $result;
});
$r=voice_acceptance_latest($db)['speech:en-lj'];
check($r['status']==='passed'&&(int)$r['samples_done']===8,'real evaluator and queue integrate');
check(count(model_speech_voice_evidence(model_latest_evaluations($db),'en-lj','test-profile'))===1,'actual voice profile evidence stored');

// A 503 busy may be nested by the ZipVoice evaluator. No failed WER or
// duplicate job is written and the deferred item does not starve other voices.
$ids=voice_acceptance_enqueue($db,$config,$admin,['speech:es-dave','speech:en-joe']);
voice_acceptance_tick($db,$config,static function(){
    throw new RuntimeException('wrapped busy',0,new SpeechRuntimeException(503,'busy'));
});
$r=voice_acceptance_latest($db)['speech:es-dave'];
check($r['status']==='queued'&&$r['stage']==='waiting'&&(int)$r['busy_retries']===1&&$r['wer']===null,'busy defers the same request without a WER failure');
check(voice_acceptance_enqueue($db,$config,$admin,['speech:es-dave'])['speech:es-dave']===$ids['speech:es-dave'],'waiting request cannot be duplicated');
voice_acceptance_tick($db,$config,static function($target){
    check($target==='speech:en-joe','delayed request does not block next voice');
    return ['wer'=>0.02,'passed'=>true];
});
check(!voice_acceptance_tick($db,$config),'busy backoff prevents immediate redispatch');
$db->prepare("UPDATE voice_acceptance_runs SET available_at=UTC_TIMESTAMP() WHERE id=?")->execute([$ids['speech:es-dave']]);
voice_acceptance_tick($db,$config,static fn()=>['wer'=>0.02,'passed'=>true]);
$r=voice_acceptance_latest($db)['speech:es-dave'];
check($r['status']==='passed'&&$r['error']===null&&$r['available_at']===null,'retried request completes and clears transient error');
// The ZipVoice evaluator must not record a fake 100% WER when the shared
// Speech CPU is busy, even before obtaining a synthetic reference.
putenv('STUDIO_ZIPVOICE_URL=http://eveliax-zipvoice:8000');
putenv('STUDIO_ZIPVOICE_TOKEN='.str_repeat('z',32));
voice_acceptance_enqueue($db,$config,$admin,['zipvoice']);
$zipBusy=static function()use($db,$config,$admin){
    return model_evaluate_zipvoice($db,$config,$admin,static fn()=>[503,'{"detail":"busy"}']);
};
voice_acceptance_tick($db,$config,$zipBusy);
$r=voice_acceptance_latest($db)['zipvoice'];
check($r['status']==='queued'&&$r['wer']===null&&(int)$r['busy_retries']===1,'real ZipVoice evaluator defers explicit busy');
check((int)$db->query("SELECT COUNT(*) FROM model_evaluations WHERE model_key='zipvoice-ca'")->fetchColumn()===0,'busy never inserts synthetic WER failure');
$db->prepare("UPDATE voice_acceptance_runs SET available_at=UTC_TIMESTAMP(),busy_retries=3 WHERE id=?")->execute([(int)$r['id']]);
voice_acceptance_tick($db,$config,$zipBusy);
$r=voice_acceptance_latest($db)['zipvoice'];
check($r['status']==='error'&&$r['wer']===null,'persistent busy stops at bounded retry count, not a quality failure');
echo 'Voice acceptance queue OK ('.test_checks()." checks)\n";
