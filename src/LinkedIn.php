<?php
declare(strict_types=1);
require_once __DIR__.'/TikTok.php';
function li_ready(array $c): void {
 tt_key($c);
 if(empty($c['linkedin_client_id'])||empty($c['linkedin_client_secret'])) throw new InvalidArgumentException('Configura LinkedIn en config.php');
 if(!str_starts_with($c['public_url']??'', 'https://')) throw new InvalidArgumentException('LinkedIn requiere URL HTTPS pública en esta instalación');
}
function li_http(string $endpoint, ?array $body=null, string $token='', bool $json=false): array {
 $urls=['token'=>'https://www.linkedin.com/oauth/v2/accessToken','userinfo'=>'https://api.linkedin.com/v2/userinfo','publish'=>'https://api.linkedin.com/v2/ugcPosts'];
 if(!isset($urls[$endpoint])) throw new InvalidArgumentException('Endpoint inválido');
 if(preg_match('/[\r\n]/',$token)) throw new InvalidArgumentException('Token inválido');
 $headers=['Accept: application/json']; if($token!=='')$headers[]='Authorization: Bearer '.$token;
 if($body!==null)$headers[]='Content-Type: '.($json?'application/json':'application/x-www-form-urlencoded');
 if($endpoint==='publish')$headers[]='X-Restli-Protocol-Version: 2.0.0';
 $id='';$ch=curl_init($urls[$endpoint]);curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>25,CURLOPT_HTTPHEADER=>$headers,CURLOPT_HEADERFUNCTION=>function($ch,$line)use(&$id){if(stripos($line,'x-restli-id:')===0)$id=trim(substr($line,12));return strlen($line);}]);
 if($body!==null)curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$json?json_encode($body,JSON_THROW_ON_ERROR):http_build_query($body)]);
 $raw=curl_exec($ch);$status=curl_getinfo($ch,CURLINFO_RESPONSE_CODE);curl_close($ch);
 if($raw===false||$status<200||$status>=300)throw new RuntimeException('LinkedIn: solicitud no confirmada (HTTP '.$status.')');
 $r=json_decode($raw,true);return ['data'=>is_array($r)?$r:[],'id'=>$id];
}
function li_payload(array $p,array $a,array $assets=[]):array {
 if($assets||($p['format']??'feed')!=='feed')throw new InvalidArgumentException('LinkedIn admite solo texto en esta versión');
 $sub=$a['sub']??'';if(!is_string($sub)||!preg_match('/^[A-Za-z0-9_-]+$/D',$sub))throw new InvalidArgumentException('Perfil LinkedIn inválido');
 $text=trim($p['caption']??'');if($text===''||preg_match_all('/./us',$text)>3000)throw new InvalidArgumentException('LinkedIn: máximo 3000 caracteres');
 return ['author'=>'urn:li:person:'.$sub,'lifecycleState'=>'PUBLISHED','specificContent'=>['com.linkedin.ugc.ShareContent'=>['shareCommentary'=>['text'=>$text],'shareMediaCategory'=>'NONE']],'visibility'=>['com.linkedin.ugc.MemberNetworkVisibility'=>'PUBLIC']];
}
function li_account(PDO $db,array $c,int $tenant,int $brand):array {
 $s=$db->prepare("SELECT credential FROM social_connections WHERE tenant_id=? AND brand_id=? AND platform='linkedin'");$s->execute([$tenant,$brand]);$v=$s->fetchColumn();if(!$v)throw new InvalidArgumentException('Conecta LinkedIn');$a=tt_open($v,$c);if(($a['expires_at']??0)<=time()+60||empty($a['token']))throw new InvalidArgumentException('Reconecta LinkedIn');return $a;
}
function li_publish(array $payload,array $a):string {$r=li_http('publish',$payload,$a['token'],true);$id=$r['id']?:($r['data']['id']??'');if(!$id)throw new RuntimeException('Publicación LinkedIn no confirmada');return $id;}

