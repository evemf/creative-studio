<?php
declare(strict_types=1);
require_once __DIR__.'/ResourceOrigin.php';
/** Bounded, brand-scoped metadata. No file paths, binary content or assumed visual analysis. */
function creative_material_manifest(PDO $db,int $tenant,int $brand,int $limit=16):array {
 $limit=max(1,min(30,$limit));
 $s=$db->prepare("SELECT id,original_name,mime,bytes,provenance,source_provider,source_license FROM brand_resources WHERE tenant_id=? AND brand_id=? AND (mime LIKE 'image/%' OR mime LIKE 'video/%' OR mime LIKE 'audio/%') ORDER BY id DESC LIMIT ".$limit);$s->execute([$tenant,$brand]);
 $out=[];foreach($s->fetchAll() as $r){
  $p=json_decode((string)($r['provenance']??''),true);if(!is_array($p))$p=[];
  $out[]=['id'=>(int)$r['id'],'name'=>mb_substr((string)$r['original_name'],0,180),'mime'=>$r['mime'],'bytes'=>(int)$r['bytes'],'title'=>mb_substr(is_string($p['display_title']??null)?$p['display_title']:'',0,160),'description'=>mb_substr(is_string($p['description']??null)?$p['description']:'',0,320),'origin'=>resource_origin($r),'license'=>mb_substr((string)($r['source_license']??''),0,100),'rights_review_required'=>true,'evidence'=>'metadata_only'];
 }return $out;
}
