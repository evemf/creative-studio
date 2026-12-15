<?php
declare(strict_types=1);
require_once __DIR__.'/CreativeProject.php';
/** Editable starter, not a claim that a presenter or narration was generated. */
function presenter_lesson_document(string $aspect,string $language):array {
 $lessons=[
 'es'=>['Cómo formular una buena pregunta','1. Define qué quieres saber','2. Añade el contexto necesario','3. Pide una respuesta concreta','¿Qué quieres aprender hoy?'],
 'ca'=>['Com formular una bona pregunta','1. Defineix què vols saber','2. Afegeix el context necessari','3. Demana una resposta concreta','Què vols aprendre avui?'],
 'en'=>['How to ask a good question','1. Decide what you want to know','2. Add the necessary context','3. Ask for a specific answer','What do you want to learn today?'],
 'fr'=>['Comment poser une bonne question','1. Définis ce que tu veux savoir','2. Ajoute le contexte nécessaire','3. Demande une réponse précise','Que veux-tu apprendre aujourd’hui ?']];
 if(!isset($lessons[$language]))throw new InvalidArgumentException('Idioma no válido');
 $lines=$lessons[$language];$scenes=[];
 foreach($lines as $i=>$line)$scenes[]=['duration'=>$i===0?4:6,'text'=>$line,'textPos'=>'top','textStyle'=>'title','textColor'=>'#202b30','textBg'=>'#ffffff','textSize'=>48,'color'=>'#f4efe5','transition'=>'cut','motion'=>'none'];
 return creative_project(['aspect'=>$aspect,'script'=>implode("\n",$lines),'caption'=>$lines[0]."\n".$lines[4],'scenes'=>$scenes],[]);
}
