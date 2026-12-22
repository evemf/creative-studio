<?php
declare(strict_types=1);
require_once __DIR__.'/ModelRegistry.php';
require_once __DIR__.'/CatalanVoiceAccess.php';

/** Owned CPU infrastructure only. No customer recordings or paid providers. */
function voice_acceptance_targets():array {
    return [...array_map(static fn($v)=>'speech:'.$v,array_keys(SPEECH_VOICES)),'zipvoice'];
}
function voice_acceptance_admin(PDO $db,int $actor):bool {
    $q=$db->prepare('SELECT id FROM users WHERE id=? AND active=1 AND platform_admin=1');
    $q->execute([$actor]);
    return (bool)$q->fetchColumn();
}
function voice_acceptance_enqueue(PDO $db,array $config,int $actor,array $targets):array {
    if(!voice_acceptance_admin($db,$actor))throw new InvalidArgumentException('Superadministración no válida.');
    if(!$targets||array_diff($targets,voice_acceptance_targets()))throw new InvalidArgumentException('Voz no válida.');
    if(!speech_service($config))throw new RuntimeException('Servicio de voz no configurado.');
    if(in_array('zipvoice',$targets,true)&&!catalan_voice_service())throw new RuntimeException('ZipVoice no configurado.');
    if(!$db->query("SELECT GET_LOCK('studio_voice_acceptance_admission',3)")->fetchColumn())throw new RuntimeException('Otra solicitud en curso. Reintenta.');
    try{
        $find=$db->prepare("SELECT id FROM voice_acceptance_runs WHERE target=? AND status IN ('queued','running') ORDER BY id DESC LIMIT 1");
        $ins=$db->prepare("INSERT INTO voice_acceptance_runs(target,requested_by,samples_total,created_at) VALUES(?,?,?,UTC_TIMESTAMP())");
        $ids=[];
        foreach(array_unique($targets) as $target){
            $find->execute([$target]);$id=$find->fetchColumn();
            if(!$id){
                $total=$target==='zipvoice'?1:count(speech_eval_corpus()[SPEECH_VOICES[substr($target,7)][0]]);
                $ins->execute([$target,$actor,$total]);$id=$db->lastInsertId();
            }
            $ids[$target]=(int)$id;
        }
        return $ids;
    }finally{$db->query("SELECT RELEASE_LOCK('studio_voice_acceptance_admission')");}
}
function voice_acceptance_latest(PDO $db):array {
    $rows=$db->query('SELECT r.* FROM voice_acceptance_runs r JOIN (SELECT target,MAX(id) id FROM voice_acceptance_runs GROUP BY target) l ON l.id=r.id')->fetchAll(PDO::FETCH_ASSOC);
    return array_column($rows,null,'target');
}
function voice_acceptance_label(array $run):string {
    $status=match($run['status']){
        'queued'=>($run['stage']??'')==='waiting'?'Esperando servicio':'En cola', 'running'=>'Evaluando', 'passed'=>'Prueba superada',
        'failed'=>'Prueba no superada', 'error'=>'Error técnico', 'interrupted'=>'Interrumpida',
        default=>'Estado desconocido'
    };
    $stage=match($run['stage']??''){
        'tts'=>'Síntesis', 'transcribe'=>'Transcripción', 'clone'=>'Clonación', 'waiting'=>'Servicio ocupado; esperando turno', default=>''
    };
    return '#'.(int)$run['id'].' · '.$status
        .(in_array($run['status'],['running','error','interrupted'],true)?' · '.(int)$run['samples_done'].'/'.(int)$run['samples_total'].' muestras'.($stage!==''?' · '.$stage:''):'')
        .($run['wer']!==null?' · WER '.round((float)$run['wer']*100,1).' %':'')
        .(!empty($run['error'])?' · '.$run['error']:'')
        .' · '.($run['finished_at']??$run['started_at']??$run['created_at']).' UTC';
}

/** A single job per worker invocation. The lock prevents concurrent consumers;
 * after a killed process releases it, interrupted attempts are never lost. */
