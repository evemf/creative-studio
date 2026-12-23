<?php
declare(strict_types=1);
require __DIR__.'/../src/ProposalEditorial.php';
function editorial_assert(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);}
$slots=['piece_1'=>['kind'=>'post'],'piece_2'=>['kind'=>'reel_video'],'piece_3'=>['kind'=>'story_image']];
$memory=['name'=>'EveliaX','language'=>'ca'];
$local=proposal_editorial_library('technology','ca');
editorial_assert(count($local)>=3,'Missing Catalan editorial concepts');
foreach(['ca','es','en'] as $lang){
 foreach(['technology','coffee','craft','design','nature','work'] as $sector)foreach(proposal_editorial_library($sector,$lang) as $c){
  $report=proposal_editorial_quality($c,['name'=>'Example','language'=>$lang],[],'reel_video');
  editorial_assert($report['passed'],$lang.'/'.$sector.': '.implode(',',$report['failures']));
 }
}
editorial_assert(proposal_editorial_sector('Desenvolupadora web i IA')==='technology','Wrong brand sector');
editorial_assert(proposal_editorial_sector('Marca sense context')===null,'Random sector chosen');
$invalid=$local[0];$invalid['title']='Descobreix EveliaX';
editorial_assert(!proposal_editorial_quality($invalid,$memory,[],'post')['passed'],'Generic title accepted');
editorial_assert(!proposal_editorial_quality(proposal_editorial_library('technology','es')[0],$memory,[],'post')['passed'],'Wrong language accepted');
editorial_assert(!proposal_editorial_quality($local[0],$memory,[['title'=>$local[0]['title'],'caption'=>$local[0]['social_caption']]],'post')['passed'],'Repeated proposal accepted');
$calls=[];
$r=proposal_editorial_resolve($slots,$memory,[],function($pending,$attempt)use(&$calls,$local){
 $calls[]=array_keys($pending);
 if($attempt===0)return ['items'=>[['slot'=>'piece_1','kind'=>'post']+$local[0],['slot'=>'piece_2','kind'=>'reel_video','video_prompt'=>'']+$local[1]]];
 return ['items'=>[['slot'=>'piece_2','kind'=>'reel_video']+$local[1]]];
},$local);
editorial_assert($calls===[['piece_1','piece_2','piece_3'],['piece_2','piece_3']],'Accepted pieces regenerated');
// Models echo the example kind: an explicit slot ID decides, and the slot's own rules still apply.
$echo=proposal_editorial_candidates(['items'=>[['slot'=>'piece_2','kind'=>'post']+$local[1]]],$slots);
editorial_assert(count($echo['piece_2']??[])===1,'Explicit slot with an echoed kind discarded');
$echo=proposal_editorial_candidates(['items'=>[['kind'=>'post']+$local[1]]],$slots);
editorial_assert(!isset($echo['piece_2']),'A kind without slot ID matched the wrong slot');
editorial_assert(count($r['accepted'])===3&&$r['accepted']['piece_1']['origin']==='model'&&$r['accepted']['piece_2']['origin']==='model_repair'&&$r['accepted']['piece_3']['origin']==='local_editorial','Partial recovery failed');
$calls=0;
$r=proposal_editorial_resolve($slots,$memory,[],function()use(&$calls){$calls++;throw new RuntimeException('Unavailable');},$local);
editorial_assert($calls===1&&count($r['accepted'])===3,'Offline recovery retried provider or lost candidates');
$r=proposal_editorial_resolve($slots,$memory,[],static function(){throw new RuntimeException('Unavailable');},[]);
editorial_assert(!$r['accepted']&&count($r['unfilled'])===3,'Invented fallback');
echo "Editorial quality, localized recovery, distinct slots and bounded repairs OK\n";

$raw=$local[0];unset($raw['editorial_layout']);$raw['social_caption']='Abans de donar una web per acabada, prova-la amb el polze: els botons han de ser fàcils de tocar i el text s’ha de llegir sense ampliar.';
$normalized=proposal_editorial_candidates([['kind'=>'post']+$raw],$slots);
editorial_assert(isset($normalized['piece_1'][0])&&$normalized['piece_1'][0]['editorial_layout']==='photo'&&str_contains($normalized['piece_1'][0]['social_caption'],$raw['cta']),'Safe normalization failed');
editorial_assert(proposal_editorial_candidates([['kind'=>'post']+$raw],['a'=>['kind'=>'post'],'b'=>['kind'=>'post']])===[],'Ambiguous candidate assigned');

