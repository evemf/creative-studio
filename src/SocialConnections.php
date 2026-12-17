<?php
declare(strict_types=1);
require_once __DIR__.'/TikTok.php';
require_once __DIR__.'/WorkspaceScope.php';

/** Global provider settings never belong to a tenant. No secret values in the returned catalogue. */
function social_provider_catalog(array $c):array {
 $unified=trim((string)($c['meta_instagram_config_id']??''))!=='';
 return [
 'instagram'=>['name'=>'Instagram','portal'=>'https://developers.facebook.com/apps/','callback'=>'instagram-connect.php','keys'=>$unified?['meta_app_id','meta_app_secret','meta_instagram_config_id','meta_graph_version']:['instagram_app_id','instagram_app_secret','instagram_graph_version'],'flow'=>$unified?'Unified Login':'Instagram Login directo','review'=>'Cuenta profesional, permisos de publicación, revisión y acceso avanzado para clientes externos.'],
 'facebook'=>['name'=>'Facebook','portal'=>'https://developers.facebook.com/apps/','callback'=>'meta-connect.php','keys'=>['meta_app_id','meta_app_secret','meta_graph_version'],'flow'=>'Facebook Login','review'=>'Permisos de páginas y publicación; revisión y acceso avanzado para clientes externos.'],
 'tiktok'=>['name'=>'TikTok','portal'=>'https://developers.tiktok.com/','callback'=>'connections.php','keys'=>['tiktok_client_key','tiktok_client_secret'],'flow'=>'Login Kit + Content Posting API','review'=>'Permisos user.info.basic y video.publish, dominio de medios y auditoría de Direct Post.'],
 'linkedin'=>['name'=>'LinkedIn','portal'=>'https://www.linkedin.com/developers/apps','callback'=>'linkedin-connect.php','keys'=>['linkedin_client_id','linkedin_client_secret'],'flow'=>'OpenID Connect + Share on LinkedIn','review'=>'Perfiles personales. Las páginas de empresa requieren acceso adicional y otro conector.'],
 ];
}
function social_provider_status(array $c,string $network):array {
 $p=social_provider_catalog($c)[$network]??throw new InvalidArgumentException('Red no válida');
 $missing=[];
 foreach($p['keys'] as $k)if(trim((string)($c[$k]??''))==='')$missing[]=$k;
 $url=parse_url((string)($c['public_url']??''));
 if(!is_array($url)||($url['scheme']??'')!=='https'||empty($url['host'])||in_array(strtolower($url['host']),['localhost','127.0.0.1','::1','[::1]'],true)||isset($url['user'])||isset($url['pass'])||isset($url['query'])||isset($url['fragment']))$missing[]='public_url (HTTPS público)';
 try{tt_key($c);}catch(Throwable){$missing[]='oauth_encryption_key';}
 $versionKey=$network==='instagram'?(in_array('meta_instagram_config_id',$p['keys'],true)?'meta_graph_version':'instagram_graph_version'):($network==='facebook'?'meta_graph_version':null);
 if($versionKey&&!preg_match('/^v\d+\.\d+$/D',(string)($c[$versionKey]??'')))$missing[]=$versionKey.' (versión)';
 if($network==='instagram'&&in_array('meta_instagram_config_id',$p['keys'],true)&&(!preg_match('/^\d+$/D',(string)($c['meta_instagram_config_id']??''))||!preg_match('/^\d+$/D',(string)($c['meta_app_id']??''))))$missing[]='Identificadores numéricos de Meta';
 return ['ready'=>!$missing,'missing'=>array_values(array_unique($missing)),'callback'=>rtrim((string)($c['public_url']??''),'/').'/'.$p['callback']];
}
function social_require_provider(array $c,string $network):void {
 if(!social_provider_status($c,$network)['ready'])throw new InvalidArgumentException('Esta integración aún no está disponible. Contacta con la administración de Creative Studio.');
}
function social_connection_identity(string $network,array $account):string {
 $key=match($network){'instagram'=>'id','facebook'=>'page_id','tiktok'=>'open_id','linkedin'=>'sub',default=>throw new InvalidArgumentException('Red no válida')};
 return trim((string)($account[$key]??''));
}
function social_connection_changed(string $network,?array $previous,array $next):bool {
 return $previous!==null&&(social_connection_identity($network,$previous)===''||social_connection_identity($network,$previous)!==social_connection_identity($network,$next));
}
function social_flow_matches(array $flow,int $tenant,int $uid,?int $brand=null):bool {
 return ($flow['tenant']??0)===$tenant&&($flow['uid']??0)===$uid&&($flow['expires']??0)>=time()&&($brand===null||($flow['brand']??0)===$brand);
}
function social_oauth_headers():void {
 header('Cache-Control: no-store');
 header('Referrer-Policy: no-referrer');
 header('X-Frame-Options: DENY');
}
function social_csrf_ok(mixed $expected,mixed $provided):bool {
 return is_string($expected)&&$expected!==''&&is_string($provided)&&hash_equals($expected,$provided);
}
/** Store only the explicitly confirmed account. Serialize changes with the publisher.
 * Changing destination blocks scheduled items so the client must review them again. */
