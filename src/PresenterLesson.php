<?php
declare(strict_types=1);
require_once __DIR__.'/CreativeProject.php';
require_once __DIR__.'/TeachingBoard.php';
function presenter_lesson_styles():array{return ['photo_chalk'=>'Pizarra verde fotográfica','chalk'=>'Pizarra clásica','white'=>'Pizarra blanca','paper'=>'Cuaderno editorial','digital'=>'Pizarra digital','minimal'=>'Estudio minimalista'];}
/** Editable starter, not a claim that a presenter or narration was generated. */
function presenter_lesson_document(string $aspect,string $language,string $style='minimal',int $background=0):array {
 if(!isset(presenter_lesson_styles()[$style]))throw new InvalidArgumentException('Estilo no válido');
 if($style==='photo_chalk'&&($aspect!=='9:16'||$background<=0))throw new InvalidArgumentException('La fotografía de pizarra requiere un recurso y formato 9:16.');
 $lessons=[
 'es'=>['Cómo formular una buena pregunta','1. Define qué quieres saber','2. Añade el contexto necesario','3. Pide una respuesta concreta','¿Qué quieres aprender hoy?'],
 'ca'=>['Com formular una bona pregunta','1. Defineix què vols saber','2. Afegeix el context necessari','3. Demana una resposta concreta','Què vols aprendre avui?'],
 'en'=>['How to ask a good question','1. Decide what you want to know','2. Add the necessary context','3. Ask for a specific answer','What do you want to learn today?'],
 'fr'=>['Comment poser une bonne question','1. Définis ce que tu veux savoir','2. Ajoute le contexte nécessaire','3. Demande une réponse précise','Que veux-tu apprendre aujourd’hui ?']];
 if(!isset($lessons[$language]))throw new InvalidArgumentException('Idioma no válido');
 $lines=$lessons[$language];$scenes=[];
 if($style!=='minimal'){
  $format=match($aspect){'16:9'=>'wide','4:5'=>'portrait','1:1'=>'square',default=>'story'};
  $doc=teaching_reel_document(['title'=>$lines[0],'steps'=>array_map(static fn($s)=>preg_replace('/^\\d+\\. /u','',$s),array_slice($lines,1,3)),'style'=>$style,'format'=>$format,'background_resource'=>$style==='photo_chalk'?$background:0,'design'=>['layout'=>'single','footer'=>$lines[4],'seconds'=>6]],'instagram');
  $doc['script']=implode("\n",$lines);foreach($doc['scenes'] as &$scene)$scene['textPos']='top';unset($scene);return $doc;
 }
 foreach($lines as $i=>$line)$scenes[]=['duration'=>$i===0?4:6,'text'=>$line,'textPos'=>'top','textStyle'=>'title','textColor'=>'#202b30','textBg'=>'#ffffff','textSize'=>48,'color'=>'#f4efe5','transition'=>'cut','motion'=>'none'];
 return creative_project(['aspect'=>$aspect,'script'=>implode("\n",$lines),'caption'=>$lines[0]."\n".$lines[4],'scenes'=>$scenes],[]);
}
