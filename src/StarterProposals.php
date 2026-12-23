<?php
declare(strict_types=1);
/** Editorial starting points owned by Studio. No tenant data, external requests or model calls. */
function starter_proposals():array {
 return [
 '01'=>['kind'=>'post','platform'=>'instagram','title'=>'Pequeños detalles, grandes diferencias','caption'=>'Una pieza visual para destacar el cuidado que hay detrás de un producto o servicio.','lines'=>['Los pequeños','detalles.'],'tag'=>'DETALLES QUE IMPORTAN','theme'=>'object','colors'=>['#e9d8bd','#322b25','#b76a4e']],
 '02'=>['kind'=>'carousel','platform'=>'instagram','title'=>'Tres ideas para empezar mejor el día','caption'=>'Una secuencia de consejos prácticos, una idea por diapositiva.','lines'=>['3 ideas','para empezar','mejor.'],'tag'=>'1 / GUÍA PRÁCTICA','theme'=>'steps','colors'=>['#193e38','#f5e8ce','#eab36d'],'points'=>['Define una prioridad','Reserva tiempo para ella','Revisa qué ha funcionado'],'details'=>['Anota una tarea que marque la diferencia. Deja las otras en segundo plano.','Protege un bloque sin notificaciones ni interrupciones.','Al terminar, anota una mejora concreta para mañana.']],
 '03'=>['kind'=>'story','platform'=>'instagram','title'=>'¿Qué prefieres?','caption'=>'Invita a tu comunidad a elegir entre dos opciones. La encuesta se añade en la red social.','lines'=>['¿Qué','prefieres?'],'tag'=>'TU OPINIÓN CUENTA','theme'=>'choice','colors'=>['#ece1fb','#342457','#b38ce1']],
 '04'=>['kind'=>'reel','platform'=>'instagram','title'=>'El proceso en 15 segundos','caption'=>'Storyboard: detalle inicial, proceso y resultado.','lines'=>['Así empieza','una buena idea.'],'tag'=>'REEL / 15 S','theme'=>'process','colors'=>['#192635','#e8f4ed','#8bd2af']],
 '05'=>['kind'=>'post','platform'=>'facebook','title'=>'Un momento para compartir','caption'=>'Una publicación cercana que abre una conversación con la comunidad.','lines'=>['Un momento','para compartir.'],'tag'=>'COMUNIDAD','theme'=>'landscape','colors'=>['#f5d9c7','#432d38','#d97865']],
 '06'=>['kind'=>'story','platform'=>'facebook','title'=>'Una novedad en camino','caption'=>'Anuncia algo nuevo con un diseño vertical. Preparación asistida si no hay ruta de publicación.','lines'=>['Algo nuevo','está en camino.'],'tag'=>'PRÓXIMAMENTE','theme'=>'object','colors'=>['#ecd6a5','#333225','#cf792d']],
 '07'=>['kind'=>'reel','platform'=>'facebook','title'=>'De principio a fin','caption'=>'Storyboard para explicar una transformación con planos de antes, durante y después.','lines'=>['De principio','a fin.'],'tag'=>'VÍDEO / STORYBOARD','theme'=>'process','colors'=>['#213843','#f3e7d2','#e1a966']],
 '08'=>['kind'=>'reel','platform'=>'tiktok','title'=>'Lo que nadie te cuenta del proceso','caption'=>'Gancho directo, demostración breve y cierre. Sin inventar afirmaciones.','lines'=>['Mira lo que','hay detrás.'],'tag'=>'TIKTOK / 15 S','theme'=>'process','colors'=>['#24233b','#fff5e2','#f68099']],
 '09'=>['kind'=>'carousel','platform'=>'tiktok','title'=>'Guarda estas tres ideas','caption'=>'Secuencia fotográfica vertical. Adaptación y publicación asistida cuando corresponda.','lines'=>['3 ideas','para guardar.'],'tag'=>'FOTO / 1','theme'=>'steps','colors'=>['#f1e7cf','#283b36','#77a799'],'points'=>['Observa','Prueba','Mejora'],'details'=>['Elige un detalle que te llame la atención y descríbelo.','Cambia una sola cosa y compara el antes y el después.','Conserva lo que funciona y ajusta lo que no.']],
 '10'=>['kind'=>'post','platform'=>'linkedin','title'=>'Una idea que mejora cómo trabajamos','caption'=>'Un aprendizaje profesional acompañado de una ilustración editorial.','lines'=>['Trabajar','mejor.'],'tag'=>'APRENDIZAJE PROFESIONAL','theme'=>'object','colors'=>['#dce8eb','#203849','#5e91ab']],
 '11'=>['kind'=>'carousel','platform'=>'linkedin','title'=>'Una guía visual en tres pasos','caption'=>'Concepto para documento multipágina; requiere preparar el PDF y revisar la ruta disponible.','lines'=>['De la idea','a la acción.'],'tag'=>'DOCUMENTO / 1','theme'=>'steps','colors'=>['#28374a','#f7eddc','#d6ae6e'],'points'=>['Define el objetivo','Elige la acción','Mide el resultado'],'details'=>['Escribe qué quieres conseguir en una frase y fija una señal de éxito.','Escoge el paso más pequeño que puedas completar hoy.','Compara el resultado con tu objetivo y ajusta el siguiente paso.']],
 '13'=>['kind'=>'post','platform'=>'instagram','title'=>'¿Un día más largo que un año?','caption'=>'Venus tarda aproximadamente 243 días terrestres en girar sobre su eje y 225 en dar una vuelta al Sol. No es lo mismo que el día solar. Fuente: NASA Science, https://science.nasa.gov/venus/venus-facts/','lines'=>['Un giro.','Más que','un año.'],'tag'=>'CIENCIA / VENUS','theme'=>'object','colors'=>['#1a1730','#f4e3ba','#dd8644']],
 '14'=>['kind'=>'story','platform'=>'instagram','title'=>'¿Qué pequeño gesto elegirías?','caption'=>'Un reto de comunidad: comparte un gesto cotidiano de cuidado que no requiere comprar nada.','lines'=>['¿Qué gesto','elegirías hoy?'],'tag'=>'PEQUEÑOS GESTOS','theme'=>'choice','colors'=>['#dae8dc','#234032','#da9a5d']],
 '15'=>['kind'=>'post','platform'=>'facebook','title'=>'No todo lo que crece hace ruido','caption'=>'Microtexto original del estudio: Hay semillas que pasan mucho tiempo bajo tierra. No todo lo que crece necesita anunciarse. ¿Qué estás cultivando sin hacer ruido?','lines'=>['No todo','lo que crece','hace ruido.'],'tag'=>'MICROPOESÍA ORIGINAL','theme'=>'landscape','colors'=>['#d9ddd0','#29372e','#a6a16c']],
 '16'=>['kind'=>'carousel','platform'=>'instagram','title'=>'Una pregunta para mirar distinto','caption'=>'Juego visual de observación: mira una escena, identifica un detalle y cambia el punto de vista. ¿Qué has descubierto?','lines'=>['Mira otra vez.','¿Qué cambia?'],'tag'=>'CURIOSIDAD VISUAL','theme'=>'steps','colors'=>['#202b48','#f3e8cd','#efa75b'],'points'=>['Observa la escena','Busca el detalle','Cambia la perspectiva'],'details'=>['Mira el conjunto antes de fijarte en un objeto concreto.','Busca una forma, un contraste o una textura que pase desapercibida.','Cambia el encuadre y comprueba qué nueva historia aparece.']],
 '17'=>['kind'=>'post','platform'=>'instagram','title'=>'El color de lo que comemos','caption'=>'Una idea sensorial: elige una fruta de temporada, córtala y observa el contraste entre piel y pulpa. ¿Qué color añadirías a tu mesa?','lines'=>['El color','también se','saborea.'],'tag'=>'CURIOSIDAD COTIDIANA','theme'=>'object','colors'=>['#f5e5bb','#304739','#e47746']],
 '18'=>['kind'=>'post','platform'=>'facebook','title'=>'El año que se quedó sin verano','caption'=>'En 1816, las heladas de verano dañaron cultivos en Nueva Inglaterra. La erupción del Tambora del año anterior contribuyó al frío anómalo. Fuente: NOAA, https://repository.library.noaa.gov/view/noaa/45591','lines'=>['1816.','Un verano','sin verano.'],'tag'=>'HISTORIA / CLIMA','theme'=>'landscape','colors'=>['#263d4c','#e6e1d7','#c59b67']],
 '19'=>['kind'=>'post','platform'=>'instagram','title'=>'Tres corazones bajo el mar','caption'=>'Un pulpo tiene tres corazones. Una curiosidad para mirar con otros ojos a los animales que habitan el océano. Fuente: Smithsonian National Zoo, https://nationalzoo.si.edu/news/what-name-smithsonians-national-zoo-opens-octopus-naming-public-vote','lines'=>['Tres','corazones.'],'tag'=>'VIDA MARINA','theme'=>'object','colors'=>['#112f3e','#d1eddf','#e8928a']],
 '12'=>['kind'=>'reel','platform'=>'linkedin','title'=>'Una explicación visual de un proceso','caption'=>'Storyboard de vídeo profesional con una idea clara y subtítulos.','lines'=>['Una idea.','Un proceso.'],'tag'=>'VÍDEO PROFESIONAL','theme'=>'process','colors'=>['#e8e4d7','#273d43','#a5b997']],
 ];
}
function starter_proposal(string $id,?PDO $db=null):array {
 if(isset(starter_proposals()[$id]))return starter_proposals()[$id];
 require_once __DIR__.'/StarterLibrary.php';
 $c=starter_library_catalog($db)[$id]??throw new InvalidArgumentException('Propuesta inicial no disponible');
 return ['kind'=>$c['kind'],'platform'=>$c['platform'],'title'=>$c['title'],'caption'=>$c['body']??implode(' · ',$c['lines']??[]),'headline'=>$c['headline'],'cta'=>$c['cta']??'','offer'=>$c['offer']??'','points'=>$c['points']??($c['lines']??[]),'lines'=>$c['lines']??[],'goal'=>$c['goal'],'style'=>$c['style'],'piece'=>$c['piece'],'format'=>$c['format'],'library'=>true];
}
/** Library entries (real neural assets) when built; the vector catalogue is only the fallback of an empty install. */
function starter_entries(?PDO $db=null,int $tenant=0):array {
 if($db){require_once __DIR__.'/StarterLibrary.php';$lib=starter_library_entries($db,$tenant);if($lib)return $lib;}
 return starter_template_entries();
}
/** Independent concepts remain available even after real catalogue media has been built. */
function starter_template_entries():array {
 $out=[];foreach(starter_proposals() as $id=>$p){$video=$p['kind']==='reel'&&is_file(dirname(__DIR__).'/public/starter-media/'.$id.'.mp4');$out[]=['source'=>'starter','content_language'=>'es','id'=>$id,'kind'=>$p['kind'],'platform'=>$p['platform'],'title'=>$p['title'],'caption'=>$p['caption'],'brand'=>'Inspiración general','brand_id'=>0,'updated'=>'2000-01-01 00:00:00','preview'=>$video?'starter-media/'.$id.'.mp4':'starter-preview.php?id='.$id.'&v=6','mime'=>$video?'video/mp4':'image/svg+xml','pages'=>starter_page_count($p),'pending'=>0,'publication'=>0,'edit'=>'starter.php?id='.$id,'status'=>$video?'Vídeo de ejemplo':($p['kind']==='reel'?'Storyboard inicial':'Concepto inicial'),'has_media'=>$video,'style'=>$p['kind']==='reel'?'video':match($p['theme']){'steps'=>'data','choice'=>'typography',default=>'illustration'},'goal'=>match($p['theme']){'steps'=>'educativo','choice'=>'entretenimiento',default=>'branding'}];}
 return $out;
}
/** A carousel has a cover and an individual slide for each point. */
function starter_page_count(array $p):int {
 return $p['kind']==='carousel'?1+count($p['points']??[]):1;
}
/** Editable point copy shared by previews and the design engine. */
function starter_editor_points(array $p):array {
 $out=[];foreach($p['points']??[] as $i=>$point)$out[]=$point.(!empty($p['details'][$i])?' — '.$p['details'][$i]:'');
 return $out;
}
function starter_wrap(string $s,int $max):array {
 $out=[];$line='';foreach(preg_split('/\s+/u',trim($s))?:[] as $word){
  if($line!==''&&mb_strlen($line.' '.$word)>$max){$out[]=$line;$line=$word;}else $line=trim($line.' '.$word);
 }if($line!=='')$out[]=$line;return $out;
}
function starter_carousel_svg(array $p,int $scene):string {
 $count=starter_page_count($p);if($scene<0||$scene>=$count)throw new InvalidArgumentException('Página no disponible');
 [$bg,$ink,$accent]=$p['colors'];$w=1080;$h=$p['platform']==='tiktok'?1920:1350;
 $esc=static fn(string $v)=>htmlspecialchars($v,ENT_QUOTES|ENT_XML1,'UTF-8');
 $headline=$scene===0?$p['lines']:starter_wrap($p['points'][$scene-1],17);
 $details=$scene===0?[]:starter_wrap($p['details'][$scene-1]??'',30);
 $top=$h===1920?260:190;$texts='';foreach($headline as $i=>$line)$texts.='<text x="88" y="'.($top+125+$i*97).'" font-size="90" font-family="Georgia,serif" letter-spacing="-2">'.$esc($line).'</text>';
 $y=$h-570;
 if($scene===0){
  $art='<g transform="translate(88 '.$y.')"><rect width="904" height="355" fill="'.$accent.'" rx="6"/><path d="M56 288 Q280 15 460 180 T848 58" stroke="'.$bg.'" stroke-width="8" fill="none"/>';
  foreach([0,1,2] as $i)$art.='<circle cx="'.(154+298*$i).'" cy="'.(250-64*$i).'" r="'.(65-8*$i).'" fill="'.$bg.'"/><text x="'.(154+298*$i).'" y="'.(267-64*$i).'" fill="'.$accent.'" text-anchor="middle" font-size="42" font-weight="700">'.($i+1).'</text>';
  $art.='</g>';
 }else{
  $art='<g transform="translate(88 '.$y.')"><rect width="904" height="355" fill="'.$ink.'" opacity=".07"/><path d="M0 0H904 M0 355H904" stroke="'.$accent.'" stroke-width="4"/><text x="38" y="188" font-family="Georgia,serif" font-size="180" fill="'.$accent.'">'.(string)$scene.'</text><path d="M300 45V310" stroke="'.$ink.'" opacity=".25"/>';
  foreach($details as $i=>$line)$art.='<text x="335" y="'.(88+$i*46).'" font-size="32">'.$esc($line).'</text>';
  // Distinct editorial marks rather than identical decorative stock graphics.
  $art.=match($scene%3){1=>'<circle cx="150" cy="275" r="37" fill="none" stroke="'.$accent.'" stroke-width="7"/><circle cx="150" cy="275" r="8" fill="'.$accent.'"/>',2=>'<path d="M110 275H195M167 247L195 275 167 303" stroke="'.$accent.'" stroke-width="7" fill="none"/>',default=>'<path d="M105 295L140 260 165 278 200 240" stroke="'.$accent.'" stroke-width="7" fill="none"/>'};
  $art.='</g>';
 }
 $progress='';for($i=0;$i<$count;$i++)$progress.='<rect x="'.(88+$i*64).'" y="'.($h-90).'" width="50" height="5" fill="'.$ink.'" opacity="'.($i===$scene?'1':'.22').'"/>';
 return '<svg xmlns="http://www.w3.org/2000/svg" width="'.$w.'" height="'.$h.'" viewBox="0 0 '.$w.' '.$h.'"><rect width="100%" height="100%" fill="'.$bg.'"/><g fill="'.$ink.'" font-family="Arial,sans-serif"><text x="88" y="'.($top-35).'" font-size="27" font-weight="700" letter-spacing="4">'.($scene===0?'CUADERNO CREATIVO':'APLICACIÓN PRÁCTICA').'</text><path d="M88 '.$top.'H992" stroke="'.$ink.'" opacity=".45" stroke-width="2"/>'.$texts.$art.$progress.'<text x="992" y="'.($h-68).'" text-anchor="end" font-size="25">'.($scene+1).' / '.$count.'</text></g></svg>';
}
/** Edit a private preview copy; the shared template and its identifiers never change. */
function starter_edit_copy(array $p,array $input):array {
 $read=static function(mixed $v,int $limit,string $label):string {
  if(!is_string($v)||!mb_check_encoding($v,'UTF-8'))throw new InvalidArgumentException($label.' no válido.');
  $v=trim($v);
  if($v===''||mb_strlen($v)>$limit)throw new InvalidArgumentException($label.': entre 1 y '.$limit.' caracteres.');
  return $v;
 };
 if(isset($input['headline'])){
  $headline=$read($input['headline'],80,'Titular');
  $p['lines']=[];foreach(preg_split('/\R/u',$headline)?:[] as $line)$p['lines']=array_merge($p['lines'],starter_wrap($line,18));
  if(count($p['lines'])>4)throw new InvalidArgumentException('Acorta el titular para que quepa en la composición.');
  foreach($p['lines'] as $line)if(mb_strlen($line)>22)throw new InvalidArgumentException('Acorta las palabras largas del titular.');
 }
 if(isset($input['social_caption']))$p['caption']=$read($input['social_caption'],2200,'Texto de publicación');
 if($p['kind']==='carousel'&&isset($input['point'],$input['detail'])){
  if(!is_array($input['point'])||!is_array($input['detail'])||count($input['point'])!==count($p['points'])||count($input['detail'])!==count($p['points']))throw new InvalidArgumentException('Páginas no válidas.');
  foreach($p['points'] as $i=>$unused){
   $point=$read($input['point'][$i]??null,52,'Titular de la página '.($i+2));
   $detail=$read($input['detail'][$i]??null,180,'Texto de la página '.($i+2));
   if(count(starter_wrap($point,17))>3||count(starter_wrap($detail,30))>6)throw new InvalidArgumentException('Acorta el contenido de la página '.($i+2).' para que quepa.');
   $p['points'][$i]=$point;$p['details'][$i]=$detail;
  }
 }
 return $p;
}

