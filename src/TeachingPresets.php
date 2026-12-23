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
 ]+teaching_photo_presets($language)+teaching_video_presets()+teaching_presenter_examples($language);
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
/** Original, immutable background files; geometry describes their writable safe area. */
function teaching_photo_catalog():array {
 return [
 'photo_chalk'=>['file'=>'teaching-chalkboard.jpg','mime'=>'image/jpeg','label'=>'Pizarra verde fotográfica','format'=>'story','colors'=>['#184934','#184934','#f9f4e3','#e6ce84'],'margin'=>.09,'top'=>.12,'bottom'=>.83],
 'photo_blackboard'=>['file'=>'teaching-blackboard.png','mime'=>'image/png','label'=>'Pizarra negra fotográfica','format'=>'portrait','colors'=>['#242424','#242424','#ffffff','#f0d496'],'margin'=>.14,'top'=>.20,'bottom'=>.80],
 'photo_whiteboard'=>['file'=>'teaching-whiteboard.png','mime'=>'image/png','label'=>'Pizarra blanca fotográfica','format'=>'portrait','colors'=>['#ffffff','#ffffff','#243744','#176eab'],'margin'=>.17,'top'=>.21,'bottom'=>.85],
 'photo_notebook'=>['file'=>'teaching-notebook.png','mime'=>'image/png','label'=>'Libreta de espiral','format'=>'story','colors'=>['#d5a45e','#d5a45e','#302315','#50300e'],'margin'=>.19,'top'=>.19,'bottom'=>.81],
 'photo_cinema'=>['file'=>'teaching-cinema.png','mime'=>'image/png','label'=>'Pantalla de cine','format'=>'story','colors'=>['#ffffff','#ffffff','#222222','#8d2023'],'margin'=>.18,'top'=>.17,'bottom'=>.68],
 ];
}
function teaching_photo_path(string $style='photo_chalk'):string {
 $p=teaching_photo_catalog()[$style]??throw new InvalidArgumentException('Fondo no disponible');
 return dirname(__DIR__).'/public/visual/'.$p['file'];
}
function teaching_photo_presets(string $language='es'):array {
 $rows=[
 'photo_blackboard'=>['blackboard-curiosity','Pizarra negra · curiosidad','¿Por qué vemos fases de la Luna?',['La Luna refleja la luz del Sol.','Desde la Tierra vemos distintas partes de su mitad iluminada.'],'carousel','script','¿Lo sabías?'],
 'photo_whiteboard'=>['whiteboard-explain','Pizarra blanca · explicación','¿Qué es una contraseña segura?',['Utiliza una contraseña larga y única.','Activa un segundo factor de autenticación.'],'carousel','modern','Guarda este consejo'],
 'photo_notebook'=>['notebook-notes','Libreta · notas de aprendizaje','Cómo recordar mejor una idea',['Intenta explicarla con tus propias palabras.','Recupérala de memoria antes de volver a leer.'],'story','editorial','Ponlo en práctica'],
 'photo_cinema'=>['cinema-story','Cine · relato breve','Una historia en dos escenas',['Una decisión cambia el rumbo.','El desenlace invita a una nueva pregunta.'],'reel','modern','Continuará…'],
 ];
 $ca=[
 ['Pissarra negra · curiositat','Per què veiem fases de la Lluna?',['La Lluna reflecteix la llum del Sol.','Des de la Terra veiem parts diferents de la meitat il·luminada.'],'Ho sabies?'],
 ['Pissarra blanca · explicació','Què és una contrasenya segura?',['Utilitza una contrasenya llarga i única.','Activa un segon factor d’autenticació.'],'Desa aquest consell'],
 ['Llibreta · notes d’aprenentatge','Com recordar millor una idea',['Intenta explicar-la amb les teves paraules.','Recupera-la de memòria abans de tornar a llegir.'],'Posa-ho en pràctica'],
 ['Cinema · relat breu','Una història en dues escenes',['Una decisió canvia el rumb.','El desenllaç convida a una nova pregunta.'],'Continuarà…'],
 ];
 $en=[
 ['Blackboard · curiosity','Why do we see lunar phases?',['The Moon reflects sunlight.','From Earth we see different portions of its illuminated half.'],'Did you know?'],
 ['Whiteboard · explanation','What makes a secure password?',['Use a long, unique password.','Enable a second authentication factor.'],'Save this tip'],
 ['Notebook · learning notes','How to remember an idea',['Explain it in your own words.','Recall it before reading it again.'],'Try it yourself'],
 ['Cinema · short story','A story in two scenes',['A decision changes the course.','The ending invites another question.'],'To be continued…'],
 ];
 $out=[];$i=0;foreach($rows as $style=>[$id,$name,$title,$steps,$kind,$font,$footer]){
  $localized=match($language){'ca'=>$ca[$i],'en'=>$en[$i],default=>null};$i++;
  if($localized)[$name,$title,$steps,$footer]=$localized;
  $out[$id]=['name'=>$name,'title'=>$title,'steps'=>$steps,'style'=>$style,'format'=>teaching_photo_catalog()[$style]['format'],'kind'=>$kind,'font'=>$font,'layout'=>'single','align'=>'center','seconds'=>5,'title_size'=>72,'body_size'=>48,'footer'=>$footer,'tag'=>match($language){'ca'=>'UNA IDEA','en'=>'ONE IDEA',default=>'UNA IDEA'},'content_language'=>in_array($language,['ca','en'],true)?$language:'es'];
 }return $out;
}
/** Reduce only the SVG catalogue thumbnail, never the source background. */
function teaching_photo_preview_data(string $style):string {
 $p=teaching_photo_catalog()[$style];$file=teaching_photo_path($style);
 if(!is_file($file)||filesize($file)>3000000)return '';
 if(function_exists('imagecreatetruecolor')){
  $im=$p['mime']==='image/png'?@imagecreatefrompng($file):@imagecreatefromjpeg($file);
  if($im){$w=540;$h=(int)round(imagesy($im)*$w/imagesx($im));$thumb=imagecreatetruecolor($w,$h);imagecopyresampled($thumb,$im,0,0,0,0,$w,$h,imagesx($im),imagesy($im));ob_start();imagejpeg($thumb,null,85);$bytes=ob_get_clean();imagedestroy($thumb);imagedestroy($im);if(is_string($bytes)&&$bytes!=='')return 'data:image/jpeg;base64,'.base64_encode($bytes);}
 }
 return 'data:'.$p['mime'].';base64,'.base64_encode(file_get_contents($file));
}
function teaching_template_entries(string $language='es'):array {
 $out=[];foreach(teaching_presets($language) as $id=>$p){
  $lang=$p['content_language']??'es';$poster='teaching-preview.php?'.http_build_query(['id'=>$id,'language'=>$lang]);$pages=[];for($i=0;$i<($p['kind']==='carousel'?count($p['steps']):1);$i++)$pages[]=$poster.'&page='.$i;
  $out[]=['source'=>'teaching','content_language'=>$p['content_language']??'es','id'=>$id,'kind'=>$p['kind'],'platform'=>'instagram','title'=>$p['name'],'caption'=>$p['title'],'brand'=>'Estudio formativo','brand_id'=>0,'updated'=>'2000-01-01 00:00:00','preview'=>$p['kind']==='reel'?'teaching-video-preview.php?'.http_build_query(['id'=>$id,'language'=>$lang]):$pages[0],'poster'=>$poster,'preview_pages'=>$p['kind']==='reel'?['teaching-video-preview.php?'.http_build_query(['id'=>$id,'language'=>$lang])]:$pages,'mime'=>$p['kind']==='reel'?'video/mp4':'image/svg+xml','pages'=>$p['kind']==='carousel'?count($p['steps']):1,'pending'=>0,'publication'=>0,'edit'=>'teaching.php?preset='.$id.'&language='.($p['content_language']??'es'),'status'=>'Plantilla formativa editable','has_media'=>false,'scene_seconds'=>(int)($p['seconds']??5),'style'=>'data','goal'=>'educativo','editorial_tags'=>$p['editorial_tags']??[]];
 }return $out;
}
function teaching_preset_svg(string $id,string $language='es',int $page=0):string {
 $p=teaching_presets($language)[$id]??throw new InvalidArgumentException('Plantilla no disponible');
 if($page<0||$page>=count($p['steps']))throw new InvalidArgumentException('Página no disponible');
 // The culinary example uses a different, subject-specific illustration for each scene.
 if($id==='presenter-kitchen')return teaching_kitchen_svg($p,$page);
 $photo=teaching_photo_catalog()[$p['style']]??null;
 [$bg,$ink,$accent]=match($p['style']){'photo_chalk'=>['#184934','#f9f4e3','#e6ce84'],'paper'=>['#f5eddb','#392f26','#ad552f'],'digital'=>['#10263d','#f7f6f1','#76e4d4'],default=>['#eef2ee','#253d45','#267b73']};
 if($photo)[$bg,,$ink,$accent]=$photo['colors'];
 if(($p['presenter_layout']??'')==='lesson_editorial')[$bg,$ink,$accent]=['#f3eddf','#252525','#aa8b50'];elseif(($p['presenter_layout']??'')==='lesson_culture')[$bg,$ink,$accent]=['#273a33','#f3e8cd','#c5a363'];
 $h=$p['format']==='story'?1920:1350;$w=1080;
 $esc=static fn($s)=>htmlspecialchars($s,ENT_QUOTES|ENT_XML1,'UTF-8');
 $wrap=static function(string $value,int $max):array{$lines=[];$line='';foreach(explode(' ',$value) as $word){if($line!==''&&mb_strlen($line.' '.$word)>$max){$lines[]=$line;$line='';}$line.=($line===''?'':' ').$word;}if($line!=='')$lines[]=$line;return $lines;};
 $text=static function(array $lines,int $x,int $y,int $size,int $lh,string $ink,int $weight=400)use($esc):string{$out='';foreach($lines as $i=>$line)$out.='<text x="'.$x.'" y="'.($y+$i*$lh).'" fill="'.$ink.'" font-size="'.$size.'" font-weight="'.$weight.'">'.$esc($line).'</text>';return $out;};
 $art='<rect width="1080" height="'.$h.'" fill="'.$bg.'"/>';
 if($photo){$uri=teaching_photo_preview_data($p['style']);if($uri!=='')$art.='<image width="1080" height="'.$h.'" href="'.$uri.'" preserveAspectRatio="xMidYMid meet"/>';}
 elseif($p['style']==='paper'){$art.='<path d="M75 0V'.$h.'" stroke="'.$accent.'" stroke-width="3" opacity=".35"/>';for($y=100;$y<$h;$y+=70)$art.='<path d="M0 '.$y.'H1080" stroke="'.$ink.'" opacity=".06"/>';}
 elseif($p['style']==='digital')$art.='<circle cx="960" cy="260" r="220" fill="'.$accent.'" opacity=".09"/><path d="M810 0V'.$h.'" stroke="'.$accent.'" opacity=".13"/>';
 else $art.='<rect x="38" y="38" width="1004" height="'.($h-76).'" rx="24" fill="none" stroke="#b7c8c0" stroke-width="4"/>';
 $top=$photo?(int)($h*$photo['top']):155;$x=$photo?(int)($w*$photo['margin']):120;
 $art.='<g font-family="Arial,sans-serif">'.$text([$p['tag']],$x,$top,29,38,$accent,700);
 $headline=$wrap($p['title'],$photo?20:19);$art.=$text($headline,$x,$top+85,$photo?60:78,$photo?68:88,$ink,700);
 $y=$top+85+count($headline)*($photo?68:88)+30;$art.='<path d="M'.$x.' '.$y.'H'.($w-$x).'" stroke="'.$accent.'" stroke-width="5"/>';
 $paged=in_array($p['kind'],['carousel','reel'],true);if($paged&&($page<0||$page>=count($p['steps'])))throw new InvalidArgumentException('Página no disponible');$steps=$paged?array_slice($p['steps'],$page,1,true):$p['steps'];$y+=92;
 foreach($steps as $i=>$step){$lines=$wrap($step,$photo?25:31);if($p['layout']==='cards')$art.='<rect x="106" y="'.($y-49).'" width="868" height="'.(count($lines)*54+44).'" rx="14" fill="'.$accent.'" opacity=".09"/>';
 $art.=$text([sprintf('%d',$i+1)],$x,$y,36,45,$accent,700).$text($lines,$x+($photo?65:102),$y,$photo?36:43,$photo?43:54,$ink,400);$y+=count($lines)*($photo?43:54)+65;}
 $foot=$photo?(int)($h*$photo['bottom']):$h-110;$art.=$text([$p['footer']],$x,$foot,31,40,$accent,700);if($paged)$art.=$text([($page+1).' / '.count($p['steps'])],$x,$foot+42,27,34,$accent,600);$art.='</g>';
 return '<svg xmlns="http://www.w3.org/2000/svg" width="'.$w.'" height="'.$h.'" viewBox="0 0 '.$w.' '.$h.'">'.$art.'</svg>';
}

