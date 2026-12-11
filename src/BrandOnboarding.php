<?php
declare(strict_types=1);
require_once __DIR__.'/BrandKit.php';
require_once __DIR__.'/TikTok.php';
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
  $keys=match($n){'instagram','facebook'=>['meta_app_id','meta_app_secret'],'tiktok'=>['tiktok_client_key','tiktok_client_secret'],default=>['linkedin_client_id','linkedin_client_secret']};
  $raw=$tokens[$n]??null;
  if(!$raw&&in_array($n,['instagram','facebook'],true)&&!empty($cfg[$n.'_accounts'][$tenant][$brand]['token'])){$out[$n]=['state'=>'stored','label'=>'Cuenta configurada · sin verificar'];continue;}
  if(!$raw){$ready=true;foreach($keys as $k)if(empty($cfg[$k]))$ready=false;$out[$n]=['state'=>'pending','label'=>$ready?'Sin conectar':'Integración pendiente de administración'];continue;}
  try{$v=tt_open($raw,$cfg);$ok=!empty($v[$n==='tiktok'?'access_token':'token'])&&(empty($v['expires_at'])||(int)$v['expires_at']>time());$out[$n]=['state'=>$ok?'stored':'pending','label'=>$ok?'Autorización guardada · sin verificar':($n==='tiktok'&&!empty($v['refresh_token'])?'Renovación pendiente':'Reconectar cuenta')];}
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
/** Update one profile group without deleting accounts/logos saved in another section. */
function brand_profile_update_group(PDO $db,int $tenant,int $brand,string $group,array $input,int $actor):void {
 if(!in_array($group,['accounts','identity'],true))throw new InvalidArgumentException('Sección inválida');
 $db->beginTransaction();try{
  $q=$db->prepare('SELECT id FROM brands WHERE id=? AND tenant_id=? FOR UPDATE');$q->execute([$brand,$tenant]);if(!$q->fetchColumn())throw new InvalidArgumentException('Marca no disponible');
  $old=brand_profile($db,$tenant,$brand);
  $fields=$group==='accounts'?['accounts']:['logos','slogans'];$patch=[];
  foreach($fields as $f)$patch[$f]=$input[$f]??[];
  $clean=brand_profile_validate($patch,array_map('intval',array_column(brand_images($db,$tenant,$brand),'id')));
  foreach($fields as $f)$old[$f]=$clean[$f];
  $db->prepare('INSERT INTO brand_profiles(tenant_id,brand_id,document) VALUES(?,?,?) ON DUPLICATE KEY UPDATE document=VALUES(document)')->execute([$tenant,$brand,json_encode($old,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
  audit($db,$actor,$tenant,'brand.profile_saved','brand:'.$brand,['group'=>$group]);$db->commit();
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
