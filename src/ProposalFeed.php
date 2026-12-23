<?php
declare(strict_types=1);
require_once __DIR__.'/ProposalComposition.php';
require_once __DIR__.'/ContentLanguage.php';
require_once __DIR__.'/EditorialPlaybook.php';

/** A small, bounded reserve of fresh private proposals. Generic catalogue entries do not count. */
function proposal_feed_needed(int $inventory,int $daily,bool $recent):bool {
 return $inventory<6&&$daily<4&&!$recent;
}
function proposal_feed_inventory(PDO $db,int $tenant,int $brand,string $mode,string $kind,?string $language=null):int {
 require_once __DIR__.'/BrandEditorialFit.php';$profile=brand_editorial_profile($db,$tenant,$brand);
 if($mode==='ideas'){
  $q=$db->prepare("SELECT i.title,i.caption,i.source_evidence,a.content_language,a.search_brief FROM exploration_ideas i JOIN auto_proposal_batches a ON a.id=i.batch_id AND a.tenant_id=i.tenant_id AND a.brand_id=i.brand_id WHERE i.tenant_id=? AND i.brand_id=? AND i.created_at>=UTC_TIMESTAMP()-INTERVAL 14 DAY AND (?='all' OR i.kind=?)");
  $q->execute([$tenant,$brand,$kind,$kind]);$n=0;
  foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r)if(brand_editorial_current($profile,$r+['explicit_topic'=>!empty($r['search_brief']),'search_keywords'=>editorial_request_decode((string)$r['search_brief'])['topic'],'document_grounded'=>(json_decode((string)($r['source_evidence']??''),true)['kind']??'')==='brand_document'])&&($language===null||content_language_identify($r['content_language'],$r['title'].' '.$r['caption'])===$language))++$n;
  return $n;
 }
 $q=$db->prepare("SELECT i.spec,i.status,i.source_resource_id,i.result_sha256,i.publication_id,r.id resource_id,r.provenance,b.name brand_name,p.caption pub_caption,p.content_language pub_language FROM production_items i JOIN brands b ON b.id=i.brand_id AND b.tenant_id=i.tenant_id JOIN brand_resources r ON r.id=i.result_resource_id AND r.tenant_id=i.tenant_id AND r.brand_id=i.brand_id LEFT JOIN publications p ON p.id=i.publication_id AND p.tenant_id=i.tenant_id AND p.brand_id=i.brand_id WHERE i.tenant_id=? AND i.brand_id=? AND i.status IN ('review','approved') AND i.updated_at>=UTC_TIMESTAMP()-INTERVAL 14 DAY AND r.mime IN ('image/jpeg','image/png','video/mp4') AND (i.publication_id IS NULL OR p.status='draft') AND (?='all' OR CASE WHEN i.kind IN ('story_image','story_video') THEN 'story' WHEN r.mime='video/mp4' THEN 'reel' ELSE 'post' END=?)");
 $q->execute([$tenant,$brand,$kind,$kind]);$unique=[];$n=0;
 foreach($q->fetchAll(PDO::FETCH_ASSOC) as $row){
  $spec=json_decode((string)$row['spec'],true)?:[];
  if($language!==null&&content_language_identify($row['pub_language']??$spec['content_language']??null,($spec['title']??'').' '.($row['pub_caption']??$spec['social_caption']??''))!==$language)continue;
  if(empty($spec['auto_proposal'])||!empty($row['publication_id'])){$n++;continue;}
  if(!brand_editorial_current($profile,['title'=>$spec['title']??'','caption'=>$spec['social_caption']??'','brand_signature'=>$spec['brand_signature']??null,'document_grounded'=>!empty($spec['document_grounded']),'explicit_topic'=>!empty($spec['explicit_topic']),'search_keywords'=>$spec['search_keywords']??'']))continue;
  $prov=json_decode((string)($row['provenance']??''),true)?:[];
  if(!proposal_auto_ready($spec,$prov,$row['brand_name'],(string)($row['pub_caption']??$spec['social_caption']??''),$row['status']==='approved'))continue;
  $key=proposal_original_identity($row,$prov);if(!isset($unique[$key])){$unique[$key]=true;$n++;}
 }
 $q=$db->prepare("SELECT d.id,d.brief,p.publication_id,pub.content_language pub_language,pub.caption pub_caption FROM design_proposals p JOIN design_briefs d ON d.id=p.brief_id AND d.tenant_id=p.tenant_id LEFT JOIN publications pub ON pub.id=p.publication_id AND pub.tenant_id=p.tenant_id AND pub.brand_id=d.brand_id WHERE p.tenant_id=? AND d.brand_id=? AND p.updated_at>=UTC_TIMESTAMP()-INTERVAL 14 DAY AND (p.publication_id IS NULL OR pub.status='draft') AND p.doc_pending=0 AND (p.doc_media=1 OR p.concept IN ('whiteboard','promo_series','chalkboard') OR JSON_UNQUOTE(JSON_EXTRACT(d.brief,'$.auto_carousel'))='true' OR JSON_UNQUOTE(JSON_EXTRACT(d.brief,'$.auto_design'))='true') AND (?='all' OR CASE WHEN p.doc_pages>1 THEN 'carousel' WHEN JSON_UNQUOTE(JSON_EXTRACT(d.brief,'$.format'))='story' THEN 'story' ELSE 'post' END=?)");
 $q->execute([$tenant,$brand,$kind,$kind]);$designs=[];
 foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r){$brief=json_decode((string)$r['brief'],true)?:[];$copy=($brief['headline']??'').' '.($r['pub_caption']??$brief['social_caption']??$brief['body']??'').' '.implode(' ',(array)($brief['points']??[])).' '.($brief['cta']??'');
  if(empty($r['publication_id'])&&(!empty($brief['auto_carousel'])||!empty($brief['auto_design']))&&!brand_editorial_current($profile,['title'=>$brief['headline']??'','caption'=>$copy,'brand_signature'=>$brief['brand_signature']??null,'document_grounded'=>!empty($brief['document_grounded']),'explicit_topic'=>!empty($brief['explicit_topic']),'search_keywords'=>$brief['search_keywords']??'']))continue;
  if($language===null||content_language_identify($r['pub_language']??$brief['content_language']??null,$copy)===$language)$designs[(int)$r['id']]=true;
 }
 return $n+count($designs);
}

/** Connected or declared social channels steer automatic work; all compatible channels remain usable manually. */
function proposal_feed_channels(array $preferred,string $kind,bool $strict=false):array {
 $allowed=$kind==='story'?['instagram','facebook']:['instagram','facebook','tiktok','linkedin'];
 $matched=array_values(array_intersect($allowed,$preferred));
 return $matched?:($strict?[]:$allowed);
}

/** Locally authorized accounts first, otherwise explicitly declared profiles. */
function proposal_brand_channels(PDO $db,array $cfg,int $tenant,int $brand):array {
 require_once __DIR__.'/BrandOnboarding.php';$states=brand_network_statuses($db,$cfg,$tenant,$brand);
 $connected=[];foreach($states as $n=>$s)if(($s['state']??'')==='stored'&&in_array($n,['instagram','facebook','tiktok','linkedin'],true))$connected[]=$n;
 if($connected)return $connected;
 return array_values(array_intersect(['instagram','facebook','tiktok','linkedin'],array_column(brand_profile($db,$tenant,$brand)['accounts']??[],'platform')));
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
