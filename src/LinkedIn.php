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
 $url=match($operation){'image'=>'https://api.linkedin.com/rest/images?action=initializeUpload','post'=>'https://api.linkedin.com/rest/posts','video_init'=>'https://api.linkedin.com/rest/videos?action=initializeUpload','video_finalize'=>'https://api.linkedin.com/rest/videos?action=finalizeUpload','video_status'=>'https://api.linkedin.com/rest/videos/'.rawurlencode(li_video_urn($body['video']??'')),default=>throw new InvalidArgumentException('Operación no válida')};
 if(preg_match('/[\r\n]/',$token)||!preg_match('/^20[0-9]{2}(0[1-9]|1[0-2])$/D',$version))throw new InvalidArgumentException('Credencial o versión inválida');
 $id='';$ch=curl_init($url);
 curl_setopt_array($ch,[CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$token,'Linkedin-Version: '.$version,'X-Restli-Protocol-Version: 2.0.0','Content-Type: application/json'],CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>30,CURLOPT_HEADERFUNCTION=>function($ch,$line)use(&$id){if(stripos($line,'x-restli-id:')===0)$id=trim(substr($line,12));return strlen($line);}]);
 if($operation!=='video_status')curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode($body,JSON_THROW_ON_ERROR)]);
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


/** Native organic MP4 route. Small bounded uploads keep the publishing worker
 * below its stale-sending lease; no redirects, external URL or automatic retry. */