/** Original vector illustration, not a photograph or a claimed neural output. */
function starter_svg(string $id,int $scene=0):string {
 return starter_svg_from_proposal(starter_proposal($id),$scene);
}
function starter_svg_from_proposal(array $p,int $scene=0):string {
 if($p['kind']==='carousel'&&empty($p['library']))return starter_carousel_svg($p,$scene);
 if($scene>0&&$p['kind']==='reel'){
  if($scene===1){$p['lines']=['Observa.','Prueba.'];$p['theme']='steps';$p['tag']='2 / EL PROCESO';}
  elseif($scene===2){$p['lines']=['Cada paso','cuenta.'];$p['theme']='object';$p['tag']='3 / EL RESULTADO';}
 }
 [$bg,$ink,$accent]=$p['colors'];$vertical=in_array($p['kind'],['story','reel'],true)||$p['platform']==='tiktok';$w=1080;$h=$vertical?1920:1350;
 $esc=static fn(string $s)=>htmlspecialchars($s,ENT_QUOTES|ENT_XML1,'UTF-8');
 $lines='';foreach($p['lines'] as $i=>$line)$lines.='<text x="84" y="'.(240+$i*125).'" font-size="110" font-weight="700" letter-spacing="-6">'.$esc($line).'</text>';
 $y=$h-630;
 // Contextual vector illustration: real visual analogy, not the generic abstract object.
 if($p['tag']==='CURIOSIDAD COTIDIANA'){
  $art='<g transform="translate(0 '.($h-715).')"><ellipse cx="550" cy="600" rx="438" ry="44" fill="#304739" opacity=".14"/><circle cx="540" cy="322" r="290" fill="#fff4d8" stroke="#304739" stroke-width="8"/><circle cx="540" cy="322" r="260" fill="#f3bf75"/><circle cx="540" cy="322" r="234" fill="#e47746"/><circle cx="540" cy="322" r="207" fill="#ffb965"/>';
  for($i=0;$i<9;$i++){$angle=$i*40;$art.='<path d="M540 322 L540 118 A204 204 0 0 1 669 164 Z" transform="rotate('.$angle.' 540 322)" fill="'.($i%2?'#f7934d':'#ffd18a').'" stroke="#fff4d8" stroke-width="8"/>';}
  $art.='<circle cx="540" cy="322" r="26" fill="#fff4d8"/><g transform="translate(790 390) rotate(-17)"><ellipse cx="0" cy="0" rx="123" ry="160" fill="#acbd56"/><ellipse cx="0" cy="0" rx="104" ry="142" fill="#edf1b4"/><ellipse cx="0" cy="0" rx="91" ry="128" fill="#96a84e"/><g fill="#304739">';
  for($i=0;$i<12;$i++){$a=$i*M_PI/6;$art.='<ellipse cx="'.round(cos($a)*63,2).'" cy="'.round(sin($a)*92,2).'" rx="5" ry="10" transform="rotate('.($i*30).')"/>';}
  $art.='</g><ellipse rx="25" ry="45" fill="#f6e8b3"/></g><path d="M135 470 Q45 295 170 235 Q265 330 135 470Z" fill="#304739"/><path d="M135 470L166 270" stroke="#f5e5bb" stroke-width="6"/><path d="M880 185 Q1005 75 1045 235 Q944 272 880 185Z" fill="#304739"/></g>';
  return '<svg xmlns="http://www.w3.org/2000/svg" width="'.$w.'" height="'.$h.'" viewBox="0 0 '.$w.' '.$h.'"><rect width="100%" height="100%" fill="'.$bg.'"/><g fill="'.$ink.'" font-family="Arial, sans-serif"><text x="85" y="103" font-size="28" font-weight="700" letter-spacing="4">'.$esc($p['tag']).'</text><path d="M85 130H995" stroke="'.$ink.'" stroke-width="2" opacity=".4"/>'.$lines.$art.'<text x="85" y="'.($h-52).'" font-size="24" letter-spacing="3">IDEA EDITORIAL</text></g></svg>';
 }
 $art=match($p['theme']){
 'object'=>'<ellipse cx="550" cy="'.($y+490).'" rx="350" ry="55" fill="'.$ink.'" opacity=".12"/><rect x="260" y="'.($y+40).'" width="560" height="420" rx="210" fill="'.$accent.'"/><path d="M360 '.($y+410).' Q400 '.($y+30).' 690 '.($y+120).' Q820 '.($y+210).' 620 '.($y+410).'" fill="'.$bg.'"/><circle cx="690" cy="'.($y+120).'" r="62" fill="'.$ink.'" opacity=".85"/>',
 'steps'=>'<g transform="translate(95 '.$y.')"><rect width="270" height="430" rx="22" fill="'.$accent.'"/><rect x="300" width="270" height="430" rx="22" fill="'.$ink.'" opacity=".16"/><rect x="600" width="270" height="430" rx="22" fill="'.$accent.'" opacity=".55"/>'.implode('',array_map(fn($i)=>'<text x="'.(135+300*$i).'" y="255" fill="'.$ink.'" font-size="135" text-anchor="middle" font-weight="700">'.($i+1).'</text>',[0,1,2])).'</g>',
 'choice'=>'<g transform="translate(100 '.$y.')"><rect width="880" height="184" rx="92" fill="'.$accent.'"/><rect y="218" width="880" height="184" rx="92" fill="'.$ink.'"/><text x="440" y="118" text-anchor="middle" font-size="70" fill="'.$ink.'">Opción A</text><text x="440" y="336" text-anchor="middle" font-size="70" fill="'.$bg.'">Opción B</text></g>',
 'landscape'=>'<g transform="translate(85 '.$y.')"><rect width="910" height="480" rx="28" fill="'.$accent.'"/><circle cx="700" cy="130" r="95" fill="'.$bg.'"/><path d="M0 400L250 130 480 370 660 220 910 450V480H0Z" fill="'.$ink.'" opacity=".7"/><path d="M0 440L220 280 510 480H0Z" fill="'.$bg.'"/></g>',
 default=>'<g transform="translate(100 '.$y.')"><rect width="880" height="480" rx="36" fill="'.$accent.'" opacity=".22"/><circle cx="440" cy="240" r="160" fill="'.$accent.'"/><path d="M405 155L535 240 405 325Z" fill="'.$ink.'"/><path d="M65 440H815" stroke="'.$ink.'" stroke-width="8" opacity=".6"/><circle cx="290" cy="440" r="13" fill="'.$ink.'"/></g>'
 };
 return '<svg xmlns="http://www.w3.org/2000/svg" width="'.$w.'" height="'.$h.'" viewBox="0 0 '.$w.' '.$h.'"><rect width="100%" height="100%" fill="'.$bg.'"/><g fill="'.$ink.'" font-family="Arial, sans-serif"><text x="85" y="103" font-size="28" font-weight="700" letter-spacing="4">'.$esc($p['tag']).'</text><path d="M85 130H995" stroke="'.$ink.'" stroke-width="2" opacity=".4"/>'.$lines.$art.'<text x="85" y="'.($h-52).'" font-size="24" letter-spacing="3">IDEA EDITORIAL / '.$esc(strtoupper($p['platform'])).'</text></g></svg>';
}

/** Only use an existing campaign piece with the same format and destination. */
function starter_campaign_compatible(array $item,string $kind,string $network):bool {
 $type=match($item['type']??''){ 'feed','post'=>'post','carousel'=>'carousel','story'=>'story',default=>'' };
 return $type!==''&&$type===$kind&&is_array($item['platforms']??null)&&in_array($network,$item['platforms'],true);
}
