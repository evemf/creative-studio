<?php
declare(strict_types=1);
require_once __DIR__.'/Assets.php';
const AVATAR_POSES=['front'=>'Frontal neutra','left'=>'Perfil izquierdo','right'=>'Perfil derecho','three_quarter'=>'Tres cuartos','smile'=>'Sonrisa','mouth_open'=>'Boca abierta','half_body'=>'Medio cuerpo','full_body'=>'Cuerpo entero'];
const AVATAR_CONSENT_VERSION='2026-12-10-v1';
const AVATAR_CONSENT='Declaro que soy la persona adulta representada en estas fotografías y autorizo expresamente su almacenamiento privado, tratamiento y generación de imágenes sintéticas para esta marca, incluidas publicaciones comerciales. Autorizo el envío de las referencias seleccionadas a Cloudflare Workers AI para este fin. Puedo revocar la autorización y bloquear futuras generaciones. No autorizo entrenamiento de pesos ni clonación de voz mediante este formulario.';
function avatar_identity(PDO $db,int $tenant,int $brand,int $id):?array {
 $q=$db->prepare('SELECT a.* FROM avatar_identities a JOIN brands b ON b.id=a.brand_id AND b.tenant_id=a.tenant_id WHERE a.id=? AND a.tenant_id=? AND a.brand_id=?');
 $q->execute([$id,$tenant,$brand]);return $q->fetch()?:null;
}
function avatar_create(PDO $db,int $tenant,int $brand,int $actor,string $name,string $holder,bool $consent):int {
 $name=trim($name);$holder=trim($holder);
 if(!$consent||!preg_match('//u',$name.$holder)||mb_strlen($name)<2||mb_strlen($name)>120||mb_strlen($holder)<2||mb_strlen($holder)>150)throw new InvalidArgumentException('Indica la identidad y acepta personalmente el consentimiento.');
 $q=$db->prepare('SELECT 1 FROM brands WHERE id=? AND tenant_id=?');$q->execute([$brand,$tenant]);if(!$q->fetchColumn())throw new InvalidArgumentException('Marca no disponible.');
 $db->prepare('INSERT INTO avatar_identities(tenant_id,brand_id,owner_user_id,name,holder_name,consent_text,consent_version,consent_at) VALUES(?,?,?,?,?,?,?,UTC_TIMESTAMP())')->execute([$tenant,$brand,$actor,$name,$holder,AVATAR_CONSENT,AVATAR_CONSENT_VERSION]);
 $id=(int)$db->lastInsertId();audit($db,$actor,$tenant,'avatar.consent','avatar:'.$id,['version'=>AVATAR_CONSENT_VERSION]);return $id;
}
function avatar_owned(PDO $db,int $tenant,int $brand,int $id,int $actor):array {
 $a=avatar_identity($db,$tenant,$brand,$id);
 if(!$a||(int)$a['owner_user_id']!==$actor)throw new InvalidArgumentException('Identidad privada no disponible.');
 return $a;
}
function avatar_root():string {return asset_root().'/avatar-references';}
function avatar_reference_file(array $r):string {
 $name=(string)$r['filename'];if(!preg_match('/^[a-f0-9]{48}$/D',$name)||!is_file($p=avatar_root().'/'.$name)||!hash_equals((string)$r['sha256'],(string)hash_file('sha256',$p)))throw new RuntimeException('Referencia no disponible o alterada.');return $p;
}
function avatar_save_reference(PDO $db,int $tenant,int $brand,int $id,int $actor,string $pose,string $source):void {
 $a=avatar_owned($db,$tenant,$brand,$id,$actor);if($a['revoked_at']!==null||!isset(AVATAR_POSES[$pose]))throw new InvalidArgumentException('Identidad revocada o captura inválida.');
 $size=filesize($source);if(!$size||$size>10*1024*1024)throw new InvalidArgumentException('Máximo 10 MB.');
 $mime=asset_type($source);$dim=getimagesize($source);
 if(!in_array($mime,['image/png','image/jpeg'],true)||min($dim[0],$dim[1])<256||$dim[0]*$dim[1]>16000000)throw new InvalidArgumentException('JPEG o PNG de al menos 256 px y hasta 16 megapíxeles.');
 $im=@imagecreatefromstring((string)file_get_contents($source));if(!$im)throw new InvalidArgumentException('Imagen ilegible.');
 $scale=min(1,1600/max($dim[0],$dim[1]));$w=(int)round($dim[0]*$scale);$h=(int)round($dim[1]*$scale);
 $out=imagecreatetruecolor($w,$h);imagecopyresampled($out,$im,0,0,0,0,$w,$h,$dim[0],$dim[1]);ob_start();imagejpeg($out,null,92);$bytes=(string)ob_get_clean();
 if($bytes==='')throw new RuntimeException('No se pudo normalizar la imagen.');
 asset_require_space(strlen($bytes));$root=avatar_root();if(!is_dir($root)&&!mkdir($root,0700,true))throw new RuntimeException('Almacenamiento no disponible.');
 $name=bin2hex(random_bytes(24));$path=$root.'/'.$name;$old=null;
 try{
  if(file_put_contents($path,$bytes)!==strlen($bytes)||!chmod($path,0600))throw new RuntimeException('Error al guardar.');
  $db->beginTransaction();$q=$db->prepare('SELECT revoked_at FROM avatar_identities WHERE id=? FOR UPDATE');$q->execute([$id]);$row=$q->fetch();if(!$row||$row['revoked_at']!==null)throw new InvalidArgumentException('Consentimiento revocado.');
  $q=$db->prepare('SELECT filename FROM avatar_references WHERE avatar_id=? AND pose=?');$q->execute([$id,$pose]);$old=$q->fetchColumn();
  $db->prepare('INSERT INTO avatar_references(avatar_id,pose,filename,bytes,width,height,sha256) VALUES(?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE filename=VALUES(filename),bytes=VALUES(bytes),width=VALUES(width),height=VALUES(height),sha256=VALUES(sha256)')->execute([$id,$pose,$name,strlen($bytes),$w,$h,hash('sha256',$bytes)]);
  audit($db,$actor,$tenant,'avatar.reference','avatar:'.$id,['pose'=>$pose]);$db->commit();
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();@unlink($path);throw $e;}
 if(is_string($old)&&preg_match('/^[a-f0-9]{48}$/D',$old))@unlink($root.'/'.$old);
}
function avatar_revoke(PDO $db,int $tenant,int $brand,int $id,int $actor):void {
 avatar_owned($db,$tenant,$brand,$id,$actor);
 $db->prepare('UPDATE avatar_identities SET revoked_at=COALESCE(revoked_at,UTC_TIMESTAMP()) WHERE id=? AND tenant_id=? AND brand_id=?')->execute([$id,$tenant,$brand]);
 audit($db,$actor,$tenant,'avatar.revoke','avatar:'.$id);
}
function avatar_job_references(PDO $db,int $tenant,int $brand,int $id,?array $expected=null):array {
 $a=avatar_identity($db,$tenant,$brand,$id);if(!$a||$a['revoked_at']!==null)throw new InvalidArgumentException('Consentimiento de imagen no vigente.');
 $q=$db->prepare("SELECT * FROM avatar_references WHERE avatar_id=? AND pose IN ('front','left','right','three_quarter') ORDER BY FIELD(pose,'front','left','right','three_quarter')");$q->execute([$id]);$rows=$q->fetchAll();
 if(count($rows)<3||!in_array('front',array_column($rows,'pose'),true)||!in_array('left',array_column($rows,'pose'),true)||!in_array('right',array_column($rows,'pose'),true))throw new InvalidArgumentException('Añade las tres referencias mínimas: frontal y ambos perfiles.');
 $hashes=array_column($rows,'sha256');if($expected!==null&&$expected!==$hashes)throw new InvalidArgumentException('Las referencias han cambiado; crea un nuevo encargo.');
 return ['paths'=>array_map('avatar_reference_file',$rows),'hashes'=>$hashes,'poses'=>array_column($rows,'pose')];
}
