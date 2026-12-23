<?php
declare(strict_types=1);
require_once __DIR__.'/MetaConnection.php';
require_once __DIR__.'/SocialConnections.php';

/** Read-only marketing authorization, intentionally independent of organic posting. */
function meta_ads_provider_status(array $c):array {
 $base=social_provider_status($c,'facebook');$id=(string)($c['meta_ads_config_id']??'');
 $missing=$base['missing'];if(!preg_match('/^\d+$/D',(string)($c['meta_app_id']??'')))$missing[]='meta_app_id (numérico)';if(!preg_match('/^\d+$/D',$id))$missing[]='meta_ads_config_id';
 return ['ready'=>!$missing,'missing'=>$missing,'callback'=>rtrim((string)($c['public_url']??''),'/').'/meta-ads-connect.php'];
}
function meta_ads_authorize(array $c,string $state):string {
 $s=meta_ads_provider_status($c);if(!$s['ready'])throw new InvalidArgumentException('La administración aún no ha activado la conexión publicitaria.');
 return 'https://www.facebook.com/dialog/oauth?'.http_build_query(['client_id'=>$c['meta_app_id'],'config_id'=>$c['meta_ads_config_id'],'redirect_uri'=>$s['callback'],'response_type'=>'code','override_default_response_type'=>'true','state'=>$state]);
}
function meta_ads_candidates(array $c,string $code,?callable $http=null):array {
 $status=meta_ads_provider_status($c);if(!$status['ready'])throw new InvalidArgumentException('La conexión publicitaria no está configurada.');
 $get=$http??'meta_get';$r=$get($c,'oauth/access_token',['client_id'=>$c['meta_app_id'],'client_secret'=>$c['meta_app_secret'],'redirect_uri'=>$status['callback'],'code'=>$code]);
 $token=$r['access_token']??null;if(!is_string($token)||$token===''||preg_match('/[\x00-\x20\x7f]/',$token))throw new RuntimeException('Meta no confirmó la autorización.');
 // This flow is explicitly configured for user access tokens. Never accept a write permission.
 $long=$get($c,'oauth/access_token',['grant_type'=>'fb_exchange_token','client_id'=>$c['meta_app_id'],'client_secret'=>$c['meta_app_secret'],'fb_exchange_token'=>$token]);
 $token=$long['access_token']??null;if(!is_string($token)||$token===''||preg_match('/[\x00-\x20\x7f]/',$token))throw new RuntimeException('Meta no confirmó el acceso prolongado.');
 $permissions=$get($c,'me/permissions',[],$token);$granted=[];
 foreach($permissions['data']??[] as $p)if(($p['status']??'')==='granted'&&is_string($p['permission']??null))$granted[]=$p['permission'];
 if(!in_array('ads_read',$granted,true)||in_array('ads_management',$granted,true))throw new InvalidArgumentException('Se requiere una autorización de solo lectura (ads_read), sin ads_management. Revisa la configuración Meta.');
 $out=[];$r=$get($c,'me/adaccounts',['fields'=>'id,name,currency,account_status','limit'=>100],$token);
 foreach(array_slice((array)($r['data']??[]),0,100) as $a){
  $id=(string)($a['id']??'');if(!preg_match('/^act_\d{1,30}$/D',$id))continue;
  $out[$id]=['account_id'=>$id,'name'=>mb_substr((string)($a['name']??$id),0,150),'currency'=>preg_match('/^[A-Z]{3}$/D',(string)($a['currency']??''))?$a['currency']:'','account_status'=>(int)($a['account_status']??0),'token'=>$token,'expires_at'=>time()+max(0,(int)($long['expires_in']??0)),'conversion_action'=>'','version'=>meta_version($c),'scope'=>'ads_read'];
 }
 if(!$out)throw new InvalidArgumentException('Meta no devolvió cuentas publicitarias autorizadas. Comprueba los permisos del negocio.');
 return $out;
}
function meta_ads_brand(PDO $db,int $tenant,int $brand):void {
 $q=$db->prepare('SELECT b.id FROM brands b JOIN tenants t ON t.id=b.tenant_id AND t.active=1 WHERE b.tenant_id=? AND b.id=? AND '.workspace_public_brand_sql('b'));$q->execute([$tenant,$brand]);if(!$q->fetchColumn())throw new InvalidArgumentException('Marca no disponible.');
}
function meta_ads_saved(PDO $db,array $c,int $tenant,int $brand):?array {
 $q=$db->prepare('SELECT credential FROM meta_ads_connections WHERE tenant_id=? AND brand_id=?');$q->execute([$tenant,$brand]);$r=$q->fetch(PDO::FETCH_ASSOC);
 if(!$r)return null;if($r['credential']===null)return ['state'=>'disconnected'];
 try{$a=tt_open($r['credential'],$c);}catch(Throwable){return ['state'=>'invalid'];}
 if(($a['scope']??'')!=='ads_read'||!preg_match('/^act_\d{1,30}$/D',(string)($a['account_id']??''))||empty($a['token']))return ['state'=>'invalid'];
 $a['state']=(int)($a['expires_at']??0)>time()?'stored':'expired';return $a;
}
function meta_ads_save(PDO $db,array $c,int $tenant,int $brand,int $uid,?array $account):void {
 meta_ads_brand($db,$tenant,$brand);
 if($account!==null&&(($account['scope']??'')!=='ads_read'||!preg_match('/^act_\d{1,30}$/D',(string)($account['account_id']??''))||(int)($account['expires_at']??0)<=time()))throw new InvalidArgumentException('Autorización publicitaria caducada o no válida.');
 $db->beginTransaction();try{
 $db->prepare('INSERT INTO meta_ads_connections(tenant_id,brand_id,credential) VALUES(?,?,?) ON DUPLICATE KEY UPDATE credential=VALUES(credential)')->execute([$tenant,$brand,$account===null?null:tt_seal($account,$c)]);
 audit($db,$uid,$tenant,$account===null?'meta_ads.disconnected':'meta_ads.connected','brand:'.$brand,['mode'=>'read_only']);$db->commit();
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}


/** Verify the exact account and read-only authorization. Never return credentials. */
function meta_ads_verify(array $c,array $a,?callable $http=null):array {
 if(($a['state']??'')!=='stored'||($a['scope']??'')!=='ads_read'||!preg_match('/^act_\d{1,30}$/D',(string)($a['account_id']??''))||!is_string($a['token']??null)||$a['token']===''||preg_match('/[\x00-\x20\x7f]/',$a['token'])||(int)($a['expires_at']??0)<=time())return ['state'=>'invalid','detail'=>'Vuelve a autorizar la cuenta publicitaria.'];
 $get=$http??'meta_get';
 try{
  $r=$get($c,'me/permissions',[],$a['token']);$scopes=[];
  foreach($r['data']??[] as $p)if(($p['status']??'')==='granted'&&is_string($p['permission']??null))$scopes[]=$p['permission'];
  if(!in_array('ads_read',$scopes,true)||in_array('ads_management',$scopes,true))return ['state'=>'invalid','detail'=>'La autorización ya no cumple el requisito de solo lectura.'];
  $r=$get($c,$a['account_id'],['fields'=>'id,name,currency,account_status'],$a['token']);
  if(($r['id']??null)!==$a['account_id'])return ['state'=>'mismatch','detail'=>'Meta devolvió una identidad distinta. Vuelve a conectar.'];
  return ['state'=>'verified','detail'=>(int)($r['account_status']??0)===1?'Acceso de lectura e identidad confirmados.':'Acceso de lectura confirmado; revisa el estado de la cuenta en Meta.'];
 }catch(Throwable $e){return ['state'=>'unconfirmed','detail'=>'Meta no confirmó el acceso. Revisa la autorización o inténtalo más tarde.'];}
}
