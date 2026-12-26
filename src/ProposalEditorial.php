<?php
declare(strict_types=1);
require_once __DIR__.'/ProposalComposition.php';
require_once __DIR__.'/LanguageDetect.php';
require_once __DIR__.'/ContentLanguage.php';
require_once __DIR__.'/CarouselCopy.php';
require_once __DIR__.'/EditorialPlaybook.php';

/** One editorial contract for model output, repair, local editorial concepts and admission. */
function proposal_editorial_text(mixed $value,int $max):string {
 if(!is_string($value)||!preg_match('//u',$value))return '';
 $value=trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u','',$value)??'');
 return mb_strlen($value)<=$max?$value:'';
}
function proposal_editorial_words(string $value):array {
 return array_values(array_unique(array_filter(explode(' ',proposal_copy_key($value)),static fn($w)=>mb_strlen($w)>2)));
}
function proposal_editorial_similarity(string $a,string $b):float {
 $aa=proposal_editorial_words($a);$bb=proposal_editorial_words($b);
 if(!$aa||!$bb)return 0.;
 if(proposal_copy_key($a)===proposal_copy_key($b))return 1.;
 if(count($aa)<4||count($bb)<4)return 0.;
 return count(array_intersect($aa,$bb))/max(1,count(array_unique(array_merge($aa,$bb))));
}
/** Preserve the original creative brief, not the boilerplate added by the renderer. */
require_once __DIR__.'/CreativeVariety.php';
function proposal_editorial_history_entry(array $candidate):array {
 return ['editorial_layout'=>$candidate['editorial_layout']??'','visual_medium'=>$candidate['visual_medium']??($candidate['art_direction']['treatment']??''),'title'=>mb_substr((string)($candidate['title']??''),0,100),
  'caption'=>mb_substr((string)($candidate['social_caption']??''),0,400),'angle'=>mb_substr((string)($candidate['editorial_angle']??$candidate['angle']??''),0,180),
  'image_prompt'=>mb_substr((string)($candidate['editorial_visual_concept']??''),0,1300),
  'video_prompt'=>mb_substr((string)($candidate['editorial_motion_concept']??''),0,900),'visual_subject'=>mb_substr((string)($candidate['visual_subject']??''),0,140)];
}
/** Sources are newest-first. Keep the latest ideas at the end so a partial
 * repair sees the accepted siblings as well as the most recent prior proposals. */
