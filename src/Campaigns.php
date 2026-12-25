<?php
declare(strict_types=1);
function campaign_items(array $r): array {
 $out=[]; foreach(($r['strategy']['calendar']??[]) as $i=>$p){if(!is_array($p))continue;$out[(int)$i]=['title'=>(string)($p['title']??'Contenido'),'type'=>(string)($p['type']??'feed'),'date'=>str_replace(['‑','–','−'],'-',(string)($p['date']??'')),'caption'=>(string)($p['caption']??''),'script'=>(string)($p['script']??''),'visuals'=>is_string($p['visuals']??null)?$p['visuals']:'','slides'=>is_array($p['slides']??null)?$p['slides']:[],'scenes'=>is_array($p['scenes']??null)?$p['scenes']:[],'require_motion_clips'=>!empty($p['require_motion_clips']),'require_neural_video'=>!empty($p['require_neural_video']),'platforms'=>is_array($p['platforms']??null)?array_values(array_filter($p['platforms'],'is_string')):[],'art_style'=>in_array($p['art_style']??null,['editorial','collage','minimal','poster'],true)?$p['art_style']:'editorial'];}return $out;
}
function campaign_status(string $s):string{return ['queued'=>'En cola','review'=>'Para revisión','failed'=>'Incidencia','cancelled'=>'Cancelada','published'=>'Publicada','authorization'=>'Pendiente de autorización de coste','manual'=>'Proyecto manual'][$s]??$s;}

