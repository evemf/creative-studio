<?php
declare(strict_types=1);
require_once __DIR__.'/LanguageDetect.php';

/** A short spoken line, separate from the caption. Only supported Kokoro
 * locales are eligible; no invented fallback or silent language substitution. */
function proposal_narration_plan(mixed $raw,string $language,float $seconds):?array {
    if(!is_string($raw)||!preg_match('//u',$raw)||!is_finite($seconds)||$seconds<3||$seconds>60)return null;
    $voices=['es'=>'ef_dora','en'=>'af_heart','fr'=>'ff_siwis'];
    if(!isset($voices[$language]))return null;
    $text=trim($raw);
    if($text===''||mb_strlen($text)>180||preg_match('~[#@<>]|https?://|[\x00-\x1f\x7f]~u',$text))return null;
    $words=preg_split('/\s+/u',$text,-1,PREG_SPLIT_NO_EMPTY)?:[];
    // Leave room for pauses and avoid commissioning a line unlikely to fit.
    if(count($words)<4||count($words)>min(30,(int)floor(($seconds-.5)*1.8)))return null;
    $detected=studio_detect_language($text);
    if($detected!==$language)return null;
    return ['script'=>$text,'language'=>$language,'voice'=>$voices[$language]];
}

/** Shared catalogues and unconfigured brands never commission paid narration.
 * The existing SpendGuard and client budget remain authoritative at submission. */
function proposal_narration_enabled(array $spec,array $profile,array $sources):bool {
    return !empty($spec['auto_proposal'])&&empty($spec['shared_editorial'])&&empty($spec['engagement_meme'])
        &&empty($spec['audio_declined'])&&!empty($profile['proposal_narration'])
        &&in_array('ai',$sources,true)&&is_array($spec['proposal_narration']??null);
}

/** Attach exactly one voice job transactionally. A crash or retry must not
 * create a duplicate paid request. The job still passes the normal worker gates. */
function proposal_narration_attach(PDO $db,array $row,array $plan):int {
    require_once __DIR__.'/Voice.php';
    $tenant=(int)$row['tenant_id'];$brand=(int)$row['brand_id'];$id=(int)$row['id'];
    $db->beginTransaction();
    try{
        $q=$db->prepare("SELECT spec,status FROM production_items WHERE id=? AND tenant_id=? AND brand_id=? FOR UPDATE");
        $q->execute([$id,$tenant,$brand]);$current=$q->fetch(PDO::FETCH_ASSOC);
        if(!$current||$current['status']!=='waiting')throw new RuntimeException('La pieza ya no admite locución');
        $spec=json_decode((string)$current['spec'],true,32,JSON_THROW_ON_ERROR);
        $saved=$spec['proposal_narration']??[];
        if(!is_array($saved)||empty($spec['auto_proposal'])||!empty($spec['shared_editorial'])||!empty($spec['audio_declined'])||!empty($spec['engagement_meme']))throw new RuntimeException('Locución no autorizada para esta propuesta');
        $valid=proposal_narration_plan($saved['script']??null,(string)($saved['language']??''),(float)($spec['seconds']??0));
        if($valid!==$plan||($spec['content_language']??null)!==$plan['language'])throw new RuntimeException('Guion de locución modificado');
        if(!empty($saved['job_id'])){$db->commit();return (int)$saved['job_id'];}
        if(!proposal_narration_enabled($spec,brand_profile($db,$tenant,$brand),creative_sources($db,$tenant,$brand)))throw new RuntimeException('Locución automática desactivada');
        $job=voice_job_create($db,$tenant,$brand,(int)$row['user_id'],['engine'=>'kokoro','language'=>$plan['language'],'voice'=>$plan['voice'],'text'=>$plan['script'],'speed'=>1]);
        $spec['proposal_narration']=$plan+['job_id'=>$job];
        $db->prepare('UPDATE production_items SET spec=? WHERE id=? AND tenant_id=? AND brand_id=?')->execute([json_encode($spec,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$id,$tenant,$brand]);
        $db->commit();return $job;
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}

function proposal_narration_job(PDO $db,array $row,array $plan):?array {
    $q=$db->prepare("SELECT id,status,error FROM voice_jobs WHERE id=? AND tenant_id=? AND brand_id=? AND engine='kokoro' AND voice=? AND language=? AND text=?");
    $q->execute([(int)($plan['job_id']??0),(int)$row['tenant_id'],(int)$row['brand_id'],$plan['voice']??'',$plan['language']??'',$plan['script']??'']);
    return $q->fetch(PDO::FETCH_ASSOC)?:null;
}

/** Preserve the complete voice and duck the existing bed. Never loop the
 * narration or clip its last syllables to fit. Retain the original on error. */
function proposal_narration_mix(string $ffmpeg,string $ffprobe,string $video,string $voice):void {
    require_once __DIR__.'/MediaTools.php';
    $v=media_streams($ffprobe,$video);$a=media_streams($ffprobe,$voice);
    $duration=(float)$v['duration'];$spoken=(float)$a['duration'];
    if(!$v['video']||!$a['audio']||$a['video']||!is_finite($duration)||!is_finite($spoken)||$duration<=0||$spoken<=0||$spoken>$duration+.03)throw new RuntimeException('La locución no cabe completa en el vídeo; ajusta el montaje o el guion.');
    $d=number_format($duration,3,'.','');$tmp=$video.'.narrated.mp4';
    try{
        $filter="[1:a:0]aresample=48000,aformat=sample_fmts=fltp:channel_layouts=stereo,asetpts=PTS-STARTPTS,apad,atrim=duration={$d}[voice]";
        if($v['audio'])$filter.=";[0:a:0]aresample=48000,aformat=sample_fmts=fltp:channel_layouts=stereo,asetpts=PTS-STARTPTS,volume=0.15,apad,atrim=duration={$d}[bed];[voice][bed]amix=inputs=2:duration=first:normalize=0,alimiter=limit=0.95[a]";
        else $filter.=';[voice]alimiter=limit=0.95[a]';
        media_ffmpeg($ffmpeg,['-i',$video,'-i',$voice,'-filter_complex_threads','1','-filter_complex',$filter,'-map','0:v:0','-map','[a]','-c:v','copy','-c:a','aac','-b:a','192k','-movflags','+faststart',$tmp],120);
        $p=media_streams($ffprobe,$tmp);
        if(!$p['video']||!$p['audio']||abs($p['duration']-$duration)>.12||!rename($tmp,$video))throw new RuntimeException('No se pudo verificar la mezcla de voz');
    }finally{if(is_file($tmp))@unlink($tmp);}
}
