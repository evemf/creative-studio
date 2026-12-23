<?php
declare(strict_types=1);
require_once __DIR__.'/BrandKit.php';
require_once __DIR__.'/Assets.php';
require_once __DIR__.'/LicenseRegistry.php';
require_once __DIR__.'/ResourceOrigin.php';
const CREATIVE_SOURCE_LABELS=['brand'=>'Material propio de la marca','library'=>'Biblioteca global y recursos reutilizables de la marca','stock'=>'Bancos gratuitos con licencia compatible','ai'=>'Generación con IA autorizada'];
function creative_source_validate(array $sources):array {
 $out=[];foreach($sources as $v){if(!is_string($v)||!isset(CREATIVE_SOURCE_LABELS[$v]))throw new InvalidArgumentException('Fuente de recursos inválida');$out[]=$v;}
 $out=array_values(array_unique($out));if(!$out)throw new InvalidArgumentException('Selecciona al menos una fuente de recursos.');
 return array_values(array_intersect(array_keys(CREATIVE_SOURCE_LABELS),$out));
}
function creative_sources(PDO $db,int $tenant,int $brand):array {
 $p=brand_profile($db,$tenant,$brand);
 return is_array($p['creative_sources']??null)?creative_source_validate($p['creative_sources']):array_keys(CREATIVE_SOURCE_LABELS);
}
function creative_resource_origin(array $r):string {
 $p=json_decode((string)($r['provenance']??''),true);if(!is_array($p))$p=[];
 return resource_origin($r)==='brand'?'brand':'library';
}
/** Match the actual subject, not rendering boilerplate. */
function creative_piece_from_spec(array $spec):array {
 $subject=trim((string)($spec['visual_subject']??''));
 return ['title'=>(string)($spec['subject']??$spec['title']??$spec['visual_hook']??''),
  'visuals'=>$subject!==''?$subject.' '.(string)($spec['screen_body']??''):(string)($spec['editorial_visual_concept']??$spec['image_prompt']??'')];
}
function creative_local_resource(PDO $db,int $tenant,int $brand,array $piece,string $kind,array $sources,array $used=[],bool $strictFresh=false):?array {
 require_once __DIR__.'/Campaigns.php';require_once __DIR__.'/BrandEditorialFit.php';
 $mimes=$kind==='video'?"mime='video/mp4'":"mime IN ('image/jpeg','image/png')";
 $q=$db->prepare("SELECT id,original_name,filename,mime,source_provider,source_license,provenance FROM brand_resources WHERE tenant_id=? AND brand_id=? AND $mimes ORDER BY id DESC LIMIT 300");$q->execute([$tenant,$brand]);
 $kit=brand_kit($db,$tenant,$brand);$profile=brand_profile($db,$tenant,$brand);$logos=array_merge([(int)($kit['logo']??0)],array_map('intval',array_column($profile['logos']??[],'id')));
 $pool=[];$byId=[];
 foreach($q->fetchAll() as $r){$id=(int)$r['id'];$origin=creative_resource_origin($r);if(str_contains((string)$r['provenance'],'"scene_plate"')||in_array($id,$logos,true)||isset($used[$id])||!in_array($origin,$sources,true)||studio_license_resource($r+['source_author'=>'','source_url'=>''])['state']==='blocked'||!preg_match('/^[a-f0-9]{48}$/D',$r['filename'])||!is_file(asset_root().'/'.$r['filename']))continue;
 $p=json_decode((string)($r['provenance']??''),true)?:[];if(!empty($p['transparent'])||($strictFresh&&resource_origin($r)==='shared'&&!in_array($p['shared_part']??'',['image','video'],true)))continue;if($strictFresh&&(in_array(resource_origin($r),['edited','starter'],true)||(!empty($p['composed_with']))))continue;$metadata=[];foreach(['need','subject','title','display_title','description','alt','tags'] as $k)if(is_string($p[$k]??null))$metadata[]=mb_substr($p[$k],0,300);elseif(is_array($p[$k]??null))$metadata[]=mb_substr(implode(' ',array_filter($p[$k],'is_string')),0,300);
 $semantic=is_array($p['semantic']??null)?$p['semantic']:[];$observed=[];
 foreach(['description','tags','tags_ca','tags_en','objects','actions','setting'] as $key){foreach((array)($semantic[$key]??[]) as $term)if(is_string($term))$observed[]=mb_substr($term,0,180);}
 // A generation prompt describes an intention, not evidence that the object appears in the finished asset.
 // Use the catalogue's observed metadata when present; don't rank by generic prompt/style boilerplate.
 $description=$r['original_name'].' '.implode(' ',array_merge($metadata,$observed));
 if(brand_editorial_exclusions(['exclusions'=>$profile['editorial_exclusions']??[]],['title'=>$description]))continue;
 $pool[]=['id'=>$id,'original_name'=>$description,'origin'=>$origin];$byId[$id]=$r;
 }
 $id=campaign_resource_match($piece,$pool);if(!$id)return null;$r=$byId[$id];
 return ['resource'=>$id,'source'=>creative_resource_origin($r),'review_required'=>true,'mime'=>$r['mime'],'origin'=>resource_origin($r),'match_method'=>'subject_metadata','visual_verification'=>false];
}
/** Same source selection for campaigns and direct production. No model or paid request for stock ranking. */
function creative_pick_resource(PDO $db,array $cfg,int $tenant,int $brand,int $actor,array $piece,string $kind,int $w,int $h,array $sources,array $used=[],bool $strictFresh=false):?array {
 if($local=creative_local_resource($db,$tenant,$brand,$piece,$kind,$sources,$used,$strictFresh))return $local;
 if(in_array($kind,['image','video'],true)&&in_array('library',$sources,true)&&!creative_identity_requested($piece)&&empty($piece['meme'])){require_once __DIR__.'/ReusableBackgrounds.php';if($shared=reusable_background_pick($db,$tenant,$brand,$actor,$piece,$kind,$w,$h,$used))return $shared;require_once __DIR__.'/SharedLibrary.php';if($shared=shared_library_pick_original($db,$cfg,$tenant,$brand,$actor,$piece,$kind,$w,$h,$used))return $shared;require_once __DIR__.'/BundledCreativeAssets.php';if($kind==='image'&&$bundled=bundled_creative_pick($db,$tenant,$brand,$piece)){if(!isset($used[(int)$bundled['resource']]))return $bundled;}}
 // A relevant owned asset is reusable, after checking unused global originals.
 if(!$strictFresh&&$used&&($local=creative_local_resource($db,$tenant,$brand,$piece,$kind,$sources,[])))return $local;
 if(!in_array('stock',$sources,true))return null;
 require_once __DIR__.'/StockSelection.php';
 $need=(string)($piece['title']??'').' '.(string)($piece['visuals']??'');
 $meme=!empty($piece['meme']);
 $keywords=$meme?stock_meme_query($need):stock_keywords($db,$cfg,$need);if($keywords==='')return null;
 $pick=stock_auto_select($db,$cfg,$tenant,$brand,$actor,$need,['kind'=>$kind,'orientation'=>$h>$w?'vertical':($w>$h?'horizontal':'square'),'min_edge'=>720,'technical_only'=>true,'meme'=>$meme,'exclude_resources'=>array_keys($used)],$kind==='video'?6.5:7.0);
 if(empty($pick['resource'])||empty($pick['chosen']))return null;
 return ['resource'=>(int)$pick['resource'],'source'=>'stock','provider'=>$pick['chosen']['provider'],'license'=>$pick['chosen']['license']['label'],'review_required'=>true,'mime'=>$kind==='video'?'video/mp4':null];
}

