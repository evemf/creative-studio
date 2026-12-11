<?php
declare(strict_types=1);
require_once __DIR__.'/TikTok.php';
const IG_DIRECT_SCOPES=['instagram_business_basic','instagram_business_content_publish'];
function ig_direct_ready(array $c):void{
 tt_key($c);
 if(empty($c['instagram_app_id'])||empty($c['instagram_app_secret']))throw new InvalidArgumentException('Configura el ID y secreto específicos de Instagram.');
 if(!str_starts_with($c['public_url']??'','https://'))throw new InvalidArgumentException('Instagram necesita HTTPS público.');
}
function ig_direct_version(array $c):string{$v=$c['instagram_graph_version']??'v23.0';if(!preg_match('/^v\d+\.\d+$/D',$v))throw new InvalidArgumentException('Versión Instagram inválida');return $v;}
function ig_direct_authorize(array $c,string $redirect,string $state):string{
 return 'https://www.instagram.com/oauth/authorize?'.http_build_query(['client_id'=>$c['instagram_app_id'],'redirect_uri'=>$redirect,'response_type'=>'code','scope'=>implode(',',IG_DIRECT_SCOPES),'state'=>$state,'enable_fb_login'=>'0','force_authentication'=>'1']);
}
function ig_direct_http(string $route,array $fields,string $token='',string $version='v23.0'):array{
 $urls=['exchange'=>'https://api.instagram.com/oauth/access_token','long'=>'https://graph.instagram.com/access_token','refresh'=>'https://graph.instagram.com/refresh_access_token','me'=>'https://graph.instagram.com/'.$version.'/me'];
 if(!isset($urls[$route])||!preg_match('/^v\d+\.\d+$/D',$version)||preg_match('/[\r\n]/',$token))throw new InvalidArgumentException('Solicitud Instagram inválida');
 $ch=curl_init($urls[$route].($route==='exchange'?'':'?'.http_build_query($fields)));
 curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>25,CURLOPT_HTTPHEADER=>$token?['Authorization: Bearer '.$token]:[]]);
 if($route==='exchange')curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query($fields)]);
 $raw=curl_exec($ch);$status=curl_getinfo($ch,CURLINFO_RESPONSE_CODE);curl_close($ch);$data=json_decode((string)$raw,true);
 if($status<200||$status>=300||!is_array($data)||isset($data['error']))throw new RuntimeException('Instagram no confirmó la solicitud (HTTP '.$status.').');return $data;
}
function ig_direct_exchange(array $c,string $redirect,string $code,?callable $http=null):array{
 $http??='ig_direct_http';
 $version=ig_direct_version($c);
 $short=$http('exchange',['client_id'=>$c['instagram_app_id'],'client_secret'=>$c['instagram_app_secret'],'grant_type'=>'authorization_code','redirect_uri'=>$redirect,'code'=>$code]);
 $short=$short['data'][0]??$short;$permissions=$short['permissions']??null;
 if(is_string($permissions))$permissions=preg_split('/[ ,]+/',$permissions);
 if(is_array($permissions)&&array_diff(IG_DIRECT_SCOPES,$permissions))throw new InvalidArgumentException('Faltan permisos de publicación de Instagram.');
 if(empty($short['access_token']))throw new RuntimeException('Token no recibido.');
 $long=$http('long',['grant_type'=>'ig_exchange_token','client_secret'=>$c['instagram_app_secret'],'access_token'=>$short['access_token']]);
 if(empty($long['access_token'])||empty($long['expires_in']))throw new RuntimeException('Token duradero no recibido.');
 $me=$http('me',['fields'=>'user_id,username,account_type'],$long['access_token'],$version);
 $id=(string)($me['user_id']??$me['id']??'');if(!preg_match('/^\d+$/D',$id)||empty($me['username']))throw new RuntimeException('Identidad Instagram no confirmada.');
 return ['provider'=>'instagram_login','version'=>$version,'id'=>$id,'name'=>(string)$me['username'],'username'=>(string)$me['username'],'account_type'=>(string)($me['account_type']??''),'token'=>$long['access_token'],'expires_at'=>time()+(int)$long['expires_in']];
}
function ig_direct_refresh_due(PDO $db,array $c):void{
 $q=$db->query("SELECT tenant_id,brand_id,credential FROM social_connections WHERE platform='instagram' ORDER BY tenant_id,brand_id");
 foreach($q->fetchAll() as $row){
  try{$a=tt_open($row['credential'],$c);if(($a['provider']??'')!=='instagram_login'||($a['expires_at']??0)<=time()||$a['expires_at']>time()+7*86400)continue;
   $r=ig_direct_http('refresh',['grant_type'=>'ig_refresh_token','access_token'=>$a['token']]);if(empty($r['access_token'])||empty($r['expires_in']))continue;
   $a['token']=$r['access_token'];$a['expires_at']=time()+(int)$r['expires_in'];
   $db->prepare("UPDATE social_connections SET credential=? WHERE tenant_id=? AND brand_id=? AND platform='instagram' AND credential=?")->execute([tt_seal($a,$c),$row['tenant_id'],$row['brand_id'],$row['credential']]);
  }catch(Throwable $e){error_log('Instagram refresh not confirmed for brand '.(int)$row['brand_id']);}
 }
}
