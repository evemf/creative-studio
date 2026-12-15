<?php
declare(strict_types=1);
require_once __DIR__.'/Assets.php';
require_once __DIR__.'/LicenseRegistry.php';
require_once __DIR__.'/NetworkProfiles.php';
require_once __DIR__.'/MediaTools.php';
const DELIVERY_NETWORKS=['instagram','facebook','tiktok','linkedin'];
function delivery_targets(array $input,string $origin):array {
 if(count($input)>4)throw new InvalidArgumentException('Demasiados destinos');
 foreach($input as $v)if(!is_string($v)||!in_array($v,DELIVERY_NETWORKS,true))throw new InvalidArgumentException('Red de destino inválida');
 $out=array_values(array_diff(array_unique($input),[$origin]));
 if(!$out)throw new InvalidArgumentException('Selecciona al menos otra red');
 return $out;
}
function delivery_kind(array $post,array $assets):string {return studio_proposal_kind(($post['format']??'feed')==='story'?'story':(count($assets)>1?'carousel':(($assets[0]['mime']??'')==='video/mp4'?'reel':'post')),(string)$post['platform'],(string)($assets[0]['mime']??''));}
/** Only reframe where a different target aspect is necessary. Never crop text or logos. */
function delivery_frame(string $network,string $kind,int $width,int $height):?array {
 if($width<1||$height<1)throw new InvalidArgumentException('Dimensiones inválidas');
 $ratio=$width/$height;
 if($kind==='story'||$network==='tiktok'||($kind==='reel'&&in_array($network,['instagram','facebook'],true)))return abs($ratio-9/16)<.005?null:[1080,1920];
 if($network==='instagram'&&$kind==='carousel'&&abs($ratio-.8)>.005)return [1080,1350];
 if($network==='instagram'&&($ratio<.8-.005||$ratio>1.91+.005))return [1080,1350];
 return null;
}
function delivery_copy_asset(string $from,string $to,string $mime,string $network,string $kind):bool {
 if($mime==='video/mp4'){
  $cfg=function_exists('studio_config')?studio_config():[];$probe=$cfg['ffprobe_binary']??'/usr/bin/ffprobe';$ffmpeg=$cfg['ffmpeg_binary']??'/usr/bin/ffmpeg';
  $info=media_streams($probe,$from);$v=$info['video'];if(!$v||$info['duration']<=0||$info['duration']>180)throw new InvalidArgumentException('Vídeo no compatible con la adaptación automática.');
  $frame=delivery_frame($network,$kind,$v['width'],$v['height']);
  if(!$frame&&$v['codec']==='h264'&&(!$info['audio']||$info['audio']['codec']==='aac')&&$v['width']%2===0&&$v['height']%2===0){if(!copy($from,$to))throw new RuntimeException('No se pudo copiar el vídeo');return false;}
  [$w,$h]=$frame??[max(2,$v['width']-($v['width']%2)),max(2,$v['height']-($v['height']%2))];
  $filter="scale={$w}:{$h}:force_original_aspect_ratio=decrease:force_divisible_by=2,pad={$w}:{$h}:(ow-iw)/2:(oh-ih)/2:color=0xf5f3ef,setsar=1";
  media_ffmpeg($ffmpeg,['-i',$from,'-map','0:v:0','-map','0:a:0?','-vf',$filter,'-c:v','libx264','-preset','veryfast','-crf','21','-threads','2','-pix_fmt','yuv420p','-c:a','aac','-movflags','+faststart','-f','mp4',$to],180);
  $out=media_streams($probe,$to);if($out['video']['width']!==$w||$out['video']['height']!==$h||abs($out['duration']-$info['duration'])>.5||($info['audio']&&!$out['audio']))throw new RuntimeException('La adaptación no superó el control de formato.');return true;
 }
 if(!in_array($mime,['image/png','image/jpeg'],true))throw new InvalidArgumentException('Archivo no compatible.');
 $d=getimagesize($from);$frame=delivery_frame($network,$kind,$d[0],$d[1]);
 if(!$frame){if(!copy($from,$to))throw new RuntimeException('No se pudo copiar la imagen');return false;}
 if(!extension_loaded('gd')||$d[0]*$d[1]>16000000)throw new InvalidArgumentException('La imagen necesita adaptar sus dimensiones. Usa el editor gráfico para exportarla al formato de destino.');
 $im=$mime==='image/png'?@imagecreatefrompng($from):@imagecreatefromjpeg($from);if(!$im)throw new InvalidArgumentException('No se pudo leer la imagen de origen');
 // Photos with an EXIF orientation must be reviewed in the editor rather than rotated incorrectly.
 if($mime==='image/jpeg'&&function_exists('exif_read_data')){$exif=@exif_read_data($from);if((int)($exif['Orientation']??1)!==1){imagedestroy($im);throw new InvalidArgumentException('La foto tiene orientación EXIF. Exporta una versión orientada desde el editor gráfico.');}}
 [$w,$h]=$frame;$canvas=imagecreatetruecolor($w,$h);if(!$canvas){imagedestroy($im);throw new RuntimeException('No se pudo crear el marco');}
 try{$bg=imagecolorallocate($canvas,245,243,239);imagefill($canvas,0,0,$bg);$scale=min($w/$d[0],$h/$d[1]);$dw=max(1,(int)round($d[0]*$scale));$dh=max(1,(int)round($d[1]*$scale));if(!imagecopyresampled($canvas,$im,(int)(($w-$dw)/2),(int)(($h-$dh)/2),0,0,$dw,$dh,$d[0],$d[1]))throw new RuntimeException('No se pudo adaptar la imagen');$ok=$mime==='image/png'?imagepng($canvas,$to,6):imagejpeg($canvas,$to,92);if(!$ok)throw new RuntimeException('No se pudo exportar la adaptación');}
 finally{imagedestroy($canvas);imagedestroy($im);}return true;
}
/** Prepare independent drafts, never schedule or silently discard assets. Audit links preserve the origin. */
function delivery_prepare(PDO $db,int $tenant,int $id,int $actor,array $targets,string $caption,array $targetCaptions=[]):array {
 if(mb_strlen($caption)>3000)throw new InvalidArgumentException('Texto demasiado largo');
 $written=[];$db->beginTransaction();
 try {
  $q=$db->prepare('SELECT id FROM tenants WHERE id=? AND active=1 FOR UPDATE');$q->execute([$tenant]);if(!$q->fetchColumn())throw new InvalidArgumentException('Espacio no disponible');
  $q=$db->prepare("SELECT p.* FROM publications p JOIN brands b ON b.id=p.brand_id AND b.tenant_id=p.tenant_id WHERE p.id=? AND p.tenant_id=? AND p.status IN ('draft','published') FOR UPDATE");$q->execute([$id,$tenant]);$p=$q->fetch();if(!$p)throw new InvalidArgumentException('Contenido no disponible');
  $sources=studio_publication_sources($db,$tenant,$id);studio_license_assert_sources($sources);
  $targets=delivery_targets($targets,$p['platform']);$assets=asset_list($db,$tenant,$id);if(count($assets)>10)throw new InvalidArgumentException('Demasiados archivos');$kind=delivery_kind($p,$assets);foreach($targets as $target){studio_proposal_target($kind,$target);$text=$targetCaptions[$target]??studio_network_caption_suggestion($target,$caption);if(!is_string($text)||mb_strlen($text)>studio_network_caption_limit($target))throw new InvalidArgumentException('Revisa el texto para '.studio_network($target)['name']);}
  $q=$db->prepare("SELECT detail FROM audit_log WHERE tenant_id=? AND action='publication.delivery_copy' AND target=? ORDER BY id DESC");$q->execute([$tenant,'publication:'.$id]);$existing=[];
  foreach($q->fetchAll(PDO::FETCH_COLUMN) as $raw){$v=json_decode($raw,true);if(is_array($v)&&isset($v['platform'],$v['copy']))$existing[$v['platform']]??=(int)$v['copy'];}
  $out=[];
  foreach($targets as $platform){
   if(isset($existing[$platform])){$q=$db->prepare("SELECT id FROM publications WHERE id=? AND tenant_id=? AND brand_id=? AND platform=? AND status<>'cancelled'");$q->execute([$existing[$platform],$tenant,$p['brand_id'],$platform]);if($copy=$q->fetchColumn()){$out[$platform]=(int)$copy;continue;}}
   $db->prepare("INSERT INTO publications(tenant_id,brand_id,caption,platform,format,status,social_options) VALUES(?,?,?,?,?,'draft','{}')")->execute([$tenant,$p['brand_id'],trim($targetCaptions[$platform]??studio_network_caption_suggestion($platform,$caption)),$platform,$kind==='story'?'story':'feed']);
   $copy=(int)$db->lastInsertId();
   $reframed=0;foreach($assets as $a){
    if(!preg_match('/^[a-f0-9]{48}$/D',$a['filename'])||!is_file($from=asset_root().'/'.$a['filename']))throw new InvalidArgumentException('Falta un archivo original');
    $size=filesize($from);if(!$size||$size>50*1024*1024||asset_type($from)!==$a['mime'])throw new InvalidArgumentException('Archivo original inválido');
    asset_require_space($size);$name=bin2hex(random_bytes(24));$to=asset_root().'/'.$name;$written[]=$to;
    $adapted=delivery_copy_asset($from,$to,$a['mime'],$platform,$kind);if($adapted)$reframed++;$outputSize=filesize($to);if(!$outputSize||$outputSize>50*1024*1024||(!$adapted&&$outputSize!==$size)||asset_type($to)!==$a['mime']||!chmod($to,0600))throw new RuntimeException('No se pudo preparar el archivo');$size=$outputSize;
    $db->prepare('INSERT INTO publication_assets(publication_id,tenant_id,filename,mime,bytes,position) VALUES(?,?,?,?,?,?)')->execute([$copy,$tenant,$name,$a['mime'],$size,$a['position']]);
   }
   audit($db,$actor,$tenant,'publication.delivery_copy','publication:'.$id,['copy'=>$copy,'platform'=>$platform,'source'=>$id,'assets'=>count($assets),'reframed'=>$reframed]);
   audit($db,$actor,$tenant,'publication.delivery_origin','publication:'.$copy,['source'=>$id,'platform'=>$p['platform'],'sources'=>array_slice($sources,0,200)]);
   $out[$platform]=$copy;
  }
  $db->commit();return $out;
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();foreach($written as $path)@unlink($path);throw $e;}
}