function li_video_urn(mixed $urn):string {
 if(!is_string($urn)||!preg_match('/^urn:li:video:[A-Za-z0-9_-]{1,160}$/D',$urn))throw new InvalidArgumentException('Identificador de vídeo LinkedIn inválido');
 return $urn;
}
function li_media_plan(array $p,array $a,array $assets,array $config):array {
 if(count($assets)===1&&($assets[0]['mime']??'')==='video/mp4'){
  $legacy=li_payload($p,$a,[]);$version=(string)($config['linkedin_api_version']??'202610');
  if(!preg_match('/^20[0-9]{2}(0[1-9]|1[0-2])$/D',$version))throw new InvalidArgumentException('Versión API de LinkedIn inválida');
  $asset=$assets[0];$name=$asset['filename']??'';
  if(!is_string($name)||!preg_match('/^[a-f0-9]{48}$/D',$name)||!is_file($path=asset_root().'/'.$name))throw new InvalidArgumentException('Vídeo LinkedIn no disponible');
  $size=filesize($path);
  if($size===false||$size<75000||$size>32*1024*1024)throw new InvalidArgumentException('LinkedIn: exporta un MP4 de 75 KB a 32 MB para publicación automática');
  require_once __DIR__.'/MediaTools.php';
  try{$info=media_streams((string)($config['ffprobe_binary']??'/usr/bin/ffprobe'),$path);}catch(Throwable){throw new InvalidArgumentException('No se pudo analizar el MP4 para LinkedIn');}
  if(($info['video']['codec']??'')!=='h264'||!is_finite((float)$info['duration'])||$info['duration']<3||$info['duration']>180)throw new InvalidArgumentException('LinkedIn: MP4 H.264 de 3 a 180 segundos');
  return ['type'=>'video','version'=>$version,'author'=>$legacy['author'],'caption'=>$p['caption'],'assets'=>$assets,'size'=>$size];
 }
 return ['type'=>'images']+li_image_plan($p,$a,$assets,$config);
}
function li_video_parts(array $instructions,int $size):array {
 if(!$instructions||!array_is_list($instructions)||count($instructions)>32||$size<1)throw new RuntimeException('Instrucciones de carga LinkedIn no válidas');
 $cursor=0;$parts=[];
 foreach($instructions as $i){
  if(!is_array($i)||!is_int($i['firstByte']??null)||!is_int($i['lastByte']??null)||!is_string($i['uploadUrl']??null)||!li_upload_url_valid($i['uploadUrl'])||$i['firstByte']!==$cursor||$i['lastByte']<$cursor)throw new RuntimeException('Rango de carga LinkedIn no válido');
  // Some single-part responses describe a full 4 MiB range for a shorter file.
  $end=min($size-1,$i['lastByte']);$length=$end-$cursor+1;
  if($length<1||$length>8*1024*1024)throw new RuntimeException('Parte de vídeo LinkedIn fuera de límites');
  $parts[]=['url'=>$i['uploadUrl'],'offset'=>$cursor,'length'=>$length];$cursor=$end+1;
 }
 if($cursor!==$size)throw new RuntimeException('Carga LinkedIn incompleta');
 return $parts;
}
function li_upload_video_part(string $url,array $asset,int $offset,int $length):string {
 if(!li_upload_url_valid($url)||!preg_match('/^[a-f0-9]{48}$/D',$asset['filename']??'')||$length<1||$length>8*1024*1024||$offset<0)throw new InvalidArgumentException('Carga de vídeo no válida');
 $fh=fopen(asset_root().'/'.$asset['filename'],'rb');if(!$fh)throw new RuntimeException('Vídeo no disponible');
 try{if(fseek($fh,$offset)!==0)throw new RuntimeException('No se pudo leer la parte');$bytes=stream_get_contents($fh,$length);if(!is_string($bytes)||strlen($bytes)!==$length)throw new RuntimeException('Parte de vídeo incompleta');}finally{fclose($fh);}
 $etag='';$ch=curl_init($url);
 try{
  curl_setopt_array($ch,[CURLOPT_CUSTOMREQUEST=>'PUT',CURLOPT_POSTFIELDS=>$bytes,CURLOPT_HTTPHEADER=>['Content-Type: application/octet-stream'],CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>25,CURLOPT_HEADERFUNCTION=>static function($ch,$line)use(&$etag){if(stripos($line,'etag:')===0)$etag=trim(trim(substr($line,5)),'"');return strlen($line);}]);
  $raw=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);
  if($raw===false||$status<200||$status>=300||$etag===''||strlen($etag)>4096||preg_match('/[\x00-\x20\x7f]/',$etag))throw new RuntimeException('LinkedIn no confirmó la parte del vídeo');
  return $etag;
 }finally{curl_close($ch);}
}
function li_video_post_payload(array $plan,string $urn):array {
 return ['author'=>$plan['author'],'commentary'=>$plan['caption'],'visibility'=>'PUBLIC','distribution'=>['feedDistribution'=>'MAIN_FEED','targetEntities'=>[],'thirdPartyDistributionChannels'=>[]],'lifecycleState'=>'PUBLISHED','isReshareDisabledByAuthor'=>false,'content'=>['media'=>['id'=>li_video_urn($urn),'title'=>'Vídeo']]];
}
function li_publish_media(array $plan,array $account,?callable $rest=null,?callable $upload=null,?callable $pause=null):string {
 if(($plan['type']??'images')!=='video')return li_publish_images($plan,$account,$rest,$upload);
 $rest??='li_rest';$upload??='li_upload_video_part';$pause??=static fn()=>sleep(3);
 $token=$account['token'];$v=$plan['version'];$asset=$plan['assets'][0];$size=$plan['size'];$deadline=hrtime(true)/1e9+240;
 $within=static function()use($deadline):void{if(hrtime(true)/1e9>$deadline)throw new RuntimeException('Tiempo de carga LinkedIn agotado; revisar antes de repetir');};
 $r=$rest('video_init',['initializeUploadRequest'=>['owner'=>$plan['author'],'fileSizeBytes'=>$size,'uploadCaptions'=>false,'uploadThumbnail'=>false]],$token,$v)['data']['value']??[];
 $urn=li_video_urn($r['video']??null);$uploadToken=$r['uploadToken']??'';
 if(!is_string($uploadToken)||strlen($uploadToken)>8192)throw new RuntimeException('Sesión de carga no válida');
 $parts=li_video_parts($r['uploadInstructions']??[],$size);$tags=[];
 foreach($parts as $part){$within();$tag=$upload($part['url'],$asset,$part['offset'],$part['length']);if(!is_string($tag)||$tag===''||strlen($tag)>4096||preg_match('/[\x00-\x20\x7f]/',$tag))throw new RuntimeException('Parte sin confirmar');$tags[]=$tag;}
 $within();$rest('video_finalize',['finalizeUploadRequest'=>['video'=>$urn,'uploadToken'=>$uploadToken,'uploadedPartIds'=>$tags]],$token,$v);
 for($i=0;$i<12;$i++){
  $within();$status=$rest('video_status',['video'=>$urn],$token,$v)['data']['status']??'';
  if($status==='AVAILABLE'){
   $within();$id=$rest('post',li_video_post_payload($plan,$urn),$token,$v)['id']??'';
   if(!is_string($id)||!preg_match('/^urn:li:(ugcPost|share):[0-9]+$/D',$id))throw new RuntimeException('Publicación LinkedIn sin identificador confirmado');
   return $id;
  }
  if(!in_array($status,['PROCESSING','WAITING_UPLOAD'],true))throw new RuntimeException('LinkedIn no pudo procesar el vídeo');
  if($i<11)$pause();
 }
 throw new RuntimeException('Vídeo LinkedIn aún en procesamiento; revisar antes de repetir');
}
