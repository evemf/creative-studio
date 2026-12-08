<?php
declare(strict_types=1);
function facebook_media_plan(array $post,array $account,array $assets): array {
 $link=social_facebook_link($post,$assets); $base=facebook_request($post,$account); $root=dirname($base['url']);
 if(!$assets)return [['url'=>$base['url'],'fields'=>['message'=>$post['caption']]+$link]];
 if(count($assets)===1 && $assets[0]['mime']==='video/mp4')return [['url'=>$root.'/videos','fields'=>['description'=>$post['caption']],'asset'=>$assets[0]]];
 foreach($assets as $a)if(!in_array($a['mime'],['image/jpeg','image/png'],true))throw new InvalidArgumentException('Facebook: usa un vídeo o una colección de imágenes');
 if(count($assets)===1)return [['url'=>$root.'/photos','fields'=>['caption'=>$post['caption']],'asset'=>$assets[0]]];
 $plan=[];foreach($assets as $a)$plan[]=['url'=>$root.'/photos','fields'=>['published'=>'false'],'asset'=>$a];
 $plan[]=['url'=>$root.'/feed','fields'=>['message'=>$post['caption']],'attach'=>true];return $plan;
}
function meta_transport(array $step,string $token):string {
 if(!function_exists('curl_init'))throw new RuntimeException('PHP cURL requerido para multimedia');
 $fields=$step['fields'];if(isset($step['asset'])){$a=$step['asset'];if(!preg_match('/^[a-f0-9]{48}$/D',$a['filename']))throw new RuntimeException('Archivo inválido');$path=asset_root().'/'.$a['filename'];if(!is_file($path))throw new RuntimeException('Archivo ausente');$fields['source']=new CURLFile($path,$a['mime'],$a['mime']==='video/mp4'?'video.mp4':'image.'.($a['mime']==='image/png'?'png':'jpg'));}
 $ch=curl_init($step['url']);curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$fields,CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$token],CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>10,CURLOPT_TIMEOUT=>90,CURLOPT_FOLLOWLOCATION=>false]);$raw=curl_exec($ch);$status=curl_getinfo($ch,CURLINFO_RESPONSE_CODE);curl_close($ch);$r=is_string($raw)?json_decode($raw,true):null;if($status<200||$status>=300||empty($r['id']))throw new RuntimeException('Envío no confirmado');return (string)$r['id'];
}
function execute_meta_plan(array $plan,string $token,callable $transport):string {
 $ids=[];foreach($plan as $step){if(!empty($step['attach']))foreach($ids as $i=>$id)$step['fields']['attached_media['.$i.']']=json_encode(['media_fbid'=>$id],JSON_THROW_ON_ERROR);$id=$transport($step,$token);if(!is_string($id)||$id==='')throw new RuntimeException('Identificador ausente');$ids[]=$id;}return $ids[count($ids)-1];
}
