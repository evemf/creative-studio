<?php
declare(strict_types=1);
/** Curated original copy and institutional evidence. No model-generated factual claims. */
function cultural_editorial_cards(string $lang):array {
 $entries=[
 ['venus','NASA Science','https://science.nasa.gov/venus/venus-facts/',
 ['Quan un gir dura més que un any','Venus triga uns 243 dies terrestres a girar sobre el seu eix i uns 225 a completar una òrbita al voltant del Sol. Parlem de la rotació, no del dia solar.','Quin planeta t’agradaria explorar?','Recreació il·lustrativa.'],
 ['Un giro más largo que un año','Venus tarda unos 243 días terrestres en girar sobre su eje y unos 225 en completar una órbita alrededor del Sol. Hablamos de la rotación, no del día solar.','¿Qué planeta te gustaría explorar?','Recreación ilustrativa.'],
 ['A spin longer than a year','Venus takes about 243 Earth days to spin once on its axis and about 225 to orbit the Sun. This comparison refers to rotation, not the solar day.','Which planet would you explore?','Illustrative recreation.'],
 'Scientific editorial illustration of cloud-covered Venus and its orbital path around the Sun, carefully separated depth planes, a clear sphere with thick yellowish cloud layers, dark unobtrusive space, elegant composition with room for separately typeset labels. Not a real telescope image.',
 'Scientific illustrative animation of cloud-covered Venus rotating slowly about its axis while moving on an orbital path; use a fixed wide viewpoint and a readable final arrangement. Illustrative time compression, not real-time motion.'],
 ['photography','Library of Congress','https://www.loc.gov/item/today-in-history/november-18/',
 ['Quan la llum es va fer memòria','Entre 1826 i 1827, Joseph Nicéphore Niépce va desenvolupar un procediment per obtenir una fotografia permanent. El 1829 es va associar amb Louis Daguerre per perfeccionar-lo.','Quina imatge guardaries per sempre?','Recreació històrica il·lustrativa.'],
 ['Cuando la luz se hizo memoria','Entre 1826 y 1827, Joseph Nicéphore Niépce desarrolló un procedimiento para obtener una fotografía permanente. En 1829 se asoció con Louis Daguerre para perfeccionarlo.','¿Qué imagen guardarías para siempre?','Recreación histórica ilustrativa.'],
 ['When light became memory','In 1826–27, Joseph Nicéphore Niépce developed a process to make a permanent photograph. He partnered with Louis Daguerre in 1829 to refine the technique.','Which image would you keep forever?','Illustrative historical recreation.'],
 'Museum-style historical reconstruction of an early nineteenth-century camera obscura on a wooden workbench beside a window, brass fittings, subtle dust in side light, tactile materials, no identifiable person, period-inspired objects, close editorial composition.',
 'A close stable shot of an anonymous adult hand lifting a small metal plate beside an early camera on a workbench, then tilting it gently toward window light. Real weight, contact shadows, subtle reflections; illustrative reconstruction rather than archival footage.'],
 ['castells','UNESCO','https://ich.unesco.org/en/RL/human-towers-castells-00364',
 ['Una cultura que s’aixeca en equip','Els castells, torres humanes de les festes populars catalanes, formen part de la llista representativa del patrimoni cultural immaterial de la UNESCO des del 2010. Són una tradició que es transmet amb la pràctica col·lectiva.','Quina tradició del teu poble t’emociona?','Il·lustració inspirada en la tradició.'],
 ['Una cultura que crece en equipo','Los castells, torres humanas de las fiestas populares catalanas, forman parte de la lista representativa del patrimonio cultural inmaterial de la UNESCO desde 2010. Es una tradición que se transmite mediante la práctica colectiva.','¿Qué tradición de tu pueblo te emociona?','Ilustración inspirada en la tradición.'],
 ['A tradition built together','Castells, human towers associated with Catalan festivities, have been on UNESCO’s Representative List of Intangible Cultural Heritage since 2010. The tradition is passed on through collective practice.','Which local tradition moves you?','Illustration inspired by the tradition.'],
 'Textured editorial illustration of a Catalan town square during a castell festival, adult participants in coordinated plain shirts and dark waist sashes preparing the base together, warm natural sunlight, distinct silhouettes and a respectful focus on collective effort. No identifiable real group.',
 'Medium illustrative shot of adult participants gathering shoulder to shoulder to form a base in a Catalan town square, coordinated small movements and natural weight shifts. The camera follows one person joining the group, then settles on the collective preparation.']
 ];
 $index=['ca'=>3,'es'=>4,'en'=>5][$lang]??null;if($index===null)return [];
 $out=[];foreach($entries as $e){
  [$title,$body,$cta,$notice]=$e[$index];$label=match($lang){'ca'=>'Font','en'=>'Source',default=>'Fuente'};
  $out[]=['title'=>$title,'social_caption'=>$body."\n".$notice."\n".$cta."\n".$label.': '.$e[1].' — '.$e[2],'cta'=>$cta,'angle'=>'Documented cultural or scientific discovery: '.$e[0],'image_prompt'=>$e[6],'video_prompt'=>$e[7],'editorial_layout'=>'photo','stock_topic'=>null,'hashtags'=>'','fact_reference'=>['id'=>$e[0],'source'=>$e[1],'url'=>$e[2],'visual_notice'=>$notice]];
 }return $out;
}
function cultural_editorial_resolve(array $slots,array $memory,array $seen,int $seed):array {
 $pool=cultural_editorial_cards($memory['language']);if($pool){$offset=$seed%count($pool);$pool=array_merge(array_slice($pool,$offset),array_slice($pool,0,$offset));}
 $accepted=[];$diagnostics=[];
 foreach($slots as $slot=>$base){
  foreach($pool as $c){
   $qa=proposal_editorial_quality($c,$memory,$seen,$base['kind']);if(!$qa['passed'])continue;
   $accepted[$slot]=['candidate'=>$c,'quality'=>$qa,'origin'=>'curated_fact'];
   $seen[]=['title'=>$c['title'],'caption'=>$c['social_caption'],'image_prompt'=>$c['image_prompt']];break;
  }
  if(!isset($accepted[$slot]))$diagnostics[$slot]=['no_unused_curated_fact'];
 }
 return ['accepted'=>$accepted,'diagnostics'=>$diagnostics,'unfilled'=>array_keys(array_diff_key($slots,$accepted))];
}
