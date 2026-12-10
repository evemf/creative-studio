<?php
declare(strict_types=1);
/** Personal Catalan model ownership. Never infer ownership from the active client workspace. */
function catalan_voice_owner_id(PDO $db): int {
    $configured=getenv('STUDIO_CATALAN_VOICE_OWNER_ID');
    if($configured!==false&&$configured!==''){
        if(!ctype_digit($configured)||(int)$configured<1)return 0;
        $q=$db->prepare('SELECT id FROM users WHERE id=? AND active=1 AND platform_admin=1');
        $q->execute([(int)$configured]);return (int)$q->fetchColumn();
    }
    // Safe default only when exactly one active platform administrator exists.
    $ids=$db->query('SELECT id FROM users WHERE active=1 AND platform_admin=1 LIMIT 2')->fetchAll(PDO::FETCH_COLUMN);
    return count($ids)===1?(int)$ids[0]:0;
}
function catalan_voice_can_manage(PDO $db,?array $ctx):bool {
    return $ctx!==null&&!empty($ctx['user']['platform_admin'])&&
        empty($ctx['acting'])&&(int)$ctx['tenant']===(int)$ctx['user']['tenant_id']&&
        (int)$ctx['user']['id']===catalan_voice_owner_id($db);
}
/** Only an operator-selected recording from the owner's actual tenant can be shared.
 * An absent/deleted reference disables the feature; never substitute another speaker. */
function catalan_voice_shared_reference(PDO $db):?array {
    $sample=getenv('STUDIO_CATALAN_SHARED_SAMPLE_ID');
    $owner=catalan_voice_owner_id($db);
    if(!$owner||!is_string($sample)||!ctype_digit($sample)||(int)$sample<1)return null;
    $q=$db->prepare("SELECT s.id,s.filename,s.transcript FROM voice_samples s JOIN users u ON u.tenant_id=s.tenant_id JOIN brands b ON b.id=s.brand_id AND b.tenant_id=s.tenant_id WHERE u.id=? AND u.active=1 AND u.platform_admin=1 AND s.id=? AND s.language='ca' AND s.transcript IS NOT NULL");
    $q->execute([$owner,(int)$sample]);$r=$q->fetch();
    if(!$r||!preg_match('/^[a-f0-9]{48}$/D',$r['filename'])||!is_file(voice_root().'/'.$r['filename'])||!in_array($r['transcript'],CATALAN_PROMPTS,true))return null;
    return $r;
}
function catalan_voice_service():?array {
    $url=rtrim((string)getenv('STUDIO_ZIPVOICE_URL'),'/');
    $token=(string)getenv('STUDIO_ZIPVOICE_TOKEN');
    return $url==='http://eveliax-zipvoice:8000'&&preg_match('/^[a-zA-Z0-9._~-]{32,256}$/D',$token)?['url'=>$url,'token'=>$token]:null;
}

/** Explicit tenant allow-list, default deny. Text-only use does not grant training access. */
function catalan_voice_can_use(PDO $db,?array $ctx):bool {
    if(!$ctx)return false;
    if(catalan_voice_can_manage($db,$ctx))return true;
    if((ROLES[$ctx['user']['role']]??0)<ROLES['editor']&&empty($ctx['user']['platform_admin']))return false;
    $allowed=array_filter(array_map('trim',explode(',',(string)getenv('STUDIO_CATALAN_SHARED_TENANT_IDS'))),static fn($v)=>ctype_digit($v)&&(int)$v>0);
    return in_array((string)(int)$ctx['tenant'],$allowed,true);
}

/** Worker authorization uses persisted requester identity, not a browser session. */
function catalan_voice_job_allowed(PDO $db,int $tenant,int $user):bool {
    $q=$db->prepare('SELECT id,tenant_id,role,platform_admin FROM users WHERE id=? AND active=1');
    $q->execute([$user]);$u=$q->fetch();if(!$u)return false;
    $q=$db->prepare('SELECT 1 FROM tenants WHERE id=? AND active=1');$q->execute([$tenant]);if(!$q->fetchColumn())return false;
    if((int)$u['tenant_id']!==$tenant&&!$u['platform_admin'])return false;
    $ctx=['tenant'=>$tenant,'user'=>$u,'acting'=>(int)$u['tenant_id']!==$tenant];
    return catalan_voice_can_use($db,$ctx);
}

