<?php
declare(strict_types=1);
require_once __DIR__.'/../SocialPublishing.php';
function instagram_graph_host(array $account):string {return ($account['provider']??'')==='instagram_login'?'https://graph.instagram.com':'https://graph.facebook.com';}
function instagram_plan(array $post,array $account,array $assets,callable $url):array {
 if(!preg_match('/^\d+$/D',$account['id']??'')||!preg_match('/^v\d+\.\d+$/D',$account['version']??'')||empty($account['token'])||!$assets||count($assets)>10)throw new InvalidArgumentException('Instagram: cuenta o recursos no válidos');
 $root=instagram_graph_host($account).'/'.$account['version'].'/'.$account['id'];$steps=[];$story=($post['format']??'feed')==='story';if($story&&count($assets)!==1)throw new InvalidArgumentException('Story: un único recurso');$multi=count($assets)>1;
 if(in_array($account['provider']??'',['instagram_login','instagram_unified'],true)){
  if($story&&!in_array(strtoupper($account['account_type']??''),['BUSINESS'],true))throw new InvalidArgumentException('Las stories automáticas necesitan una cuenta de empresa de Instagram confirmada.');
  $options=social_saved($post);if($options['location_id']||$options['collaborators'])throw new InvalidArgumentException('Con Instagram Login, revisa ubicación y colaboradores mediante publicación asistida.');
 }
 foreach($assets as $a){$video=$a['mime']==='video/mp4';if(!$video&&$a['mime']!=='image/jpeg')throw new InvalidArgumentException('Instagram requiere JPEG o MP4');$fields=[$video?'video_url':'image_url'=>$url($a)];if($story)$fields['media_type']='STORIES';elseif($video)$fields['media_type']=$multi?'VIDEO':'REELS';if($multi)$fields['is_carousel_item']='true';elseif(!$story)$fields['caption']=$post['caption'];$steps[]=['url'=>$root.'/media','fields'=>$fields,'wait'=>true];}
 if($multi)$steps[]=['url'=>$root.'/media','fields'=>['media_type'=>'CAROUSEL','caption'=>$post['caption']],'children'=>true,'wait'=>true];
 if(!$story){$last=count($steps)-1;$steps[$last]['fields']+=social_instagram_fields($post);}else social_assert_auto($post);
 $steps[]=['url'=>$root.'/media_publish','fields'=>[],'publish'=>true];return $steps;
}
function instagram_execute(array $steps,string $token,callable $send,callable $wait):string {$ids=[];foreach($steps as $s){if(isset($s['children']))$s['fields']['children']=implode(',',$ids);if(isset($s['publish']))$s['fields']['creation_id']=end($ids);$id=$send($s,$token);if(!is_string($id)||!preg_match('/^\d+$/D',$id))throw new RuntimeException('Identificador no confirmado');if(isset($s['wait']))$wait($id,$token);$ids[]=$id;}return end($ids);}
function instagram_wait(string $id,string $token,string $version,array $account=[]):void {for($i=0;$i<6;$i++){ $ch=curl_init(instagram_graph_host($account).'/'.$version.'/'.$id.'?fields=status_code');curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$token],CURLOPT_TIMEOUT=>8,CURLOPT_FOLLOWLOCATION=>false]);$r=json_decode((string)curl_exec($ch),true);curl_close($ch);if(($r['status_code']??'')==='FINISHED')return;if(in_array($r['status_code']??'',['ERROR','EXPIRED'],true))break;sleep(2);}throw new RuntimeException('Contenedor no confirmado');}
function instagram_asset_url(array $a,array $config):string {$base=rtrim($config['public_url']??'','/');$key=$config['media_signing_key']??'';if(!preg_match('~^https://[^/]+(?:/[^?#]*)?$~D',$base)||strlen($key)<32)throw new InvalidArgumentException('Configura URL HTTPS y clave de medios');$id=(int)$a['id'];$exp=time()+3600;return $base.'/delivery.php?id='.$id.'&exp='.$exp.'&sig='.hash_hmac('sha256',"$id:$exp",$key);}
