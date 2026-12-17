<?php
declare(strict_types=1);
require_once __DIR__.'/BrandKit.php';
require_once __DIR__.'/WorkspaceScope.php';
require_once __DIR__.'/EditorialInterests.php';
require_once __DIR__.'/ContentLanguage.php';
require_once __DIR__.'/TikTok.php';
require_once __DIR__.'/SocialConnections.php';
const BRAND_NETWORKS=['instagram'=>'Instagram','facebook'=>'Facebook','tiktok'=>'TikTok','linkedin'=>'LinkedIn','whatsapp'=>'WhatsApp'];
function brand_network_names(array $profile):array {
 $out=array_fill_keys(array_keys(BRAND_NETWORKS),[]);
 foreach(($profile['accounts']??[]) as $row){if(!is_array($row))continue;$p=$row['platform']??'';$n=$row['name']??'';if(is_string($p)&&isset($out[$p])&&is_string($n)&&trim($n)!=='')$out[$p][]=trim($n);}
 return $out;
}
/** Read local credentials only. A stored authorization is not proof of remote permission. */
function brand_network_statuses(PDO $db,array $cfg,int $tenant,int $brand):array {
 $q=$db->prepare('SELECT c.platform,c.credential FROM social_connections c JOIN brands b ON b.id=c.brand_id AND b.tenant_id=c.tenant_id WHERE c.tenant_id=? AND c.brand_id=?');$q->execute([$tenant,$brand]);$tokens=$q->fetchAll(PDO::FETCH_KEY_PAIR);
 $out=[];
 foreach(BRAND_NETWORKS as $n=>$label){
  if($n==='whatsapp'){$out[$n]=['state'=>'reference','label'=>'Solo referencia de contacto'];continue;}
  
  $raw=$tokens[$n]??null;
  if(!$raw&&in_array($n,['instagram','facebook'],true)&&!empty($cfg[$n.'_accounts'][$tenant][$brand]['token'])){$out[$n]=['state'=>'stored','label'=>'Cuenta configurada · sin verificar'];continue;}
  if(!$raw){$ready=social_provider_status($cfg,$n)['ready'];$out[$n]=['state'=>'pending','label'=>$ready?'Sin conectar':'Integración pendiente de administración'];continue;}
  try{$v=tt_open($raw,$cfg);$ok=!empty($v[$n==='tiktok'?'access_token':'token'])&&(empty($v['expires_at'])||(int)$v['expires_at']>time());$identity=$v['username']??$v['name']??'';if(!is_string($identity))$identity='';
  $out[$n]=['state'=>$ok?'stored':'pending','label'=>$ok?'Autorización guardada · sin verificar':($n==='tiktok'&&!empty($v['refresh_token'])?'Renovación pendiente':'Reconectar cuenta'),'identity'=>mb_substr($identity,0,200)];}
  catch(Throwable){$out[$n]=['state'=>'pending','label'=>'No se pudo leer la autorización'];}
 }
 return $out;
}
function brand_setup_steps(array $brand,array $kit,array $profile,array $statuses):array {
 $names=brand_network_names($profile);$named=false;$connected=false;$connectionPending=false;
 foreach($names as $network=>$values){if($network==='whatsapp')continue;if($values){$named=true;if(($statuses[$network]['state']??'')!=='stored')$connectionPending=true;}if(($statuses[$network]['state']??'')==='stored')$connected=true;}
 return [
  'business'=>['label'=>'Tu negocio','done'=>trim((string)($brand['context']??''))!==''&&trim((string)($brand['name']??''))!=='','detail'=>'Nombre, actividad, público y objetivos'],
  'visual'=>['label'=>'Identidad visual','done'=>!empty($kit['configured']),'detail'=>'Paleta, tipografías y firma visual'],
  'networks'=>['label'=>'Perfiles sociales','done'=>$named,'detail'=>'Identifica las redes que utilizas'],
  'connections'=>['label'=>'Conectar redes','done'=>$connected&&!$connectionPending,'detail'=>'Autorizaciones locales; verificación remota aparte'],
 ];
}
function brand_setup_next(array $steps):?string {foreach($steps as $key=>$step)if(!$step['done'])return $key;return null;}
/** Persist the entire business tab atomically; retain visual, social and knowledge settings. */
function brand_save_business(PDO $db,int $tenant,int $brand,array $input,int $actor):void {
 $name=$input['business_name']??null;$context=$input['business_context']??null;
 if(!is_string($name)||!is_string($context)||!preg_match('//u',$name)||!preg_match('//u',$context)||trim($name)===''||mb_strlen($name)>150||mb_strlen($context)>20000)throw new InvalidArgumentException('Revisa el nombre y la información del negocio.');
 $name=trim($name);$context=trim($context);
 if(workspace_is_catalogue(['name'=>$name,'context'=>$context]))throw new InvalidArgumentException('Nombre o contexto reservado al catálogo interno.');
 $db->beginTransaction();try{
  $q=$db->prepare('SELECT id FROM brands WHERE id=? AND tenant_id=? AND '.workspace_public_brand_sql().' FOR UPDATE');$q->execute([$brand,$tenant]);if(!$q->fetchColumn())throw new InvalidArgumentException('Marca no disponible.');
  $profile=brand_profile($db,$tenant,$brand);
  if(array_key_exists('content_language',$input)){
   $language=content_language_validate($input['content_language']);if($language==='')unset($profile['content_language']);else $profile['content_language']=$language;
  }
  foreach(['editorial_interests','editorial_exclusions'] as $field)if(array_key_exists($field,$input))$profile[$field]=editorial_interests_normalize($input[$field]);
  if(array_key_exists('editorial_hashtags',$input))$profile['editorial_hashtags']=editorial_hashtags_normalize($input['editorial_hashtags']);
  if(array_key_exists('brand_scene_preference',$input))$profile['brand_scene_logo']=($input['brand_scene_logo']??'')==='1';
  $db->prepare('UPDATE brands SET name=?,context=? WHERE id=? AND tenant_id=?')->execute([$name,$context,$brand,$tenant]);
  $db->prepare('INSERT INTO brand_profiles(tenant_id,brand_id,document) VALUES(?,?,?) ON DUPLICATE KEY UPDATE document=VALUES(document)')->execute([$tenant,$brand,json_encode($profile,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
  audit($db,$actor,$tenant,'brand.business_saved','brand:'.$brand);$db->commit();
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}

/** Update one profile group without deleting accounts/logos saved in another section. */
function brand_profile_update_group(PDO $db,int $tenant,int $brand,string $group,array $input,int $actor):void {
 if(!in_array($group,['accounts','identity','sources','language','interests'],true))throw new InvalidArgumentException('Sección inválida');
 $db->beginTransaction();try{
  $q=$db->prepare('SELECT id FROM brands WHERE id=? AND tenant_id=? FOR UPDATE');$q->execute([$brand,$tenant]);if(!$q->fetchColumn())throw new InvalidArgumentException('Marca no disponible');
  $old=brand_profile($db,$tenant,$brand);
  if($group==='interests'){require_once __DIR__.'/EditorialInterests.php';$old['editorial_interests']=editorial_interests_normalize($input['editorial_interests']??null);if(array_key_exists('editorial_exclusions',$input))$old['editorial_exclusions']=editorial_interests_normalize($input['editorial_exclusions']);if(array_key_exists('brand_scene_preference',$input))$old['brand_scene_logo']=($input['brand_scene_logo']??'')==='1';}elseif($group==='language'){$value=content_language_validate($input['content_language']??null);if($value==='')unset($old['content_language']);else $old['content_language']=$value;}elseif($group==='sources'){require_once __DIR__.'/CreativeSources.php';if(!is_array($input['creative_sources']??null))throw new InvalidArgumentException('Selecciona al menos una fuente.');$old['creative_sources']=creative_source_validate($input['creative_sources']);if(array_key_exists('proposal_narration_preference',$input))$old['proposal_narration']=($input['proposal_narration']??'')==='1';}else{
  $fields=$group==='accounts'?['accounts']:['logos','slogans'];$patch=[];
  foreach($fields as $f)$patch[$f]=$input[$f]??[];
  $clean=brand_profile_validate($patch,array_map('intval',array_column(brand_images($db,$tenant,$brand),'id')));
  foreach($fields as $f)$old[$f]=$clean[$f];}
  $db->prepare('INSERT INTO brand_profiles(tenant_id,brand_id,document) VALUES(?,?,?) ON DUPLICATE KEY UPDATE document=VALUES(document)')->execute([$tenant,$brand,json_encode($old,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
  audit($db,$actor,$tenant,'brand.profile_saved','brand:'.$brand,['group'=>$group]);$db->commit();
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}

/** Save visual identity and optionally upload its logo in one transaction. */
function brand_save_visual(PDO $db,int $tenant,int $brand,array $input,array $file,int $actor):void {
 require_once __DIR__.'/Assets.php';
 $error=$file['error']??UPLOAD_ERR_NO_FILE;
 if($error===UPLOAD_ERR_NO_FILE){brand_kit_save($db,$tenant,$brand,$input,$actor);return;}
 if($error!==UPLOAD_ERR_OK||!is_string($file['tmp_name']??null)||!is_uploaded_file($file['tmp_name']))throw new InvalidArgumentException('No se pudo recibir el logotipo.');
 if(($input['logo_rights']??'')!=='1')throw new InvalidArgumentException('Confirma los derechos de uso del logotipo.');
 $tmp=$file['tmp_name'];$size=filesize($tmp);if(!$size||$size>10*1024*1024)throw new InvalidArgumentException('El logotipo debe ocupar como máximo 10 MB.');
 $mime=asset_type($tmp);if(!in_array($mime,['image/png','image/jpeg'],true))throw new InvalidArgumentException('Sube un logotipo PNG o JPEG.');
 asset_require_space($size);$root=asset_root();if(!is_dir($root)&&!mkdir($root,0700,true)&&!is_dir($root))throw new RuntimeException('Almacenamiento no disponible.');
 $name=bin2hex(random_bytes(24));$path=$root.'/'.$name;$written=false;$db->beginTransaction();
 try{
  $q=$db->prepare('SELECT id FROM brands WHERE tenant_id=? AND id=? FOR UPDATE');$q->execute([$tenant,$brand]);if(!$q->fetchColumn())throw new InvalidArgumentException('Marca no disponible.');
  if(!move_uploaded_file($tmp,$path))throw new RuntimeException('No se pudo guardar el logotipo.');$written=true;if(!chmod($path,0600))throw new RuntimeException('No se pudo proteger el archivo.');
  $original=mb_substr(basename((string)($file['name']??'logo')),0,240);if(!preg_match('//u',$original))$original='logo';
  $db->prepare('INSERT INTO brand_resources(tenant_id,brand_id,filename,original_name,mime,bytes,provenance) VALUES(?,?,?,?,?,?,?)')->execute([$tenant,$brand,$name,$original,$mime,$size,json_encode(['origin'=>'brand_logo_upload','rights_confirmed'=>true],JSON_THROW_ON_ERROR)]);
  $input['logo']=(int)$db->lastInsertId();brand_kit_save($db,$tenant,$brand,$input,$actor);
  audit($db,$actor,$tenant,'brand.logo_uploaded','brand:'.$brand,['resource'=>$input['logo'],'rights_confirmed'=>true]);$db->commit();
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();if($written)@unlink($path);throw $e;}
}

/** Add a logo variant directly without replacing the primary logo or other profile fields. */
function brand_add_logo_variant(PDO $db,int $tenant,int $brand,array $file,string $usage,int $actor):void {
 require_once __DIR__.'/Assets.php';
 $usage=trim($usage);if($usage===''||mb_strlen($usage)>100)throw new InvalidArgumentException('Indica el uso de esta variante (máx. 100 caracteres).');
 if(($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK||!is_uploaded_file($file['tmp_name']??''))throw new InvalidArgumentException('Selecciona el archivo del logotipo.');
 $tmp=$file['tmp_name'];$size=filesize($tmp);if(!$size||$size>10*1024*1024)throw new InvalidArgumentException('Máximo 10 MB por logotipo.');
 $mime=asset_type($tmp);if(!in_array($mime,['image/png','image/jpeg'],true))throw new InvalidArgumentException('Utiliza PNG o JPEG.');
 asset_require_space($size);$root=asset_root();if(!is_dir($root)&&!mkdir($root,0700,true)&&!is_dir($root))throw new RuntimeException('Almacenamiento no disponible.');
 $name=bin2hex(random_bytes(24));$path=$root.'/'.$name;$written=false;$db->beginTransaction();
 try{
  $q=$db->prepare('SELECT id FROM brands WHERE tenant_id=? AND id=? FOR UPDATE');$q->execute([$tenant,$brand]);if(!$q->fetchColumn())throw new InvalidArgumentException('Marca no disponible.');
  $profile=brand_profile($db,$tenant,$brand);if(count($profile['logos']??[])>=100)throw new InvalidArgumentException('Máximo 100 variantes.');
  if(!move_uploaded_file($tmp,$path))throw new RuntimeException('No se pudo guardar');$written=true;if(!chmod($path,0600))throw new RuntimeException('No se pudo proteger el archivo.');
  $original=mb_substr(basename((string)($file['name']??'logo')),0,240);if(!preg_match('//u',$original))$original='logo';
  $db->prepare('INSERT INTO brand_resources(tenant_id,brand_id,filename,original_name,mime,bytes,provenance) VALUES(?,?,?,?,?,?,?)')->execute([$tenant,$brand,$name,$original,$mime,$size,json_encode(['origin'=>'brand_logo_upload','rights_confirmed'=>true],JSON_THROW_ON_ERROR)]);
  $id=(int)$db->lastInsertId();$profile['logos'][]=['id'=>$id,'usage'=>$usage];
  $db->prepare('INSERT INTO brand_profiles(tenant_id,brand_id,document) VALUES(?,?,?) ON DUPLICATE KEY UPDATE document=VALUES(document)')->execute([$tenant,$brand,json_encode($profile,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
  audit($db,$actor,$tenant,'brand.logo_variant_uploaded','brand:'.$brand,['resource'=>$id]);$db->commit();
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();if($written)@unlink($path);throw $e;}
}
