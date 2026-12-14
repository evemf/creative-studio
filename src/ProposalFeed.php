<?php
declare(strict_types=1);
require_once __DIR__.'/ProposalComposition.php';

/** A small, bounded reserve of fresh private proposals. Generic catalogue entries do not count. */
function proposal_feed_needed(int $inventory,int $daily,bool $recent):bool {
 return $inventory<6&&$daily<4&&!$recent;
}
function proposal_feed_inventory(PDO $db,int $tenant,int $brand,string $mode,string $kind):int {
 if($mode==='ideas'){
  $q=$db->prepare("SELECT COUNT(*) FROM exploration_ideas WHERE tenant_id=? AND brand_id=? AND created_at>=UTC_TIMESTAMP()-INTERVAL 14 DAY AND (?='all' OR kind=?)");
  $q->execute([$tenant,$brand,$kind,$kind]);return (int)$q->fetchColumn();
 }
 $q=$db->prepare("SELECT i.spec,i.status,i.source_resource_id,i.result_sha256,i.publication_id,r.id resource_id,r.provenance,b.name brand_name,p.caption pub_caption FROM production_items i JOIN brands b ON b.id=i.brand_id AND b.tenant_id=i.tenant_id JOIN brand_resources r ON r.id=i.result_resource_id AND r.tenant_id=i.tenant_id AND r.brand_id=i.brand_id LEFT JOIN publications p ON p.id=i.publication_id AND p.tenant_id=i.tenant_id AND p.brand_id=i.brand_id WHERE i.tenant_id=? AND i.brand_id=? AND i.status IN ('review','approved') AND i.updated_at>=UTC_TIMESTAMP()-INTERVAL 14 DAY AND r.mime IN ('image/jpeg','image/png','video/mp4') AND (i.publication_id IS NULL OR p.status='draft') AND (?='all' OR CASE WHEN i.kind IN ('story_image','story_video') THEN 'story' WHEN r.mime='video/mp4' THEN 'reel' ELSE 'post' END=?)");
 $q->execute([$tenant,$brand,$kind,$kind]);$unique=[];$n=0;
 foreach($q->fetchAll(PDO::FETCH_ASSOC) as $row){
  $spec=json_decode((string)$row['spec'],true)?:[];
  if(empty($spec['auto_proposal'])||!empty($row['publication_id'])){$n++;continue;}
  $prov=json_decode((string)($row['provenance']??''),true)?:[];
  if(!proposal_auto_ready($spec,$prov,$row['brand_name'],(string)($row['pub_caption']??$spec['social_caption']??''),$row['status']==='approved'))continue;
  $key=proposal_original_identity($row,$prov);if(!isset($unique[$key])){$unique[$key]=true;$n++;}
 }
 $q=$db->prepare("SELECT COUNT(DISTINCT d.id) FROM design_proposals p JOIN design_briefs d ON d.id=p.brief_id AND d.tenant_id=p.tenant_id LEFT JOIN publications pub ON pub.id=p.publication_id AND pub.tenant_id=p.tenant_id AND pub.brand_id=d.brand_id WHERE p.tenant_id=? AND d.brand_id=? AND p.updated_at>=UTC_TIMESTAMP()-INTERVAL 14 DAY AND (p.publication_id IS NULL OR pub.status='draft') AND JSON_SEARCH(p.document,'one','slot:%',NULL,'$.pages[*].layers[*].name') IS NULL AND (JSON_SEARCH(p.document,'one','image:%',NULL,'$.pages[*].layers[*].name') IS NOT NULL OR p.concept IN ('whiteboard','promo_series','chalkboard') OR JSON_UNQUOTE(JSON_EXTRACT(d.brief,'$.auto_carousel'))='true') AND (?='all' OR CASE WHEN JSON_LENGTH(p.document,'$.pages')>1 THEN 'carousel' WHEN JSON_UNQUOTE(JSON_EXTRACT(d.brief,'$.format'))='story' THEN 'story' ELSE 'post' END=?)");
 $q->execute([$tenant,$brand,$kind,$kind]);return $n+(int)$q->fetchColumn();
}

/** Connected or declared social channels steer automatic work; all compatible channels remain usable manually. */
function proposal_feed_channels(array $preferred,string $kind):array {
 $allowed=$kind==='story'?['instagram','facebook']:['instagram','facebook','tiktok','linkedin'];
 $matched=array_values(array_intersect($allowed,$preferred));
 return $matched?:$allowed;
}

/** A balanced reserve: stories are short-lived and need more editorial variety. */
const PROPOSAL_FORMAT_TARGETS=['story'=>4,'reel'=>4,'post'=>4,'carousel'=>4];
function proposal_feed_next_format(array $inventory,string $network='all'):?string {
 $best=null;$deficit=0.0;
 foreach(PROPOSAL_FORMAT_TARGETS as $kind=>$target){
  if($kind==='story'&&!in_array($network,['all','instagram','facebook'],true))continue;
  $score=($target-max(0,(int)($inventory[$kind]??0)))/$target;
  if($score>$deficit){$best=$kind;$deficit=$score;}
 }
 return $best;
}
