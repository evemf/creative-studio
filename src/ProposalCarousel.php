<?php
declare(strict_types=1);
require_once __DIR__.'/DesignProposals.php';
require_once __DIR__.'/CarouselSequence.php';
require_once __DIR__.'/CreativeSources.php';
require_once __DIR__.'/DesignSvg.php';
require_once __DIR__.'/CompositionEngine.php';
require_once __DIR__.'/BrandSemantics.php';
/** Interpret visual intent independently of editorial subject. A lesson about
 * CSS does not become an airport board merely because it occupies slot three.
 * These are supported layout capabilities, not a catalogue of finished posts. */
function proposal_carousel_style(array $item):string {
 $visual=mb_strtolower((string)($item['editorial_visual_concept']??$item['image_prompt']??''));
 if(preg_match('/\b(?:newspaper|front page|portada de (?:diario|peri[oó]dico|diari)|estilo peri[oó]dico|estil period[ií]stic)\b/iu',$visual))return 'newspaper';
 if(preg_match('/\b(?:airport (?:board|departures)|departure board|panel de aeropuerto|tauler de sortides)\b/iu',$visual))return 'airport_board';
 if(preg_match('/\b(?:whiteboard|pizarra blanca|pissarra blanca)\b/iu',$visual))return 'whiteboard';
 if(preg_match('/\b(?:chalkboard|blackboard|pizarra (?:negra|verde|de tiza)|pissarra (?:negra|verda|de guix))\b/iu',$visual))return 'chalkboard';
 return 'editorial_series';
}
/** Composition engine for automatic designs; the established concepts stay as fallback. */
function proposal_composition(PDO $db,int $tenant,int $brand,array $brief,callable $resolve,string $seed):?array {
 require_once __DIR__.'/CompositionEngine.php';
 try{return composition_proposal($brief,brand_visual_kit($db,$tenant,$brand),$resolve,$seed,composition_design_history($db,$tenant,$brand));}
 catch(RuntimeException|InvalidArgumentException $e){if($e instanceof PDOException)throw $e;error_log('Composition proposal: '.$e->getMessage());return null;}
}
/** Build real, editable, multipage documents with the existing graphic engine. */
function proposal_carousel_store(PDO $db,array $batch,array $plan):int {
 $tenant=(int)$batch['tenant_id'];$brand=(int)$batch['brand_id'];$actor=(int)$batch['user_id'];$id=(int)$batch['id'];
 $row=design_brand_row($db,$tenant,$brand);$kit=brand_kit($db,$tenant,$brand);$resolve=design_media_resolver($db,$tenant,$brand);
 $ready=[];
 foreach($plan['items'] as $index=>$item){
  $caption=trim((string)$item['social_caption']);$cta=trim((string)$item['editorial_cta']);
  if(mb_strlen($cta)<5||mb_strlen($cta)>40)continue;
  $slides=carousel_copy_normalize($item['carousel_slides']??null);$points=[];
  if($slides)$points=array_column($slides,'body');
  elseif(!empty($item['fact_reference'])){
   // Independently sourced cards may use their intact source sentences. Never promote a clipped sentence or source URL to a page.
   foreach(preg_split('/(?<=[.!?])\s+|\R+/u',$caption,-1,PREG_SPLIT_NO_EMPTY)?:[] as $sentence){
    $sentence=trim($sentence);
    if(mb_strlen($sentence)<36||mb_strlen($sentence)>140||proposal_copy_key($sentence)===proposal_copy_key($cta)||preg_match('~(?:https?://|#)~u',$sentence))continue;
    $points[]=$sentence;if(count($points)>=4)break;
   }
  }
  if(count($points)<2)continue;
  $style=proposal_carousel_style($item);
  $visual=mb_substr(trim((string)($item['editorial_visual_concept']??$item['image_prompt']??'')),0,500);
  $selectedSource=null;$photos=[];$pagePhotos=[];$sources=[];
  if(in_array($style,['editorial_series','newspaper'],true)){
   $sources=array_values(array_intersect(creative_sources($db,$tenant,$brand),['brand','library']));
   if($sources){try{$selectedSource=creative_pick_resource($db,studio_config(),$tenant,$brand,$actor,creative_piece_from_spec($item),'image',1080,1350,$sources,[],true);if($selectedSource)$photos=[(int)$selectedSource['resource']];}catch(RuntimeException|InvalidArgumentException $e){if($e instanceof PDOException)throw $e;error_log('Carousel source: '.get_class($e));}}
  }
  $brief=cd_brief(['platform'=>$batch['platform']==='all'?'instagram':$batch['platform'],'piece'=>in_array($style,['whiteboard','chalkboard','airport_board'],true)?'educational':'post','format'=>'carousel','headline'=>$item['title'],'body'=>proposal_screen_body($item),'points'=>$points,'cta'=>$cta,'visual'=>$visual,'image_mode'=>$photos?'brand':'none','photos'=>$photos,'pack_style'=>$style]+($slides?['carousel_slides'=>$slides]:[]));
  $brief['content_language']=$plan['language'];$brief['auto_carousel']=true;$brief['brand_signature']=$item['brand_signature']??null;$brief['explicit_topic']=!empty($item['explicit_topic']);$brief['auto_batch_id']=$id;$brief['search_keywords']=$item['search_keywords']??'';$brief['social_caption']=$caption;if(isset($item['fact_reference']))$brief['fact_reference']=$item['fact_reference'];if(isset($item['source_evidence']))$brief['source_evidence']=$item['source_evidence'];if(!empty($item['document_grounded']))$brief['document_grounded']=true;if(isset($item['editorial_play']))$brief['editorial_play']=$item['editorial_play'];
  // Match each interior page independently, at most three additional resources.
  if($style==='editorial_series'&&$sources){
   $used=array_fill_keys($photos,true);$n=0;
   foreach(cd_pages_copy($brief) as $pageIndex=>$pageCopy){
    if($pageCopy['role']!=='point'||$n>=3)continue;
    try{$pick=creative_pick_resource($db,studio_config(),$tenant,$brand,$actor,['title'=>$pageCopy['headline'],'visuals'=>$pageCopy['body']],'image',1080,1350,$sources,$used,true);
     if($pick){$rid=(int)$pick['resource'];if(!isset($used[$rid])){$pagePhotos[$pageIndex]=$rid;$used[$rid]=true;$n++;}}
    }catch(RuntimeException|InvalidArgumentException $e){if($e instanceof PDOException)throw $e;}
   }
  }
  $brief['page_photos']=$pagePhotos;
  $sequence=[];try{$sequence=carousel_sequence_resources($db,$tenant,$brand,$actor,$brief);}catch(Throwable $e){error_log('Carousel sequence: '.get_class($e));}
  $ps=cd_proposals($brief,['kit'=>$kit,'brand'=>$row,'engine'=>false,'variation'=>$id+$index]);
  // The continuous strip in the brand's own system goes first; literal formats (newspaper, boards) keep their dedicated engine.
  if($style==='editorial_series'&&(!$sequence||$pagePhotos)&&empty($brief['quiz'])&&($own=proposal_composition($db,$tenant,$brand,$brief,$resolve,'carousel:'.$id.':'.$index)))array_unshift($ps,$own);
  foreach($ps as $p){
   if($p['slots']||count($p['document']['pages'])<3)continue;
   $decorated=carousel_sequence_decorate($p['document'],cd_pages_copy($brief),$p['family']==='editorial_storyboard'?[]:$sequence);
   [$doc,$changes]=design_autofix($decorated,$resolve);$quality=design_quality($doc,$resolve);
   if(!empty($quality['errors']))continue;
   foreach(array_keys($doc['pages']) as $page)if(!design_preview_has_visible_text($doc,$page,$resolve))continue 2;
   $meta=['name'=>$p['name'],'family'=>$p['family'],'strategy'=>$p['strategy'],'palette'=>$p['palette'],'fonts'=>$p['fonts'],'rationale'=>$p['rationale'],'autofix'=>$changes,'quality'=>$quality,'slots'=>[],'jobs'=>[],'sequence_resources'=>$p['family']==='editorial_storyboard'?[]:$sequence,'page_photos'=>$p['family']==='editorial_storyboard'?$pagePhotos:[],'selected_source'=>$selectedSource,'editorial_style'=>$style];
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
/** Still slots of an automatic batch that the art director builds itself instead of
 * asking for a neural image: about one in three stills, at least one when there are
 * stills, rotated by batch so the share is stable but not always the same position.
 * Neural mode and the shared catalogue keep every slot neural. */
function proposal_design_slots(array $batch,array $plan):array {
 if(!empty($batch['shared'])||($batch['mode']??'')!=='auto')return [];
 $stills=[];foreach($plan['items'] as $i=>$item)if(in_array($item['kind']??'',['post','story_image'],true)&&!in_array($item['content_type']??'',['promotion','product','storytelling'],true)&&!in_array($item['media_preference']??'',['photo','video'],true))$stills[]=$i;
 if(!$stills)return [];
 // New plans are routed by art direction, not by an arbitrary quota. Old
 // persisted plans without a treatment retain the original deterministic policy.
 $directed=array_values(array_filter($stills,static fn($i)=>isset($plan['items'][$i]['art_direction']['treatment'])));
 if($directed)return array_values(array_filter($directed,static fn($i)=>in_array($plan['items'][$i]['art_direction']['treatment'],['typographic','geometric'],true)));
 $n=!empty($batch['search_brief'])?min(2,count($stills)):max(1,intdiv(count($stills),3));$offset=(int)$batch['id']%count($stills);$out=[];
 for($k=0;$k<$n;$k++)$out[]=$stills[($offset+$k*3)%count($stills)];
 return array_values(array_unique($out));
}
/** Exact original slots, scoped to this brand and batch. */
function proposal_design_existing_slots(PDO $db,array $batch):array {
 if(!empty($batch['shared'])||($batch['mode']??'')!=='auto')return [];
 $q=$db->prepare("SELECT JSON_UNQUOTE(JSON_EXTRACT(brief,'$.auto_slot')) FROM design_briefs WHERE tenant_id=? AND brand_id=? AND variation=? AND JSON_UNQUOTE(JSON_EXTRACT(brief,'$.auto_design'))='true'");
 $q->execute([(int)$batch['tenant_id'],(int)$batch['brand_id'],(int)$batch['id']]);
 return array_values(array_unique(array_map('intval',array_filter($q->fetchAll(PDO::FETCH_COLUMN),static fn($x)=>is_scalar($x)&&ctype_digit((string)$x)))));
}
/** Designs already stored for an automatic batch (idempotency across retries). */
function proposal_design_count(PDO $db,array $batch):int {
 if(!empty($batch['shared'])||($batch['mode']??'')!=='auto')return 0;
 $q=$db->prepare("SELECT COUNT(*) FROM design_briefs WHERE tenant_id=? AND brand_id=? AND variation=? AND JSON_UNQUOTE(JSON_EXTRACT(brief,'$.auto_design'))='true'");
 $q->execute([(int)$batch['tenant_id'],(int)$batch['brand_id'],(int)$batch['id']]);return (int)$q->fetchColumn();
}
/** Uploaded client photographs (not logos, AI results, stock or starter copies). */
function proposal_design_client_photos(PDO $db,int $tenant,int $brand,int $seed):array {
 require_once __DIR__.'/ResourceOrigin.php';require_once __DIR__.'/CreativeSources.php';
 $sources=creative_sources($db,$tenant,$brand);if(!in_array('brand',$sources,true))return [];
 $q=$db->prepare("SELECT id,provenance,source_provider FROM brand_resources WHERE tenant_id=? AND brand_id=? AND mime IN ('image/jpeg','image/png','image/webp') ORDER BY id DESC LIMIT 60");
 $q->execute([$tenant,$brand]);$ids=[];
 foreach($q->fetchAll() as $r){$p=json_decode((string)($r['provenance']??''),true)?:[];if(resource_origin($r)==='brand'&&($p['origin']??'')==='manual_upload')$ids[]=(int)$r['id'];}
 if(count($ids)<1)return [];
 $start=$seed%count($ids);return array_values(array_unique([$ids[$start],$ids[($start+1)%count($ids)]]));
}
/** One editable single-page design for an automatic slot, with the existing art
 * director: typographic, vector, data, geometric or client-photo compositions.
 * Returns false when no concept passes the design review (the slot then stays neural). */
/** A caption sentence as a list point: the layout numbers points itself, so drop the writer's own markers ("1️⃣", "2.", "-", "•"). */
function proposal_point_text(string $s):string {
 return trim((string)preg_replace('/^\s*(?:\d{1,2}\x{FE0F}?\x{20E3}|\d{1,2}[.)]|[-–—•·*▪►✓✔]|[\x{1F51F}])\s*/u','',trim($s)));
}
function proposal_single_design_store(PDO $db,array $batch,array $plan,array $item,int $index):bool {
 $tenant=(int)$batch['tenant_id'];$brand=(int)$batch['brand_id'];$actor=(int)$batch['user_id'];$id=(int)$batch['id'];
 $row=design_brand_row($db,$tenant,$brand);$kit=brand_kit($db,$tenant,$brand);$resolve=design_media_resolver($db,$tenant,$brand);
 $caption=trim((string)($item['social_caption']??''));$cta=mb_substr(trim((string)($item['editorial_cta']??'')),0,40);
 $points=[];foreach(preg_split('/(?<=[.!?])\s+|\R+|(?=\s\d\x{FE0F}?\x{20E3})/u',$caption,-1,PREG_SPLIT_NO_EMPTY)?:[] as $s){$s=proposal_point_text($s);if(str_starts_with($s,'#')||mb_strlen($s)<15||mb_strlen($s)>140)continue;$key=proposal_copy_key($s);$ck=proposal_copy_key($cta);if($ck!==''&&(str_starts_with($key,$ck)||str_starts_with($ck,$key)))continue;$points[]=$s;if(count($points)>=4)break;}
 // Select subject-relevant brand or global photos, never unrelated uploads.
 $photos=[];$selectedSource=null;
 $treatment=$item['art_direction']['treatment']??null;
 $graphic=in_array($treatment,['typographic','geometric'],true);
 $sources=$graphic?[]:array_values(array_intersect(creative_sources($db,$tenant,$brand),['brand','library']));
 if($sources){try{$selectedSource=creative_pick_resource($db,studio_config(),$tenant,$brand,$actor,creative_piece_from_spec($item),'image',1080,($item['kind']??'')==='story_image'?1920:1350,$sources,[],true);if($selectedSource)$photos=[(int)$selectedSource['resource']];}catch(RuntimeException|InvalidArgumentException $e){if($e instanceof PDOException)throw $e;error_log('Auto design library: '.get_class($e));}}
 // A requested photo or illustration is not fulfilled by an empty graphic when generation is allowed.
 if(!$photos&&in_array($treatment,['photographic','illustrated','mixed'],true)&&in_array('ai',creative_sources($db,$tenant,$brand),true))return false;
 // Visual message is authored independently of the caption. Only explicitly instructional designs use a list.
 $instructional=in_array($item['content_type']??null,['education','tips','tutorial','quiz','curiosity'],true);
 if(!$instructional)$points=[];
 $piece=count($points)>=3?'infographic':(count($points)===2?'educational':'post');
 $headline=mb_substr(trim((string)($item['title']??'')),0,120);if(mb_strlen($headline)<2)return false;
 // Idempotent across batch retries: one design per batch and slot.
 $q=$db->prepare("SELECT 1 FROM design_briefs WHERE tenant_id=? AND brand_id=? AND variation=? AND JSON_UNQUOTE(JSON_EXTRACT(brief,'$.auto_design'))='true' AND JSON_UNQUOTE(JSON_EXTRACT(brief,'$.auto_slot'))=? LIMIT 1");
 $q->execute([$tenant,$brand,$id,(string)$index]);if($q->fetchColumn())return true;
 // Single-message pieces carry the caption as body copy so the layout has real content.
 $body=proposal_screen_body($item);if(count($points)<2){if($body==='')return false;$points=[];}
 $kicker=mb_substr(trim((string)($row['name']??'')),0,40);
 $brief=cd_brief(['platform'=>$batch['platform']==='all'?'instagram':$batch['platform'],'piece'=>$piece,'body'=>$body,'kicker'=>$kicker,'format'=>(($item['kind']??'')==='story_image'?'story':'portrait'),'headline'=>$headline,'points'=>$points,'cta'=>$cta,'visual'=>mb_substr(trim((string)($item['editorial_visual_concept']??$item['image_prompt']??'')),0,500),'image_mode'=>$photos?'brand':'none','photos'=>$photos]);
 $brief['creative_concept']=$item['creative_concept']??['medium'=>$treatment];$brief['content_language']=$plan['language'];$brief['auto_design']=true;$brief['brand_signature']=$item['brand_signature']??null;$brief['explicit_topic']=!empty($item['explicit_topic']);$brief['auto_slot']=$index;$brief['auto_batch_id']=$id;$brief['search_keywords']=$item['search_keywords']??'';$brief['social_caption']=$caption;if(isset($item['fact_reference']))$brief['fact_reference']=$item['fact_reference'];if(isset($item['source_evidence']))$brief['source_evidence']=$item['source_evidence'];if(!empty($item['document_grounded']))$brief['document_grounded']=true;if(isset($item['editorial_play']))$brief['editorial_play']=$item['editorial_play'];
 $ctx=['kit'=>$kit,'brand'=>$row,'semantic'=>brand_semantic(brand_profile($db,$tenant,$brand)),'engine'=>false,'variation'=>$id+$index];
 $candidates=cd_proposals($brief,$ctx);
 if($graphic&&!cd_points_required($brief)){
  $preferred=$treatment==='geometric'?'geo_illustration':'type_poster';$strategies=cd_concepts()[$preferred]['strategies'];
  $preferredCandidates=cd_proposals($brief,$ctx+['art_direction'=>['concept'=>$preferred,'strategy'=>$strategies[($id+$index)%count($strategies)]]]);
  $candidates=array_merge($preferredCandidates,$candidates);
 }
 if($photos){$strategies=cd_concepts()['editorial_cover']['strategies'];$candidates=array_merge($candidates,cd_proposals($brief,$ctx+['art_direction'=>['concept'=>'editorial_cover','strategy'=>$strategies[($id+$index)%count($strategies)]]]));}
 // Reserve a vector-first option for part of the automatic graphic slots; keep
 // regular candidates as fallback if the thematic composition fails QA.
 if(!$graphic&&!$photos&&($id+$index)%2===1&&!cd_points_required($brief)){
  $strategies=cd_concepts()['geo_illustration']['strategies'];
  $vector=cd_proposals($brief,$ctx+['art_direction'=>['concept'=>'geo_illustration','strategy'=>$strategies[($id+$index)%count($strategies)]]]);
  $candidates=array_merge($vector,$candidates);
 }
 if(!$graphic&&!empty($batch['search_brief'])){
  // Rotate genuinely different visual systems; keep all regular options as QA fallbacks.
  $directions=$photos?['editorial_cover','visual_column','split_block','swiss_grid','type_poster']:['swiss_grid','geo_illustration','type_poster','statement_card','quote_mark'];
  $preferred=$directions[($id+$index)%count($directions)];$strategies=cd_concepts()[$preferred]['strategies'];
  $forced=cd_proposals($brief,$ctx+['art_direction'=>['concept'=>$preferred,'strategy'=>$strategies[($id+$index)%count($strategies)]]]);
  $candidates=array_merge($forced,$candidates);
 }
 if(count($points)<2&&($own=proposal_composition($db,$tenant,$brand,$brief,$resolve,'design:'.$id.':'.$index)))array_unshift($candidates,$own);
 // Review the actual documents, not the order in which the director returned them.
 $best=null;$bestScore=-INF;$history=composition_design_history($db,$tenant,$brand);
 $intent=['genre'=>$item['editorial_play']['genre']??$item['content_type']??'auto','medium'=>$treatment];
 foreach($candidates as $p){
  if($p['slots'])continue;
  // If a real photograph was chosen, it must actually appear in the composition.
  if($photos&&!array_filter($p['document']['pages'][0]['layers'],static fn($l)=>($l['type']??'')==='image'&&in_array((int)($l['resource']??0),$photos,true)))continue;
  [$doc,$changes]=design_autofix($p['document'],$resolve);$quality=design_quality($doc,$resolve);
  if(!empty($quality['errors']))continue;
  // Never persist an automatic still whose actual preview has no visible text.
  // Leave the slot available for the existing neural fallback if no concept renders.
  if(!design_preview_has_visible_text($doc,0,$resolve))continue;
  $family=(string)$p['family'];$fit=composition_intent_affinity($family,$intent);
  $repeat=0.;foreach(array_slice($history,0,8) as $rank=>$used)if($used===$family)$repeat+=20/(1+$rank);
  $score=100-5*(int)($quality['warnings']??0)+$fit-$repeat+($p['concept']==='composition'?5:0);
  if($graphic&&in_array($p['concept'],['geo_illustration','type_poster'],true))$score+=8;
  if($score>$bestScore){$bestScore=$score;$best=[$p,$doc,$changes,$quality];}
 }
 if(!$best)return false;
 [$p,$doc,$changes,$quality]=$best;
 $meta=['name'=>$p['name'],'family'=>$p['family'],'strategy'=>$p['strategy'],'palette'=>$p['palette'],'fonts'=>$p['fonts'],'rationale'=>$p['rationale'],'autofix'=>$changes,'quality'=>$quality,'slots'=>[],'jobs'=>[],'technique'=>$photos?'resource_photo_design':'graphic_design','art_direction'=>$item['art_direction']??null,'selected_source'=>$selectedSource,'native_svg'=>design_svg_supported($doc),'selection'=>['method'=>'reviewed_candidates','score'=>round($bestScore,1),'considered'=>count($candidates),'genre'=>$intent['genre']]];
  $db->beginTransaction();try{
   $db->prepare('INSERT INTO design_briefs(tenant_id,brand_id,user_id,brief,variation) VALUES(?,?,?,?,?)')->execute([$tenant,$brand,$actor,json_encode($brief,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$id]);
   $bid=(int)$db->lastInsertId();
   $db->prepare('INSERT INTO design_proposals(brief_id,tenant_id,position,concept,document,meta) VALUES(?,?,?,?,?,?)')->execute([$bid,$tenant,0,$p['concept'],json_encode($doc,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),json_encode($meta,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
   $db->commit();
  }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
  return true;
}