// A provider response with no valid slot must fail inside the model router.
try{proposal_editorial_validate_response(['items'=>[['slot'=>'piece_1','kind'=>'post']+$invalid]],$slots,$memory,[]);throw new LogicException('Invalid provider response accepted');}catch(RuntimeException $err){}
$one=['items'=>[['slot'=>'piece_1','kind'=>'post']+$local[0]]];
editorial_assert(proposal_editorial_validate_response($one,$slots,$memory,[])===$one,'Useful partial response not retained');
$copy=$local[1];$copy['image_prompt']=$local[0]['image_prompt'];
$duplicateVisual=proposal_editorial_quality($copy,$memory,[['title'=>$local[0]['title'],'caption'=>$local[0]['social_caption'],'image_prompt'=>$local[0]['image_prompt']]],'reel_video');
editorial_assert(in_array('near_duplicate_visual',$duplicateVisual['failures'],true),'Same visual concept accepted for different copy');
$repair=proposal_editorial_select(['items'=>[['slot'=>'piece_1','kind'=>'post']+$local[0],['slot'=>'piece_2','kind'=>'reel_video']+$copy]],$slots,$memory,[]);
editorial_assert(isset($repair['accepted']['piece_1'])&&!isset($repair['accepted']['piece_2'])&&in_array('near_duplicate_visual',$repair['diagnostics']['piece_2'],true),'Visual duplicate not isolated for repair');
echo "Provider admission and distinct visual concepts OK\n";

editorial_assert(proposal_editorial_sector('','nature')==='nature'&&proposal_editorial_sector('','work')==='work','Explicit catalogue fallback topics not available');
foreach(['nature','work'] as $topic)editorial_assert(count(proposal_editorial_library($topic,'es'))>=2,'Generic catalogue topic lacks variety');


$mix=[['kind'=>'post'],['kind'=>'reel_video'],['kind'=>'story_image']];
editorial_assert(proposal_meme_slot($mix,2,'work','auto')===0&&proposal_meme_slot($mix,3,'work','auto')===1,'Meme image/video rotation');
editorial_assert(proposal_meme_slot($mix,2,'culture','auto')===null&&proposal_meme_slot($mix,2,'work','ideas')===null,'Protected editorial mode');
editorial_assert(proposal_meme_slot($mix,2,'work','neural')===0&&proposal_meme_slot($mix,3,'work','neural')===1,'Neural image/video meme rotation');
editorial_assert(proposal_meme_slot([['kind'=>'post'],['kind'=>'post'],['kind'=>'post'],['kind'=>'post']],5,'nature','neural')===1,'Generic image catalogue reserves a meme slot');
$slot=['m'=>['kind'=>'post','engagement_meme'=>true]];
$raw=['slot'=>'m','kind'=>'post']+$local[0];
editorial_assert(!proposal_editorial_select(['items'=>[$raw]],$slot,$memory,[])['accepted'],'Meme without punchline admitted');
$raw['meme_caption']=['top'=>'Quan el desplegament funciona','bottom'=>'I encara no has fet el cafè'];
editorial_assert(isset(proposal_editorial_select(['items'=>[$raw]],$slot,$memory,[])['accepted']['m']),'Valid original meme rejected');
editorial_assert(proposal_meme_caption(['top'=>'El mateix text','bottom'=>'El mateix text'])===null,'Identical setup and punchline');
echo "Automatic meme slots and editorial admission OK\n";

$offline=proposal_editorial_resolve($slot,$memory,[],static function(){throw new RuntimeException('Offline');},$local);
editorial_assert(isset($offline['accepted']['m'])&&empty($offline['accepted']['m']['candidate']['meme_caption']),'Missing joke preserves normal editorial fallback');