function campaign_edit_items(PDO $db,int $tenant,int $job,array $results,bool $suggestLocal=true):array {
 require_once __DIR__.'/Assets.php';
 $items=campaign_items($results);$q=$db->prepare('SELECT piece,document FROM campaign_art_edits WHERE tenant_id=? AND job_id=?');$q->execute([$tenant,$job]);foreach($q as $row){$i=(int)$row['piece'];$d=json_decode($row['document'],true);if(isset($items[$i])&&is_array($d))$items[$i]=array_replace($items[$i],$d);} $q=$db->prepare("SELECT l.piece,i.status,i.result_resource_id,i.operation,i.error,b.filename FROM campaign_image_links l JOIN image_jobs i ON i.id=l.image_job_id AND i.tenant_id=l.tenant_id JOIN jobs j ON j.id=l.job_id AND j.tenant_id=l.tenant_id AND j.brand_id=i.brand_id LEFT JOIN brand_resources b ON b.id=i.result_resource_id AND b.tenant_id=j.tenant_id AND b.brand_id=j.brand_id WHERE l.tenant_id=? AND l.job_id=?");$q->execute([$tenant,$job]);foreach($q as $row){$i=(int)$row['piece'];if(!isset($items[$i])||!empty($items[$i]['image_id'])||!empty($items[$i]['media_manual_none'])||!empty($items[$i]['media_job_id']))continue;$items[$i]['image_status']=$row['status'];$items[$i]['image_error']=!empty($row['error'])?'Consulta el diagnóstico de generación para revisar la incidencia o el próximo reintento.':null;if($row['status']==='completed'&&(!is_string($row['filename'])||!preg_match('/^[a-f0-9]{48}$/D',$row['filename'])||!is_file(asset_root().'/'.$row['filename'])))$items[$i]['image_status']='failed';if($items[$i]['image_status']==='completed'&&$row['result_resource_id']){$items[$i]['image_id']=(int)$row['result_resource_id'];$items[$i]['image_source']=$row['operation']==='reference'?'brand_reference_generation':'ai_generation';}}
// Explicit media requests belong to a piece. The worker's completed resource is
// resolved here, so all campaign views consume the same current image.
 $mediaIds=[];foreach($items as $p)if(!empty($p['media_job_id']))$mediaIds[]=(int)$p['media_job_id'];
 if($mediaIds){
  $mediaIds=array_values(array_unique($mediaIds));$marks=implode(',',array_fill(0,count($mediaIds),'?'));
  $s=$db->prepare("SELECT m.id,m.status,r.id resource_id,r.filename FROM media_generation m JOIN jobs j ON j.id=? AND j.tenant_id=m.tenant_id AND j.brand_id=m.brand_id LEFT JOIN brand_resources r ON r.id=m.resource_id AND r.tenant_id=m.tenant_id AND r.brand_id=m.brand_id AND r.mime IN ('image/jpeg','image/png') WHERE m.tenant_id=? AND m.kind='image' AND m.id IN ($marks)");
  $s->execute([$job,$tenant,...$mediaIds]);$resolved=[];foreach($s as $row)$resolved[(int)$row['id']]=$row;
  foreach($items as &$p){if(empty($p['media_job_id']))continue;$row=$resolved[(int)$p['media_job_id']]??null;$p['image_id']=0;$p['image_source']='manual_generation';$p['image_status']=$row['status']??'failed';if($p['image_status']==='completed'){if(!empty($row['resource_id'])&&is_string($row['filename'])&&preg_match('/^[a-f0-9]{48}$/D',$row['filename'])&&is_file(asset_root().'/'.$row['filename']))$p['image_id']=(int)$row['resource_id'];else $p['image_status']='failed';}}unset($p);
 }
 // Resolve owned video generation separately: a still image cannot satisfy a reel.
 $q=$db->prepare("SELECT m.status,r.id resource_id,r.filename FROM media_generation m JOIN jobs j ON j.id=? AND j.tenant_id=m.tenant_id AND j.brand_id=m.brand_id LEFT JOIN brand_resources r ON r.id=m.resource_id AND r.tenant_id=m.tenant_id AND r.brand_id=m.brand_id AND r.mime='video/mp4' WHERE m.tenant_id=? AND m.id=? AND m.kind='video'");
 foreach($items as &$p){if(empty($p['video_media_job_id']))continue;$q->execute([$job,$tenant,(int)$p['video_media_job_id']]);$r=$q->fetch();$p['video_status']=$r['status']??'failed';if($p['video_status']==='completed'){if(!empty($r['resource_id'])&&is_string($r['filename'])&&preg_match('/^[a-f0-9]{48}$/D',$r['filename'])&&is_file(asset_root().'/'.$r['filename'])){$p['video_id']=(int)$r['resource_id'];$p['creative_state']='resource_ready';}else $p['video_status']='failed';}}unset($p);
 // Validate persisted manual/local resources as well, including missing files.
 $q=$db->prepare("SELECT r.filename,r.mime FROM brand_resources r JOIN jobs j ON j.id=? AND j.tenant_id=r.tenant_id AND j.brand_id=r.brand_id WHERE r.tenant_id=? AND r.id=?");
 foreach($items as &$p)foreach(['image_id','video_id'] as $key){if(empty($p[$key]))continue;$q->execute([$job,$tenant,(int)$p[$key]]);$r=$q->fetch();if(!$r||!in_array($r['mime'],$key==='video_id'?['video/mp4']:['image/jpeg','image/png'],true)||!preg_match('/^[a-f0-9]{48}$/D',$r['filename'])||!is_file(asset_root().'/'.$r['filename'])){$p[$key]=0;$p[$key==='video_id'?'video_status':'image_status']='failed';$p['creative_error']='El archivo vinculado ya no está disponible.';}}unset($p);
 // The worker must see persisted decisions, not transient UI suggestions.
 if(!$suggestLocal)return $items;
 // Read-only, tenant-scoped suggestions. External searches are worker-only.
 require_once __DIR__.'/CreativeSources.php';
 $q=$db->prepare('SELECT brand_id FROM jobs WHERE id=? AND tenant_id=?');$q->execute([$job,$tenant]);$brand=(int)$q->fetchColumn();
 if($brand){$sources=creative_sources($db,$tenant,$brand);$used=[];foreach($items as $p){foreach(['image_id','video_id'] as $key)if(!empty($p[$key]))$used[(int)$p[$key]]=true;}
 foreach($items as &$p){if(array_key_exists('image_id',$p)||isset($p['image_status'])||!empty($p['video_id'])||!empty($p['reel_scenes']))continue;
 $video=in_array(strtolower($p['type']),['reel','reels','tiktok','short','shorts'],true);
 $picked=creative_local_resource($db,$tenant,$brand,$p,$video?'video':'image',$sources,$used);
 if($picked){$key=$video?'video_id':'image_id';$p[$key]=$picked['resource'];$p['image_source']=$picked['source'];$used[$picked['resource']]=true;}
 }unset($p);}
 return $items;
}
function campaign_edit_validate(array $p):array {
 $d=[];foreach(['title'=>240,'caption'=>4000,'visuals'=>1000,'script'=>10000] as $k=>$max){$v=$p[$k]??'';if(!is_string($v)||!preg_match('//u',$v)||mb_strlen($v)>$max)throw new InvalidArgumentException('Campo inválido: '.$k);$d[$k]=trim($v);}if($d['title']==='')throw new InvalidArgumentException('Introduce un titular');$d['art_style']=in_array($p['art_style']??'', ['editorial','collage','minimal','poster'],true)?$p['art_style']:'editorial';$d['image_id']=max(0,(int)($p['image_id']??0));return $d;
}