/** Versioned organic image posting; legacy text publishing remains compatible. */
function li_image_plan(array $p,array $a,array $assets,array $config): array {
 $legacy=li_payload($p,$a,[]);
 $version=(string)($config['linkedin_api_version']??'202610');
 if(!preg_match('/^20[0-9]{2}(0[1-9]|1[0-2])$/D',$version))throw new InvalidArgumentException('Versión API de LinkedIn inválida');
 if(count($assets)<1||count($assets)>10)throw new InvalidArgumentException('LinkedIn: entre 1 y 10 imágenes');
 foreach($assets as $asset){
  if(!in_array($asset['mime']??'',['image/jpeg','image/png'],true))throw new InvalidArgumentException('LinkedIn: los vídeos requieren publicación asistida');
  if(!preg_match('/^[a-f0-9]{48}$/D',$asset['filename']??'')||!is_file($path=asset_root().'/'.$asset['filename']))throw new InvalidArgumentException('Archivo de LinkedIn no disponible');
  $info=@getimagesize($path);
  if(!$info||$info[0]*$info[1]>=36152320||($info['mime']??'')!==$asset['mime'])throw new InvalidArgumentException('Imagen de LinkedIn no válida');
  if(filesize($path)>50*1024*1024)throw new InvalidArgumentException('Imagen demasiado grande');
 }
 return ['version'=>$version,'author'=>$legacy['author'],'caption'=>$p['caption'],'assets'=>$assets];
}
function li_image_post_payload(array $plan,array $urns):array {
 if(count($urns)!==count($plan['assets'])||!$urns)throw new InvalidArgumentException('Faltan imágenes de LinkedIn');
 foreach($urns as $urn)if(!is_string($urn)||!preg_match('/^urn:li:image:[A-Za-z0-9_-]+$/D',$urn))throw new InvalidArgumentException('Identificador de imagen inválido');
 return ['author'=>$plan['author'],'commentary'=>$plan['caption'],'visibility'=>'PUBLIC','distribution'=>['feedDistribution'=>'MAIN_FEED','targetEntities'=>[],'thirdPartyDistributionChannels'=>[]],'lifecycleState'=>'PUBLISHED','isReshareDisabledByAuthor'=>false,'content'=>count($urns)===1?['media'=>['id'=>$urns[0]]]:['multiImage'=>['images'=>array_map(fn($id)=>['id'=>$id],$urns)]]];
}
function li_rest(string $operation,array $body,string $token,string $version):array {
 $url=match($operation){'image'=>'https://api.linkedin.com/rest/images?action=initializeUpload','post'=>'https://api.linkedin.com/rest/posts',default=>throw new InvalidArgumentException('Operación no válida')};
 if(preg_match('/[\r\n]/',$token)||!preg_match('/^20[0-9]{2}(0[1-9]|1[0-2])$/D',$version))throw new InvalidArgumentException('Credencial o versión inválida');
 $id='';$ch=curl_init($url);
 curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode($body,JSON_THROW_ON_ERROR),CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$token,'Linkedin-Version: '.$version,'X-Restli-Protocol-Version: 2.0.0','Content-Type: application/json'],CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>30,CURLOPT_HEADERFUNCTION=>function($ch,$line)use(&$id){if(stripos($line,'x-restli-id:')===0)$id=trim(substr($line,12));return strlen($line);}]);
 $raw=curl_exec($ch);$status=curl_getinfo($ch,CURLINFO_RESPONSE_CODE);curl_close($ch);
 if($raw===false||$status<200||$status>=300)throw new RuntimeException('LinkedIn no confirmó la operación (HTTP '.$status.')');
 return ['data'=>json_decode($raw,true)?:[],'id'=>$id];
}
function li_upload_url_valid(string $url):bool {
 $p=parse_url($url);
 return is_array($p)&&($p['scheme']??'')==='https'&&in_array(strtolower($p['host']??''),['www.linkedin.com','api.linkedin.com'],true)&&!isset($p['user'],$p['pass'])&&!isset($p['user'])&&!isset($p['pass'])&&(!isset($p['port'])||$p['port']===443)&&preg_match('~^/(dms-uploads|mediaUpload)/~',$p['path']??'');
}
function li_upload_image(string $url,array $asset,string $token):void {
 if(!li_upload_url_valid($url)||preg_match('/[\r\n]/',$token)||!preg_match('/^[a-f0-9]{48}$/D',$asset['filename']??''))throw new InvalidArgumentException('Destino de carga inválido');
 $path=asset_root().'/'.$asset['filename'];$fh=fopen($path,'rb');if(!$fh)throw new RuntimeException('Archivo no disponible');
 $ch=curl_init($url);
 try{curl_setopt_array($ch,[CURLOPT_UPLOAD=>true,CURLOPT_INFILE=>$fh,CURLOPT_INFILESIZE=>filesize($path),CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$token,'Content-Type: '.$asset['mime']],CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>10,CURLOPT_TIMEOUT=>90]);$raw=curl_exec($ch);$status=curl_getinfo($ch,CURLINFO_RESPONSE_CODE);if($raw===false||$status<200||$status>=300)throw new RuntimeException('LinkedIn no confirmó la carga (HTTP '.$status.')');}finally{curl_close($ch);fclose($fh);}
}
function li_publish_images(array $plan,array $account,?callable $rest=null,?callable $upload=null):string {
 $rest??='li_rest';$upload??='li_upload_image';$urns=[];
 foreach($plan['assets'] as $asset){
  $r=$rest('image',['initializeUploadRequest'=>['owner'=>$plan['author']]],$account['token'],$plan['version'])['data']['value']??[];
  $urn=$r['image']??'';$url=$r['uploadUrl']??'';
  if(!is_string($urn)||!preg_match('/^urn:li:image:[A-Za-z0-9_-]+$/D',$urn)||!is_string($url)||!li_upload_url_valid($url))throw new RuntimeException('LinkedIn no devolvió una carga válida');
  $upload($url,$asset,$account['token']);$urns[]=$urn;
 }
 $r=$rest('post',li_image_post_payload($plan,$urns),$account['token'],$plan['version']);$id=$r['id']??'';
 if(!is_string($id)||!preg_match('/^urn:li:(ugcPost|share):[0-9]+$/D',$id))throw new RuntimeException('Publicación LinkedIn sin identificador confirmado');
 return $id;
}
