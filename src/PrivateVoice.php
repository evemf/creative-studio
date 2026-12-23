<?php
declare(strict_types=1);
require_once __DIR__.'/CatalanVoiceStudio.php';
require_once __DIR__.'/CatalanVoiceAccess.php';
require_once __DIR__.'/BrandAccess.php';
const PRIVATE_VOICE_CONSENT='Confirmo que soy la persona adulta de esta grabación y autorizo su uso privado para sintetizar mi voz en esta marca. Puedo revocar la autorización. No autorizo entrenamiento remoto ni compartir la voz con otros clientes.';
function private_voice_id(string $key):int {
 return preg_match('/^ca-private:([1-9][0-9]{0,17})$/D',$key,$m)?(int)$m[1]:0;
}
function private_voice_root():string {return voice_root().'/private-references';}
function private_voice_actor(PDO $db,int $tenant,int $brand,int $actor):bool {
 $q=$db->prepare("SELECT u.role FROM users u JOIN tenants t ON t.id=u.tenant_id AND t.active=1 JOIN brands b ON b.tenant_id=t.id AND b.id=? WHERE u.id=? AND u.tenant_id=? AND u.active=1");
 $q->execute([$brand,$actor,$tenant]);$role=$q->fetchColumn();
 if(!is_string($role)||(ROLES[$role]??0)<ROLES['editor'])return false;
 $grants=brand_access_grants($db,$actor,$tenant);
 return $grants===null||(ROLES[$grants[$brand]??'']??0)>=ROLES['editor'];
}
function private_voice_profiles(PDO $db,int $tenant,int $actor,?int $brand=null):array {
 $q=$db->prepare("SELECT v.id,v.brand_id,v.label,v.language,b.name brand_name FROM private_voice_profiles v JOIN brands b ON b.id=v.brand_id AND b.tenant_id=v.tenant_id WHERE v.tenant_id=? AND v.owner_user_id=? AND v.revoked_at IS NULL".($brand?' AND v.brand_id=?':'')." ORDER BY v.id DESC");
 $q->execute($brand?[$tenant,$actor,$brand]:[$tenant,$actor]);return array_values(array_filter($q->fetchAll(PDO::FETCH_ASSOC),fn($r)=>private_voice_actor($db,$tenant,(int)$r['brand_id'],$actor)));
}
function private_voice_model(PDO $db,int $tenant,int $brand,int $actor,int $id):?array {
 if(!private_voice_actor($db,$tenant,$brand,$actor))return null;
 $q=$db->prepare("SELECT * FROM private_voice_profiles WHERE id=? AND tenant_id=? AND brand_id=? AND owner_user_id=? AND revoked_at IS NULL AND language='ca'");
 $q->execute([$id,$tenant,$brand,$actor]);$r=$q->fetch(PDO::FETCH_ASSOC);
 if(!$r||!preg_match('/^[a-f0-9]{48}$/D',$r['filename'])||!is_file($path=private_voice_root().'/'.$r['filename'])||!hash_equals($r['sha256'],(string)hash_file('sha256',$path)))return null;
 return $r+['kind'=>'reference','ref_file'=>'private-references/'.$r['filename'],'ref_text'=>$r['transcript']];
}
/** Explicit local-only draft transcription; never save audio or change the approved text. */
function private_voice_transcription(PDO $db,int $tenant,int $brand,int $actor,array $upload,bool $consent):string {
 if(!$consent||!private_voice_actor($db,$tenant,$brand,$actor))throw new InvalidArgumentException('Confirma que es tu voz y que autorizas la transcripción local.');
 require_once __DIR__.'/SpeechService.php';
 $svc=speech_service();
 if(!$svc||$svc['url']!=='http://eveliax-speech:8000')throw new InvalidArgumentException('Transcripción privada local no disponible. Escribe el texto manualmente.');
 $p=$upload['tmp_name']??'';
 if(($upload['error']??1)!==UPLOAD_ERR_OK||!is_uploaded_file($p)||filesize($p)>20*1024*1024)throw new InvalidArgumentException('Grabación no válida (máximo 20 MB).');
 $stream=media_streams('/usr/bin/ffprobe',$p);
 if(empty($stream['audio'])||$stream['duration']<3||$stream['duration']>30)throw new InvalidArgumentException('Utiliza una toma de 3 a 30 segundos.');
 $tr=speech_transcribe($svc,$p,'ca');
 if($tr['language']!=='ca'||!$tr['segments'])throw new InvalidArgumentException('No se ha podido obtener una transcripción en catalán. Revísala manualmente.');
 return catalan_transcript_clean(implode(' ',array_column($tr['segments'],'text')));
}
function private_voice_create(PDO $db,int $tenant,int $brand,int $actor,string $label,string $transcript,array $upload,bool $consent):int {
 if(!$consent||!private_voice_actor($db,$tenant,$brand,$actor))throw new InvalidArgumentException('Confirma tu identidad y autorización para esta marca.');
 $label=trim($label);if(!preg_match('//u',$label)||mb_strlen($label)<2||mb_strlen($label)>100)throw new InvalidArgumentException('Nombre de voz no válido.');
 $transcript=catalan_transcript_clean($transcript);
 $p=$upload['tmp_name']??'';if(($upload['error']??1)!==UPLOAD_ERR_OK||!is_uploaded_file($p)||filesize($p)>20*1024*1024)throw new InvalidArgumentException('Grabación no válida (máximo 20 MB).');
 $stream=media_streams('/usr/bin/ffprobe',$p);if(!$stream['audio']||$stream['duration']<3||$stream['duration']>30)throw new InvalidArgumentException('Utiliza una toma de 3 a 30 segundos.');
 $a=catalan_take_analyze($p);if(!$a['verdict']['ok'])throw new InvalidArgumentException(implode('; ',$a['verdict']['blocking']));
 $root=private_voice_root();if(!is_dir($root)&&!mkdir($root,0700,true))throw new RuntimeException('Almacenamiento privado no disponible.');
 $name=bin2hex(random_bytes(24));$tmp=$root.'/'.$name.'.wav';$path=$root.'/'.$name;
 try{
  catalan_normalize($p,$tmp,$a['metrics']);if(!rename($tmp,$path)||!chmod($path,0600))throw new RuntimeException('No se pudo guardar la referencia.');
  $db->prepare("INSERT INTO private_voice_profiles(tenant_id,brand_id,owner_user_id,label,filename,transcript,sha256,metrics,consent_at) VALUES(?,?,?,?,?,?,?,?,UTC_TIMESTAMP())")->execute([$tenant,$brand,$actor,$label,$name,$transcript,hash_file('sha256',$path),json_encode($a,JSON_THROW_ON_ERROR)]);
  $id=(int)$db->lastInsertId();audit($db,$actor,$tenant,'voice.private_consent','private_voice:'.$id,['consent'=>PRIVATE_VOICE_CONSENT]);return $id;
 }catch(Throwable $e){@unlink($tmp);@unlink($path);throw $e;}
}
function private_voice_revoke(PDO $db,int $tenant,int $brand,int $actor,int $id):void {
 if(!private_voice_actor($db,$tenant,$brand,$actor))throw new InvalidArgumentException('Perfil no disponible.');
 $q=$db->prepare('SELECT filename FROM private_voice_profiles WHERE id=? AND tenant_id=? AND brand_id=? AND owner_user_id=? AND revoked_at IS NULL');$q->execute([$id,$tenant,$brand,$actor]);$name=$q->fetchColumn();if(!$name)throw new InvalidArgumentException('Perfil no disponible.');
 $db->prepare("UPDATE private_voice_profiles SET revoked_at=UTC_TIMESTAMP() WHERE id=? AND tenant_id=? AND brand_id=? AND owner_user_id=? AND revoked_at IS NULL")->execute([$id,$tenant,$brand,$actor]);
 if(preg_match('/^[a-f0-9]{48}$/D',$name))@unlink(private_voice_root().'/'.$name);audit($db,$actor,$tenant,'voice.private_revoke','private_voice:'.$id);
}
function private_voice_synthesize(PDO $db,int $tenant,int $brand,int $actor,int $id,string $text,array $opt=[],?callable $clone=null):array {
 require_once __DIR__.'/PersonalVoice.php';
 $m=private_voice_model($db,$tenant,$brand,$actor,$id);if(!$m)throw new InvalidArgumentException('Voz privada no disponible o revocada.');
 $resolve=fn()=>private_voice_model($db,$tenant,$brand,$actor,$id);
 return voice_synthesize_reference($db,$tenant,$actor,$text,$opt,$resolve,'ca-private:'.$id,$clone);
}