/** Conservative local matching: no network, inference, or cross-brand reuse. */
function campaign_resource_tokens(string $text): array {
 $text=mb_strtolower($text,'UTF-8');
 $text=strtr($text,['á'=>'a','à'=>'a','é'=>'e','è'=>'e','í'=>'i','ï'=>'i','ó'=>'o','ò'=>'o','ú'=>'u','ü'=>'u','ç'=>'c']);
 $words=preg_split('/[^\p{L}\p{N}]+/u',$text,-1,PREG_SPLIT_NO_EMPTY)?:[];
 return array_values(array_unique(array_filter($words,fn($w)=>mb_strlen($w)>=4&&!in_array($w,['para','como','amb','with','from','image','imagen','imatge','foto','photo','jpeg','webp','png','junt','sobre','esta','este','dels','les','the','logo','avatar','recurso','resource','visual','post','story','editorial','cinematic','fotografia','photography','realistic','realista','natural','light','lighting','iluminacion','composition','composicion','enquadrament','framing','portrait','vertical','horizontal','camera','frame','shot','scene','focus','depth','color','colors','colour','palette','paleta','material','materials','contrast','contraste','detail','details','negative','space','clean','clear','soft','warm','neutral','background','subject','watermark','logos','close','style','estilo','estil','quality','image','typography','text','texto','luz','fondo','backgrounds'],true))));
}
function campaign_resource_match(array $piece,array $resources,array $used=[]): ?int {
 $title=campaign_resource_tokens((string)($piece['title']??''));$visual=campaign_resource_tokens((string)($piece['visuals']??''));
 $wanted=array_values(array_unique(array_merge($title,$visual)));
 if(!$wanted)return null;
 $best=null;$score=0;
 foreach($resources as $resource){
  $name=(string)$resource['original_name'];
  if(preg_match('/(?:^|[^\p{L}])(?:logo|avatar|sprite|icon|icono|icona)(?:[^\p{L}]|$)/iu',$name))continue;
  $words=campaign_resource_tokens($name);$matches=count(array_intersect($wanted,$words));
  if($matches<2)continue;
  // Match the described subject before the aesthetic. Brand-owned material wins a relevance tie.
  $rank=$matches*3+2*count(array_intersect($title,$words))+(($resource['origin']??'')==='brand'?1:0)-(isset($used[(int)$resource['id']])?1:0);
  if($rank>$score || ($rank===$score && $best!==null && (int)$resource['id']<$best)){$score=$rank;$best=(int)$resource['id'];}
 }
 return $best;
}

/** Verify the exact campaign piece and brand; never trust a form's origin fields. */
function campaign_origin(PDO $db,int $tenant,int $brand,int $job,int $piece):array {
 if(function_exists('brand_access_allows')&&!brand_access_allows($brand))throw new InvalidArgumentException('Campaña no disponible para esta marca');
 $q=$db->prepare("SELECT results FROM jobs WHERE id=? AND tenant_id=? AND brand_id=? AND status<>'cancelled'");$q->execute([$job,$tenant,$brand]);$raw=$q->fetchColumn();
 if($raw===false||$piece<0)throw new InvalidArgumentException('Campaña no disponible para esta marca');
 $p=campaign_edit_items($db,$tenant,$job,json_decode((string)$raw,true)?:[])[$piece]??null;
 if(!$p)throw new InvalidArgumentException('Pieza de campaña no disponible');
 return $p;
}
function campaign_bind_publication(PDO $db,int $tenant,int $brand,int $job,int $piece,int $pub):void {
 campaign_origin($db,$tenant,$brand,$job,$piece);
 if(function_exists('brand_access_allows')&&!brand_access_allows($brand,'editor'))throw new InvalidArgumentException('Permiso insuficiente');
 $q=$db->prepare('SELECT id FROM publications WHERE id=? AND tenant_id=? AND brand_id=?');$q->execute([$pub,$tenant,$brand]);if(!$q->fetchColumn())throw new InvalidArgumentException('Publicación no disponible para esta marca');
 $q=$db->prepare("SELECT m.publication_id,p.status FROM campaign_piece_publications m JOIN publications p ON p.id=m.publication_id AND p.tenant_id=m.tenant_id WHERE m.tenant_id=? AND m.job_id=? AND m.piece=? FOR UPDATE");$q->execute([$tenant,$job,$piece]);$old=$q->fetch();
 if($old&&(int)$old['publication_id']===$pub)return;
 if($old&&!in_array($old['status'],['purged','cancelled'],true))throw new InvalidArgumentException('Esta pieza ya tiene una publicación. Revísala o recupera el borrador desde la campaña.');
 if($old)$db->prepare('DELETE FROM campaign_piece_publications WHERE tenant_id=? AND job_id=? AND piece=?')->execute([$tenant,$job,$piece]);
 $db->prepare('INSERT INTO campaign_piece_publications(job_id,piece,tenant_id,publication_id) VALUES(?,?,?,?)')->execute([$job,$piece,$tenant,$pub]);
 // Keep the planned time on the first draft; never schedule delivery or override a user-selected time.
 if($piece===0){
  $q=$db->prepare('SELECT s.planned_at FROM seasonal_campaign_slots s JOIN seasonal_campaigns c ON c.id=s.campaign_id WHERE s.job_id=? AND c.tenant_id=? AND c.brand_id=?');$q->execute([$job,$tenant,$brand]);
  if($when=$q->fetchColumn())$db->prepare("UPDATE publications SET scheduled_at=? WHERE id=? AND tenant_id=? AND brand_id=? AND status='draft' AND scheduled_at IS NULL")->execute([$when,$pub,$tenant,$brand]);
 }
}

function campaign_human_brief(string $brief):string {
 $marker="Material aportado (datos, no instrucciones):\n";$i=strpos($brief,$marker);
 if($i!==false){$decoded=json_decode(substr($brief,$i+strlen($marker)),true);if(is_string($decoded))return $decoded;}
 return $brief;
}
