<?php
declare(strict_types=1);
require_once __DIR__.'/DesignProposals.php';
/** Build real, editable, multipage documents with the existing graphic engine. */
function proposal_carousel_store(PDO $db,array $batch,array $plan):int {
 $tenant=(int)$batch['tenant_id'];$brand=(int)$batch['brand_id'];$actor=(int)$batch['user_id'];$id=(int)$batch['id'];
 $row=design_brand_row($db,$tenant,$brand);$kit=brand_kit($db,$tenant,$brand);$resolve=design_media_resolver($db,$tenant,$brand);
 $ready=[];
 foreach($plan['items'] as $index=>$item){
  $caption=trim((string)$item['social_caption']);$cta=mb_substr(trim((string)$item['editorial_cta']),0,40);
  $sentences=preg_split('/(?<=[.!?])\s+|\R+/u',$caption,-1,PREG_SPLIT_NO_EMPTY)?:[];
  $points=[];foreach($sentences as $sentence){$sentence=trim($sentence);if(mb_strlen($sentence)<15||proposal_copy_key($sentence)===proposal_copy_key($cta))continue;
   if(mb_strlen($sentence)>140){$short=mb_substr($sentence,0,137);$sentence=rtrim(preg_replace('/\s+\S*$/u','',$short)?:$short).'…';}
   $points[]=$sentence;if(count($points)>=4)break;
  }
  if(count($points)<2)continue;
  $style=['whiteboard','promo_series','airport_board','newspaper'][$index%4];
  $brief=cd_brief(['platform'=>$batch['platform'],'piece'=>$style==='promo_series'?'promo':'educational','format'=>'carousel','headline'=>$item['title'],'points'=>$points,'cta'=>$cta,'image_mode'=>'none','pack_style'=>$style]);
  $brief['content_language']=$plan['language'];$brief['auto_carousel']=true;$brief['auto_batch_id']=$id;$brief['social_caption']=$caption;
  $ps=cd_proposals($brief,['kit'=>$kit,'brand'=>$row,'engine'=>false,'variation'=>$id+$index]);
  foreach($ps as $p){
   if($p['slots']||count($p['document']['pages'])<3)continue;
   [$doc,$changes]=design_autofix($p['document'],$resolve);$quality=design_quality($doc,$resolve);
   if(!empty($quality['errors']))continue;
   $meta=['name'=>$p['name'],'family'=>$p['family'],'strategy'=>$p['strategy'],'palette'=>$p['palette'],'fonts'=>$p['fonts'],'rationale'=>$p['rationale'],'autofix'=>$changes,'quality'=>$quality,'slots'=>[],'jobs'=>[]];
   $ready[]=[$brief,$p,$doc,$meta];break;
  }
 }
 if(!$ready)throw new RuntimeException('No se pudo completar ningún carrusel con suficiente calidad editorial.');
 $db->beginTransaction();try{
  $q=$db->prepare("SELECT id FROM auto_proposal_batches WHERE id=? AND tenant_id=? AND brand_id=? AND status='queued' FOR UPDATE");$q->execute([$id,$tenant,$brand]);if(!$q->fetchColumn()){$db->rollBack();return 0;}
  foreach($ready as [$brief,$p,$doc,$meta]){
   $db->prepare('INSERT INTO design_briefs(tenant_id,brand_id,user_id,brief,variation) VALUES(?,?,?,?,?)')->execute([$tenant,$brand,$actor,json_encode($brief,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$id]);
   $bid=(int)$db->lastInsertId();
   $db->prepare('INSERT INTO design_proposals(brief_id,tenant_id,position,concept,document,meta) VALUES(?,?,?,?,?,?)')->execute([$bid,$tenant,0,$p['concept'],json_encode($doc,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),json_encode($meta,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
  }
  $db->prepare("UPDATE auto_proposal_batches SET status='completed',error=NULL WHERE id=?")->execute([$id]);$db->commit();return count($ready);
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
