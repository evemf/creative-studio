<?php
declare(strict_types=1);
require_once __DIR__.'/CreativeProject.php';
require_once __DIR__.'/TeachingBoard.php';
function presenter_lesson_styles():array{return ['photo_chalk'=>'Pizarra verde fotográfica','chalk'=>'Pizarra clásica','white'=>'Pizarra blanca','paper'=>'Cuaderno editorial','digital'=>'Pizarra digital','minimal'=>'Estudio minimalista','editorial'=>'Microformación · editorial arena','culture'=>'Curiosidades · estudio verde'];}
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
 if(in_array($style,['editorial','culture'],true)){
  $locale=[
   'es'=>['MICROFORMACIÓN','CULTURA GENERAL','Paso a paso','¿Por qué hay estaciones?','La Tierra tiene el eje inclinado.','A medida que orbita el Sol, cambia la iluminación de cada hemisferio.','Cuando un hemisferio recibe luz más directa, allí es verano.','¿Qué ocurre en el otro hemisferio?'],
   'ca'=>['MICROFORMACIÓ','CULTURA GENERAL','Pas a pas','Per què hi ha estacions?','La Terra té l’eix inclinat.','Mentre orbita el Sol, canvia la il·luminació de cada hemisferi.','Quan un hemisferi rep llum més directa, allà és estiu.','Què passa a l’altre hemisferi?'],
   'en'=>['MICRO-LESSON','GENERAL KNOWLEDGE','Step by step','Why do we have seasons?','Earth has a tilted axis.','As Earth orbits the Sun, each hemisphere receives changing sunlight.','When a hemisphere receives more direct sunlight, it is summer there.','What happens in the other hemisphere?'],
   'fr'=>['MICROFORMATION','CULTURE GÉNÉRALE','Pas à pas','Pourquoi y a-t-il des saisons ?','La Terre a un axe incliné.','En tournant autour du Soleil, chaque hémisphère reçoit une lumière différente.','Quand un hémisphère reçoit une lumière plus directe, c’est l’été.','Que se passe-t-il dans l’autre hémisphère ?']
  ][$language];
  $dark=$style==='culture';if($dark)$lines=array_slice($locale,3);
  $heading=$lines[0];$base=['textPos'=>'top','textStyle'=>'title','textColor'=>$dark?'#f3e8cd':'#252525','textBg'=>$dark?'#f3e8cd':'#ded8c9','textSize'=>48,'color'=>$dark?'#273a33':'#f3eddf','boardAccent'=>$dark?'#c5a363':'#aa8b50','boardStyle'=>$dark?'lesson_culture':'lesson_editorial','lessonLabel'=>$locale[$dark?1:0],'lessonTitle'=>$heading,'lessonFooter'=>$locale[2],'font'=>'modern','transition'=>'cut','motion'=>'none','textAnimation'=>'fade'];
  foreach($lines as $i=>$line)$scenes[]=array_replace($base,['duration'=>$i===0?4:6,'text'=>$i===0?($dark?$lines[1]:$locale[2]):preg_replace('/^\\d+\\. /u','',$line),'lessonNumber'=>$i>0&&$i<4?(string)$i:'','lessonTitle'=>$i===4?$line:$heading]);
  return creative_project(['aspect'=>$aspect,'script'=>implode("\n",$lines),'caption'=>$heading."\n".$lines[4],'scenes'=>$scenes],[]);
 }
 if($style!=='minimal'){
  $format=match($aspect){'16:9'=>'wide','4:5'=>'portrait','1:1'=>'square',default=>'story'};
  $doc=teaching_reel_document(['title'=>$lines[0],'steps'=>array_map(static fn($s)=>preg_replace('/^\\d+\\. /u','',$s),array_slice($lines,1,3)),'style'=>$style,'format'=>$format,'background_resource'=>$style==='photo_chalk'?$background:0,'design'=>['layout'=>'single','footer'=>$lines[4],'seconds'=>6]],'instagram');
  $doc['script']=implode("\n",$lines);foreach($doc['scenes'] as &$scene)$scene['textPos']='top';unset($scene);return $doc;
 }
 foreach($lines as $i=>$line)$scenes[]=['duration'=>$i===0?4:6,'text'=>$line,'textPos'=>'top','textStyle'=>'title','textColor'=>'#202b30','textBg'=>'#ffffff','textSize'=>48,'color'=>'#f4efe5','transition'=>'cut','motion'=>'none'];
 return creative_project(['aspect'=>$aspect,'script'=>implode("\n",$lines),'caption'=>$lines[0]."\n".$lines[4],'scenes'=>$scenes],[]);
}
