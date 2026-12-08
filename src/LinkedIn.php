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
