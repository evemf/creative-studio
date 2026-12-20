<?php
declare(strict_types=1);
require_once __DIR__.'/StarterLibrary.php';
require_once __DIR__.'/LicenseRegistry.php';
require_once __DIR__.'/Campaigns.php';
require_once __DIR__.'/LibraryIntelligence.php';
require_once __DIR__.'/BrandEditorialFit.php';

/** Only operator-curated, generic images enter the platform-wide collection. */
function reusable_background_categories():array {
 return ['ambient'=>'Ambientaciones','banners'=>'Carteles y superficies','no_bg'=>'Elementos transparentes','people'=>'Personas y emociones','romantic'=>'Escenas románticas','seasonal'=>'Estaciones del año','seasonal_campains'=>'Navidad y Reyes','sequence'=>'Secuencias y procesos','video'=>'Vídeos neutros','other'=>'Otros fondos'];
}
function reusable_background_rows(PDO $db):array {
 $q=$db->query("SELECT * FROM starter_assets WHERE concept='chatgpt-background' AND role='background' AND status='accepted' AND mime IN ('image/png','image/jpeg','video/mp4') ORDER BY id DESC");
 return array_values(array_filter($q->fetchAll(PDO::FETCH_ASSOC),static function(array $r):bool{
  return reusable_background_state($r)==='available';
 }));
}
function reusable_background_import_pack(PDO $db,string $directory):array {
 $root=realpath($directory);if(!$root||!is_dir($root))throw new InvalidArgumentException('Directorio no disponible.');
 $manifest=$root.'/manifest.json';if(!is_file($manifest)||filesize($manifest)>1000000)throw new InvalidArgumentException('Manifiesto no válido.');
 $rows=json_decode(file_get_contents($manifest),true,32,JSON_THROW_ON_ERROR);
 if(!is_array($rows)||!array_is_list($rows)||!$rows||count($rows)>200)throw new InvalidArgumentException('Paquete no válido.');
 $validated=[];
 foreach($rows as $ri=>$r){
  if(function_exists('shared_upload_progress'))shared_upload_progress('validate',(int)$ri,count($rows));
  if(!is_array($r)||!in_array($r['origin']??'',['chatgpt-generated','operator-upload'],true)||($r['scope']??'')!=='shared-candidate'||($r['role']??'')!=='background')throw new InvalidArgumentException('Solo fondos genéricos originales.');
  $rel=$r['path']??'';if(!is_string($rel)||!preg_match('~^backgrounds/[a-z0-9/_-]+\.(png|jpg|jpeg|mp4)$~D',$rel)||str_contains($rel,'..'))throw new InvalidArgumentException('Ruta no válida.');
  $path=realpath($root.'/'.$rel);if(!$path||!str_starts_with($path,$root.DIRECTORY_SEPARATOR)||!is_file($path)||filesize($path)>50000000)throw new InvalidArgumentException('Archivo no válido.');
  $sha=hash_file('sha256',$path);if(!is_string($r['sha256']??null)||!hash_equals($r['sha256'],$sha))throw new InvalidArgumentException('Huella incorrecta.');
  $dim=reusable_media_dimensions($path);if($dim[0]!==($r['width']??null)||$dim[1]!==($r['height']??null))throw new InvalidArgumentException('Dimensiones no válidas.');
  $title=$r['title']??'';$tags=$r['tags']??[];if(!is_string($title)||trim($title)===''||mb_strlen($title)>160||!is_array($tags)||count($tags)>30)throw new InvalidArgumentException('Metadatos no válidos.');
  foreach($tags as $tag)if(!is_string($tag)||mb_strlen($tag)>60)throw new InvalidArgumentException('Etiqueta no válida.');
  $category=$r['category']??'other';if(!is_string($category)||!isset(reusable_background_categories()[$category]))throw new InvalidArgumentException('Categoría no válida.');
  $transparent=$r['transparent']??false;if(!is_bool($transparent)||($transparent&&$dim['mime']!=='image/png'))throw new InvalidArgumentException('Transparencia no válida.');
  $usage=$dim['mime']==='video/mp4'?['background','clip','reference']:($transparent?['decoration','reference','overlay']:['background','decoration','reference']);
  $validated[]=[$path,$sha,$title,$tags,$category,$transparent,$usage,$r['origin'],$dim];
 }
 if(!$db->query("SELECT GET_LOCK('studio_reusable_backgrounds',10)")->fetchColumn())throw new RuntimeException('Importación en curso.');
 try{$out=[];foreach($validated as $vi=>[$path,$sha,$title,$tags,$category,$transparent,$usage,$origin,$dim]){
  if(function_exists('shared_upload_progress'))shared_upload_progress('store',(int)$vi,count($validated));
  $q=$db->prepare('SELECT id,concept,role,status,filename FROM starter_assets WHERE sha256=?');$q->execute([$sha]);$existing=$q->fetch(PDO::FETCH_ASSOC);
  if($existing){
   if($existing['concept']!=='chatgpt-background'||$existing['role']!=='background'||$existing['status']!=='accepted')throw new RuntimeException('Duplicado fuera de la colección aprobada.');
   $dest=starter_library_path($existing);
   if(!is_file($dest))reusable_background_restore($path,$dest,$sha);
   if(!is_file($dest)||is_link($dest)||!hash_equals($sha,hash_file('sha256',$dest)))throw new RuntimeException('El original existente no coincide con su huella. Revisión manual necesaria.');
   $out[]=(int)$existing['id'];continue;
  }
  asset_require_space(filesize($path));$bytes=file_get_contents($path);if(!is_string($bytes)||!hash_equals($sha,hash('sha256',$bytes)))throw new RuntimeException('Archivo cambiado.');
  $out[]=starter_library_store($db,'chatgpt-background','background',1,$bytes,['width'=>$dim[0],'height'=>$dim[1],'duration_ms'=>$dim['duration_ms']??0,'engine'=>$origin==='chatgpt-generated'?'ChatGPT':'Importación de operador','model'=>'','license'=>'Uso autorizado por operador, sujeto a derechos de terceros','provenance'=>['origin'=>$origin,'scope'=>'shared-approved','ai_generated'=>$origin==='chatgpt-generated','display_title'=>$title,'semantic_key'=>reusable_semantic_key($title,$category,$sha),'tags'=>$tags,'category'=>$category,'transparent'=>$transparent,'usage'=>$usage,'rights_review_required'=>true]]);
 }return $out;}finally{$db->query("SELECT RELEASE_LOCK('studio_reusable_backgrounds')");}
}
/** Rank shared originals by subject, multilingual concepts, and crop fit. No external requests. */
function reusable_background_rank(array $rows,array $piece,string $kind='image',int $w=1080,int $h=1350,array $excludedIds=[],array $brandExclusions=[],array $brandSemantic=[]):array {
 if(!in_array($kind,['image','video'],true)||min($w,$h)<1)return [];
 $query=implode(' ',array_filter([$piece['title']??'', $piece['visuals']??'', $piece['topic']??''],'is_string'));
 $noise=['editorial','cinematic','photography','realistic','natural','light','lighting','composition','vertical','portrait','frame','framing','shot','scene','style','color','colors','colour','text','background','subject','clear','focus','high','quality','image','photo','visual','camera','motion','contrast','details','detail','space','safe','focal','watermark','logo','logos','close','foreground','depth','bold','palette','intentional','design','material','materials','backgrounds','without','with','no','avoid','texture','textures','render'];
 $words=array_values(array_diff(array_filter(explode(' ',library_fold($query)),static fn($v)=>!library_noise_word($v)),$noise));
 $concepts=library_concepts_in(implode(' ',$words));$ranked=[];
 foreach($rows as $r){
  $id=(int)$r['id'];$p=json_decode((string)($r['provenance']??''),true)?:[];
  if(isset($excludedIds[$id])||($r['status']??'')!=='accepted'||($p['scope']??'')!=='shared-approved'||studio_license_state($r['license']??null)==='blocked'||!empty($p['transparent'])||($p['category']??'')==='sequence'||($kind==='video')!==($r['mime']==='video/mp4'))continue;
  if($kind==='image'&&!in_array($r['mime'],['image/png','image/jpeg'],true))continue;
  $rw=(int)($r['width']??0);$rh=(int)($r['height']??0);if(min($rw,$rh)<480)continue;
  $crop=min(($rw/$rh)/($w/$h),($w/$h)/($rw/$rh));if($crop<.48)continue;
  $profile=library_profile($r);
  if(in_array($profile['archetype'],['cutout','sign'],true))continue;
  // An abstract backdrop clip (gradient, texture, neutral background) is made to carry text; as reel footage
  // with no text over it, it shows nothing about the subject. Typographic motion carries the message instead.
  if($kind==='video'&&preg_match('/\b(degradad[oa]|degradat|gradient|textur[ae]s?|abstract[eo]?|abstracte|fons neutre|fondo neutro|neutral background|bokeh)\b/u',library_fold($profile['index'])))continue;
  $matches=array_intersect($concepts,array_keys($profile['concepts']));
  $literal=array_values(array_unique(array_intersect($words,explode(' ',library_fold($profile['index'])))));
  if(!$matches&&count($literal)<2)continue;
  if(brand_editorial_exclusions(['exclusions'=>$brandExclusions],['title'=>$profile['title'],'description'=>$profile['index']]))continue;
  // Declared brand keywords break ties between resources that already fit the piece; they never admit an unrelated one.
  $brandFit=0.0;if($brandSemantic&&function_exists('brand_semantic_relevance')){$rel=brand_semantic_relevance($brandSemantic,$profile['title'].' '.$profile['index']);if($rel['avoided'])continue;$brandFit=3*max(0.0,$rel['score']);}
  $ranked[]=['id'=>$id,'score'=>count($matches)*6+count($literal)*2+2*$crop+($profile['analyzed']?1:0)+$brandFit,'brand_fit'=>round($brandFit,2),'row'=>$r,'concepts'=>array_values($matches)];
 }
 usort($ranked,static fn($a,$b)=>($b['score']<=>$a['score'])?:($a['id']<=>$b['id']));
 return $ranked;
}
function reusable_background_pick(PDO $db,int $tenant,int $brand,int $actor,array $piece,string $kind='image',int $w=1080,int $h=1350,array $used=[]):?array {
 $excluded=[];if($used){
  $q=$db->prepare("SELECT id,source_ref FROM brand_resources WHERE tenant_id=? AND brand_id=? AND source_provider='starter'");
  $q->execute([$tenant,$brand]);
  foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r)if(isset($used[(int)$r['id']])&&preg_match('/^starter:(\\d+)$/D',(string)$r['source_ref'],$match))$excluded[(int)$match[1]]=true;
 }
 $profile=brand_profile($db,$tenant,$brand);require_once __DIR__.'/BrandSemantics.php';
 foreach(array_slice(reusable_background_rank(reusable_background_rows($db),$piece,$kind,$w,$h,$excluded,$profile['editorial_exclusions']??[],brand_semantic($profile)),0,5) as $candidate){
  try{$resource=starter_library_import($db,$tenant,$brand,$candidate['id'],$actor);if(isset($used[$resource]))continue;
   return ['resource'=>$resource,'source'=>'library','origin'=>'starter','global_asset'=>$candidate['id'],'review_required'=>true,'mime'=>$candidate['row']['mime'],'match_score'=>$candidate['score']];
  }catch(InvalidArgumentException|RuntimeException $e){if($e instanceof PDOException)throw $e;error_log('Shared original skipped: '.get_class($e));}
 }
 return null;
}
function reusable_background_manifest(PDO $db,string $query,int $limit=8):array {
 $profiles=[];$byId=[];foreach(reusable_background_rows($db) as $r){$id=(int)$r['id'];$profiles[$id]=library_profile($r);$byId[$id]=$r;}
 $out=[];foreach(library_search_scores($profiles,$query) as $id=>$score){if($score<3.0)continue;$p=$profiles[$id];$r=$byId[$id];
  $out[]=['title'=>mb_substr($p['title'],0,160),'mime'=>$r['mime'],'category'=>$p['category'],'archetype'=>$p['archetype'],'concepts'=>array_keys($p['concepts']),'description'=>mb_substr((string)($p['semantic']['description']??''),0,300),'evidence'=>$p['analyzed']?'vision_metadata':'metadata_only'];
  if(count($out)>=max(1,min(12,$limit)))break;
 }return $out;
}

