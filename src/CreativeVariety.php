<?php
declare(strict_types=1);
/** Editorial directions are distinct visual/narrative grammars, not fixed copy or brand palettes. */
function creative_direction_slot(int $batch,int $slot,string $kind):array{
 $moving=in_array($kind,['reel','reel_video','story_video','video','short_video'],true);
 $directions=$moving?[
 ['observation','Documentary action','Observe one specific natural action with motivated framing and a meaningful payoff.'],
 ['demonstration','Visual demonstration','Show a real process in a coherent sequence; establish state, action and result.'],
 ['reveal','Cinematic reveal','Reveal a relevant detail through physical subject movement, then settle on a clear composition.'],
 ['detail','Material close-up','Use tactile details and restrained camera movement to communicate one useful idea.'],
 ['contrast','Visual contrast','Show contrasting states without invented claims; preserve spatial and subject continuity.'],
 ['reaction','Human-scale story','Use a relatable concrete event and an authentic response; avoid generic stock gestures.'],
 ['cause_effect','Cause and effect','Establish a clear physical cause and show its observable consequence within one coherent take.'],
 ['perspective','Subjective perspective','Use a motivated point of view and natural interaction with the environment to reveal a useful detail.']
 ]:[
 ['editorial','Editorial magazine','Asymmetrical grid, intentional negative space, a distinctive focal image and a concise typographic hierarchy.'],
 ['conceptual','Conceptual illustration','A specific visual metaphor that communicates the idea, not generic ornamental shapes.'],
 ['documentary','Documentary photograph','Observe a believable moment or detail; do not imply synthetic imagery is evidence.'],
 ['typography','Typography-led','Make the meaningful words the composition, using deliberate scale, alignment and rhythm; editable text, not generated lettering.'],
 ['diagram','Explanatory graphic','Use a purposeful spatial relationship or visual sequence to clarify a concept; no invented data.'],
 ['collage','Editorial collage','Combine complementary visual fragments with clear hierarchy; no duplicated stock filler.'],
 ['still_life','Art-directed still life','Give the relevant object or material a sculptural composition and meaningful context.'],
 ['minimal','Restrained visual statement','One striking visual relationship and purposeful whitespace, not a generic centered card.'],
 ['sequence','Sequential editorial illustration','Communicate a concrete progression through distinct visual states, with a clear reading order and editable labels.'],
 ['comparison','Visual comparison','Use a deliberate side-by-side or contrasting composition with consistent scale; never imply an unsupported product comparison.'],
 ['cutpaper','Paper and material craft','Use purposeful cut-paper shapes, tactile edges and a restrained palette to express a specific idea.'],
 ['perspective','Unexpected perspective','Choose a distinctive viewpoint that reveals an overlooked relationship, not decorative distortion.']
 ];
 $index=(($batch%count($directions))+($slot%count($directions))+2*count($directions))%count($directions);
 [$id,$label,$instruction]=$directions[$index];return ['id'=>$id,'label'=>$label,'instruction'=>$instruction];
}
function creative_direction_repetition(array $candidate,array $history):float{
 $layout=$candidate['editorial_layout']??'';$medium=$candidate['visual_medium']??'';$angle=creative_variety_angle($candidate['angle']??$candidate['editorial_angle']??'');$penalty=0.;
 foreach(array_reverse(array_slice($history,-10)) as $rank=>$prior){
  if($layout!==''&&$layout===($prior['editorial_layout']??null))$penalty+=5/(1+$rank);
  if($medium!==''&&$medium===($prior['visual_medium']??null))$penalty+=4/(1+$rank);
  if($angle!==''&&$angle===creative_variety_angle($prior['angle']??$prior['editorial_angle']??''))$penalty+=8/(1+$rank);
 }return min(18.,$penalty);
}

function creative_variety_angle(mixed $angle):string {
 if(!is_string($angle)||!preg_match('//u',$angle))return '';
 return trim(preg_replace('/[^\\p{L}\\p{N}]+/u',' ',mb_strtolower($angle))??'');
}