require_once __DIR__.'/../src/ProposalNarration.php';
$spoken=proposal_narration_plan('The light changes as the camera moves.','en',8);
editorial_assert($spoken!==null&&$spoken['voice']==='af_heart','Kokoro script rejected');
editorial_assert(proposal_narration_plan('Aquest és el nostre projecte en català.','ca',8)===null,'Unsupported Catalan Kokoro route');
editorial_assert(proposal_narration_plan('The light changes as the camera moves.','es',8)===null,'Wrong spoken language accepted');
editorial_assert(proposal_narration_plan('The light changes as the camera moves. #viral','en',8)===null,'Hashtags spoken');
editorial_assert(proposal_narration_plan('The light changes as the camera moves.','en',3)===null,'Script too long for clip');
$voiceSpec=['auto_proposal'=>true,'proposal_narration'=>$spoken];
editorial_assert(!proposal_narration_enabled($voiceSpec,[],['ai']),'Paid narration enabled by default');
editorial_assert(proposal_narration_enabled($voiceSpec,['proposal_narration'=>true],['ai']),'Opt-in ignored');
editorial_assert(!proposal_narration_enabled($voiceSpec+['shared_editorial'=>true],['proposal_narration'=>true],['ai']),'Shared catalogue could spend on voice');
editorial_assert(!proposal_narration_enabled($voiceSpec,['proposal_narration'=>true],['brand']),'AI source preference bypassed');
editorial_assert(!proposal_narration_enabled($voiceSpec+['audio_declined'=>true],['proposal_narration'=>true],['ai']),'Audio refusal ignored');
echo "Proposal narration and spending opt-in contracts OK\n";

$strictMemory=['name'=>'Example','language'=>'es','interests'=>['tecnología','programación web'],'require_brand_relevance'=>true];
$coffee=proposal_editorial_library('coffee','es')[0];
editorial_assert(in_array('brand_topic_unrelated',proposal_editorial_quality($coffee,$strictMemory,[],'post')['failures'],true),'Unrelated brand content admitted');

$carouselSlots=['c'=>['kind'=>'carousel']];
$carouselMemory=$memory+['require_carousel_slides'=>true];
$car=['slot'=>'c','kind'=>'carousel']+$local[0];
editorial_assert(!proposal_editorial_select(['items'=>[$car]],$carouselSlots,$carouselMemory,[])['accepted'],'Caption alone admitted as carousel');
$car['carousel_slides']=[['title'=>'Botons fàcils de tocar','body'=>'Comprova si pots tocar els botons amb una sola mà.'],['title'=>'Text que es llegeixi bé','body'=>'Augmenta la mida del text si has de fer zoom.']];
$checked=proposal_editorial_select(['items'=>[$car]],$carouselSlots,$carouselMemory,[]);
editorial_assert(isset($checked['accepted']['c'])&&$checked['accepted']['c']['candidate']['carousel_slides']===$car['carousel_slides'],'Authored Catalan slides lost or rejected');
$bad=$car;$bad['carousel_slides'][1]=$bad['carousel_slides'][0];
editorial_assert(!proposal_editorial_select(['items'=>[$bad]],$carouselSlots,$carouselMemory,[])['accepted'],'Repeated carousel slide accepted');
$bad=$car;$bad['carousel_slides'][0]['body']=str_repeat('Text tallat ',25);
editorial_assert(!proposal_editorial_select(['items'=>[$bad]],$carouselSlots,$carouselMemory,[])['accepted'],'Oversized carousel text clipped instead of rejected');
$bad=$car;$bad['carousel_slides'][0]['title']=$car['title'];
editorial_assert(!proposal_editorial_select(['items'=>[$bad]],$carouselSlots,$carouselMemory,[])['accepted'],'Cover copied onto an interior page');
echo "Authored carousel page validation OK\n";

// A different title and image with the same moving shot must not be a new reel.
$reels=['a'=>['kind'=>'reel_video'],'b'=>['kind'=>'reel_video']];
$motionCopy=$local[1];$motionCopy['video_prompt']=$local[0]['video_prompt'];
$motionSelection=proposal_editorial_select(['items'=>[['slot'=>'a']+$local[0],['slot'=>'b']+$motionCopy]],$reels,$memory,[]);
editorial_assert(isset($motionSelection['accepted']['a'])&&!isset($motionSelection['accepted']['b'])&&in_array('near_duplicate_motion',$motionSelection['diagnostics']['b'],true),'Copied motion passed as a different reel');
$motionRepair=proposal_editorial_resolve($reels,$memory,[],static function($pending,$attempt,$diagnostics,$history)use($local,$motionCopy){
 if(!$attempt)return ['items'=>[['slot'=>'a']+$local[0],['slot'=>'b']+$motionCopy]];
 editorial_assert(array_keys($pending)===['b']&&in_array('near_duplicate_motion',$diagnostics['b'],true),'Repair did not isolate duplicate motion');
 editorial_assert($history[0]['video_prompt']===$local[0]['video_prompt'],'Repair lost accepted moving shot');
 return ['items'=>[['slot'=>'b']+$local[1]]];
},[]);
editorial_assert(count($motionRepair['accepted'])===2&&$motionRepair['accepted']['b']['origin']==='model_repair','Distinct moving shot was not repaired');
$history=[];for($i=24;$i>=1;$i--)$history[]=['title'=>'Idea '.$i,'video_prompt'=>'Motion '.$i];
$seen=proposal_editorial_history(['recent_proposals'=>$history,'recent_publications'=>[['caption'=>'Last publication']]]);
$seen[]=['title'=>'Accepted sibling','video_prompt'=>'Distinct sibling motion'];$prompt=proposal_editorial_prompt_history($seen);
editorial_assert(count($prompt)===8&&$prompt[6]['title']==='Idea 24'&&$prompt[7]['motion_concept']==='Distinct sibling motion','Prompt missed most recent reel or accepted sibling');
$record=proposal_editorial_history_entry(['title'=>'Saved reel','editorial_visual_concept'=>'Original visual','editorial_motion_concept'=>'Original motion','video_prompt'=>'Renderer boilerplate']);
editorial_assert($record['video_prompt']==='Original motion'&&$record['image_prompt']==='Original visual','Saved history stored renderer boilerplate instead of creative brief');
editorial_assert(proposal_editorial_history_entry(['video_prompt'=>'Old renderer boilerplate'])['video_prompt']==='','Legacy motion is not a reliable original brief');
echo "Reel motion diversity, selective repair and latest-first history OK\n";