function voice_acceptance_tick(PDO $db,array $config,?callable $evaluate=null):bool {
    if(!$db->query("SELECT GET_LOCK('studio_voice_acceptance_worker',0)")->fetchColumn())return false;
    try{
        $db->exec("UPDATE voice_acceptance_runs SET status='interrupted',error='El proceso terminó antes de guardar el resultado. Puedes reintentar.',finished_at=UTC_TIMESTAMP() WHERE status='running'");
        $r=$db->query("SELECT * FROM voice_acceptance_runs WHERE status='queued' AND (available_at IS NULL OR available_at<=UTC_TIMESTAMP()) ORDER BY id LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        if(!$r)return false;
        $id=(int)$r['id'];$target=$r['target'];$actor=(int)$r['requested_by'];
        $db->prepare("UPDATE voice_acceptance_runs SET status='running',started_at=UTC_TIMESTAMP(),stage=NULL,error=NULL,available_at=NULL WHERE id=?")->execute([$id]);
        $update=$db->prepare('UPDATE voice_acceptance_runs SET stage=?,samples_done=? WHERE id=?');
        $progress=static function(string $stage,int $done)use($update,$id):void{$update->execute([$stage,$done,$id]);};
        $deadline=microtime(true)+1500;$transport=speech_http();
        $stageUpdate=$db->prepare('UPDATE voice_acceptance_runs SET stage=? WHERE id=?');
        $http=static function(string $method,string $url,array $headers,mixed $body,int $timeout)use($deadline,$transport,$stageUpdate,$id):array{
            $path=basename((string)parse_url($url,PHP_URL_PATH));
            $stage=match($path){'clone'=>'clone','transcribe'=>'transcribe',default=>'tts'};
            // New owned Speech supports a small FIFO wait queue. Older versions
            // ignore this header and still work with the bounded busy retry.
            if(in_array($path,['tts','transcribe'],true))$headers[]='X-Studio-Speech-Wait: 1';
            $busyDeadline=min($deadline,microtime(true)+240);
            for(;;){
                $remaining=(int)floor($deadline-microtime(true));
                if($remaining<1)throw new RuntimeException('Tiempo máximo de evaluación agotado.');
                $stageUpdate->execute([$stage,$id]);
                $response=$transport($method,$url,$headers,$body,min($timeout,$remaining));
                if($response[0]!==503||speech_failure_reason(503,$response[1])!=='busy')return $response;
                // The provider explicitly rejected this inference before starting;
                // never retry an ambiguous timeout or other 503 automatically.
                $wait=random_int(4,8);
                if(microtime(true)+$wait>=$busyDeadline)return $response;
                $stageUpdate->execute(['waiting',$id]);
                sleep($wait);
            }
        };
        try{
            if(!voice_acceptance_admin($db,$actor))throw new RuntimeException('Superadministración no válida.');
            if(!in_array($target,voice_acceptance_targets(),true))throw new RuntimeException('Voz no válida.');
            if($evaluate!==null)$result=$evaluate($target,$actor,$progress,$http);
            elseif($target==='zipvoice')$result=model_evaluate_zipvoice($db,$config,$actor,$http);
            else{
                $voice=substr($target,7);$lang=SPEECH_VOICES[$voice][0];
                $result=model_evaluate_speech($db,$config,$actor,$http,$lang,$voice,$progress)[$lang];
            }
            $wer=(float)$result['wer'];$status=!empty($result['passed'])?'passed':'failed';
            $db->prepare('UPDATE voice_acceptance_runs SET status=?,wer=?,samples_done=samples_total,stage=NULL,finished_at=UTC_TIMESTAMP() WHERE id=?')->execute([$status,$wer,$id]);
        }catch(Throwable $e){
            // A busy competitor is infrastructure scheduling, not deficient WER.
            // Retain a single durable request; other queued voices can proceed.
            if(speech_runtime_busy($e)&&(int)$r['busy_retries']<3){
                $attempt=(int)$r['busy_retries']+1;
                $db->prepare("UPDATE voice_acceptance_runs SET status='queued',stage='waiting',busy_retries=?,available_at=DATE_ADD(UTC_TIMESTAMP(), INTERVAL 60 SECOND),samples_done=0,started_at=NULL,error=?,finished_at=NULL WHERE id=?")->execute([$attempt,'Servicio ocupado; reintento automático '.$attempt.'/3',$id]);
                return true;
            }
            // Do not store URLs, secrets, raw HTTP responses or stack traces.
            $reason=speech_safe_failure($e);
            if(speech_runtime_busy($e))$reason='Servicio ocupado tras los reintentos; solicita otra prueba cuando esté libre.';
            elseif(microtime(true)>=$deadline-1)$reason='Tiempo máximo de evaluación agotado.';
            elseif($e->getMessage()==='Tiempo máximo de evaluación agotado.')$reason=$e->getMessage();
            elseif($e instanceof SpeechRuntimeException&&$e->httpStatus===0)$reason='Sin respuesta del servicio (conexión o tiempo de espera).';
            elseif(in_array($e->getMessage(),['Superadministración no válida.','Voz no válida.','Servicio de voz no configurado','Falta el servicio propio de Piper y Whisper','Falta configurar ZipVoice-CA'],true))$reason=$e->getMessage();
            elseif(preg_match('/^ZipVoice-CA: (reference|clone|transcription) · (.+)$/D',$e->getMessage(),$m)&&speech_safe_recorded_failure($m[2]))$reason='ZipVoice · '.$m[2];
            $db->prepare("UPDATE voice_acceptance_runs SET status='error',error=?,finished_at=UTC_TIMESTAMP() WHERE id=?")->execute([$reason,$id]);
        }
        return true;
    }finally{$db->query("SELECT RELEASE_LOCK('studio_voice_acceptance_worker')");}
}