function proposal_editorial_history(array $memory):array {
 $publications=array_map(static fn($prior)=>['caption'=>(string)($prior['caption']??'')],$memory['recent_publications']??[]);
 return array_merge(array_reverse($publications),array_reverse($memory['recent_proposals']??[]));
}
function proposal_editorial_prompt_history(array $history):array {
 return array_map(static fn($p)=>['title'=>mb_substr((string)($p['title']??''),0,100),
  'caption'=>mb_substr((string)($p['caption']??''),0,160),'angle'=>mb_substr((string)($p['angle']??''),0,180),
  'visual_concept'=>mb_substr((string)($p['image_prompt']??''),0,180),
  'motion_concept'=>mb_substr((string)($p['video_prompt']??''),0,180),'visual_subject'=>mb_substr((string)($p['visual_subject']??''),0,140)],array_slice($history,-8));
}
function proposal_editorial_quality(array $candidate,array $memory,array $seen,string $kind):array {
 require_once __DIR__.'/BrandEditorialFit.php';
 $title=proposal_editorial_text($candidate['title']??null,60);
 $caption=proposal_editorial_text($candidate['social_caption']??null,2200);
 $image=proposal_editorial_text($candidate['image_prompt']??null,1300);
 $video=proposal_editorial_text($candidate['video_prompt']??null,900);
 $cta=proposal_editorial_text($candidate['cta']??null,140);
 $angle=proposal_editorial_text($candidate['angle']??null,180);
 $fail=[];$points=[];
 $proof=null;if(!empty($memory['require_source_evidence'])){if(!($proof=editorial_source_proof($candidate,$memory['editorial_sources']??[])))$fail[]='missing_source_evidence';}
 $subject=proposal_copy_key((string)($candidate['visual_subject']??''));
 if($subject!=='')foreach($seen as $prior){$old=proposal_copy_key((string)($prior['visual_subject']??''));if($old!==''&&($subject===$old||proposal_editorial_similarity($subject,$old)>=.75)){$fail[]='near_duplicate_subject';break;}}
 $slides=carousel_copy_normalize($candidate['carousel_slides']??null);$slideText=carousel_copy_text($slides);
 if($kind==='carousel'&&!empty($memory['require_carousel_slides'])&&(!$slides||mb_strlen($cta)>40))$fail[]='missing_carousel_slides';
 if($slides){$hook=carousel_copy_key($title);$action=carousel_copy_key($cta);foreach($slides as $slide)if(in_array(carousel_copy_key($slide['title']),[$hook,$action],true)||carousel_copy_key($slide['body'])===$action)$fail[]='repeated_carousel_message';}
 if(!empty($memory['require_screen_copy'])&&proposal_screen_body($candidate)===''&&!proposal_meme_caption($candidate['meme_caption']??null))$fail[]='missing_screen_copy';
 $copyOk=proposal_fresh_copy($title,$caption,(string)$memory['name'],$seen);
 $words=count(preg_split('/\s+/u',proposal_copy_key($caption),-1,PREG_SPLIT_NO_EMPTY));
 $generic=preg_match('/^(descubre|descobreix|discover|conoce|coneix|unlock|transforma|revoluciona)\b/u',proposal_copy_key($title))===1;
 if(!$copyOk||$generic||$words<15)$fail[]='copy_missing_generic_or_repeated';
 $points['copy']=$copyOk&&!$generic&&$words>=15?($words>=24&&$words<=85?25:20):0;
 $duplicate=false;
 foreach($seen as $prior)if(proposal_editorial_similarity($caption,(string)($prior['caption']??''))>=.75||proposal_editorial_similarity($title,(string)($prior['title']??''))>=.8){$duplicate=true;break;}
 if($duplicate)$fail[]='near_duplicate';$points['originality']=$duplicate?0:15;
 // Distinct headlines are not enough if the proposed shots are identical.
 // Compare only substantial visual directions, not common short style terms.
 $visualDuplicate=false;
 foreach($seen as $prior){
  $old=(string)($prior['image_prompt']??'');
  if(count(proposal_editorial_words($old))>=12&&count(proposal_editorial_words($image))>=12
    &&(proposal_copy_key($old)===proposal_copy_key($image)||proposal_editorial_similarity($image,$old)>=.90)){$visualDuplicate=true;break;}
 }
 if($visualDuplicate){$fail[]='near_duplicate_visual';$points['originality']=0;}
 $screen=proposal_screen_body($candidate);$language=studio_detect_language($caption.' '.$title.' '.$cta.' '.$screen.' '.$slideText);
 if($language!==$memory['language'])$fail[]='content_language';
 if($language===$memory['language']&&studio_language_mixing($title."\n".$caption."\n".$cta."\n".$screen."\n".$slideText,$memory['language'])){$fail[]='mixed_language';$language=null;}
 $points['language']=$language===$memory['language']?15:0;
 if(mb_strlen($angle)<12)$fail[]='missing_angle';
 $points['angle']=mb_strlen($angle)>=12?10:0;
 if(mb_strlen($cta)<5)$fail[]='missing_cta';
 $points['cta']=mb_strlen($cta)>=5?10:0;
 $imageOk=mb_strlen($image)>=90&&count(proposal_editorial_words($image))>=12;
 if(!$imageOk)$fail[]='weak_visual_direction';
 $points['visual']=$imageOk?(mb_strlen($image)>=150?15:11):0;
 $layout=$candidate['editorial_layout']??null;
 if(!in_array($layout,proposal_editorial_styles(),true))$fail[]='missing_layout';
 $points['layout']=in_array($layout,proposal_editorial_styles(),true)?5:0;
 $isVideo=in_array($kind,['reel_video','story_video'],true);
 $motionOk=!$isVideo||(mb_strlen($video)>=70&&count(proposal_editorial_words($video))>=10);
 // New cover images and captions do not make a reel different when its action is copied.
 if($isVideo&&$motionOk){
  foreach($seen as $prior){
   $old=(string)($prior['video_prompt']??'');
   if(count(proposal_editorial_words($old))>=10&&
      (proposal_copy_key($old)===proposal_copy_key($video)||proposal_editorial_similarity($video,$old)>=.90)){
    $fail[]='near_duplicate_motion';$points['originality']=0;break;
   }
  }
 }
 if(!$motionOk)$fail[]='weak_motion_direction';
 $points['format']=$motionOk?(!$isVideo||mb_strlen($video)>=120?5:3):0;
 $fit=brand_editorial_fit($memory,['title'=>$title,'caption'=>$caption.' '.$screen.' '.$slideText.' '.implode(' ',array_filter((array)($candidate['hashtags']??[]),'is_string')),'angle'=>$angle,'kind'=>$kind,'platform'=>$memory['platform']??'']);if(($memory['semantic']['emoji_style']??'')==='none'&&preg_match('/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}]/u',$title.' '.$caption.' '.$screen.' '.$slideText))$fail[]='brand_emoji_preference';
 if($fit['excluded']||brand_editorial_exclusions($memory,['title'=>$image.' '.$video]))$fail[]='brand_topic_excluded';
 $narration=is_string($candidate['narration']??null)?$candidate['narration']:'';
 $actualCopy=$title.' '.$caption.' '.$screen.' '.$slideText.' '.$narration;
 if(brand_editorial_exclusions($memory,['title'=>$narration]))$fail[]='brand_topic_excluded';
 // Relevance must be visible in the actual publication, not just tags or internal angle.
 $copyFit=brand_editorial_fit($memory,['title'=>$actualCopy]);
 $topic=trim((string)($memory['explicit_search_topic']??''));
 if($topic!==''){
  if(!creative_discovery_topic_matches($actualCopy,$topic))$fail[]='requested_topic_unrelated';
 }elseif(!empty($memory['require_brand_relevance'])){
  if(brand_editorial_seed_terms($memory)?!brand_editorial_primary_matches($memory,$actualCopy):(empty($copyFit['matched'])&&empty($copyFit['related'])&&empty($copyFit['semantic_matched'])&&empty($copyFit['semantic_related'])))$fail[]='brand_topic_unrelated';
 }
 return ['passed'=>!$fail,'score'=>array_sum($points),'brand_fit'=>$fit,'checks'=>$points,'failures'=>array_values(array_unique($fail)),'method'=>'editorial_heuristic_v1','language'=>$language,'source_evidence'=>$proof];
}

