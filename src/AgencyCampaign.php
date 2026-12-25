<?php
declare(strict_types=1);
require_once __DIR__.'/Campaigns.php';
require_once __DIR__.'/BrandAccess.php';
require_once __DIR__.'/NetworkProfiles.php';

/** Read the persisted campaign origin, never infer it from coincident numerical IDs. */
function agency_campaign_origin(PDO $db,int $tenant,int $brand,int $publication):?array {
 if(!brand_access_allows($brand))return null;
 $q=$db->prepare("SELECT j.id job,m.piece FROM campaign_piece_publications m JOIN publications p ON p.id=m.publication_id AND p.tenant_id=m.tenant_id JOIN jobs j ON j.id=m.job_id AND j.tenant_id=m.tenant_id AND j.brand_id=p.brand_id WHERE p.id=? AND p.tenant_id=? AND p.brand_id=? LIMIT 1");
 $q->execute([$publication,$tenant,$brand]);$r=$q->fetch();
 return $r?['job'=>(int)$r['job'],'piece'=>(int)$r['piece']]:null;
}
function agency_campaign_url(array $origin):string {
 return 'campaign.php?id='.(int)$origin['job'].'#'.((int)$origin['piece']>=0?'piece-'.(int)$origin['piece']:'delivery');
}
function agency_piece_is_video(array $piece):bool {
 return in_array(strtolower((string)($piece['type']??'')),['reel','reels','tiktok','short','shorts','video','vídeo'],true)||(!empty($piece['video_id'])&&strtolower((string)$piece['type'])==='story');
}
function agency_piece_network(array $piece):?string {
 $kind=strtolower((string)($piece['type']??''))==='story'?'story':(agency_piece_is_video($piece)?'reel':'post');
 foreach((array)($piece['platforms']??[]) as $net)if(is_string($net)&&in_array($net,studio_proposal_networks($kind),true))return $net;
 return null;
}
/** Read-only delivery board: reuse canonical drafts and design briefs. */
function agency_campaign_delivery(PDO $db,int $tenant,int $brand,int $job,array $results):array {
 if(!brand_access_allows($brand))throw new InvalidArgumentException('Campaña no disponible');
 $q=$db->prepare("SELECT id FROM jobs WHERE id=? AND tenant_id=? AND brand_id=?");$q->execute([$job,$tenant,$brand]);if(!$q->fetchColumn())throw new InvalidArgumentException('Campaña no disponible');
 $items=campaign_edit_items($db,$tenant,$job,$results,false);
 $q=$db->prepare("SELECT m.piece,p.id,p.status,p.platform,p.caption,(SELECT COUNT(*) FROM publication_assets a WHERE a.publication_id=p.id AND a.tenant_id=p.tenant_id) asset_count,EXISTS(SELECT 1 FROM studio_documents d WHERE d.publication_id=p.id AND d.tenant_id=p.tenant_id) has_design FROM campaign_piece_publications m JOIN publications p ON p.id=m.publication_id AND p.tenant_id=m.tenant_id AND p.brand_id=? WHERE m.job_id=? AND m.tenant_id=? AND p.status NOT IN ('cancelled','purged') ORDER BY m.piece");$q->execute([$brand,$job,$tenant]);$linked=array_column($q->fetchAll(),null,'piece');
 $q=$db->prepare("SELECT id,JSON_UNQUOTE(JSON_EXTRACT(brief,'$.campaign_origin.piece')) piece FROM design_briefs WHERE tenant_id=? AND brand_id=? AND JSON_UNQUOTE(JSON_EXTRACT(brief,'$.campaign_origin.job'))=? ORDER BY id DESC");$q->execute([$tenant,$brand,(string)$job]);$briefs=[];foreach($q->fetchAll() as $r)if(!isset($briefs[(int)$r['piece']]))$briefs[(int)$r['piece']]=(int)$r['id'];
 $out=[];
 foreach($items as $i=>$piece){
  $pub=$linked[$i]??null;$video=agency_piece_is_video($piece);$brief=$briefs[$i]??0;$query=http_build_query(['campaign'=>$job,'piece'=>$i,'brand'=>$brand]);
  $state='idea';$label='Preparar diseño';$url='graphic-create.php?'.$query;
  if($video){$label=empty($piece['video_id'])?'Preparar vídeo':'Revisar vídeo';$url='quick.php?'.$query;}
  elseif($brief){$state='design';$label='Continuar diseño';$url='graphic-create.php?brief='.$brief;}
  if($pub){
   $state=(string)$pub['status'];$label=$state==='trashed'?'Recuperar borrador':($state==='draft'?'Revisar publicación':'Ver publicación');$url=$state==='trashed'?'drafts.php?view=trash':($state==='draft'?'publish-review.php?id='.(int)$pub['id']:'journey.php?id='.(int)$pub['id']);
  }
  $out[]=['piece'=>$i,'title'=>$piece['title'],'date'=>$piece['date'],'type'=>$piece['type'],'platforms'=>$piece['platforms'],'video'=>$video,'resource'=>(int)($video?($piece['video_id']??0):($piece['image_id']??0)),'state'=>$state,'publication'=>$pub,'label'=>$label,'url'=>$url,'edit_url'=>'campaign-art.php?'.http_build_query(['id'=>$job,'piece'=>$i,'brand'=>$brand]),'can_prepare_video'=>!$pub&&$video&&!empty($piece['video_id'])&&agency_piece_network($piece)!==null&&strtolower($piece['type'])!=='story'];
 }
 foreach($linked as $i=>$pub)if((int)$i<0)$out[]=['piece'=>(int)$i,'title'=>'Montaje aprobado','date'=>'','type'=>'reel','platforms'=>[$pub['platform']],'video'=>true,'resource'=>0,'state'=>$pub['status'],'publication'=>$pub,'label'=>$pub['status']==='trashed'?'Recuperar borrador':($pub['status']==='draft'?'Revisar publicación':'Ver publicación'),'url'=>$pub['status']==='trashed'?'drafts.php?view=trash':($pub['status']==='draft'?'publish-review.php?id='.(int)$pub['id']:'journey.php?id='.(int)$pub['id']),'edit_url'=>null,'can_prepare_video'=>false];
 return $out;
}
/** Prepare one already-produced calendar video, without inference, rendering, scheduling or sending.
 * Serialize with all other draft handoffs using the tenant lock. */
