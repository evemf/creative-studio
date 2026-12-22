<?php
declare(strict_types=1);
require_once __DIR__.'/MediaTools.php';
require_once __DIR__.'/Text.php';
require_once __DIR__.'/SpeechService.php';
/** Sentinel returned when the self-hosted neural speech service (Piper) replaces espeak. */
const LOCAL_NARRATION_SERVICE = 'service:piper';
/** Resolve only known system paths; an explicit operator path must be executable. */
function local_narration_binary(?string $configured=null,bool $preferService=true): string {
    if ($preferService && speech_service() !== null) return LOCAL_NARRATION_SERVICE;
    if ($configured !== null && $configured !== '' && $configured !== '/usr/bin/espeak') {
        if (str_starts_with($configured,'/') && is_file($configured) && is_executable($configured)) return $configured;
        throw new RuntimeException('Ruta de locución configurada no ejecutable');
    }
    foreach (['/usr/bin/espeak','/usr/bin/espeak-ng','/usr/local/bin/espeak','/usr/local/bin/espeak-ng'] as $path) {
        if (is_file($path) && is_executable($path)) return $path;
    }
    throw new RuntimeException('Instala espeak o espeak-ng para activar la locución local');
}
/** Speech on own infrastructure: Piper (neural, self-hosted service) when configured, otherwise offline espeak. No paid API. */
function local_narration(string $binary,string $language,string $text,string $output,float $speed=1.0):void {
    if(!is_finite($speed)||$speed<0.7||$speed>1.3)throw new InvalidArgumentException('Velocidad no válida');
    if ($binary === LOCAL_NARRATION_SERVICE) {
        $svc = speech_service() ?? throw new RuntimeException('Servicio de voz no configurado');
        $r = speech_tts($svc, $text, $language, $speed);
        if (file_put_contents($output, $r['wav']) !== strlen($r['wav'])) throw new RuntimeException('No se pudo guardar la locución');
        return;
    }
    if(!in_array($language,['ca','es','en'],true)||!is_executable($binary)||!preg_match('//u',$text)||trim($text)===''||studio_text_length($text)>600||preg_match('/[\x00-\x08\x0B-\x1F]/',$text))throw new InvalidArgumentException('Locución local no disponible o texto inválido');
    $input=tempnam(sys_get_temp_dir(),'studio-speech-');
    if($input===false)throw new RuntimeException('Temporal no disponible');
    try {
        if(file_put_contents($input,$text)===false)throw new RuntimeException('No se pudo guardar texto');
        $p=proc_open([$binary,'-v',$language,'-s',(string)round(155*$speed),'-w',$output,'-f',$input],[0=>['file','/dev/null','r'],1=>['file','/dev/null','w'],2=>['file','/dev/null','w']],$pipes);
        if(!is_resource($p))throw new RuntimeException('Motor de voz no disponible');
        $deadline=microtime(true)+30;
        do{$s=proc_get_status($p);if(!$s['running'])break;if(microtime(true)>$deadline){proc_terminate($p,9);proc_close($p);throw new RuntimeException('Tiempo máximo de locución');}usleep(50000);}while(true);
        $exit=proc_close($p);if(($s['exitcode']>=0?$s['exitcode']:$exit)!==0||!is_file($output)||filesize($output)<100)throw new RuntimeException('Locución fallida');
    }finally{unlink($input);}
}
function narration_duration(string $ffprobe,string $path):float {
    $p=proc_open([$ffprobe,'-v','error','-select_streams','a:0','-show_entries','stream=duration','-of','json',$path],[0=>['file','/dev/null','r'],1=>['pipe','w'],2=>['file','/dev/null','w']],$pipes);
    if(!is_resource($p))throw new RuntimeException('ffprobe no disponible');
    $j=json_decode(stream_get_contents($pipes[1],65536),true);fclose($pipes[1]);$code=proc_close($p);$d=(float)($j['streams'][0]['duration']??0);
    if($code!==0||!is_finite($d)||$d<=0)throw new RuntimeException('Audio inválido');return $d;
}
/** Each scene has its own narration, padded rather than cut. */
function local_narration_track(string $ffmpeg,string $ffprobe,string $binary,string $language,array $scenes,string $output):void {
    if(!$scenes||count($scenes)>30)throw new InvalidArgumentException('Escenas inválidas');
    $files=[];$args=[];$filters=[];$labels=[];$total=0;
    try{foreach(array_values($scenes) as $i=>$scene){$seconds=(float)($scene['duration_seconds']??0);if(!is_finite($seconds)||$seconds<1||$seconds>30||($total+=$seconds)>180)throw new InvalidArgumentException('Duración inválida');
        $file=tempnam(sys_get_temp_dir(),'studio-wave-');if($file===false)throw new RuntimeException('Temporal no disponible');$files[]=$file;
        local_narration($binary,$language,(string)($scene['narration']??''),$file);
        $spoken=narration_duration($ffprobe,$file);
        $tempo=max(1.0,$spoken/$seconds*1.02);
        if($tempo>1.18)throw new InvalidArgumentException('La locución de la escena '.($i+1).' supera su duración; amplía la escena o acorta el guion.');
        $args=array_merge($args,['-i',$file]);$filters[]="[$i:a]aresample=48000,atempo=$tempo,apad,atrim=duration=$seconds,asetpts=PTS-STARTPTS[a$i]";$labels[]="[a$i]";
    }$filters[]=implode('',$labels).'concat=n='.count($labels).':v=0:a=1[out]';media_ffmpeg($ffmpeg,array_merge($args,['-filter_complex',implode(';',$filters),'-map','[out]','-c:a','aac','-f','ipod',$output]));
    }finally{foreach($files as $file)@unlink($file);}
}

