<?php
declare(strict_types=1);
require_once __DIR__.'/StarterLibrary.php';
require_once __DIR__.'/StarterProposals.php';
require_once __DIR__.'/AutoProposals.php';
require_once __DIR__.'/DeliveryStudio.php';
require_once __DIR__.'/LicenseRegistry.php';

/** Only accepted, complete catalogue files may become a brand's draft. */
function catalogue_complete_pages(array $rows,string $kind):array {
 if(!$rows||count($rows)>10)throw new InvalidArgumentException('La propuesta no tiene todos sus archivos disponibles.');
 if($kind==='carousel'&&count($rows)<2)throw new InvalidArgumentException('El carrusel todavía no está completo.');
 if($kind!=='carousel'&&count($rows)!==1)throw new InvalidArgumentException('La propuesta tiene archivos ambiguos.');
 foreach(array_values($rows) as $i=>$r){
  if((int)$r['page']!==$i||!in_array($r['mime'],match($kind){'reel'=>['video/mp4'],'story'=>['image/png','image/jpeg','video/mp4'],default=>['image/png','image/jpeg']},true))throw new InvalidArgumentException('La secuencia de archivos no es válida.');
 }
 return array_values($rows);
}
function catalogue_draft_source(PDO $db,int $tenant,string $source,string $id):array {
 if($source==='starter'){
  $catalogue=starter_library_catalog($db);
  if(isset($catalogue[$id])){
   $c=$catalogue[$id];$entry=null;
   foreach(starter_library_entries($db,$tenant) as $e)if($e['id']===$id){$entry=$e;break;}
   if(!$entry)throw new InvalidArgumentException('La propuesta aún no tiene recursos terminados.');
   // Use exactly the accepted variant displayed by the gallery.
   $q=$db->prepare("SELECT variant FROM starter_assets WHERE id=? AND concept=? AND status='accepted'");
   $q->execute([(int)substr($entry['preview'],strlen('starter-asset.php?id=')),$id]);$v=$q->fetchColumn();
   if($v===false)throw new InvalidArgumentException('La muestra ha cambiado. Recarga la galería.');
   $rows=array_values(array_filter(starter_library_assets($db,$id,$c['kind']==='reel'?'video':'composite'),fn($a)=>(int)$a['variant']===(int)$v));
   $editable=null;$files=[];foreach(catalogue_complete_pages($rows,$c['kind']) as $r){
    if(str_starts_with($id,'lib-')&&$editable===null){$meta=json_decode((string)($r['provenance']??''),true)?:[];$editable=$meta['document']??null;}
    $files[]=['path'=>starter_library_path($r),'mime'=>$r['mime'],'hash'=>$r['sha256'],'license'=>$r['license'],'provenance'=>['starter_asset'=>(int)$r['id'],'ai_generated'=>true,'engine'=>$r['engine'],'rights_review_required'=>true]];
   }
   $caption=implode("\n\n",array_filter([$c['headline']??$c['title'],$c['body']??implode(' · ',$c['lines']??[]),!empty($c['points'])?'· '.implode("\n· ",$c['points']):'',$c['cta']??'']));
   return ['kind'=>studio_proposal_kind($c['kind'],$c['platform']),'title'=>$c['title'],'caption'=>$caption,'files'=>$files,'editable_document'=>$editable];
  }
  $p=starter_proposal($id);
  if($p['kind']!=='reel'||!preg_match('/^[a-z0-9-]+$/D',$id)||!is_file($path=dirname(__DIR__).'/public/starter-media/'.$id.'.mp4'))throw new InvalidArgumentException('Esta idea debe completarse antes de preparar la publicación.');
  return ['kind'=>'reel','title'=>$p['title'],'caption'=>$p['caption'],'files'=>[['path'=>$path,'mime'=>'video/mp4','hash'=>hash_file('sha256',$path),'license'=>'Composición original de Studio','provenance'=>['ai_generated'=>false,'engine'=>'FFmpeg','rights_review_required'=>true]]]];
 }
 if($source==='shared_neural'){
  $r=shared_proposal_rows($db,(int)$id)[0]??null;
  if(!$r||!preg_match('/^[a-f0-9]{48}$/D',$r['filename']))throw new InvalidArgumentException('Muestra compartida no disponible.');
  // Resolve only the resource explicitly approved for the shared catalogue.
  $q=$db->prepare('SELECT r.* FROM production_items i JOIN brand_resources r ON r.id=i.result_resource_id AND r.tenant_id=i.tenant_id AND r.brand_id=i.brand_id WHERE i.id=? AND r.filename=?');$q->execute([(int)$id,$r['filename']]);$resource=$q->fetch();
  if(!$resource)throw new InvalidArgumentException('Recurso compartido no disponible.');
  $rights=studio_license_resource($resource);studio_license_assert_sources([$rights]);$spec=json_decode($r['spec'],true)?:[];
  $copy=shared_proposal_copy($spec,(string)$r['topic']);$kind=in_array($r['kind'],['story_image','story_video'],true)?'story':($r['mime']==='video/mp4'?'reel':'post');
  // Still pieces keep their unflattened original so the brand copy stays layered and editable.
  $original=null;$prov=json_decode((string)($resource['provenance']??''),true)?:[];
  if($r['mime']!=='video/mp4'&&($oid=(int)($prov['image_resource']??0))>0){
   $q=$db->prepare("SELECT * FROM brand_resources WHERE id=? AND tenant_id=? AND brand_id=? AND mime IN ('image/jpeg','image/png')");$q->execute([$oid,(int)$resource['tenant_id'],(int)$resource['brand_id']]);
   if(($o=$q->fetch(PDO::FETCH_ASSOC))&&preg_match('/^[a-f0-9]{48}$/D',(string)$o['filename'])&&is_file(asset_root().'/'.$o['filename'])){studio_license_assert_sources([studio_license_resource($o)]);
    $hook=trim((string)($prov['visual_hook']??$spec['visual_hook']??''));
    $original=['resource'=>$o,'license'=>$rights['license'],'hook'=>$hook,'body'=>(string)($prov['screen_body']??$spec['screen_body']??''),'layout'=>(string)($spec['editorial_layout']??'lower'),'meme'=>is_array($prov['meme_caption']??null)?$prov['meme_caption']:null];}
  }
  return ['kind'=>studio_proposal_kind($kind,$r['platform'],$r['mime']),'title'=>$copy['title'],'caption'=>$copy['caption'],'shared_original'=>$original,'files'=>[['path'=>asset_root().'/'.$r['filename'],'mime'=>$r['mime'],'hash'=>$r['result_sha256'],'license'=>$rights['license'],'provenance'=>['ai_generated'=>true,'shared_item'=>(int)$id,'rights_review_required'=>true]]]];
 }
 throw new InvalidArgumentException('Origen no válido.');
}
/** Create an independent draft, never queue or publish. All files remain private to the selected brand. */
function catalogue_prepare_draft(PDO $db,int $tenant,int $brand,int $actor,string $source,string $id,string $network,?string $captionOverride=null):int {
 require_once __DIR__.'/WorkspaceScope.php';require_once __DIR__.'/BrandAccess.php';
 if(!brand_access_allows($brand,'editor'))throw new InvalidArgumentException('No tienes permiso para crear contenido de esta marca.');
 $q=$db->prepare('SELECT b.name FROM brands b JOIN tenants t ON t.id=b.tenant_id AND t.active=1 WHERE b.id=? AND b.tenant_id=? AND '.workspace_public_brand_sql('b'));$q->execute([$brand,$tenant]);$brandName=$q->fetchColumn();if($brandName===false)throw new InvalidArgumentException('Selecciona una marca de tu espacio.');
 if($source==='saved'){require_once __DIR__.'/SavedProposals.php';$p=saved_proposal_draft_source($db,$tenant,(int)$id,$brand);}elseif($source==='item'){require_once __DIR__.'/SavedProposals.php';$p=saved_proposal_source($db,$tenant,$brand,$source,$id);}else{$p=catalogue_draft_source($db,$tenant,$source,$id);}studio_proposal_target($p['kind'],$network);
 $files=array_values($p['files']);foreach($files as $i=>&$file){$file['page']??=$i;}unset($file);$p['files']=catalogue_complete_pages($files,$p['kind']);
 if($captionOverride!==null&&(!preg_match('//u',$captionOverride)||mb_strlen($captionOverride)>studio_network_caption_limit($network)))throw new InvalidArgumentException('Revisa la longitud del texto de publicación.');
 require_once __DIR__.'/BrandKit.php';$currentKit=brand_kit($db,$tenant,$brand);$profile=brand_profile($db,$tenant,$brand);$accountNames=array_values(array_unique(array_column(array_filter($profile['accounts']??[],static fn($account)=>($account['platform']??null)===$network),'name')));$key=hash('sha256',json_encode([$source,$id,$network,$brand,$brandName,$currentKit,$accountNames,array_column($p['files'],'hash'),$captionOverride],JSON_THROW_ON_ERROR));$written=[];
 // Import only approved shared originals, before the draft transaction.
 $editable=$p['editable_document']??null;
 $destinationDoc=null;
 if($source==='starter'&&str_starts_with($id,'lib-')&&$p['kind']!=='reel'){require_once __DIR__.'/LibraryEditorial.php';$destinationDoc=library_editorial_destination($db,$id,$network);$editable=$destinationDoc;}
 if(is_array($editable)){
  $editable=studio_document($editable);$map=[];
  foreach($editable['pages'] as &$page)foreach($page['layers'] as &$layer){if($layer['type']!=='image')continue;$original=(int)$layer['resource'];
   $check=$db->prepare("SELECT id FROM starter_assets WHERE id=? AND status='accepted' AND ((concept='chatgpt-background' AND role='background') OR (concept='library-derived' AND role IN ('cutout','segment')))");$check->execute([$original]);if(!$check->fetchColumn())throw new InvalidArgumentException('Original compartido no disponible.');
   $map[$original]??=starter_library_import($db,$tenant,$brand,$original,$actor);$layer['resource']=$map[$original];$layer['asset']=0;
  }unset($page,$layer);
  // Brand identity on the client's own copy: colours, fonts and logo, kept only if quality holds.
  $brandResolve=null;
  if($destinationDoc!==null){require_once __DIR__.'/BrandKit.php';$brandResolve=design_media_resolver($db,$tenant,$brand);$branded=library_editorial_brand($editable,brand_kit($db,$tenant,$brand)+['name'=>$brandName],$brandResolve);if($branded!==null){$editable=$branded;$destinationDoc=$branded;}else{$destinationDoc=$editable;}}
 }
 $db->beginTransaction();
 try{
  $q=$db->prepare('SELECT id FROM tenants WHERE id=? AND active=1 FOR UPDATE');$q->execute([$tenant]);if(!$q->fetchColumn())throw new InvalidArgumentException('Espacio no disponible');
  $q=$db->prepare("SELECT p.id FROM audit_log a JOIN publications p ON a.target=CONCAT('publication:',p.id) AND p.tenant_id=a.tenant_id WHERE a.tenant_id=? AND p.brand_id=? AND p.platform=? AND p.status='draft' AND a.action='catalogue.prepare' AND JSON_UNQUOTE(JSON_EXTRACT(a.detail,'$.key'))=? ORDER BY p.id DESC LIMIT 1");$q->execute([$tenant,$brand,$network,$key]);if($existing=$q->fetchColumn()){$db->commit();return (int)$existing;}
  $caption=$captionOverride??studio_network_editorial_caption($network,(string)$p['caption']);
  $originalSources=[];
  $db->prepare("INSERT INTO publications(tenant_id,brand_id,caption,platform,format,status) VALUES(?,?,?,?,?,'draft')")->execute([$tenant,$brand,$caption,$network,$p['kind']==='story'?'story':'feed']);$pub=(int)$db->lastInsertId();
  if(!empty($p['shared_original'])&&count($p['files'])===1){
   [$editable,$destinationDoc,$brandResolve]=catalogue_shared_document($db,$tenant,$brand,$actor,$brandName,$p['shared_original'],$network,$p['kind'],$written);
  }
  if($destinationDoc===null&&in_array($source,['item','saved'],true)&&count($p['files'])===1&&!empty($p['files'][0]['provenance']['composition']))[$destinationDoc,$brandResolve]=catalogue_composition_destination($db,$tenant,$brand,$p['files'][0],$network,$p['kind'])??[null,null];
  foreach($p['files'] as $i=>$f){
   if(studio_license_state($f['license'])==='blocked')throw new InvalidArgumentException('Licencia no compatible.');
   $from=$f['path'];if(!is_file($from)||!is_string($f['hash'])||!hash_equals($f['hash'],hash_file('sha256',$from))||asset_type($from)!==$f['mime'])throw new InvalidArgumentException('No se pudo verificar el archivo original.');
   $size=filesize($from);if(!$size||$size>50*1024*1024)throw new InvalidArgumentException('El archivo supera el límite.');
   asset_require_space($size);$name=bin2hex(random_bytes(24));$to=asset_root().'/'.$name;$written[]=$to;
   if($destinationDoc!==null){$renderer=new DesignRenderer($brandResolve);$bytes=$renderer->encode($renderer->page($destinationDoc,$i,null,2),'jpeg',90);if(file_put_contents($to,$bytes)!==strlen($bytes))throw new RuntimeException('No se pudo exportar la composición de destino.');$adapted=true;}else{$adapted=delivery_copy_asset($from,$to,$f['mime'],$network,$p['kind']);}$size=filesize($to);
   if(!$size||$size>50*1024*1024||asset_type($to)!==$f['mime']||!chmod($to,0600))throw new RuntimeException('No se pudo preparar el archivo.');
   $prov=$f['provenance']+['catalogue_source'=>$source,'catalogue_id'=>$id,'original_sha256'=>$f['hash'],'reframed'=>$adapted];
   foreach(['source_rights','sources'] as $k){$rights=$prov[$k]??[];if(isset($rights['id']))$rights=[$rights];foreach($rights as $right)if(is_array($right)&&isset($right['id'],$right['name'],$right['license'],$right['state']))$originalSources[(int)$right['id']]=$right;}studio_license_assert_sources($originalSources);
   $ext=match($f['mime']){'video/mp4'=>'.mp4','image/png'=>'.png',default=>'.jpg'};
   $db->prepare('INSERT INTO brand_resources(tenant_id,brand_id,filename,original_name,mime,bytes,provenance,source_provider,source_license,source_author) VALUES(?,?,?,?,?,?,?,?,?,?)')->execute([$tenant,$brand,$name,mb_substr($p['title'],0,150).' · '.($i+1).$ext,$f['mime'],$size,json_encode($prov,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$source==='starter'?'starter':'catalogue',$f['license'],(string)($prov['source_rights']['author']??($source==='starter'?'Eveliax Studio':''))]);
   $db->prepare('INSERT INTO publication_assets(publication_id,tenant_id,filename,mime,bytes,position) VALUES(?,?,?,?,?,?)')->execute([$pub,$tenant,$name,$f['mime'],$size,$i+1]);
  }
  if(is_array($editable)){$db->prepare('INSERT INTO studio_documents(publication_id,tenant_id,document,revision) VALUES(?,?,?,1)')->execute([$pub,$tenant,json_encode($editable,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);}
  if(count($p['files'])===1&&in_array($p['files'][0]['mime'],['image/jpeg','image/png'],true)&&in_array($source,['item','saved'],true)){require_once __DIR__.'/ProposalComposition.php';proposal_seed_image_document($db,$tenant,$brand,$pub,($destinationDoc!==null?['composition'=>['document'=>$destinationDoc]]:[])+$p['files'][0]['provenance']);}
  if($originalSources)audit($db,$actor,$tenant,'publication.delivery_origin','publication:'.$pub,['sources'=>array_values($originalSources),'catalogue_source'=>$source]);
  audit($db,$actor,$tenant,'catalogue.prepare','publication:'.$pub,['key'=>$key,'source'=>$source,'concept'=>$id,'platform'=>$network,'brand'=>$brand,'review_required'=>true,'destination_accounts'=>$accountNames]);
  $db->commit();return $pub;
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();foreach($written as $path)@unlink($path);throw $e;}
}

/**
 * A composed piece prepared for another network is composed again in that network's frame and safe area.
 * Null when the stored composition already is native to the destination.
 */
function catalogue_composition_destination(PDO $db,int $tenant,int $brand,array $file,string $network,string $kind):?array {
 require_once __DIR__.'/CompositionEngine.php';require_once __DIR__.'/BrandKit.php';
 $prov=$file['provenance'];$original=(int)($prov['image_resource']??0);$record=$prov['composition'];$dim=@getimagesize($file['path']);if(!$original||!$dim)return null;
 $frame=delivery_frame($network,$kind,(int)$dim[0],(int)$dim[1]);$from=(string)($record['network']??$network);
 if($frame===null&&($from===$network||!in_array('linkedin',[$from,$network],true)))return null;
 [$w,$h]=$frame??[(int)$dim[0],(int)$dim[1]];$resolve=design_media_resolver($db,$tenant,$brand);
 $path=$resolve(['type'=>'image','resource'=>$original,'asset'=>0]);if(!is_string($path))return null;
 $made=composition_for_photo($path,$original,composition_format($w,$h),(string)($prov['visual_hook']??''),(string)($prov['screen_body']??''),brand_visual_kit($db,$tenant,$brand),$network,'destination:'.$original.':'.$network,$resolve,composition_history($db,$tenant,$brand));
 return $made?[$made['document'],$resolve]:null;
}

/**
 * A shared still becomes a layered brand copy: the clean original (imported privately with its provenance),
 * full-bleed in the destination frame, the headline as an editable text layer in the same geometry as the
 * catalogue render, and brand identity only where the quality review accepts it. No padding, no flattened text.
 */
function catalogue_shared_document(PDO $db,int $tenant,int $brand,int $actor,string $brandName,array $source,string $network,string $kind,array &$written):array {
 require_once __DIR__.'/ProposalComposition.php';require_once __DIR__.'/LibraryEditorial.php';require_once __DIR__.'/BrandKit.php';require_once __DIR__.'/DesignRender.php';
 $o=$source['resource'];$ref='shared-original:'.(int)$o['id'];$from=asset_root().'/'.$o['filename'];
 $q=$db->prepare("SELECT id,filename FROM brand_resources WHERE tenant_id=? AND brand_id=? AND source_provider='catalogue' AND source_ref=?");$q->execute([$tenant,$brand,$ref]);$copy=$q->fetch(PDO::FETCH_ASSOC);
 if($copy&&(!preg_match('/^[a-f0-9]{48}$/D',(string)$copy['filename'])||!is_file(asset_root().'/'.$copy['filename'])))$copy=false;
 if($copy)$resource=(int)$copy['id'];
 else{
  $bytes=(string)file_get_contents($from);if($bytes===''||asset_type($from)!==$o['mime'])throw new InvalidArgumentException('No se pudo verificar el original compartido.');
  asset_require_space(strlen($bytes));$name=bin2hex(random_bytes(24));$to=asset_root().'/'.$name;
  if(file_put_contents($to,$bytes)!==strlen($bytes)){@unlink($to);throw new RuntimeException('No se pudo copiar el original.');}chmod($to,0600);$written[]=$to;
  $op=json_decode((string)($o['provenance']??''),true)?:[];
  $db->prepare('INSERT INTO brand_resources(tenant_id,brand_id,filename,original_name,mime,bytes,provenance,source_provider,source_ref,source_author,source_license,source_imported_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,UTC_TIMESTAMP())')
   ->execute([$tenant,$brand,$name,'Original sin texto · catálogo'.($o['mime']==='image/png'?'.png':'.jpg'),$o['mime'],strlen($bytes),json_encode(['scope'=>'private-copy','shared_original'=>(int)$o['id'],'ai_generated'=>true,'engine'=>$op['engine']??null,'model'=>$op['model']??null,'original_sha256'=>hash('sha256',$bytes),'rights_review_required'=>true,'visual'=>$op['visual']??null],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),'catalogue',$ref,(string)($o['source_author']??''),$source['license']]);
  $resource=(int)$db->lastInsertId();
 }
 $d=getimagesize($from);[$w,$h]=delivery_frame($network,$kind,(int)$d[0],(int)$d[1])??[(int)$d[0],(int)$d[1]];
 require_once __DIR__.'/CompositionEngine.php';
 $kit=brand_visual_kit($db,$tenant,$brand);$hook=proposal_headline_useful((string)$source['hook'],$brandName)?(string)$source['hook']:'';
 $layout=in_array($source['layout'],proposal_editorial_styles(),true)?$source['layout']:'lower';
 if($hook!==''&&!$source['meme'])$layout=proposal_file_layout($from,$w,$h,$layout);
 $resolve=design_media_resolver($db,$tenant,$brand);
 // The shared idea is composed again for this brand and this network; it is never the catalogue's design with a logo on top.
 if($hook!==''&&!$source['meme']&&trim((string)($source['body']??''))!==''&&($made=composition_for_photo($from,$resource,composition_format($w,$h),$hook,(string)$source['body'],(empty($kit['configured'])?['colors'=>[]]:[])+$kit,$network,'shared:'.(int)$o['id'].':'.$network,$resolve,composition_history($db,$tenant,$brand)))!==null)return [$made['document'],$made['document'],$resolve];
 // Keep the catalogue's typography and colour until the brand layer below decides what to change.
 $doc=proposal_image_document($resource,$w,$h,$source['meme']?'':$hook,empty($kit['configured'])?[]:$kit,$source['meme']?'photo':$layout,proposal_file_tone($from,$w,$h,$layout),(string)($source['body']??''));
 if($source['meme']){[$W,$H]=DESIGN_FORMATS[$doc['format']];foreach(['top'=>.06,'bottom'=>.76] as $band=>$y){$text=mb_substr(trim((string)($source['meme'][$band]??'')),0,80);if($text==='')continue;
  $doc['pages'][0]['layers'][]=cd_fit(cd_text('meme-'.$band,$text,(int)($W*.07),(int)($H*$y),(int)($W*.86),(int)($H*.17),'modern',700,'#ffffff',['shadow'=>true,'lineHeight'=>1.1]),32,(int)($W*.075));}$doc=studio_document($doc);}
 $resolve=design_media_resolver($db,$tenant,$brand);
 $doc=library_editorial_brand($doc,$kit+['name'=>$brandName],$resolve)??$doc;
 return [$doc,$doc,$resolve];
}

/**
 * The brand's explicit content language when a prepared draft's text is in another
 * language and its design can be translated as an editable variant; null otherwise.
 * Never inferred: brands without an explicit language setting are not redirected.
 */
function catalogue_language_mismatch(PDO $db,int $tenant,int $brand,int $pub):?string {
 require_once __DIR__.'/BrandKit.php';require_once __DIR__.'/ContentLanguage.php';
 $explicit=brand_profile($db,$tenant,$brand)['content_language']??null;
 if(!is_string($explicit)||!isset(STUDIO_CONTENT_LANGUAGES[$explicit]))return null;
 $q=$db->prepare('SELECT p.caption,p.content_language,EXISTS(SELECT 1 FROM studio_documents d WHERE d.publication_id=p.id AND d.tenant_id=p.tenant_id) has_doc FROM publications p WHERE p.id=? AND p.tenant_id=? AND p.brand_id=?');
 $q->execute([$pub,$tenant,$brand]);$r=$q->fetch(PDO::FETCH_ASSOC);if(!$r||!(int)$r['has_doc'])return null;
 $current=content_language_identify($r['content_language'],(string)$r['caption']);
 return $current!==null&&$current!==$explicit?$explicit:null;
}
