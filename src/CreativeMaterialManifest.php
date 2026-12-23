<?php
declare(strict_types=1);
require_once __DIR__.'/ResourceOrigin.php';
/** Bounded, brand-scoped metadata. No file paths, binary content or assumed visual analysis. */
function creative_material_manifest(PDO $db,int $tenant,int $brand,int $limit=16,string $query=''):array {
 $limit=max(1,min(30,$limit));
 $s=$db->prepare("SELECT id,original_name,mime,bytes,provenance,source_provider,source_license FROM brand_resources WHERE tenant_id=? AND brand_id=? AND (mime LIKE 'image/%' OR mime LIKE 'video/%' OR mime LIKE 'audio/%') ORDER BY (JSON_UNQUOTE(JSON_EXTRACT(provenance,'$.origin')) IN ('manual_upload','brand_logo_upload')) DESC,id DESC LIMIT ".($query!==''?120:$limit));$s->execute([$tenant,$brand]);
 $out=[];foreach($s->fetchAll() as $r){
  $p=json_decode((string)($r['provenance']??''),true);if(!is_array($p))$p=[];
  $out[]=['id'=>(int)$r['id'],'name'=>mb_substr((string)$r['original_name'],0,180),'mime'=>$r['mime'],'bytes'=>(int)$r['bytes'],'title'=>mb_substr(is_string($p['display_title']??null)?$p['display_title']:'',0,160),'description'=>mb_substr(is_string($p['description']??null)?$p['description']:'',0,320),'origin'=>resource_origin($r),'license'=>mb_substr((string)($r['source_license']??''),0,100),'rights_review_required'=>true,'evidence'=>'metadata_only'];
 }
 if($query!==''){
  require_once __DIR__.'/CreativeDiscovery.php';$terms=creative_discovery_terms($query);
  $rank=static fn(array $r):int=>count(array_intersect($terms,creative_discovery_terms($r['name'].' '.$r['title'].' '.$r['description'])))*4+($r['origin']==='brand'?3:0);
  usort($out,static fn($a,$b)=>$rank($b)<=>$rank($a)?:$b['id']<=>$a['id']);
 }
 return array_slice($out,0,$limit);
}
