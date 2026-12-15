<?php
declare(strict_types=1);
require_once __DIR__.'/AvatarVideo.php';
const AVATAR_MOTION_CONSENT='Soy la persona adulta de la grabación. Autorizo guardar esta actuación privada y reutilizarla para sincronizar locuciones de mi marca mediante RunPod. Puedo retirar la referencia. No se autoriza entrenamiento de modelos.';
const AVATAR_MOTION_MAX=16;
function avatar_motion_rows(PDO $db,int $tenant,int $brand,int $avatar,int $actor):array {
 $a=avatar_owned($db,$tenant,$brand,$avatar,$actor);if($a['revoked_at']!==null)return [];
 $q=$db->prepare('SELECT id,label,duration FROM avatar_motion_sources WHERE tenant_id=? AND brand_id=? AND avatar_id=? AND owner_user_id=? AND revoked_at IS NULL ORDER BY id DESC');
 $q->execute([$tenant,$brand,$avatar,$actor]);return $q->fetchAll(PDO::FETCH_ASSOC);
}
function avatar_motion_source(PDO $db,int $tenant,int $brand,int $avatar,int $actor,int $id):array {
 avatar_video_reference($db,$tenant,$brand,$avatar,$actor);
 $q=$db->prepare('SELECT * FROM avatar_motion_sources WHERE id=? AND tenant_id=? AND brand_id=? AND avatar_id=? AND owner_user_id=? AND revoked_at IS NULL');
 $q->execute([$id,$tenant,$brand,$avatar,$actor]);$r=$q->fetch(PDO::FETCH_ASSOC);
 if(!$r||!preg_match('/^[a-f0-9]{48}$/D',$r['filename'])||!is_file($p=avatar_root().'/'.$r['filename'])||filesize($p)!==(int)$r['bytes']||!hash_equals($r['sha256'],(string)hash_file('sha256',$p)))throw new InvalidArgumentException('Actuación privada no disponible o retirada.');
 return ['path'=>$p,'sha'=>$r['sha256'],'bytes'=>(int)$r['bytes']];
}
function avatar_motion_upload(PDO $db,array $cfg,int $tenant,int $brand,int $avatar,int $actor,string $label,array $upload,bool $consent):int {
 if(!$consent)throw new InvalidArgumentException('Confirma que eres la persona de la grabación y autorizas su uso.');
 $ref=avatar_video_reference($db,$tenant,$brand,$avatar,$actor);$label=trim($label);
 if($label===''||!preg_match('//u',$label)||mb_strlen($label)>100)throw new InvalidArgumentException('Escribe un nombre de hasta 100 caracteres.');
 $input=$upload['tmp_name']??null;if(($upload['error']??1)!==UPLOAD_ERR_OK||!is_string($input)||!is_uploaded_file($input)||!filesize($input)||filesize($input)>50*1024*1024)throw new InvalidArgumentException('Sube una grabación de hasta 50 MB.');
 if(!in_array((new finfo(FILEINFO_MIME_TYPE))->file($input),['video/mp4','video/quicktime','video/webm'],true))throw new InvalidArgumentException('Usa MP4, MOV o WebM.');
 $probe=$cfg['ffprobe_binary']??'/usr/bin/ffprobe';$ffmpeg=$cfg['ffmpeg_binary']??'/usr/bin/ffmpeg';$p=media_streams($probe,$input);$v=$p['video'];
 if(!$v||!is_finite($p['duration'])||$p['duration']<2||$p['duration']>AVATAR_MOTION_MAX+.1||min($v['width'],$v['height'])<256||$v['width']*$v['height']>16000000)throw new InvalidArgumentException('Graba entre 2 y 16 segundos, con el rostro visible y resolución de al menos 256 px.');
 $root=avatar_root();if(!is_dir($root)&&!mkdir($root,0700,true))throw new RuntimeException('Almacenamiento no disponible.');
 asset_require_space(16*1024*1024);$name=bin2hex(random_bytes(24));$path=$root.'/'.$name;
 $lock=fopen($root.'/.motion-conversion','c');if(!$lock||!flock($lock,LOCK_EX|LOCK_NB)){if(is_resource($lock))fclose($lock);throw new InvalidArgumentException('Hay otra conversión en curso.');}
 try{
  // Strip original sound, metadata and additional streams. The actual body motion is retained.
  media_ffmpeg($ffmpeg,['-protocol_whitelist','file,pipe','-i',$input,'-map','0:v:0','-an','-map_metadata','-1','-t','16','-vf','scale=720:1280:force_original_aspect_ratio=decrease:force_divisible_by=2,setsar=1,fps=25','-c:v','libx264','-preset','veryfast','-crf','20','-maxrate','3000k','-bufsize','6000k','-threads','2','-pix_fmt','yuv420p','-movflags','+faststart','-f','mp4',$path],90);
  $out=media_streams($probe,$path);$size=filesize($path);
  if(!$size||$size>8*1024*1024||!$out['video']||$out['audio']||$out['duration']<1.9||$out['duration']>16.1||!chmod($path,0600))throw new RuntimeException('No se pudo preparar la actuación.');
  $db->beginTransaction();$q=$db->prepare('SELECT revoked_at FROM avatar_identities WHERE id=? AND tenant_id=? AND brand_id=? AND owner_user_id=? FOR UPDATE');$q->execute([$avatar,$tenant,$brand,$actor]);$a=$q->fetch();if(!$a||$a['revoked_at']!==null)throw new InvalidArgumentException('Identidad retirada.');
  avatar_video_reference($db,$tenant,$brand,$avatar,$actor,$ref['sha']);
  $q=$db->prepare('SELECT COUNT(*) FROM avatar_motion_sources WHERE avatar_id=? AND revoked_at IS NULL');$q->execute([$avatar]);if((int)$q->fetchColumn()>=6)throw new InvalidArgumentException('Máximo seis actuaciones activas por identidad.');
  $db->prepare('INSERT INTO avatar_motion_sources(tenant_id,brand_id,avatar_id,owner_user_id,label,filename,sha256,bytes,duration,consent_text) VALUES(?,?,?,?,?,?,?,?,?,?)')->execute([$tenant,$brand,$avatar,$actor,$label,$name,hash_file('sha256',$path),$size,$out['duration'],AVATAR_MOTION_CONSENT]);
  $id=(int)$db->lastInsertId();audit($db,$actor,$tenant,'avatar.motion_consent','avatar:'.$avatar,['source'=>$id]);$db->commit();return $id;
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();@unlink($path);throw $e;}finally{fclose($lock);}
}
function avatar_motion_revoke(PDO $db,int $tenant,int $brand,int $avatar,int $actor,int $id):void {
 avatar_owned($db,$tenant,$brand,$avatar,$actor);
 $q=$db->prepare('SELECT filename FROM avatar_motion_sources WHERE id=? AND tenant_id=? AND brand_id=? AND avatar_id=? AND owner_user_id=?');$q->execute([$id,$tenant,$brand,$avatar,$actor]);$name=$q->fetchColumn();
 if(!is_string($name)||!preg_match('/^[a-f0-9]{48}$/D',$name))throw new InvalidArgumentException('Actuación no disponible.');
 $db->prepare('UPDATE avatar_motion_sources SET revoked_at=COALESCE(revoked_at,UTC_TIMESTAMP()) WHERE id=? AND tenant_id=? AND brand_id=? AND avatar_id=? AND owner_user_id=?')->execute([$id,$tenant,$brand,$avatar,$actor]);
 if(is_file(avatar_root().'/'.$name)&&!unlink(avatar_root().'/'.$name))throw new RuntimeException('Referencia retirada; limpieza física pendiente.');
 audit($db,$actor,$tenant,'avatar.motion_revoke','avatar:'.$avatar,['source'=>$id]);
}
