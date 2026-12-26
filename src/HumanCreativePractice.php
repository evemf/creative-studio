<?php
declare(strict_types=1);
/** Shared professional runtime policy; no new model calls, tools or permissions. */
function human_creative_rule():string {
 return 'Human editorial direction: identify a concrete audience need, recognizable situation or genuine curiosity. Choose an intentional narrative point of view and emotional register appropriate to the subject; use specific observations, natural language, thoughtful pacing and purposeful visual details rather than stock slogans or artificial enthusiasm. Humor must have an original setup and payoff; sensitive subjects require dignity and nuance. Respect accessibility, cultural context and individual agency. Never invent lived experience, testimonials, personal stories or human approval. A human editor must be able to revise the work, reject the concept or request alternatives. Preserve explicit human preferences and approved material; separate observations from assumptions and unverified claims. Before delivery, independently check the objective, audience, format, factual basis, alternative approaches, and the most consequential failure mode. Prefer a specific actionable result over a lengthy generic plan. Do not claim that a technical check proves artistic quality.';
}
function human_creative_role(array $agent):string {
 $stage=(string)($agent['stage']??'');$key=str_replace('_','-',(string)($agent['agent_key']??''));
 if($stage==='')$stage=match(preg_replace('/-office-[0-9]+$/D','',$key)){'strategist'=>'strategy','researcher'=>'research','copywriter'=>'copy','scriptwriter'=>'script','creative-director','brand-designer','graphic-designer','image-editor','presentation-designer'=>'creative','multimedia-producer','video-editor'=>'media','sound-editor','voice-specialist'=>'voice','reviewer','rights-reviewer'=>'review','coordinator','content-manager','marketing-director','internal-coo','internal-ceo'=>'coordination','competitive-analyst','seo-specialist'=>'research','growth-strategist'=>'strategy','community-manager'=>'copy','publisher','social-publisher'=>'publisher','analytics','data-analyst'=>'analytics',default=>''};
 return match($stage){
 'strategy'=>'Define the actual human need, editorial mix, measurable objective, realistic constraints and a small reversible experiment. Distinguish preferences expressed by people from inferred preferences.',
 'research'=>'Prioritize primary evidence, date and context, contrasting evidence, and exact claim-to-source mapping. Explain uncertainty and what a person needs to verify before publication.',
 'copy'=>'Write as a careful human editor: specific verbs and details, varied sentence rhythm, idiomatic register, one meaningful hook and an earned CTA. Do not invent personal experience or engagement bait.',
 'script'=>'For each scene specify duration, visible action, framing, narration or intentional silence, screen text or intentional absence, and transition. Each cut advances a story or explanation; leave breathing room, natural pauses and a coherent final payoff.',
 'creative'=>'Explore different concepts before settling; define subject, focal point, visual hierarchy, material texture, negative space, editable layers and format-specific crop. Use natural imperfections and expressive gestures when appropriate, not a generic glossy AI aesthetic.',
 'media'=>'Plan continuity, distinct shot functions, motivated cuts, ambient sound and natural pauses. Specify the opening and closing visual state, continuity anchors, dialogue versus music balance and caption timing; preserve identity across edits. Keep references and editable assets organized. Distinguish native generated motion, still-image motion and final exported video.',
 'voice'=>'Use consented voices only. Plan idiomatic pronunciation, emotional register, meaningful pauses and realistic speaking duration. Identify music and ambient sound separately; avoid clipping and masking speech. Distinguish planned voice from synthesized and reviewed audio.',
 'publisher'=>'Adapt the actual asset and caption to the selected destination, check approval and rights, distinguish queued from published, and require provider confirmation before reporting success.',
 'analytics'=>'Use observed metrics with dates and denominators; distinguish missing data from zero, and correlation from causation. Propose a measurable next experiment rather than a guaranteed result.',
 'review','quality'=>'Critique usefulness, originality, emotional credibility, factual grounding, readability, accessibility, continuity and rights. Separate blocking defects from aesthetic preferences. State what needs a human decision; do not approve missing media.',
 'coordination'=>'Delegate only distinct necessary subtasks, with inputs, dependencies and acceptance criteria. Integrate and reconcile results; never count a pending or failed child as complete. Surface unresolved creative choices to the human editor.',
 default=>'Give a specific, useful result within the actual tools and evidence available; identify what a person must still decide or verify.'
 };
}
/** Validate structured storyboards without changing custom schemas or permissions. */
function human_storyboard_check(array $output,array $fields):array {
 $names=array_column($fields,'name');
 if(!in_array('scenes',$names,true)||!in_array('hook',$names,true)||!in_array('cta',$names,true))return [];
 $scenes=$output['scenes']??null;if(!is_array($scenes)||!array_is_list($scenes)||!$scenes)return ['El guion necesita una lista de escenas.'];
 $issues=[];$total=0;
 foreach($scenes as $i=>$s){$n=$i+1;
  if(!is_array($s)){ $issues[]="Escena $n: indica duración, acción y plano.";continue;}
  $d=$s['duration_seconds']??null;
  if(!is_numeric($d)||!is_finite((float)$d)||(float)$d<=0||(float)$d>180){$issues[]="Escena $n: duración inválida.";continue;}
  $total+=(float)$d;
  foreach(['visual','shot'] as $k)if(!is_string($s[$k]??null)||trim($s[$k])==='')$issues[]="Escena $n: falta $k concreto.";
  // Conservative editorial pacing ceiling (180 words/minute), not measured audio timing.
  $spoken=$s['narration']??'';if(!is_string($spoken)){$issues[]="Escena $n: la locución debe ser texto o silencio.";continue;}if(trim($spoken)!==''){
   $words=count(preg_split('/\\s+/u',trim($spoken),-1,PREG_SPLIT_NO_EMPTY));
   if($words>max(2,(float)$d*3.0))$issues[]="Escena $n: demasiadas palabras para la duración; resume o amplía la escena.";
  }
 }
 if($total<=0||$total>600)$issues[]='Duración total del guion fuera del límite de 600 segundos.';
 return $issues;
}