/** Save an offline narration to the existing brand library, never to a public path. */
function local_narration_resource(PDO $db,int $tenant,int $brand,string $lang,string $text,?string $engine=null,float $speed=1.0,?int $user=null):int {
    if($engine==='personal'){
        // Owner's personal Catalan voice: explicit authorisation, never replaced by another engine.
        require_once __DIR__.'/PersonalVoice.php';
        if($lang!=='ca')throw new InvalidArgumentException('La veu personal només parla català');
        if(!$user)throw new InvalidArgumentException('Cal identificar qui demana la locució');
        $r=personal_voice_synthesize($db,$tenant,$user,$text,['speed'=>$speed,'mp3'=>true]);
        return personal_voice_store($db,$tenant,$brand,$r,'Locució veu personal')['wav'];
    }
    require_once __DIR__.'/Assets.php';
    $q=$db->prepare('SELECT b.id FROM brands b JOIN tenants t ON t.id=b.tenant_id AND t.active=1 WHERE b.id=? AND b.tenant_id=?');
    $q->execute([$brand,$tenant]);if(!$q->fetchColumn())throw new InvalidArgumentException('Marca no disponible');
    if(!$db->query("SELECT GET_LOCK('studio_local_narration',0)")->fetchColumn())throw new RuntimeException('Motor ocupado, inténtalo en unos segundos');
    $path=null;
    try {
        $root=asset_root();asset_require_space(20*1024*1024);
        if(!is_dir($root)&&!mkdir($root,0700,true))throw new RuntimeException('Almacenamiento no disponible');
        $name=bin2hex(random_bytes(24));$path=$root.'/'.$name;
        $binary=match($engine){
            null=>local_narration_binary(studio_setting('local_narration_binary')),
            'piper'=>speech_service()!==null?LOCAL_NARRATION_SERVICE:throw new InvalidArgumentException('Servicio de voz propio no configurado'),
            'espeak'=>local_narration_binary(studio_setting('local_narration_binary'),false),
            default=>throw new InvalidArgumentException('Motor local no válido'),
        };
        local_narration($binary,$lang,$text,$path,$speed);
        if(!chmod($path,0600))throw new RuntimeException('No se pudo proteger el audio');
        $mime=library_asset_type($path);$bytes=filesize($path);
        if(!in_array($mime,['audio/wav','audio/x-wav'],true)||!$bytes||$bytes>20*1024*1024)throw new RuntimeException('Audio generado inválido');
        $db->beginTransaction();$q=$db->prepare('SELECT id FROM brands WHERE id=? AND tenant_id=? FOR UPDATE');$q->execute([$brand,$tenant]);if(!$q->fetchColumn())throw new RuntimeException('Marca no disponible');
        $db->prepare('INSERT INTO brand_resources(tenant_id,brand_id,filename,original_name,mime,bytes) VALUES(?,?,?,?,?,?)')->execute([$tenant,$brand,$name,'Locución '.$lang.' '.gmdate('Y-m-d H-i-s').'.wav',$mime,$bytes]);
        $id=(int)$db->lastInsertId();$db->commit();$path=null;return $id;
    } finally {if($db->inTransaction())$db->rollBack();if($path!==null&&is_file($path))unlink($path);$db->query("SELECT RELEASE_LOCK('studio_local_narration')");}
}