/** Original vector art for a culinary video example. All text is from the selected language preset. */
function teaching_kitchen_svg(array $p,int $page):string {
 $esc=static fn(string $s)=>htmlspecialchars($s,ENT_QUOTES|ENT_XML1,'UTF-8');
 $wrap=static function(string $value,int $max):array{$out=[];$line='';foreach(explode(' ',$value) as $word){if($line!==''&&mb_strlen($line.' '.$word)>$max){$out[]=$line;$line='';}$line.=($line===''?'':' ').$word;}if($line!=='')$out[]=$line;return $out;};
 $text=static function(array $lines,int $x,int $y,int $size,int $lh,string $ink,int $weight=400)use($esc):string{$out='';foreach($lines as $i=>$line)$out.='<text x="'.$x.'" y="'.($y+$i*$lh).'" fill="'.$ink.'" font-size="'.$size.'" font-weight="'.$weight.'">'.$esc($line).'</text>';return $out;};
 $ink='#173c32';$cream='#fff0d6';$orange='#ef8149';$green='#64894b';
 $tomato='<circle r="82" fill="#cb4b36"/><path d="M0 -76L-30 -105 -22 -58 -74 -55 -22 -25 0 -49 48 -25 26 -68 65 -89 13 -81Z" fill="#527343"/><ellipse cx="-24" cy="-23" rx="21" ry="13" fill="#ee9c77" opacity=".65"/>';
 $carrot='<path d="M-65 -50 Q0 -94 65 -50 L0 195Z" fill="#e78740"/><path d="M-5 -54Q-115 -135 -65 -166Q-18 -137 0 -65Q30 -179 76 -155Q88 -102 12 -51Z" fill="#527343"/><path d="M-40 7L0 19M-20 66L10 77" stroke="#b65c2b" stroke-width="8"/>';
 $leaf='<path d="M0 126Q-200 28 -90 -130Q60 -156 128 -60Q122 80 0 126Z" fill="#7ea95e"/><path d="M0 125L-49 -96M-14 40L74 -40M-31 -26L-88 -12" fill="none" stroke="#476e3d" stroke-width="9"/>';
 $art=match($page){
  0=>'<g transform="translate(160 40) rotate(-9 380 280)"><rect x="0" y="0" width="760" height="520" rx="48" fill="#d9b786"/><path d="M34 100H726M34 470H726" stroke="#b58d57" stroke-width="5"/><g transform="translate(460 275) rotate(24)">'.$carrot.'</g><g transform="translate(200 195) rotate(-18)">'.$leaf.'</g><g transform="translate(290 345)">'.$tomato.'</g><g transform="translate(562 136) scale(.8)">'.$tomato.'</g><circle cx="666" cy="420" r="55" fill="#f5d166"/></g>',
  1=>'<ellipse cx="540" cy="325" rx="386" ry="291" fill="#e5c290"/><ellipse cx="540" cy="307" rx="345" ry="260" fill="#fff9e9" stroke="#d4d8c6" stroke-width="14"/><g transform="translate(424 285) rotate(-24)">'.$leaf.'</g><g transform="translate(600 340) rotate(23) scale(.76)">'.$leaf.'</g><g transform="translate(640 200) scale(.8)">'.$tomato.'</g><g transform="translate(474 435) scale(.7)">'.$tomato.'</g><g transform="translate(700 395) rotate(-42) scale(.64)">'.$carrot.'</g><circle cx="326" cy="336" r="55" fill="#f5d166"/>',
  default=>'<g transform="translate(190 45)"><rect x="40" y="90" width="620" height="440" rx="55" fill="#c6d9cd" stroke="#45685d" stroke-width="10"/><rect x="78" y="125" width="544" height="360" rx="40" fill="#fff5da"/><path d="M350 135V475" stroke="#93ad98" stroke-width="12"/><g transform="translate(225 305) scale(.9)">'.$leaf.'</g><g transform="translate(465 250) scale(.65)">'.$tomato.'</g><g transform="translate(470 410) rotate(75) scale(.65)">'.$carrot.'</g><rect x="20" y="48" width="660" height="100" rx="29" fill="#5c8c79" stroke="#45685d" stroke-width="8"/><rect x="230" y="75" width="240" height="36" rx="18" fill="#dce8df"/></g>'
 };
 $out='<svg xmlns="http://www.w3.org/2000/svg" width="1080" height="1920" viewBox="0 0 1080 1920"><rect width="1080" height="1920" fill="'.$cream.'"/><path d="M0 0H1080V610L0 740Z" fill="'.$ink.'"/><g font-family="Arial,sans-serif">';
 $out.=$text([$p['tag']],80,188,30,38,'#f3c58b',700);
 $out.=$text($wrap($p['title'],18),80,303,85,96,'#fff0d6',700);
 $out.='<g transform="translate(0 655)">'.$art.'</g><path d="M80 1330H1000" stroke="'.$green.'" stroke-width="4"/><circle cx="133" cy="1430" r="51" fill="'.$orange.'"/>';
 $out.=$text([sprintf('%02d',$page+1)],103,1448,44,48,$ink,700);
 $out.=$text($wrap($p['steps'][$page],30),220,1400,49,60,$ink,600);
 $out.=$text([($page+1).' / '.count($p['steps'])],80,1720,31,42,$ink,700);
 $out.='<rect x="80" y="1760" width="920" height="12" rx="6" fill="#d4c6a9"/><rect x="80" y="1760" width="'.(int)(920*($page+1)/count($p['steps'])).'" height="12" rx="6" fill="'.$orange.'"/></g></svg>';
 return $out;
}
