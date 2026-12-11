<?php
declare(strict_types=1);
require_once __DIR__.'/BrandKit.php';
require_once __DIR__.'/Assets.php';
require_once __DIR__.'/LicenseRegistry.php';
require_once __DIR__.'/ResourceOrigin.php';
const CREATIVE_SOURCE_LABELS=['brand'=>'Material propio de la marca','library'=>'Recursos ya disponibles en su biblioteca','stock'=>'Bancos gratuitos con licencia compatible','ai'=>'Generación con IA autorizada'];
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
function creative_local_resource(PDO $db,int $tenant,int $brand,array $piece,string $kind,array $sources,array $used=[]):?array {
 require_once __DIR__.'/Campaigns.php';
 $mimes=$kind==='video'?"mime='video/mp4'":"mime IN ('image/jpeg','image/png')";
 $q=$db->prepare("SELECT id,original_name,filename,mime,source_provider,source_license,provenance FROM brand_resources WHERE tenant_id=? AND brand_id=? AND $mimes ORDER BY id DESC LIMIT 300");$q->execute([$tenant,$brand]);
 $kit=brand_kit($db,$tenant,$brand);$profile=brand_profile($db,$tenant,$brand);$logos=array_merge([(int)($kit['logo']??0)],array_map('intval',array_column($profile['logos']??[],'id')));
 $pool=[];$byId=[];
 foreach($q->fetchAll() as $r){$id=(int)$r['id'];$origin=creative_resource_origin($r);if(in_array($id,$logos,true)||isset($used[$id])||!in_array($origin,$sources,true)||studio_license_resource($r+['source_author'=>'','source_url'=>''])['state']==='blocked'||!preg_match('/^[a-f0-9]{48}$/D',$r['filename'])||!is_file(asset_root().'/'.$r['filename']))continue;
 $p=json_decode((string)($r['provenance']??''),true)?:[];$metadata=[];foreach(['need','subject','title','display_title','prompt','description','alt','tags'] as $k)if(is_string($p[$k]??null))$metadata[]=mb_substr($p[$k],0,300);elseif(is_array($p[$k]??null))$metadata[]=mb_substr(implode(' ',array_filter($p[$k],'is_string')),0,300);
 $pool[]=['id'=>$id,'original_name'=>$r['original_name'].' '.implode(' ',$metadata)];$byId[$id]=$r;
 }
 $id=campaign_resource_match($piece,$pool);if(!$id)return null;$r=$byId[$id];
 return ['resource'=>$id,'source'=>creative_resource_origin($r),'review_required'=>true,'mime'=>$r['mime'],'origin'=>resource_origin($r)];
}
/** Same source selection for campaigns and direct production. No model or paid request for stock ranking. */
function creative_pick_resource(PDO $db,array $cfg,int $tenant,int $brand,int $actor,array $piece,string $kind,int $w,int $h,array $sources,array $used=[]):?array {
 if($local=creative_local_resource($db,$tenant,$brand,$piece,$kind,$sources,$used))return $local;
 if(!in_array('stock',$sources,true))return null;
 require_once __DIR__.'/StockSelection.php';
 $need=(string)($piece['title']??'').' '.(string)($piece['visuals']??'');
 $keywords=stock_keywords($db,$cfg,$need);if($keywords==='')return null;
 $pick=stock_auto_select($db,$cfg,$tenant,$brand,$actor,$need,['kind'=>$kind,'orientation'=>$h>$w?'vertical':($w>$h?'horizontal':'square'),'min_edge'=>720,'technical_only'=>true,'exclude_resources'=>array_keys($used)],7.0);
 if(empty($pick['resource'])||empty($pick['chosen']))return null;
 return ['resource'=>(int)$pick['resource'],'source'=>'stock','provider'=>$pick['chosen']['provider'],'license'=>$pick['chosen']['license']['label'],'review_required'=>true,'mime'=>$kind==='video'?'video/mp4':null];
}