function agency_prepare_campaign_video(PDO $db,int $tenant,int $brand,int $job,int $index,int $actor):int {
 if($index<0||!brand_access_allows($brand,'editor'))throw new InvalidArgumentException('Pieza no disponible');
 require_once __DIR__.'/Assets.php';
 $db->beginTransaction();
 try{
  $q=$db->prepare('SELECT id FROM tenants WHERE id=? AND active=1 FOR UPDATE');$q->execute([$tenant]);if(!$q->fetchColumn())throw new InvalidArgumentException('Cliente no disponible');
  $q=$db->prepare("SELECT j.results FROM jobs j JOIN orch_runs r ON r.job_id=j.id AND r.tenant_id=j.tenant_id AND r.brand_id=j.brand_id JOIN orch_tasks t ON t.run_id=r.id AND t.task_key='quality' AND t.status='done' WHERE j.id=? AND j.tenant_id=? AND j.brand_id=? AND r.status='done' AND j.status<>'cancelled' FOR UPDATE");$q->execute([$job,$tenant,$brand]);$raw=$q->fetchColumn();if($raw===false)throw new InvalidArgumentException('Aprueba la campaña antes de preparar sus vídeos');
  $q=$db->prepare("SELECT p.id,p.status FROM campaign_piece_publications m JOIN publications p ON p.id=m.publication_id AND p.tenant_id=m.tenant_id AND p.brand_id=? WHERE m.tenant_id=? AND m.job_id=? AND m.piece=? FOR UPDATE");$q->execute([$brand,$tenant,$job,$index]);$existing=$q->fetch();if($existing&&!in_array($existing['status'],['purged','cancelled'],true)){$db->commit();return (int)$existing['id'];}
  $piece=campaign_edit_items($db,$tenant,$job,json_decode((string)$raw,true,512,JSON_THROW_ON_ERROR),false)[$index]??null;
  if(!$piece||!agency_piece_is_video($piece)||empty($piece['video_id']))throw new InvalidArgumentException('La pieza todavía no tiene un vídeo producido');
  $network=agency_piece_network($piece);if(!$network||strtolower($piece['type'])==='story')throw new InvalidArgumentException('Selecciona el destino y formato de esta pieza en el editor');
  $caption=trim($piece['caption']?:$piece['title']);if($caption===''||mb_strlen($caption)>studio_network_caption_limit($network))throw new InvalidArgumentException('Revisa el texto de la publicación');
  $q=$db->prepare("SELECT filename,bytes FROM brand_resources WHERE tenant_id=? AND brand_id=? AND id=? AND mime='video/mp4' FOR UPDATE");$q->execute([$tenant,$brand,(int)$piece['video_id']]);$r=$q->fetch();if(!$r||!preg_match('/^[a-f0-9]{48}$/D',$r['filename'])||!is_file($path=asset_root().'/'.$r['filename'])||filesize($path)!==(int)$r['bytes']||asset_type($path)!=='video/mp4')throw new InvalidArgumentException('El vídeo original no está disponible');
  $db->prepare("INSERT INTO publications(tenant_id,brand_id,caption,platform,format,status) VALUES(?,?,?,?,'feed','draft')")->execute([$tenant,$brand,$caption,$network]);$id=(int)$db->lastInsertId();
  $db->prepare("INSERT INTO publication_assets(publication_id,tenant_id,filename,mime,bytes,position) VALUES(?,?,?,'video/mp4',?,1)")->execute([$id,$tenant,$r['filename'],$r['bytes']]);
  campaign_bind_publication($db,$tenant,$brand,$job,$index,$id);
  audit($db,$actor,$tenant,'campaign.video_prepared','publication:'.$id,['job'=>$job,'piece'=>$index,'resource'=>(int)$piece['video_id'],'sha256'=>hash_file('sha256',$path)]);
  $db->commit();return $id;
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
