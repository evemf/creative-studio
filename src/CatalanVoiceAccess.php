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