function social_save_connections(PDO $db,array $c,int $tenant,int $brand,int $uid,array $accounts):void {
 if(!$accounts)throw new InvalidArgumentException('No hay cuentas seleccionadas.');
 foreach($accounts as $network=>$a){
  if(social_connection_identity($network,$a)===''||empty($a[$network==='tiktok'?'access_token':'token']))throw new InvalidArgumentException('Identidad o autorización no confirmada.');
 }
 if(!$db->query("SELECT GET_LOCK('creative_studio_publish',0)")->fetchColumn())throw new InvalidArgumentException('Hay un publicador activo. Vuelve a iniciar la conexión después.');
 try{
  $db->beginTransaction();
  $q=$db->prepare('SELECT b.id FROM brands b JOIN tenants t ON t.id=b.tenant_id AND t.active=1 WHERE b.tenant_id=? AND b.id=? AND '.workspace_public_brand_sql('b').' FOR UPDATE');$q->execute([$tenant,$brand]);
  if(!$q->fetchColumn())throw new InvalidArgumentException('Marca no disponible.');
  foreach($accounts as $network=>$a){
   $q=$db->prepare("SELECT COUNT(*) FROM publications WHERE tenant_id=? AND brand_id=? AND platform=? AND status IN ('sending','processing','uncertain')");$q->execute([$tenant,$brand,$network]);
   if($q->fetchColumn())throw new InvalidArgumentException('Resuelve primero los envíos en curso o sin confirmar de esta red.');
   $q=$db->prepare('SELECT credential FROM social_connections WHERE tenant_id=? AND brand_id=? AND platform=? FOR UPDATE');$q->execute([$tenant,$brand,$network]);$raw=$q->fetchColumn();
   $old=null;if($raw){try{$old=tt_open($raw,$c);}catch(Throwable){$old=[];}}elseif(!empty($c[$network.'_accounts'][$tenant][$brand]))$old=$c[$network.'_accounts'][$tenant][$brand];
   if(social_connection_changed($network,$old,$a))$db->prepare("UPDATE publications SET status='blocked' WHERE tenant_id=? AND brand_id=? AND platform=? AND status='scheduled'")->execute([$tenant,$brand,$network]);
   $db->prepare('INSERT INTO social_connections(tenant_id,brand_id,platform,credential) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE credential=VALUES(credential)')->execute([$tenant,$brand,$network,tt_seal($a,$c)]);
   audit($db,$uid,$tenant,'social.connected','brand:'.$brand,['platform'=>$network,'destination_changed'=>social_connection_changed($network,$old,$a)]);
  }
  $db->commit();
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 finally{$db->query("SELECT RELEASE_LOCK('creative_studio_publish')");}
}

/** Saved account state is not a live API check or a publishing approval. No secrets returned. */
function social_saved_state(string $network,array $account,?int $now=null):string {
 $now??=time();
 $token=$account[$network==='tiktok'?'access_token':'token']??null;
 if(!is_string($token)||$token===''||preg_match('/[\\r\\n]/',$token)||social_connection_identity($network,$account)==='')return 'invalid';
 if(!empty($account['expires_at'])&&(int)$account['expires_at']<=$now)return 'expired';
 return 'saved';
}
/** Operator-only callers can validate a stored identity with a read-only provider request.
 * Does not refresh tokens, publish, request additional permissions or change destinations. */
function social_verify_saved(string $network,array $account,array $config,?callable $probe=null):array {
 $state=social_saved_state($network,$account);
 if($state!=='saved')return ['state'=>$state,'detail'=>'La autorización guardada no es válida o ha caducado. Reconecta la cuenta.'];
 $probe??=static function(string $network,array $a,array $c):array {
  require_once __DIR__.'/InstagramConnection.php';
  require_once __DIR__.'/MetaConnection.php';
  require_once __DIR__.'/LinkedIn.php';
  return match($network){
   'instagram'=>($a['provider']??'')==='instagram_login'
    ?ig_direct_http('me',['fields'=>'user_id,username'],$a['token'],$a['version']??ig_direct_version($c))
    :meta_get(array_replace($c,['meta_graph_version'=>$a['version']??meta_version($c)]),$a['id'],['fields'=>'id,username'],$a['token']),
   'facebook'=>meta_get(array_replace($c,['meta_graph_version'=>$a['version']??meta_version($c)]),$a['page_id'],['fields'=>'id,name'],$a['token']),
   'tiktok'=>tt_user_info($a['access_token']),
   'linkedin'=>li_http('userinfo',null,$a['token'])['data'],
   default=>throw new InvalidArgumentException('Red no válida')
  };
 };
 try{
  $r=$probe($network,$account,$config);
  $id=match($network){'instagram'=>(string)($r['user_id']??$r['id']??''),'facebook'=>(string)($r['id']??''),'tiktok'=>(string)($r['open_id']??''),'linkedin'=>(string)($r['sub']??''),default=>''};
  if($id===''||!hash_equals(social_connection_identity($network,$account),$id))return ['state'=>'mismatch','detail'=>'La identidad devuelta no coincide. Reconecta la cuenta antes de publicar.'];
  return ['state'=>'verified','detail'=>'Identidad y acceso de lectura confirmados por la API. No acredita permiso de publicación ni revisión externa.'];
 }catch(Throwable $e){return ['state'=>'unconfirmed','detail'=>'La API no confirmó el acceso. Revisa credenciales, permisos y estado del proveedor.'];}
}
