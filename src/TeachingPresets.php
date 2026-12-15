<?php
declare(strict_types=1);
/** Editorial presets are editable concepts, never finished media or model outputs. */
function teaching_presets(string $language='es'):array {
 return [
 'chalk-lesson'=>['name'=>'Microclase · pizarra real','title'=>'¿Qué es una API?','steps'=>['Tu aplicación solicita información.','La API conecta la aplicación con el servicio.','El servidor devuelve una respuesta.'],'style'=>'photo_chalk','format'=>'story','kind'=>'reel','font'=>'script','layout'=>'single','align'=>'center','seconds'=>5,'title_size'=>86,'body_size'=>64,'footer'=>'Una idea en cada microclase','tag'=>'MICROCLASE / 1'],
 'myth-fact'=>['name'=>'Mito frente a realidad','title'=>'¿Automatizar es perder el control?','steps'=>['MITO: automatizar significa delegar todas las decisiones.','REALIDAD: puedes definir reglas y aprobar cada resultado.','Empieza por una tarea repetitiva y fácil de medir.'],'style'=>'digital','format'=>'story','kind'=>'reel','font'=>'grotesk','layout'=>'single','align'=>'left','seconds'=>5,'title_size'=>92,'body_size'=>66,'footer'=>'Contrasta antes de decidir','tag'=>'MITO / REALIDAD'],
 'quick-tip'=>['name'=>'Consejo exprés · nota editorial','title'=>'Un minuto para trabajar mejor','steps'=>['Elige una tarea que repites cada semana.','Documenta los pasos antes de automatizarlos.'],'style'=>'paper','format'=>'story','kind'=>'story','font'=>'editorial','layout'=>'single','align'=>'left','seconds'=>5,'title_size'=>100,'body_size'=>66,'footer'=>'Guarda este consejo','tag'=>'NOTAS DE TRABAJO / 1'],
 'process-map'=>['name'=>'Mapa visual · paso a paso','title'=>'Del problema a la solución','steps'=>['Identifica el problema concreto.','Prueba una solución pequeña.','Mide el resultado y ajusta.'],'style'=>'white','format'=>'portrait','kind'=>'carousel','font'=>'modern','layout'=>'cards','align'=>'left','seconds'=>4,'title_size'=>82,'body_size'=>48,'footer'=>'Método en tres pasos','tag'=>'GUÍA VISUAL / 1'],
 'field-notes'=>['name'=>'Cuaderno de práctica','title'=>'Aprende a formular mejores preguntas','steps'=>['Define qué quieres saber.','Añade el contexto necesario.','Comprueba si la respuesta resuelve el objetivo.'],'style'=>'paper','format'=>'portrait','kind'=>'carousel','font'=>'classic','layout'=>'list','align'=>'left','seconds'=>5,'title_size'=>90,'body_size'=>54,'footer'=>'Ponlo en práctica','tag'=>'CUADERNO / 1'],
 'challenge'=>['name'=>'Reto interactivo · descubre la respuesta','title'=>'¿Qué automatizarías primero?','steps'=>['Piensa en una tarea frecuente y repetitiva.','Comprueba si tiene reglas claras.','Si puedes medir el resultado, ya tienes una candidata.'],'style'=>'digital','format'=>'story','kind'=>'story','font'=>'rounded','layout'=>'cards','align'=>'left','seconds'=>5,'title_size'=>88,'body_size'=>50,'footer'=>'Responde antes de continuar','tag'=>'RETO / 1'],
 ]+teaching_video_presets()+teaching_presenter_examples($language);
}
function teaching_video_presets():array {
 $rows=[
 ['reel-faq','Reel · pregunta y respuesta','Una duda, una respuesta',['Plantea una pregunta frecuente.','Explica la respuesta en lenguaje sencillo.','Cierra con una acción concreta.'],'digital','grotesk','single','left','PREGUNTA / RESPUESTA',5],
 ['reel-checklist','Reel · lista de comprobación','Tres cosas que conviene revisar',['Comprueba el punto de partida.','Revisa los detalles importantes.','Verifica el resultado.'],'white','modern','cards','left','CHECKLIST',4],
 ['reel-process','Reel · proceso visual','Así hacemos las cosas',['Muestra el punto de partida.','Explica una decisión clave.','Enseña el resultado real.'],'paper','editorial','single','left','PASO A PASO',5],
 ['reel-comparison','Reel · comparativa','Dos maneras de resolverlo',['Presenta la primera opción.','Explica la segunda opción.','Compara según la necesidad.'],'digital','rounded','cards','center','COMPARATIVA',5],
 ['reel-glossary','Reel · diccionario visual','Una palabra, una idea',['Introduce el término.','Explica qué significa.','Añade un ejemplo práctico.'],'paper','classic','single','left','DICCIONARIO',4],
 ['reel-invitation','Reel · invitación','Reserva este momento',['Presenta la actividad.','Indica fecha y lugar confirmados.','Explica cómo participar.'],'digital','grotesk','single','center','AGENDA',4],
 ];
 $out=[];foreach($rows as [$id,$name,$title,$steps,$style,$font,$layout,$align,$tag,$seconds])$out[$id]=['name'=>$name,'title'=>$title,'steps'=>$steps,'style'=>$style,'format'=>'story','kind'=>'reel','font'=>$font,'layout'=>$layout,'align'=>$align,'seconds'=>$seconds,'title_size'=>86,'body_size'=>54,'footer'=>'Personaliza el contenido para tu marca','tag'=>$tag];return $out;
}
function teaching_presenter_examples(string $language='es'):array {
 $rows=[
 ['presenter-questions','Editorial arena · aprende a preguntar','Cómo formular una buena pregunta',['Define qué quieres saber.','Añade el contexto necesario.','Comprueba si la respuesta resuelve tu duda.'],'paper','lesson_editorial','MICROFORMACIÓN',['educación','aprendizaje','comunicación','preguntas','education','learning']],
 ['presenter-seasons','Estudio verde · ciencia y curiosidades','¿Por qué hay estaciones?',['La Tierra tiene el eje inclinado.','Al orbitar el Sol, cambia la iluminación de cada hemisferio.','Con luz solar más directa y días más largos llega el verano.'],'digital','lesson_culture','CULTURA GENERAL',['astronomía','ciencia','naturaleza','science','space']],
 ['presenter-web','Editorial arena · tecnología cotidiana','¿Qué es una API?',['Una aplicación solicita información o una acción.','La interfaz define cómo se comunican los programas.','El servicio devuelve una respuesta según esas reglas.'],'paper','lesson_editorial','TECNOLOGÍA',['software','web','programación','programacio','API','tecnología','technology']],
 ['presenter-kitchen','Editorial arena · cocina y aprovechamiento','Cocina con lo que ya tienes',['Revisa los ingredientes que conviene utilizar primero.','Agrupa los que pueden formar un plato.','Planifica cómo guardarás las sobras de forma segura.'],'paper','lesson_editorial','COCINA',['cocina','cuina','gastronomía','restaurant','alimentación','food','vegan','fruta','verdura']],
 ['presenter-blackball','Editorial arena · deporte y técnica','Prepara cada tiro con intención',['Observa la posición de las bolas y el objetivo del tiro.','Decide la trayectoria de la blanca antes de colocarte.','Repite una rutina cómoda y revisa el resultado.'],'paper','lesson_editorial','TÉCNICA',['blackball','billar','billiards','esport','deporte','sport']],
 ['presenter-source','Estudio verde · pensamiento crítico','¿Cómo comprobar una curiosidad?',['Busca el origen de la afirmación.','Comprueba su fecha y contexto en una fuente fiable.','Distingue lo que sabes de lo que todavía debes verificar.'],'digital','lesson_culture','PIENSA Y COMPARA',['historia','cultura','ciencia','investigación','educación','history','culture','research']],
 ['presenter-design','Editorial arena · diseño accesible','Un texto que se pueda leer',['Escoge una jerarquía clara entre título y explicación.','Comprueba el contraste sobre el fondo.','Revisa la pieza en una pantalla pequeña.'],'paper','lesson_editorial','DISEÑO',['diseño','disseny','accesibilidad','accessibilitat','web','design','accessibility']],
 ['presenter-craft','Editorial arena · oficio y proceso','El valor de una pieza hecha a mano',['Identifica el material y sus posibilidades.','Muestra una fase concreta del proceso.','Explica qué detalle cambia el resultado.'],'paper','lesson_editorial','OFICIO',['artesanía','artesania','cerámica','craft','handmade','taller','materiales']]
 ];$out=[];
 foreach($rows as [$id,$name,$title,$steps,$style,$layout,$tag,$tags])$out[$id]=['name'=>$name,'title'=>$title,'steps'=>$steps,'style'=>$style,'format'=>'story','kind'=>'reel','font'=>'modern','layout'=>'single','align'=>'left','seconds'=>6,'title_size'=>86,'body_size'=>64,'footer'=>'Una idea en cada microclase','tag'=>$tag,'presenter_layout'=>$layout,'editorial_tags'=>$tags];
 $localized=[
 'ca'=>[
 ['Editorial arena · aprèn a preguntar','Com formular una bona pregunta',['Defineix què vols saber.','Afegeix el context necessari.','Comprova si la resposta resol el dubte.'],'MICROFORMACIÓ'],
 ['Estudi verd · ciència i curiositats','Per què hi ha estacions?',['La Terra té l’eix inclinat.','Mentre orbita el Sol, canvia la il·luminació de cada hemisferi.','Amb llum solar més directa i dies més llargs arriba l’estiu.'],'CULTURA GENERAL'],
 ['Editorial arena · tecnologia quotidiana','Què és una API?',['Una aplicació sol·licita informació o una acció.','La interfície defineix com es comuniquen els programes.','El servei retorna una resposta segons aquestes regles.'],'TECNOLOGIA'],
 ['Editorial arena · cuina i aprofitament','Cuina amb el que ja tens',['Revisa els ingredients que convé utilitzar primer.','Agrupa els que poden formar un plat.','Planifica com guardaràs les sobres de manera segura.'],'CUINA'],
 ['Editorial arena · esport i tècnica','Prepara cada tir amb intenció',['Observa la posició de les boles i l’objectiu del tir.','Decideix la trajectòria de la blanca abans de col·locar-te.','Repeteix una rutina còmoda i revisa el resultat.'],'TÈCNICA'],
 ['Estudi verd · pensament crític','Com comprovar una curiositat?',['Busca l’origen de l’afirmació.','Comprova la data i el context en una font fiable.','Distingeix què saps del que encara has de verificar.'],'PENSA I COMPARA'],
 ['Editorial arena · disseny accessible','Un text que es pugui llegir',['Tria una jerarquia clara entre títol i explicació.','Comprova el contrast sobre el fons.','Revisa la peça en una pantalla petita.'],'DISSENY'],
 ['Editorial arena · ofici i procés','El valor d’una peça feta a mà',['Identifica el material i les seves possibilitats.','Mostra una fase concreta del procés.','Explica quin detall canvia el resultat.'],'OFICI']
 ],
 'en'=>[
 ['Sand editorial · better questions','How to ask a good question',['Decide what you want to know.','Add the necessary context.','Check whether the answer resolves your question.'],'MICRO-LESSON'],
 ['Green studio · science and curiosity','Why do we have seasons?',['Earth has a tilted axis.','As Earth orbits the Sun, sunlight changes in each hemisphere.','More direct sunlight and longer days bring summer.'],'GENERAL KNOWLEDGE'],
 ['Sand editorial · everyday technology','What is an API?',['An application requests information or an action.','The interface defines how programs communicate.','The service returns a response according to those rules.'],'TECHNOLOGY'],
 ['Sand editorial · cooking with leftovers','Cook with what you already have',['Check which ingredients need using first.','Group ingredients that could form a meal.','Plan how to store leftovers safely.'],'COOKING'],
 ['Sand editorial · sport and technique','Prepare each shot with intention',['Observe the balls and the aim of the shot.','Decide the cue ball path before taking your stance.','Repeat a comfortable routine and review the result.'],'TECHNIQUE'],
 ['Green studio · critical thinking','How can you verify a curious fact?',['Find the origin of the claim.','Check its date and context against a reliable source.','Distinguish what you know from what still needs checking.'],'THINK AND COMPARE'],
 ['Sand editorial · accessible design','Make text readable',['Choose a clear hierarchy between title and explanation.','Check the contrast against the background.','Review the design on a small screen.'],'DESIGN'],
 ['Sand editorial · craft and process','The value of a handmade object',['Identify the material and its possibilities.','Show one specific phase of the process.','Explain which detail changes the result.'],'CRAFT']
 ]];
 if(isset($localized[$language]))foreach(array_keys($out) as $i=>$key){[$name,$title,$steps,$tag]=$localized[$language][$i];$out[$key]=array_replace($out[$key],['name'=>$name,'title'=>$title,'steps'=>$steps,'tag'=>$tag,'footer'=>$language==='ca'?'Una idea a cada microclasse':'One idea in each micro-lesson','content_language'=>$language]);}
 return $out;
}
function teaching_photo_path():string {return dirname(__DIR__).'/public/visual/teaching-chalkboard.jpg';}
function teaching_template_entries(string $language='es'):array {
 $out=[];foreach(teaching_presets($language) as $id=>$p){
  $out[]=['source'=>'teaching','content_language'=>$p['content_language']??'es','id'=>$id,'kind'=>$p['kind'],'platform'=>'instagram','title'=>$p['name'],'caption'=>$p['title'],'brand'=>'Estudio formativo','brand_id'=>0,'updated'=>'2000-01-01 00:00:00','preview'=>'teaching-preview.php?id='.$id.'&language='.($p['content_language']??'es'),'mime'=>'image/svg+xml','pages'=>$p['kind']==='carousel'?count($p['steps']):1,'pending'=>0,'publication'=>0,'edit'=>'teaching.php?preset='.$id.'&language='.($p['content_language']??'es'),'status'=>'Plantilla formativa editable','has_media'=>false,'style'=>'data','goal'=>'educativo','editorial_tags'=>$p['editorial_tags']??[]];
 }return $out;
}
function teaching_preset_svg(string $id,string $language='es'):string {
 $p=teaching_presets($language)[$id]??throw new InvalidArgumentException('Plantilla no disponible');
 [$bg,$ink,$accent]=match($p['style']){'photo_chalk'=>['#184934','#f9f4e3','#e6ce84'],'paper'=>['#f5eddb','#392f26','#ad552f'],'digital'=>['#10263d','#f7f6f1','#76e4d4'],default=>['#eef2ee','#253d45','#267b73']};
 if(($p['presenter_layout']??'')==='lesson_editorial')[$bg,$ink,$accent]=['#f3eddf','#252525','#aa8b50'];elseif(($p['presenter_layout']??'')==='lesson_culture')[$bg,$ink,$accent]=['#273a33','#f3e8cd','#c5a363'];
 $h=$p['format']==='story'?1920:1350;$w=1080;
 $esc=static fn($s)=>htmlspecialchars($s,ENT_QUOTES|ENT_XML1,'UTF-8');
 $wrap=static function(string $value,int $max):array{$lines=[];$line='';foreach(explode(' ',$value) as $word){if($line!==''&&mb_strlen($line.' '.$word)>$max){$lines[]=$line;$line='';}$line.=($line===''?'':' ').$word;}if($line!=='')$lines[]=$line;return $lines;};
 $text=static function(array $lines,int $x,int $y,int $size,int $lh,string $ink,int $weight=400)use($esc):string{$out='';foreach($lines as $i=>$line)$out.='<text x="'.$x.'" y="'.($y+$i*$lh).'" fill="'.$ink.'" font-size="'.$size.'" font-weight="'.$weight.'">'.$esc($line).'</text>';return $out;};
 $art='<rect width="1080" height="'.$h.'" fill="'.$bg.'"/>';
 if($p['style']==='photo_chalk'){if(is_file(teaching_photo_path())&&filesize(teaching_photo_path())<3000000)$art.='<image width="1080" height="'.$h.'" href="data:image/jpeg;base64,'.base64_encode(file_get_contents(teaching_photo_path())).'" preserveAspectRatio="xMidYMid meet"/>';else $art.='<rect x="30" y="115" width="1020" height="1640" rx="18" fill="none" stroke="#c6c3b9" stroke-width="24"/>';}
 elseif($p['style']==='paper'){$art.='<path d="M75 0V'.$h.'" stroke="'.$accent.'" stroke-width="3" opacity=".35"/>';for($y=100;$y<$h;$y+=70)$art.='<path d="M0 '.$y.'H1080" stroke="'.$ink.'" opacity=".06"/>';}
 elseif($p['style']==='digital')$art.='<circle cx="960" cy="260" r="220" fill="'.$accent.'" opacity=".09"/><path d="M810 0V'.$h.'" stroke="'.$accent.'" opacity=".13"/>';
 else $art.='<rect x="38" y="38" width="1004" height="'.($h-76).'" rx="24" fill="none" stroke="#b7c8c0" stroke-width="4"/>';
 $top=$p['style']==='photo_chalk'?245:155;$x=120;
 $art.='<g font-family="Arial,sans-serif">'.$text([$p['tag']],$x,$top,29,38,$accent,700);
 $headline=$wrap($p['title'],19);$art.=$text($headline,$x,$top+120,78,88,$ink,700);
 $y=$top+120+count($headline)*88+40;$art.='<path d="M120 '.$y.'H960" stroke="'.$accent.'" stroke-width="5"/>';
 $steps=$p['layout']==='single'?array_slice($p['steps'],0,1):$p['steps'];$y+=92;
 foreach($steps as $i=>$step){$lines=$wrap($step,31);if($p['layout']==='cards')$art.='<rect x="106" y="'.($y-49).'" width="868" height="'.(count($lines)*54+44).'" rx="14" fill="'.$accent.'" opacity=".09"/>';
 $art.=$text([sprintf('%d',$i+1)],$x,$y,36,45,$accent,700).$text($lines,$x+102,$y,43,54,$ink,400);$y+=count($lines)*54+65;}
 $foot=$p['style']==='photo_chalk'?1550:$h-110;$art.=$text([$p['footer']],$x,$foot,31,40,$accent,700).'</g>';
 return '<svg xmlns="http://www.w3.org/2000/svg" width="'.$w.'" height="'.$h.'" viewBox="0 0 '.$w.' '.$h.'">'.$art.'</svg>';
}