/** Reserve one existing slot for humor without increasing production quotas. */
function proposal_meme_slot(array $items,int $seed,string $topic,string $mode):?int {
 if($topic==='culture'||!in_array($mode,['auto','neural'],true))return null;
 $eligible=[];foreach($items as $i=>$item)if(in_array($item['kind']??'',['post','reel_video'],true))$eligible[]=$i;
 return $eligible?$eligible[max(0,$seed)%count($eligible)]:null;
}
function proposal_meme_caption(mixed $raw):?array {
 if(!is_array($raw))return null;
 $top=proposal_editorial_text($raw['top']??null,80);$bottom=proposal_editorial_text($raw['bottom']??null,80);
 if(mb_strlen($top)<5||mb_strlen($bottom)<5||proposal_copy_key($top)===proposal_copy_key($bottom))return null;
 return ['top'=>$top,'bottom'=>$bottom];
}
/** Parse only bounded candidate fields. Slot IDs prevent accidental format reassignment. */
function proposal_editorial_candidates(array $response,array $slots):array {
 $items=$response['items']??$response['proposals']??(array_is_list($response)?$response:[]);
 if(!is_array($items))return [];
 if(isset($items['title']))$items=[$items];
 $out=[];
 foreach(array_slice($items,0,9,true) as $key=>$raw){
  if(!is_array($raw))continue;
  $slot=$raw['slot']??(is_string($key)&&isset($slots[$key])?$key:null);
  // A unique explicit kind safely identifies the slot even when a small model omits its ID.
  if($slot===null&&is_string($raw['kind']??null)){
   $matches=array_keys(array_filter($slots,static fn($base)=>$base['kind']===$raw['kind']));
   if(count($matches)===1)$slot=$matches[0];
  }
  if($slot===null&&count($slots)===1)$slot=array_key_first($slots);
  if(!is_string($slot)||!isset($slots[$slot]))continue;
  // An explicit slot ID is authoritative: models often echo the example kind ("post") for a reel slot.
  // The slot's own kind drives the quality review; a kind only identifies the slot when the ID is missing.
  if(!isset($raw['slot'])&&isset($raw['kind'])&&$raw['kind']!==$slots[$slot]['kind'])continue;
  $candidate=[];
  foreach(['title'=>60,'social_caption'=>2200,'image_prompt'=>1300,'video_prompt'=>900,'cta'=>140,'angle'=>180,'screen_body'=>140] as $field=>$max){
   $alias=match($field){'social_caption'=>'caption','image_prompt'=>'visual','video_prompt'=>'motion',default=>$field};
   $candidate[$field]=proposal_editorial_text($raw[$field]??$raw[$alias]??null,$max);
  }
  // Creative intent accompanies the accepted copy through rendering; optional for legacy editors.
  if(in_array($raw['visual_medium']??null,['typographic','geometric','photographic','illustrated','mixed','audiovisual'],true))$candidate['visual_medium']=$raw['visual_medium'];
  $connection=proposal_editorial_text($raw['visual_concept']??null,240);
  if($connection!=='')$candidate['visual_concept']=$connection;
  if($slots[$slot]['kind']==='carousel')$candidate['carousel_slides']=carousel_copy_normalize($raw['carousel_slides']??null);
  if(in_array($slots[$slot]['kind'],['reel_video','story_video'],true))$candidate['narration']=proposal_editorial_text($raw['narration']??null,180);
  // Conservative image-first composition when layout is omitted; explicit invalid layouts still fail.
  $candidate['editorial_layout']=is_string($raw['editorial_layout']??null)?$raw['editorial_layout']:'photo';
  if($candidate['social_caption']!==''&&$candidate['cta']!==''&&!str_contains(proposal_copy_key($candidate['social_caption']),proposal_copy_key($candidate['cta']))){
   $withCta=$candidate['social_caption']."\n\n".$candidate['cta'];
   if(mb_strlen($withCta)<=2200)$candidate['social_caption']=$withCta;
  }
  $candidate['hashtags']=is_array($raw['hashtags']??null)?implode(' ',array_slice(array_filter($raw['hashtags'],'is_string'),0,8)):'';
  $candidate['stock_topic']=is_string($raw['stock_topic']??null)?$raw['stock_topic']:null;
  foreach(['visual_subject'=>140,'evidence_ref'=>40,'evidence_quote'=>280] as $field=>$max){$v=proposal_editorial_text($raw[$field]??null,$max);if($v!=='')$candidate[$field]=$v;}
  if(!empty($slots[$slot]['engagement_meme']))$candidate['meme_caption']=proposal_meme_caption($raw['meme_caption']??null);
  // Do not convert an arbitrary caption into a made-up headline or visual direction.
  $out[$slot][]=$candidate;
 }
 return $out;
}