function reusable_semantic_key(string $title,string $category,string $sha):string {
 $slug=trim(preg_replace('/[^a-z0-9]+/','-',strtolower(iconv('UTF-8','ASCII//TRANSLIT//IGNORE',$title)?:''))??'','-');
 return $category.'/'.substr($slug?:'recurso',0,90).'-'.substr($sha,0,12);
}
function reusable_media_dimensions(string $path):array {
 $mime=(new finfo(FILEINFO_MIME_TYPE))->file($path);
 if($mime==='video/mp4'){
  require_once __DIR__.'/MediaTools.php';
  try{$data=media_streams('/usr/bin/ffprobe',$path);}catch(RuntimeException $e){throw new InvalidArgumentException('No se pudo analizar el MP4. Comprueba que contiene vídeo y que no está dañado.');}
  $v=$data['video']??[];$duration=(float)$data['duration'];
  if(!$v||!is_finite($duration)||$duration<=0||$duration>300)throw new InvalidArgumentException('Vídeo inválido o superior a 5 minutos.');
  $dim=[(int)($v['width']??0),(int)($v['height']??0),'mime'=>$mime,'duration_ms'=>(int)round($duration*1000)];
 }else{
  $dim=@getimagesize($path);
  if(!$dim||!in_array($mime,['image/png','image/jpeg'],true)||$dim['mime']!==$mime)throw new InvalidArgumentException('Formato no admitido.');
 }
 if(min($dim[0],$dim[1])<256||$dim[0]*$dim[1]>20000000)throw new InvalidArgumentException('Dimensiones no válidas.');
 return $dim;
}

