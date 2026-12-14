<?php
declare(strict_types=1);
/** Editorial starting points owned by Studio. No tenant data, external requests or model calls. */
function starter_proposals():array {
 return [
 '01'=>['kind'=>'post','platform'=>'instagram','title'=>'Pequeños detalles, grandes diferencias','caption'=>'Una pieza visual para destacar el cuidado que hay detrás de un producto o servicio.','lines'=>['Los pequeños','detalles.'],'tag'=>'DETALLES QUE IMPORTAN','theme'=>'object','colors'=>['#e9d8bd','#322b25','#b76a4e']],
 '02'=>['kind'=>'carousel','platform'=>'instagram','title'=>'Tres ideas para empezar mejor el día','caption'=>'Una secuencia de consejos prácticos, una idea por diapositiva.','lines'=>['3 ideas','para empezar','mejor.'],'tag'=>'01 / GUÍA PRÁCTICA','theme'=>'steps','colors'=>['#193e38','#f5e8ce','#eab36d'],'points'=>['Define una prioridad','Reserva tiempo para ella','Revisa qué ha funcionado']],
 '03'=>['kind'=>'story','platform'=>'instagram','title'=>'¿Qué prefieres?','caption'=>'Invita a tu comunidad a elegir entre dos opciones. La encuesta se añade en la red social.','lines'=>['¿Qué','prefieres?'],'tag'=>'TU OPINIÓN CUENTA','theme'=>'choice','colors'=>['#ece1fb','#342457','#b38ce1']],
 '04'=>['kind'=>'reel','platform'=>'instagram','title'=>'El proceso en 15 segundos','caption'=>'Storyboard: detalle inicial, proceso y resultado.','lines'=>['Así empieza','una buena idea.'],'tag'=>'REEL / 15 S','theme'=>'process','colors'=>['#192635','#e8f4ed','#8bd2af']],
 '05'=>['kind'=>'post','platform'=>'facebook','title'=>'Un momento para compartir','caption'=>'Una publicación cercana que abre una conversación con la comunidad.','lines'=>['Un momento','para compartir.'],'tag'=>'COMUNIDAD','theme'=>'landscape','colors'=>['#f5d9c7','#432d38','#d97865']],
 '06'=>['kind'=>'story','platform'=>'facebook','title'=>'Una novedad en camino','caption'=>'Anuncia algo nuevo con un diseño vertical. Preparación asistida si no hay ruta de publicación.','lines'=>['Algo nuevo','está en camino.'],'tag'=>'PRÓXIMAMENTE','theme'=>'object','colors'=>['#ecd6a5','#333225','#cf792d']],
 '07'=>['kind'=>'reel','platform'=>'facebook','title'=>'De principio a fin','caption'=>'Storyboard para explicar una transformación con planos de antes, durante y después.','lines'=>['De principio','a fin.'],'tag'=>'VÍDEO / STORYBOARD','theme'=>'process','colors'=>['#213843','#f3e7d2','#e1a966']],
 '08'=>['kind'=>'reel','platform'=>'tiktok','title'=>'Lo que nadie te cuenta del proceso','caption'=>'Gancho directo, demostración breve y cierre. Sin inventar afirmaciones.','lines'=>['Mira lo que','hay detrás.'],'tag'=>'TIKTOK / 15 S','theme'=>'process','colors'=>['#24233b','#fff5e2','#f68099']],
 '09'=>['kind'=>'carousel','platform'=>'tiktok','title'=>'Guarda estas tres ideas','caption'=>'Secuencia fotográfica vertical. Adaptación y publicación asistida cuando corresponda.','lines'=>['3 ideas','para guardar.'],'tag'=>'FOTO / 01','theme'=>'steps','colors'=>['#f1e7cf','#283b36','#77a799'],'points'=>['Observa','Prueba','Mejora']],
 '10'=>['kind'=>'post','platform'=>'linkedin','title'=>'Una idea que mejora cómo trabajamos','caption'=>'Un aprendizaje profesional acompañado de una ilustración editorial.','lines'=>['Trabajar','mejor.'],'tag'=>'APRENDIZAJE PROFESIONAL','theme'=>'object','colors'=>['#dce8eb','#203849','#5e91ab']],
 '11'=>['kind'=>'carousel','platform'=>'linkedin','title'=>'Una guía visual en tres pasos','caption'=>'Concepto para documento multipágina; requiere preparar el PDF y revisar la ruta disponible.','lines'=>['De la idea','a la acción.'],'tag'=>'DOCUMENTO / 01','theme'=>'steps','colors'=>['#28374a','#f7eddc','#d6ae6e'],'points'=>['Define el objetivo','Elige la acción','Mide el resultado']],
 '13'=>['kind'=>'post','platform'=>'instagram','title'=>'¿Un día más largo que un año?','caption'=>'Venus tarda aproximadamente 243 días terrestres en girar sobre su eje y 225 en dar una vuelta al Sol. No es lo mismo que el día solar. Fuente: NASA Science, https://science.nasa.gov/venus/venus-facts/','lines'=>['Un giro.','Más que','un año.'],'tag'=>'CIENCIA / VENUS','theme'=>'object','colors'=>['#1a1730','#f4e3ba','#dd8644']],
 '14'=>['kind'=>'story','platform'=>'instagram','title'=>'¿Qué pequeño gesto elegirías?','caption'=>'Un reto de comunidad: comparte un gesto cotidiano de cuidado que no requiere comprar nada.','lines'=>['¿Qué gesto','elegirías hoy?'],'tag'=>'PEQUEÑOS GESTOS','theme'=>'choice','colors'=>['#dae8dc','#234032','#da9a5d']],
 '15'=>['kind'=>'post','platform'=>'facebook','title'=>'No todo lo que crece hace ruido','caption'=>'Microtexto original del estudio: Hay semillas que pasan mucho tiempo bajo tierra. No todo lo que crece necesita anunciarse. ¿Qué estás cultivando sin hacer ruido?','lines'=>['No todo','lo que crece','hace ruido.'],'tag'=>'MICROPOESÍA ORIGINAL','theme'=>'landscape','colors'=>['#d9ddd0','#29372e','#a6a16c']],
 '16'=>['kind'=>'carousel','platform'=>'instagram','title'=>'Una pregunta para mirar distinto','caption'=>'Juego visual de observación: mira una escena, identifica un detalle y cambia el punto de vista. ¿Qué has descubierto?','lines'=>['Mira otra vez.','¿Qué cambia?'],'tag'=>'CURIOSIDAD VISUAL','theme'=>'steps','colors'=>['#202b48','#f3e8cd','#efa75b'],'points'=>['Observa la escena','Busca el detalle','Cambia la perspectiva']],
 '17'=>['kind'=>'post','platform'=>'instagram','title'=>'El color de lo que comemos','caption'=>'Una idea sensorial: elige una fruta de temporada, córtala y observa el contraste entre piel y pulpa. ¿Qué color añadirías a tu mesa?','lines'=>['El color','también se','saborea.'],'tag'=>'CURIOSIDAD COTIDIANA','theme'=>'object','colors'=>['#f5e5bb','#304739','#e47746']],
 '18'=>['kind'=>'post','platform'=>'facebook','title'=>'El año que se quedó sin verano','caption'=>'En 1816, las heladas de verano dañaron cultivos en Nueva Inglaterra. La erupción del Tambora del año anterior contribuyó al frío anómalo. Fuente: NOAA, https://repository.library.noaa.gov/view/noaa/45591','lines'=>['1816.','Un verano','sin verano.'],'tag'=>'HISTORIA / CLIMA','theme'=>'landscape','colors'=>['#263d4c','#e6e1d7','#c59b67']],
 '19'=>['kind'=>'post','platform'=>'instagram','title'=>'Tres corazones bajo el mar','caption'=>'Un pulpo tiene tres corazones. Una curiosidad para mirar con otros ojos a los animales que habitan el océano. Fuente: Smithsonian National Zoo, https://nationalzoo.si.edu/news/what-name-smithsonians-national-zoo-opens-octopus-naming-public-vote','lines'=>['Tres','corazones.'],'tag'=>'VIDA MARINA','theme'=>'object','colors'=>['#112f3e','#d1eddf','#e8928a']],
 '12'=>['kind'=>'reel','platform'=>'linkedin','title'=>'Una explicación visual de un proceso','caption'=>'Storyboard de vídeo profesional con una idea clara y subtítulos.','lines'=>['Una idea.','Un proceso.'],'tag'=>'VÍDEO PROFESIONAL','theme'=>'process','colors'=>['#e8e4d7','#273d43','#a5b997']],
 ];
}
function starter_proposal(string $id):array {
 if(isset(starter_proposals()[$id]))return starter_proposals()[$id];
 require_once __DIR__.'/StarterLibrary.php';
 $c=starter_library_catalog()[$id]??throw new InvalidArgumentException('Propuesta inicial no disponible');
 return ['kind'=>$c['kind'],'platform'=>$c['platform'],'title'=>$c['title'],'caption'=>$c['body']??implode(' · ',$c['lines']??[]),'headline'=>$c['headline'],'cta'=>$c['cta']??'','offer'=>$c['offer']??'','points'=>$c['points']??($c['lines']??[]),'lines'=>$c['lines']??[],'goal'=>$c['goal'],'style'=>$c['style'],'piece'=>$c['piece'],'format'=>$c['format'],'library'=>true];
}
/** Library entries (real neural assets) when built; the vector catalogue is only the fallback of an empty install. */
function starter_entries(?PDO $db=null,int $tenant=0):array {
 if($db){require_once __DIR__.'/StarterLibrary.php';$lib=starter_library_entries($db,$tenant);if($lib)return $lib;}
 return starter_template_entries();
}
/** Independent concepts remain available even after real catalogue media has been built. */
function starter_template_entries():array {
 $out=[];foreach(starter_proposals() as $id=>$p){$video=$p['kind']==='reel'&&is_file(dirname(__DIR__).'/public/starter-media/'.$id.'.mp4');$out[]=['source'=>'starter','content_language'=>'es','id'=>$id,'kind'=>$p['kind'],'platform'=>$p['platform'],'title'=>$p['title'],'caption'=>$p['caption'],'brand'=>'Inspiración general','brand_id'=>0,'updated'=>'2000-01-01 00:00:00','preview'=>$video?'starter-media/'.$id.'.mp4':'starter-preview.php?id='.$id,'mime'=>$video?'video/mp4':'image/svg+xml','pages'=>starter_page_count($p),'pending'=>0,'publication'=>0,'edit'=>'starter.php?id='.$id,'status'=>$video?'Vídeo de ejemplo':($p['kind']==='reel'?'Storyboard inicial':'Concepto inicial'),'has_media'=>$video,'style'=>$p['kind']==='reel'?'video':match($p['theme']){'steps'=>'data','choice'=>'typography',default=>'illustration'},'goal'=>match($p['theme']){'steps'=>'educativo','choice'=>'entretenimiento',default=>'branding'}];}
 return $out;
}
/** A carousel has a cover and an individual slide for each point. */
function starter_page_count(array $p):int {
 return $p['kind']==='carousel'?1+count($p['points']??[]):1;
}
function starter_carousel_svg(array $p,int $scene):string {
 $count=starter_page_count($p);if($scene<0||$scene>=$count)throw new InvalidArgumentException('Página no disponible');
 [$bg,$ink,$accent]=$p['colors'];$w=1080;$h=$p['platform']==='tiktok'?1920:1350;
 $esc=static fn(string $v)=>htmlspecialchars($v,ENT_QUOTES|ENT_XML1,'UTF-8');
 $headline=$scene===0?$p['lines']:preg_split('/\\s+/u',$p['points'][$scene-1],-1,PREG_SPLIT_NO_EMPTY);
 if($scene>0){$rows=[];$line='';foreach($headline as $word){if($line!==''&&mb_strlen($line.' '.$word)>15){$rows[]=$line;$line=$word;}else $line=trim($line.' '.$word);}if($line!=='')$rows[]=$line;$headline=$rows;}
 $texts='';foreach($headline as $i=>$line)$texts.='<text x="88" y="'.(330+$i*108).'" font-size="94" font-weight="700" letter-spacing="-3">'.$esc($line).'</text>';
 $y=$h-570;$art=$scene===0?'<circle cx="740" cy="'.($y+200).'" r="210" fill="'.$accent.'"/><path d="M470 '.($y+400).' L910 '.($y+40).'" stroke="'.$ink.'" stroke-width="12"/><circle cx="470" cy="'.($y+400).'" r="32" fill="'.$ink.'"/>':'<rect x="88" y="'.$y.'" width="904" height="395" rx="18" fill="'.$accent.'"/><text x="132" y="'.($y+294).'" font-size="280" font-weight="700" fill="'.$bg.'">'.sprintf('%02d',$scene).'</text><path d="M565 '.($y+200).' H895 M820 '.($y+125).' L895 '.($y+200).' L820 '.($y+275).'" fill="none" stroke="'.$bg.'" stroke-width="12"/>';
 $progress='';for($i=0;$i<$count;$i++)$progress.='<rect x="'.(88+$i*48).'" y="'.($h-90).'" width="36" height="6" rx="3" fill="'.$ink.'" opacity="'.($i===$scene?'1':'.3').'"/>';
 return '<svg xmlns="http://www.w3.org/2000/svg" width="'.$w.'" height="'.$h.'" viewBox="0 0 '.$w.' '.$h.'"><rect width="100%" height="100%" fill="'.$bg.'"/><g fill="'.$ink.'" font-family="Arial,sans-serif"><text x="88" y="106" font-size="30" font-weight="700" letter-spacing="3">'.($scene===0?'GUÍA VISUAL':'PASO '.sprintf('%02d',$scene)).'</text><path d="M88 150H992" stroke="'.$ink.'" opacity=".45" stroke-width="2"/>'.$texts.$art.$progress.'<text x="992" y="'.($h-68).'" text-anchor="end" font-size="26">'.($scene+1).' / '.$count.'</text></g></svg>';
}
/** Original vector illustration, not a photograph or a claimed neural output. Fixed catalogue only. */
function starter_svg(string $id,int $scene=0):string {
 $p=starter_proposal($id);
 if($p['kind']==='carousel'&&empty($p['library']))return starter_carousel_svg($p,$scene);
 if($scene>0&&$p['kind']==='reel'){
  if($scene===1){$p['lines']=['Observa.','Prueba.'];$p['theme']='steps';$p['tag']='02 / EL PROCESO';}
  elseif($scene===2){$p['lines']=['Cada paso','cuenta.'];$p['theme']='object';$p['tag']='03 / EL RESULTADO';}
 }
 [$bg,$ink,$accent]=$p['colors'];$vertical=in_array($p['kind'],['story','reel'],true)||$p['platform']==='tiktok';$w=1080;$h=$vertical?1920:1350;
 $esc=static fn(string $s)=>htmlspecialchars($s,ENT_QUOTES|ENT_XML1,'UTF-8');
 $lines='';foreach($p['lines'] as $i=>$line)$lines.='<text x="84" y="'.(240+$i*125).'" font-size="110" font-weight="700" letter-spacing="-6">'.$esc($line).'</text>';
 $y=$h-630;
 $art=match($p['theme']){
 'object'=>'<ellipse cx="550" cy="'.($y+490).'" rx="350" ry="55" fill="'.$ink.'" opacity=".12"/><rect x="260" y="'.($y+40).'" width="560" height="420" rx="210" fill="'.$accent.'"/><path d="M360 '.($y+410).' Q400 '.($y+30).' 690 '.($y+120).' Q820 '.($y+210).' 620 '.($y+410).'" fill="'.$bg.'"/><circle cx="690" cy="'.($y+120).'" r="62" fill="'.$ink.'" opacity=".85"/>',
 'steps'=>'<g transform="translate(95 '.$y.')"><rect width="270" height="430" rx="22" fill="'.$accent.'"/><rect x="300" width="270" height="430" rx="22" fill="'.$ink.'" opacity=".16"/><rect x="600" width="270" height="430" rx="22" fill="'.$accent.'" opacity=".55"/>'.implode('',array_map(fn($i)=>'<text x="'.(135+300*$i).'" y="255" fill="'.$ink.'" font-size="135" text-anchor="middle" font-weight="700">'.($i+1).'</text>',[0,1,2])).'</g>',
 'choice'=>'<g transform="translate(100 '.$y.')"><rect width="880" height="184" rx="92" fill="'.$accent.'"/><rect y="218" width="880" height="184" rx="92" fill="'.$ink.'"/><text x="440" y="118" text-anchor="middle" font-size="70" fill="'.$ink.'">Opción A</text><text x="440" y="336" text-anchor="middle" font-size="70" fill="'.$bg.'">Opción B</text></g>',
 'landscape'=>'<g transform="translate(85 '.$y.')"><rect width="910" height="480" rx="28" fill="'.$accent.'"/><circle cx="700" cy="130" r="95" fill="'.$bg.'"/><path d="M0 400L250 130 480 370 660 220 910 450V480H0Z" fill="'.$ink.'" opacity=".7"/><path d="M0 440L220 280 510 480H0Z" fill="'.$bg.'"/></g>',
 default=>'<g transform="translate(100 '.$y.')"><rect width="880" height="480" rx="36" fill="'.$accent.'" opacity=".22"/><circle cx="440" cy="240" r="160" fill="'.$accent.'"/><path d="M405 155L535 240 405 325Z" fill="'.$ink.'"/><path d="M65 440H815" stroke="'.$ink.'" stroke-width="8" opacity=".6"/><circle cx="290" cy="440" r="13" fill="'.$ink.'"/></g>'
 };
 return '<svg xmlns="http://www.w3.org/2000/svg" width="'.$w.'" height="'.$h.'" viewBox="0 0 '.$w.' '.$h.'"><rect width="100%" height="100%" fill="'.$bg.'"/><g fill="'.$ink.'" font-family="Arial, sans-serif"><text x="85" y="103" font-size="28" font-weight="700" letter-spacing="4">'.$esc($p['tag']).'</text><path d="M85 130H995" stroke="'.$ink.'" stroke-width="2" opacity=".4"/>'.$lines.$art.'<text x="85" y="'.($h-52).'" font-size="24" letter-spacing="3">IDEA EDITORIAL / '.$esc(strtoupper($p['platform'])).'</text></g></svg>';
}