/** Bounded local editorial library. Localized, substantive teaching angles, no brand claims.
 * Each entry has a unique hook, useful copy, specific CTA and a visual concept.
 * Unknown businesses are not assigned a random sector. */
function proposal_editorial_library(string $sector,string $lang):array {
 $catalog=[
 'technology'=>[
 ['ca'=>['El mòbil també és el client','Abans de donar una web per acabada, prova-la amb el polze: els botons han de ser fàcils de tocar, el text s’ha de llegir sense ampliar i el formulari no ha de fer perdre el fil. Una pantalla bonica no és prou.','Prova una pàgina amb el mòbil.'],
  'es'=>['El móvil también es el cliente','Antes de dar una web por terminada, pruébala con el pulgar: los botones deben ser fáciles de tocar, el texto debe leerse sin ampliar y el formulario no debe hacer perder el hilo. Una pantalla bonita no basta.','Prueba una página con el móvil.'],
  'en'=>['Design for the thumb','Before calling a website finished, test it with your thumb. Buttons should be easy to tap, text should be readable without zooming, and forms should keep the user oriented. A beautiful screen is not enough.','Test one page on your phone.'],
  'angle'=>'Practical mobile usability test','visual'=>'Close-up of a hand testing a smartphone interface at a desk, a larger monitor softly out of focus, natural side lighting, readable silhouette and deliberate empty space at upper left, no readable interface text.','motion'=>'A gentle push toward a hand interacting with the phone, a single natural tap, then a short pause; coherent lighting, stable phone geometry and no changes to the interface layout.'],
 ['ca'=>['Automatitzar abans d’entendre?','Si una tasca es repeteix, dibuixa primer què entra, què en surt i quines decisions necessiten una persona. Així pots automatitzar la part mecànica sense perdre el control quan apareix una excepció.','Tria una tasca i descriu-ne el procés.'],
  'es'=>['¿Automatizar antes de entender?','Si una tarea se repite, dibuja primero qué entra, qué sale y qué decisiones necesitan una persona. Así puedes automatizar la parte mecánica sin perder el control cuando aparece una excepción.','Elige una tarea y describe su proceso.'],
  'en'=>['Map it before automating it','If a task repeats, first draw its inputs, outputs and the decisions that need a person. Then automate the mechanical steps without losing control when an exception comes up.','Pick a repetitive task and map it.'],
  'angle'=>'Practical automation workflow','visual'=>'Overhead editorial photograph of hands arranging three blank paper cards and connecting them with a pencil on a warm desk, subtle shadows, clean diagonal arrangement, room for a lower-left title.','motion'=>'Overhead locked camera as a hand slides the middle blank card into position and draws a connecting line, realistic paper movement, consistent tabletop and shadows.'],
 ['ca'=>['Quan la IA s’equivoca','Una resposta que sembla convincent no és una garantia. Contrasta les dades amb la font original, comprova els exemples i revisa allò que la IA ha donat per suposat abans de publicar o incorporar el resultat al projecte.','Revisa una resposta abans de reutilitzar-la.'],
  'es'=>['Cuando la IA se equivoca','Una respuesta que parece convincente no es una garantía. Contrasta los datos con la fuente original, comprueba los ejemplos y revisa lo que la IA ha dado por supuesto antes de publicar o incorporar el resultado al proyecto.','Revisa una respuesta antes de reutilizarla.'],
  'en'=>['When AI gets it wrong','A convincing answer is not a guarantee. Compare its facts with the original source, check its examples and examine its assumptions before publishing or incorporating the result into a project.','Verify one answer before reusing it.'],
  'angle'=>'AI verification and human review','visual'=>'Editorial still life of a magnifying glass over printed abstract diagrams and an open notebook beside a laptop, directional daylight, refined warm neutral palette, crisp focal detail, no legible letters.','motion'=>'Locked oblique camera: a hand lifts the magnifying glass, moves it across two marks in the notebook and sets it down; visible optical refraction, stable background.'],
 ['ca'=>['El detall que ningú veu','Quan una web es carrega, no només importa el disseny. Revisa el pes de les imatges, elimina recursos que no fas servir i comprova què passa amb una connexió lenta. El rendiment també forma part de l’experiència.','Comprova el pes de la portada.'],
  'es'=>['El detalle que nadie ve','Cuando una web carga, no solo importa el diseño. Revisa el peso de las imágenes, elimina recursos que no usas y comprueba qué sucede con una conexión lenta. El rendimiento también forma parte de la experiencia.','Comprueba el peso de la portada.'],
  'en'=>['The detail nobody sees','When a website loads, design is only part of the experience. Check image sizes, remove unused resources and see what happens on a slow connection. Performance is part of the experience too.','Check the weight of your homepage.'],
  'angle'=>'Web performance as user experience','visual'=>'Macro editorial photograph of a laptop keyboard and a small stopwatch beside it, subtle warm window light, shallow depth of field, strong diagonal composition, no readable text or digits.','motion'=>'Locked macro shot: a fingertip presses the stopwatch button, then the hand moves onto the keyboard and presses two keys in succession; stable objects, crisp action, no distorted keys.'],
 ['ca'=>['Un error és una pista','Abans de modificar codi a l’atzar, reprodueix l’error amb el mínim de passos, anota què esperaves i què ha passat, i canvia una sola variable cada vegada. Això ajuda a trobar la causa i no només a amagar el símptoma.','Escriu els passos per reproduir un error.'],
  'es'=>['Un error es una pista','Antes de modificar código al azar, reproduce el error con el mínimo de pasos, anota qué esperabas y qué ocurrió, y cambia una sola variable cada vez. Así puedes encontrar la causa y no solo esconder el síntoma.','Escribe los pasos para reproducir un error.'],
  'en'=>['A bug is a clue','Before changing code at random, reproduce the bug with the fewest steps possible, record what you expected and what happened, and change one variable at a time. Find the cause rather than hiding the symptom.','Write down the steps to reproduce a bug.'],
  'angle'=>'Debugging method','visual'=>'Close editorial view of a pencil marking one item on a notebook beside a laptop, layered desk objects, soft practical light, purposeful lower-left text space, no readable lettering.','motion'=>'Locked close camera as a pencil circles a single abstract mark in a notebook; natural hand movement, consistent geometry, restrained focus pull.']
 ],
 'coffee'=>[
 ['ca'=>['El cafè comença abans del glop','Quan prepares cafè, fixa’t en l’aroma abans de tastar-lo. Deixa que es refredi una mica i compara com canvia la percepció del gust. No cal tenir un vocabulari expert per descobrir què t’agrada.','Tasta el mateix cafè a dues temperatures.'],
  'es'=>['El café empieza antes del sorbo','Cuando prepares café, fíjate en el aroma antes de probarlo. Deja que se enfríe un poco y compara cómo cambia la percepción del sabor. No necesitas vocabulario experto para descubrir qué te gusta.','Prueba el mismo café a dos temperaturas.'],
  'en'=>['Before the first sip','When you prepare coffee, notice its aroma before tasting it. Let it cool a little and compare how your perception of flavour changes. You do not need expert vocabulary to discover what you enjoy.','Taste the same coffee at two temperatures.'],
  'angle'=>'Coffee tasting ritual','visual'=>'Macro editorial close-up of a hand holding a small coffee pitcher above a ceramic cup, coffee beginning to pour, roasted beans and contrasting blue glazed ceramics, hard angled sunlight, tactile detail.','motion'=>'Locked close camera as a continuous stream of coffee pours from the pitcher into the cup, the surface rises and swirls; the hand tilts the pitcher upright, the stream stops and ripples settle.']
 ],
 'craft'=>[
 ['ca'=>['El procés també forma part','Abans de valorar una peça acabada, observa el material, les unions i els petits detalls. El procés ajuda a entendre les decisions que donen forma a l’objecte i per què el resultat no sempre és idèntic.','Fixa’t en un detall d’una peça feta a mà.'],
  'es'=>['El proceso también cuenta','Antes de valorar una pieza acabada, observa el material, las uniones y los pequeños detalles. El proceso ayuda a entender las decisiones que dan forma al objeto y por qué el resultado no siempre es idéntico.','Fíjate en un detalle de una pieza hecha a mano.'],
  'en'=>['The process matters too','Before judging a finished piece, look at its material, joints and small details. The process helps explain the decisions that shape an object and why the result is not always identical.','Notice one detail in a handmade object.'],
  'angle'=>'Material craftsmanship','visual'=>'Editorial detail of a woodworking bench with a hand inspecting the grain of a small finished wooden object, natural sidelight and tactile surfaces, no branded tools or text.','motion'=>'Locked macro camera: a hand turns the wooden object through a quarter turn, traces the grain with a fingertip and places it down; visible action and consistent geometry.']
 ],
 'nature'=>[
 ['ca'=>['Un bosc té molts plans','Quan miris un bosc, fixa’t en tres distàncies: les fulles que tens a prop, els troncs del mig i la llum del fons. La mateixa escena canvia segons el detall que decideixes observar.','Mira una escena natural des de més a prop.'],
  'es'=>['Un bosque tiene muchos planos','Cuando mires un bosque, fíjate en tres distancias: las hojas cercanas, los troncos del medio y la luz del fondo. La misma escena cambia según el detalle que decides observar.','Mira una escena natural desde más cerca.'],
  'en'=>['A forest has many layers','Look at a forest through three distances: the nearby leaves, the middle trunks and the light beyond. The same scene changes depending on the detail you choose to observe.','Look at a natural scene from closer up.'],
  'angle'=>'Observe foreground and depth','visual'=>'Close low-angle editorial photograph of dew-covered fern leaves in the foreground, layered trunks and soft morning light farther away, deep green and amber palette, precise textures and no text.','motion'=>'Locked close shot as a fern frond bends in the breeze and droplets fall onto a moss-covered branch; the background trunks remain stable while the subject moves.'],
 ['ca'=>['L’aigua també dibuixa','Una bassa tranquil·la pot semblar un mirall fins que una gota o una fulla en modifica la superfície. Observa com el reflex es transforma i torna a recuperar la forma.','Busca un reflex que canviï amb el moviment.'],
  'es'=>['El agua también dibuja','Una charca tranquila puede parecer un espejo hasta que una gota o una hoja modifica su superficie. Observa cómo el reflejo se transforma y vuelve a recuperar su forma.','Busca un reflejo que cambie con el movimiento.'],
  'en'=>['Water draws its own lines','A calm pool can look like a mirror until a drop or a leaf changes its surface. Watch the reflection transform and gradually recover its shape as the ripples fade.','Find a reflection that changes with movement.'],
  'angle'=>'Reflection and changing patterns','visual'=>'Overhead close-up of a shallow clear pond reflecting golden branches, one floating leaf offset from the centre, organic circular patterns and a restrained cool blue and ochre palette.','motion'=>'Static overhead camera captures a single droplet striking the pond, concentric ripples spreading across the reflected branches, then slowly dissipating; one continuous natural event.']
 ],
 'work'=>[
 ['ca'=>['Una tasca, un primer pas','Quan una tasca sembla massa gran, escriu només el primer pas que pots fer ara. Separa allò que necessites decidir del que ja pots començar i deixa la resta per a després.','Tria el primer pas d’una tasca pendent.'],
  'es'=>['Una tarea, un primer paso','Cuando una tarea parece demasiado grande, escribe solo el primer paso que puedes hacer ahora. Separa lo que necesitas decidir de lo que ya puedes empezar y deja el resto para después.','Elige el primer paso de una tarea pendiente.'],
  'en'=>['One task, one first step','When a task feels too big, write down only the first step you can take now. Separate what needs a decision from what you can start and leave the rest for later.','Choose the first step of an unfinished task.'],
  'angle'=>'Practical task decomposition','visual'=>'Editorial top-down composition with a hand arranging three contrasting blank paper cards on a dark blue work surface, a single yellow card as the focal point, hard side light and no lettering.','motion'=>'Overhead fixed camera as a hand separates one bright paper card from a small pile, moves the other cards aside and places the chosen card in the centre of the frame.'],
 ['ca'=>['La pausa abans de revisar','Quan acabis un document o una proposta, aparta’l uns minuts abans de revisar-lo. Torna-hi amb una pregunta concreta: s’entén la idea principal sense haver de llegir-ho tot?','Revisa una feina amb aquesta pregunta.'],
  'es'=>['La pausa antes de revisar','Cuando termines un documento o una propuesta, apártalo unos minutos antes de revisarlo. Vuelve con una pregunta concreta: ¿se entiende la idea principal sin tener que leerlo todo?','Revisa un trabajo con esta pregunta.'],
  'en'=>['A pause before the review','When you finish a document or a proposal, set it aside for a few minutes before reviewing it. Return with a concrete question: can someone understand the main idea without reading everything?','Review one piece of work with that question.'],
  'angle'=>'Review from the audience perspective','visual'=>'Side-angle editorial photograph of an open notebook with abstract non-legible marks and a hand closing the cover, sculptural afternoon shadows, rust and charcoal accents, minimalist asymmetric framing.','motion'=>'Restrained side camera shows the hand closing the notebook, placing the pencil beside it, then returning to open it again at a different page; visible change and consistent lighting.']
 ],
 'design'=>[
 ['ca'=>['Què mires primer?','Abans d’afegir un element a un disseny, pregunta’t què hauria de veure primer la persona que el mira. Prova de reduir els elements secundaris i compara si la idea principal es distingeix millor.','Prova de treure un element secundari.'],
  'es'=>['¿Qué miras primero?','Antes de añadir un elemento a un diseño, pregúntate qué debería ver primero quien lo mira. Prueba a reducir los elementos secundarios y compara si la idea principal se distingue mejor.','Prueba a quitar un elemento secundario.'],
  'en'=>['What do you see first?','Before adding an element to a design, ask what the viewer should notice first. Try reducing the secondary elements and compare whether the main idea becomes clearer.','Try removing one secondary element.'],
  'angle'=>'Visual hierarchy exercise','visual'=>'Graphic editorial photograph of layered coloured paper shapes on a neutral table, one bold contrasting focal shape, asymmetrical composition, subtle paper texture and clean margins.','motion'=>'Overhead shot as a hand removes one small paper shape to reveal the focal form; consistent palette, natural shadows and no text.']
 ]
 ];
 $out=[];
 foreach($catalog[$sector]??[] as $i=>$entry){
  if(!isset($entry[$lang]))continue;
  [$title,$body,$cta]=$entry[$lang];
  $out[]=['title'=>$title,'social_caption'=>$body."\n\n".$cta,'cta'=>$cta,'angle'=>$entry['angle'],'image_prompt'=>$entry['visual'],'video_prompt'=>$entry['motion'],'editorial_layout'=>['poster','label','photo','upper','paper','lower'][$i%6],'stock_topic'=>match($sector){'coffee'=>'coffee','craft'=>'craft','technology'=>$i===3?'technology':null,default=>null}];
 }
 return $out;
}
function proposal_editorial_sector(string $description,?string $explicitTopic=null):?string {
 if($explicitTopic!==null)return in_array($explicitTopic,['technology','coffee','craft','design','nature','work'],true)?$explicitTopic:null;
 if(preg_match('/\b(?:web|software|frontend|front.end|developer|programaci[oó]|programador[ae]?|desenvolupador[ae]?|desarrollador[ae]?|inteligencia artificial|intel·ligència artificial)\b/iu',$description))return 'technology';
 if(preg_match('/\b(?:cafeter[ií]a|cafeteria|coffee shop|barista|tostador)\b/iu',$description))return 'coffee';
 if(preg_match('/\b(?:artesan[ií]a|artesania|craftsmanship|woodworking|carpinter[ií]a|fusteria)\b/iu',$description))return 'craft';
 if(preg_match('/\b(?:diseño|disseny|graphic design|design studio)\b/iu',$description))return 'design';
 return null;
}