/** Identity assets are references, not stock: only select them for pieces asking
 * for a person/avatar, never use a logo as a face or another client's asset. */
function creative_identity_requested(array $piece):bool {
 $text=implode(' ',array_map(static fn($v)=>is_string($v)?$v:'',[$piece['title']??'', $piece['visuals']??'', $piece['script']??'']));
 return preg_match('/(?<![\p{L}])(?:avatar(?:es|s)?|retrat(?:o|a)?s?|mascota|personaje|personatge|presentador[ae]?|presentadora|portrait|character|mascot|host)(?![\p{L}])/iu',$text)===1;
}
function creative_brand_reference(PDO $db,int $tenant,int $brand,array $piece,array $sources):?int {
 if(!in_array('brand',$sources,true)||!creative_identity_requested($piece))return null;
 $kit=brand_kit($db,$tenant,$brand);$profile=brand_profile($db,$tenant,$brand);
 $logos=array_merge([(int)($kit['logo']??0)],array_map('intval',array_column($profile['logos']??[],'id')));
 $q=$db->prepare("SELECT id,original_name,filename,mime,source_provider,source_license,provenance FROM brand_resources WHERE tenant_id=? AND brand_id=? AND mime IN ('image/jpeg','image/png') ORDER BY id DESC LIMIT 300");$q->execute([$tenant,$brand]);
 foreach($q->fetchAll() as $r){
  $id=(int)$r['id'];if(in_array($id,$logos,true)||resource_origin($r)!=='brand'||studio_license_resource($r)['state']==='blocked'||!preg_match('/^[a-f0-9]{48}$/D',$r['filename'])||!is_file(asset_root().'/'.$r['filename']))continue;
  $p=json_decode((string)$r['provenance'],true)?:[];$name=$r['original_name'].' '.(is_string($p['description']??null)?$p['description']:'');
  if(preg_match('/(?<![\p{L}])(?:logo|logotipo|logotip|icono|sprite)(?![\p{L}])/iu',$name))continue;
  if(preg_match('/(?<![\p{L}])(?:avatar(?:es|s)?|retrat(?:o|a)?s?|portrait|personaje|personatge|mascota|face|cara)(?![\p{L}])/iu',$name))return $id;
 }
 return null;
}