/** Repair an absent, previously accepted original only from an exact, re-uploaded copy.
 * The existing database id and every proposal reference are preserved; never overwrite another file.
 */
function reusable_background_restore(string $source,string $dest,string $sha):void {
 if(!preg_match('/^[a-f0-9]{64}$/D',$sha)||dirname($dest)!==starter_library_root()||!str_starts_with(basename($dest),$sha.'.')||is_link($dest)||file_exists($dest))throw new RuntimeException('Destino de recuperación no válido.');
 $root=starter_library_root();if(is_link($root)||(!is_dir($root)&&!mkdir($root,0700,true)))throw new RuntimeException('Almacenamiento no disponible.');
 $size=filesize($source);if(!$size||$size>50000000)throw new RuntimeException('Original no válido.');
 asset_require_space($size);
 $tmp=tempnam($root,'restore-');if($tmp===false)throw new RuntimeException('No se pudo preparar la recuperación.');
 try{
  if(dirname($tmp)!==$root||!copy($source,$tmp)||filesize($tmp)!==$size||!hash_equals($sha,hash_file('sha256',$tmp))||!chmod($tmp,0640)||!link($tmp,$dest))throw new RuntimeException('No se pudo recuperar el original.');
 }finally{if(is_file($tmp))unlink($tmp);}
}

/** Read-only inventory of why a registered original is or is not selectable. */
function reusable_background_state(array $r):string {
 $p=json_decode((string)$r['provenance'],true)?:[];
 if(($r['status']??'')!=='accepted')return 'inactive';
 if(!in_array($r['mime']??'',['image/png','image/jpeg','video/mp4'],true))return 'excluded';
 if(!in_array($p['origin']??'',['chatgpt-generated','operator-upload','catalogue-generated'],true)||($p['scope']??'')!=='shared-approved'||studio_license_state($r['license']??'')==='blocked')return 'excluded';
 try{$path=starter_library_path($r);}catch(RuntimeException $e){return 'missing';}
 return !is_link($path)&&is_file($path)&&filesize($path)===(int)$r['bytes']?'available':'missing';
}
function reusable_background_inventory(PDO $db):array {
 $counts=['registered'=>0,'available'=>0,'missing'=>0,'excluded'=>0,'inactive'=>0];
 foreach($db->query("SELECT * FROM starter_assets WHERE concept='chatgpt-background' AND role='background'")->fetchAll(PDO::FETCH_ASSOC) as $r){
  $counts['registered']++;$counts[reusable_background_state($r)]++;
 }
 return $counts;
}