/** Shared reference synthesis, with explicit authorization and revocation check per chunk. */
function catalan_voice_synthesize(PDO $db,int $tenant,int $user,string $text):array {
    require_once __DIR__.'/SpeechService.php';
    require_once __DIR__.'/Assets.php';
    require_once __DIR__.'/MediaTools.php';
    $text=trim($text);
    if(!preg_match('//u',$text)||mb_strlen($text)<3||mb_strlen($text)>5000||preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$text))throw new InvalidArgumentException('Text de veu no vàlid');
    if(!catalan_voice_job_allowed($db,$tenant,$user)||!($svc=catalan_voice_service())||!($reference=catalan_voice_shared_reference($db)))throw new InvalidArgumentException('La veu personal en català no està autoritzada o configurada');
    if(!$db->query("SELECT GET_LOCK('studio_zipvoice',0)")->fetchColumn())throw new RuntimeException('Motor de veu personal ocupat');
    $dir=null;
    try{
        $dir=sys_get_temp_dir().'/studio-ca-'.bin2hex(random_bytes(8));if(!mkdir($dir,0700))throw new RuntimeException('Temporal no disponible');
        $parts=[];$rest=$text;
        while(mb_strlen($rest)>500){
            $prefix=mb_substr($rest,0,500);$cut=mb_strrpos($prefix,' ');
            if($cut===false||$cut<200)$cut=500;
            $parts[]=trim(mb_substr($rest,0,$cut));$rest=trim(mb_substr($rest,$cut));
        }
        if($rest!=='')$parts[]=$rest;
        $inputs=[];$labels=[];
        foreach($parts as $i=>$part){
            $current=catalan_voice_shared_reference($db);
            if(!catalan_voice_job_allowed($db,$tenant,$user)||!$current||(int)$current['id']!==(int)$reference['id']||$current['filename']!==$reference['filename'])throw new InvalidArgumentException('Autorització de veu revocada');
            $r=speech_call($svc,'/clone',['text'=>$part,'prompt_text'=>$current['transcript'],'file'=>new CURLFile(voice_root().'/'.$current['filename'],'application/octet-stream','reference')],false,300,null);
            $wav=base64_decode((string)($r['audio_b64']??''),true);
            if(($r['model']??'')!=='ebellob/ZipVoice-CA'||!is_string($wav)||strlen($wav)<100||strlen($wav)>20*1024*1024||substr($wav,0,4)!=='RIFF'||substr($wav,8,4)!=='WAVE')throw new RuntimeException('Àudio neuronal invàlid');
            $path="$dir/part-$i.wav";if(file_put_contents($path,$wav)!==strlen($wav))throw new RuntimeException('No es pot desar l’àudio');
            $inputs[]='-i';$inputs[]=$path;$labels[]="[$i:a]";
        }
        $out="$dir/output.wav";
        $filter=implode('',$labels).'concat=n='.count($parts).':v=0:a=1[a]';
        media_ffmpeg('/usr/bin/ffmpeg',array_merge($inputs,['-filter_complex',$filter,'-map','[a]','-ac','1','-ar','24000','-c:a','pcm_s16le',$out]),120);
        $current=catalan_voice_shared_reference($db);
        if(!catalan_voice_job_allowed($db,$tenant,$user)||!$current||(int)$current['id']!==(int)$reference['id']||$current['filename']!==$reference['filename'])throw new InvalidArgumentException('Autorització de veu revocada');
        $wav=file_get_contents($out);if(!is_string($wav)||strlen($wav)<100||strlen($wav)>20*1024*1024)throw new RuntimeException('Locució invàlida');
        return ['wav'=>$wav,'duration'=>(float)media_streams('/usr/bin/ffprobe',$out)['duration'],'voice'=>'ca-personal','model'=>'ebellob/ZipVoice-CA'];
    }finally{
        if($dir&&is_dir($dir)){foreach(glob($dir.'/*')?:[] as $f)@unlink($f);@rmdir($dir);}
        $db->query("SELECT RELEASE_LOCK('studio_zipvoice')");
    }
}
