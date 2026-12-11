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
/** Reference of the owner's active voice version (selected in the studio). Absent or
 * deleted reference disables the feature; never substitute another speaker. */
function catalan_voice_shared_reference(PDO $db):?array {
    require_once __DIR__.'/PersonalVoice.php';
    $m=personal_voice_active($db);
    return $m?['id'=>(int)$m['reference_sample_id'],'filename'=>$m['ref_file'],'transcript'=>$m['ref_text'],'model_id'=>(int)$m['id']]:null;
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
    require_once __DIR__.'/CatalanVoiceStudio.php';
    if(voice_owner_get($db,'allow_all_clients','0')==='1')return true;
    $list=voice_owner_get($db,'allowed_tenants',(string)getenv('STUDIO_CATALAN_SHARED_TENANT_IDS'));
    $allowed=array_filter(array_map('trim',explode(',',$list)),static fn($v)=>ctype_digit($v)&&(int)$v>0);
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

/** Shared synthesis: delegates to the personal voice engine (authorisation re-checked per chunk). */
function catalan_voice_synthesize(PDO $db,int $tenant,int $user,string $text):array {
    require_once __DIR__.'/PersonalVoice.php';
    $r=personal_voice_synthesize($db,$tenant,$user,$text);
    return ['wav'=>$r['wav'],'duration'=>$r['duration'],'voice'=>'ca-personal','model'=>'ebellob/ZipVoice-CA','segments'=>$r['segments'],'version'=>$r['version']];
}