/** Same admission logic for the provider router and selective slot repair. */
function proposal_editorial_select(array $response,array $slots,array $memory,array $seen):array {
 $accepted=[];$diagnostics=[];$candidates=proposal_editorial_candidates($response,$slots);
 foreach($slots as $slot=>$base){
  $best=null;$bestReport=null;$reasons=[];
  foreach($candidates[$slot]??[] as $candidate){
   $report=proposal_editorial_quality($candidate,$memory,$seen,$base['kind']);
   // The slot focus is a ranking preference, not a second hard rejection.
   // The brand-wide relevance and explicit search requirements remain mandatory.
   $focusMatch=false;
   if(!empty($memory['require_brand_relevance'])&&empty($memory['explicit_search_topic'])&&!empty($base['editorial_focus'])){
    $copy=$candidate['title'].' '.$candidate['social_caption'].' '.proposal_screen_body($candidate).' '.carousel_copy_text($candidate['carousel_slides']??[]);
    foreach($base['editorial_focus'] as $seed)if(is_string($seed)&&creative_discovery_topic_matches($copy,$seed)){$focusMatch=true;break;}
   }
   $report['assigned_focus_match']=$focusMatch;$report['diversity_penalty']=creative_direction_repetition($candidate,$seen);
   if(!empty($base['engagement_meme'])&&!proposal_meme_caption($candidate['meme_caption']??null)){$reasons[]='missing_meme_punchline';continue;}
   if(!$report['passed']){$reasons=array_merge($reasons,$report['failures']);continue;}
   if($bestReport===null||($report['score']+min(20,max(0,$report['brand_fit']['score']??0))+($focusMatch?8:0)-$report['diversity_penalty'])>($bestReport['score']+min(20,max(0,$bestReport['brand_fit']['score']??0))+(!empty($bestReport['assigned_focus_match'])?8:0)-($bestReport['diversity_penalty']??0))){$best=$candidate;$bestReport=$report;}
  }
  if($best!==null){
   $accepted[$slot]=['candidate'=>$best,'quality'=>$bestReport];
   $seen[]=['title'=>$best['title'],'caption'=>$best['social_caption'],'angle'=>$best['angle']??'','image_prompt'=>$best['image_prompt'],'video_prompt'=>$best['video_prompt']??'','visual_subject'=>$best['visual_subject']??'','editorial_layout'=>$best['editorial_layout']??'','visual_medium'=>$best['visual_medium']??''];
  }else $diagnostics[$slot]=array_values(array_unique($reasons?:['missing_candidate']));
 }
 return ['accepted'=>$accepted,'diagnostics'=>$diagnostics,'seen'=>$seen];
}
/** Reject a response with no usable idea inside IntelligenceEngine so it tries
 * the next authorized model. A useful partial response is retained, not billed again. */
