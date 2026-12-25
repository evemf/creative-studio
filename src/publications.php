<?php
declare(strict_types=1);
function publication_fields(array $input): array {
 $caption=trim((string)($input['caption']??''));$platform=(string)($input['platform']??'');$date=(string)($input['scheduled_at']??'');
 if($caption===''||strlen($caption)>10000||!in_array($platform,['instagram','facebook','tiktok','linkedin'],true))throw new InvalidArgumentException('Contenido o red no válidos');
 $when=null;if($date!==''){$d=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$date,new DateTimeZone('UTC'));if(!$d||$d->format('Y-m-d\TH:i')!==$date)throw new InvalidArgumentException('Fecha no válida');$when=$d->format('Y-m-d H:i:s');}return [$caption,$platform,$when];
}


/** Reuse a published piece as a fresh draft, never resend its remote identifiers or date. */
function publication_reuse(PDO $db,int $tenant,int $id,int $actor,bool $draft=false,?string $target=null):int {
 require_once __DIR__.'/Assets.php';require_once __DIR__.'/LicenseRegistry.php';require_once __DIR__.'/BrandAccess.php';require_once __DIR__.'/DesignStudio.php';
 $written=[];$db->beginTransaction();
 try {
  $q=$db->prepare("SELECT id FROM tenants WHERE id=? AND active=1 FOR UPDATE");$q->execute([$tenant]);if(!$q->fetchColumn())throw new InvalidArgumentException('Cliente no disponible');
  $q=$db->prepare("SELECT p.* FROM publications p JOIN brands b ON b.id=p.brand_id AND b.tenant_id=p.tenant_id WHERE p.id=? AND p.tenant_id=? AND p.status=? FOR UPDATE");
  $q->execute([$id,$tenant,$draft?'draft':'published']);$p=$q->fetch();if(!$p||!brand_access_allows((int)$p['brand_id'],'editor'))throw new InvalidArgumentException('Publicación original no disponible.');
  $sources=studio_publication_sources($db,$tenant,$id);studio_license_assert_sources($sources);$assets=asset_list($db,$tenant,$id);if(count($assets)>10)throw new InvalidArgumentException('Demasiados recursos en la publicación original.');
  require_once __DIR__.'/NetworkProfiles.php';
  $network=$target??$p['platform'];studio_network($network);if($target!==null&&$target===$p['platform'])throw new InvalidArgumentException('Selecciona otra red.');
  if($target!==null&&$p['format']==='story'&&!in_array($target,['instagram','facebook'],true))throw new InvalidArgumentException('Story incompatible con el destino.');
  $variantKey=null;
  if($target!==null){
   $q=$db->prepare('SELECT document,revision FROM studio_documents WHERE publication_id=? AND tenant_id=?');$q->execute([$id,$tenant]);$originalDoc=$q->fetch(PDO::FETCH_ASSOC);
   $variantKey=hash('sha256',json_encode([$p['id'],$p['brand_id'],$p['caption'],$p['format'],$p['content_language'],$originalDoc,$assets,$network],JSON_THROW_ON_ERROR));
   $q=$db->prepare("SELECT p.id FROM publication_variants v JOIN publications p ON p.id=v.publication_id AND p.tenant_id=v.tenant_id AND p.brand_id=? WHERE v.tenant_id=? AND v.source_id=? AND v.network=? AND v.source_hash=? AND p.status NOT IN ('trashed','purged')");$q->execute([$p['brand_id'],$tenant,$id,$network,$variantKey]);if($existing=$q->fetchColumn()){$db->commit();return (int)$existing;}
  }
  $caption=$target===null?$p['caption']:studio_network_editorial_caption($network,$p['caption']);
  // Deliberately reset network-specific collaboration, poll, approval and remote delivery metadata.
  $db->prepare("INSERT INTO publications(tenant_id,brand_id,caption,platform,format,content_language,status,social_options) VALUES(?,?,?,?,?,?,'draft','{}')")
     ->execute([$tenant,$p['brand_id'],$caption,$network,$p['format'],$p['content_language']]);
  $new=(int)$db->lastInsertId();$root=asset_root();$assetMap=[];
  foreach($assets as $a){
   if(!preg_match('/^[a-f0-9]{48}$/D',$a['filename'])||!is_file($source=$root.'/'.$a['filename']))throw new InvalidArgumentException('Falta un recurso original; no se ha creado una copia incompleta.');
   $bytes=filesize($source);if(!$bytes||$bytes>50*1024*1024)throw new InvalidArgumentException('Recurso original no válido.');
   $mime=asset_type($source);if($mime!==$a['mime'])throw new InvalidArgumentException('El formato original ha cambiado.');
   asset_require_space($bytes);$name=bin2hex(random_bytes(24));$path=$root.'/'.$name;$written[]=$path;
   if($target!==null&&$mime==='video/mp4'){$bytes=publication_video_variant(studio_config(),$source,$path,$network,$p['format']);}elseif(!copy($source,$path)||filesize($path)!==$bytes||!chmod($path,0600))throw new RuntimeException('No se pudo copiar el recurso.');
   $db->prepare('INSERT INTO publication_assets(publication_id,tenant_id,filename,mime,bytes,position) VALUES(?,?,?,?,?,?)')->execute([$new,$tenant,$name,$mime,$bytes,$a['position']]);$assetMap[(int)$a['id']]=(int)$db->lastInsertId();
  }
  $q=$db->prepare('SELECT document FROM studio_documents WHERE publication_id=? AND tenant_id=?');$q->execute([$id,$tenant]);if($doc=$q->fetchColumn()){
   $document=studio_document(json_decode((string)$doc,true,512,JSON_THROW_ON_ERROR));
   foreach($document['pages'] as &$page)foreach($page['layers'] as &$layer){
    if($layer['type']!=='image'||!empty($layer['resource']))continue;
    $original=(int)$layer['asset'];if(!isset($assetMap[$original]))throw new InvalidArgumentException('Falta una imagen del diseño original. No se ha creado una copia incompleta.');
    $layer['asset']=$assetMap[$original];
   }unset($layer,$page);
   if($target!==null){$kind=$p['format']==='story'?'story':(count($document['pages'])>1?'carousel':'post');$format=studio_proposal_format($kind,$network,$document['format']);$format=match($format){'carousel'=>'portrait','vertical_carousel'=>'story',default=>$format};$document=publication_variant_layout($document,$format);}
   $db->prepare('INSERT INTO studio_documents(publication_id,tenant_id,document,revision) VALUES(?,?,?,1)')->execute([$new,$tenant,json_encode($document,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
  }
  audit($db,$actor,$tenant,'publication.delivery_origin','publication:'.$new,['source'=>$id,'platform'=>$p['platform'],'sources'=>array_slice($sources,0,200)]);
  audit($db,$actor,$tenant,'publication.reuse','publication:'.$new,['source'=>$id,'assets'=>count($assets)]);
  if($target!==null)$db->prepare('INSERT INTO publication_variants(tenant_id,source_id,network,source_hash,publication_id,requires_export) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE publication_id=VALUES(publication_id),requires_export=VALUES(requires_export),export_revision=NULL')->execute([$tenant,$id,$network,$variantKey,$new,!empty($doc)?1:0]);
  $db->commit();return $new;
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();foreach($written as $path)@unlink($path);throw $e;}
}

/** Uniform scale and center editable layers, preserving geometry without stretching. */
function publication_variant_layout(array $doc,string $format):array {
 $from=DESIGN_FORMATS[$doc['format']]??throw new InvalidArgumentException('Formato original no válido');
 $to=DESIGN_FORMATS[$format]??throw new InvalidArgumentException('Formato destino no válido');
 $scale=min($to[0]/$from[0],$to[1]/$from[1]);$dx=($to[0]-$from[0]*$scale)/2;$dy=($to[1]-$from[1]*$scale)/2;
 foreach($doc['pages'] as &$page)foreach($page['layers'] as &$l){$l['x']=$dx+$l['x']*$scale;$l['y']=$dy+$l['y']*$scale;$l['w']=max(1,$l['w']*$scale);$l['h']=max(1,$l['h']*$scale);$l['size']=max(8,min(400,($l['size']??72)*$scale));}unset($l,$page);
 $doc['format']=$format;return studio_document($doc);
}

/** Preserve the complete video and its audio; fit rather than crop subjects or burned-in text. */
function publication_video_variant(array $cfg,string $source,string $path,string $network,string $format):int {
 require_once __DIR__.'/MediaTools.php';
 $probe=$cfg['ffprobe_binary']??'/usr/bin/ffprobe';$ffmpeg=$cfg['ffmpeg_binary']??'/usr/bin/ffmpeg';
 $before=media_streams($probe,$source);$v=$before['video'];$duration=$before['duration'];
 if(!$v||!is_finite($duration)||$duration<=0||$duration>180||$v['width']*$v['height']>16777216)throw new InvalidArgumentException('El vídeo requiere una adaptación manual por duración o resolución.');
 [$w,$h]=($format==='story'||in_array($network,['instagram','tiktok'],true))?[1080,1920]:($v['width']>=$v['height']?[1920,1080]:[1080,1350]);
 asset_require_space(52428800);
 media_ffmpeg($ffmpeg,['-protocol_whitelist','file,pipe','-i',$source,'-map','0:v:0','-map','0:a:0?','-vf',"scale=$w:$h:force_original_aspect_ratio=decrease:force_divisible_by=2,pad=$w:$h:(ow-iw)/2:(oh-ih)/2,setsar=1",'-c:v','libx264','-preset','veryfast','-crf','20','-maxrate','4000k','-bufsize','8000k','-r','30','-pix_fmt','yuv420p','-threads','2','-c:a','aac','-b:a','128k','-movflags','+faststart','-fs','52428800','-f','mp4',$path],180);
 clearstatcache(true,$path);$bytes=filesize($path);$after=media_streams($probe,$path);
 if(!$bytes||$bytes>52428800||asset_type($path)!=='video/mp4'||($after['video']['codec']??'')!=='h264'||$after['video']['width']!==$w||$after['video']['height']!==$h||abs($after['duration']-$duration)>.35||($before['audio']&&!$after['audio'])||!chmod($path,0600))throw new RuntimeException('La adaptación no conserva el vídeo completo.');
 return $bytes;
}