$fruitMemory=['name'=>'Test','language'=>'ca','require_brand_relevance'=>true,'semantic'=>['keywords_primary'=>['manzana'],'niche'=>'desenvolupament web','keywords_secondary'=>['software']],'interests'=>['manzana','software']];
$old=$local[0];$old['hashtags']=['#manzana'];
$oldReport=proposal_editorial_quality($old,$fruitMemory,[],'post');
editorial_assert(in_array('brand_topic_unrelated',$oldReport['failures'],true),'Historic niche or hashtag alone passed primary topic gate');
$apple=$local[0];$apple['title']='Tria una poma per esmorzar';$apple['social_caption']='Si vols preparar un esmorzar amb poma, talla-la abans de servir. Combina-la amb els ingredients que ja tens a casa i escull la textura que més t’agradi.';$apple['cta']='Prova-ho demà';$apple['angle']='Una idea d’esmorzar amb fruita';
$report=proposal_editorial_quality($apple,$fruitMemory,[],'post');
editorial_assert(!in_array('brand_topic_unrelated',$report['failures'],true),'Catalan synonym did not meet Spanish primary keyword');
$searchMemory=array_replace($memory,['explicit_search_topic'=>'manzana']);
editorial_assert(in_array('requested_topic_unrelated',proposal_editorial_quality($old,$searchMemory,[],'post')['failures'],true),'A requested theme was not validated on actual copy');
editorial_assert(!in_array('requested_topic_unrelated',proposal_editorial_quality($apple,$searchMemory,[],'post')['failures'],true),'Requested theme did not accept multilingual matching copy');
editorial_assert(!brand_editorial_current($fruitMemory,['title'=>'Programació web','caption'=>'Aprèn a crear una API','tags'=>['manzana']]),'Old work with a matching tag entered the new topic inventory');
editorial_assert(!brand_editorial_current($fruitMemory,['title'=>'Programació web','caption'=>'Aprèn a crear una API','explicit_topic'=>true,'search_keywords'=>'manzana']),'Unrelated earlier explicit result entered inventory');
editorial_assert(brand_editorial_current($fruitMemory,['title'=>'Com triar les pomes','caption'=>'Conserva-les a casa']),'Related current work disappeared');
echo "Current primary and explicit subject gate, no hashtag substitution\n";

$focused=['name'=>'Example','language'=>'ca','require_brand_relevance'=>true,'semantic'=>['keywords_primary'=>['web','automatització']]];
$slotFocus=['p'=>['kind'=>'post','editorial_focus'=>['automatització']]];
$first=['slot'=>'p','kind'=>'post']+$local[0];
$next=['slot'=>'p','kind'=>'post','visual_medium'=>'illustrated','visual_concept'=>'A visual metaphor for mapping steps']+$local[1];
$bad=proposal_editorial_select(['items'=>[$first]],$slotFocus,$focused,[]);
editorial_assert(isset($bad['accepted']['p']),'An otherwise relevant idea was discarded just for a rotating topic hint');
$parsed=proposal_editorial_candidates(['items'=>[$next]],$slotFocus);
editorial_assert(($parsed['p'][0]['visual_medium']??null)==='illustrated'&&($parsed['p'][0]['visual_concept']??null)==='A visual metaphor for mapping steps','Creative concept not retained');