function proposal_editorial_validate_response(array $response,array $slots,array $memory,array $seen):array {
 $selection=proposal_editorial_select($response,$slots,$memory,$seen);
 if(!$selection['accepted'])throw new EditorialRejected($selection['diagnostics']);
 return $response;
}
/** The model answered but no idea passed editorial review: a quality outcome with reasons, not a transport failure. */
final class EditorialRejected extends RuntimeException {
 public function __construct(public readonly array $diagnostics){
  $reasons=array_values(array_unique(array_merge(...array_values($diagnostics?:[[]]))));
  parent::__construct('Ninguna propuesta del modelo supera la revisión editorial'.($reasons?' ('.implode(', ',array_slice($reasons,0,8)).')':''));
 }
}

/** Shared bounded orchestration. Repair only missing slots, never re-request accepted ones.
 * On a transport failure do not make a second blind request. Local ideas are reviewed as such. */
function proposal_editorial_resolve(array $slots,array $memory,array $seen,callable $generate,array $fallback):array {
 $accepted=[];$diagnostics=[];$transportFailed=false;
 for($attempt=0;$attempt<2;$attempt++){
  $pending=array_diff_key($slots,$accepted);if(!$pending||$transportFailed)break;
  try{$response=$generate($pending,$attempt,$diagnostics,$seen);}
  // Rejected by review: keep the reasons and spend the bounded repair attempt on them.
  catch(EditorialRejected $e){foreach($pending as $slot=>$base)$diagnostics[$slot]=$e->diagnostics[$slot]??['missing_candidate'];continue;}
  catch(RuntimeException $e){if($e instanceof PDOException)throw $e;error_log("Editorial text engine: ".get_class($e).": ".mb_substr($e->getMessage(),0,300));$transportFailed=true;foreach($pending as $slot=>$base)$diagnostics[$slot]=['text_engine_unavailable'];break;}
  $selection=proposal_editorial_select($response,$pending,$memory,$seen);
  $seen=$selection['seen'];
  foreach($selection['accepted'] as $slot=>$result){$accepted[$slot]=$result+['origin'=>$attempt?'model_repair':'model'];unset($diagnostics[$slot]);}
  foreach($selection['diagnostics'] as $slot=>$reasons)$diagnostics[$slot]=$reasons;
 }
 foreach(array_diff_key($slots,$accepted) as $slot=>$base){
  $best=null;$bestReport=null;$bestRank=-INF;
  foreach($fallback as $candidate){
   // If the text engine cannot supply humor, preserve the normal editorial format.
   // A local non-humorous fallback must never be labelled a meme.
   $report=proposal_editorial_quality($candidate,$memory,$seen,$base['kind']);if(!$report['passed'])continue;
   $report['diversity_penalty']=creative_direction_repetition($candidate,$seen);$rank=$report['score']+min(20,max(0,$report['brand_fit']['score']??0))-$report['diversity_penalty'];if($rank>$bestRank){$best=$candidate;$bestReport=$report;$bestRank=$rank;}
  }
  if($best!==null){$accepted[$slot]=['candidate'=>$best,'quality'=>$bestReport,'origin'=>'local_editorial'];$seen[]=array_replace(proposal_editorial_history_entry($best),['image_prompt'=>$best['image_prompt'],'video_prompt'=>$best['video_prompt']??'']);unset($diagnostics[$slot]);}
 }
 return ['accepted'=>$accepted,'diagnostics'=>$diagnostics,'unfilled'=>array_keys(array_diff_key($slots,$accepted))];
}
