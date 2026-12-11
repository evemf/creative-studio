<?php
declare(strict_types=1);
require_once __DIR__.'/Assets.php';
require_once __DIR__.'/LicenseRegistry.php';
require_once __DIR__.'/NetworkProfiles.php';
const DELIVERY_NETWORKS=['instagram','facebook','tiktok','linkedin'];
function delivery_targets(array $input,string $origin):array {
 if(count($input)>4)throw new InvalidArgumentException('Demasiados destinos');
 foreach($input as $v)if(!is_string($v)||!in_array($v,DELIVERY_NETWORKS,true))throw new InvalidArgumentException('Red de destino inválida');
 $out=array_values(array_diff(array_unique($input),[$origin]));
 if(!$out)throw new InvalidArgumentException('Selecciona al menos otra red');
 return $out;
}
function delivery_kind(array $post,array $assets):string {return studio_proposal_kind(($post['format']??'feed')==='story'?'story':(count($assets)>1?'carousel':(($assets[0]['mime']??'')==='video/mp4'?'reel':'post')),(string)$post['platform'],(string)($assets[0]['mime']??''));}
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
   foreach($assets as $a){
    if(!preg_match('/^[a-f0-9]{48}$/D',$a['filename'])||!is_file($from=asset_root().'/'.$a['filename']))throw new InvalidArgumentException('Falta un archivo original');
    $size=filesize($from);if(!$size||$size>50*1024*1024||asset_type($from)!==$a['mime'])throw new InvalidArgumentException('Archivo original inválido');
    asset_require_space($size);$name=bin2hex(random_bytes(24));$to=asset_root().'/'.$name;$written[]=$to;
    if(!copy($from,$to)||filesize($to)!==$size||!chmod($to,0600))throw new RuntimeException('No se pudo copiar el archivo');
    $db->prepare('INSERT INTO publication_assets(publication_id,tenant_id,filename,mime,bytes,position) VALUES(?,?,?,?,?,?)')->execute([$copy,$tenant,$name,$a['mime'],$size,$a['position']]);
   }
   audit($db,$actor,$tenant,'publication.delivery_copy','publication:'.$id,['copy'=>$copy,'platform'=>$platform,'source'=>$id,'assets'=>count($assets)]);
   audit($db,$actor,$tenant,'publication.delivery_origin','publication:'.$copy,['source'=>$id,'platform'=>$p['platform'],'sources'=>array_slice($sources,0,200)]);
   $out[$platform]=$copy;
  }
  $db->commit();return $out;
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();foreach($written as $path)@unlink($path);throw $e;}
}
