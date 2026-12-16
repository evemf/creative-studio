<?php
declare(strict_types=1);
require_once __DIR__.'/ReusableBackgrounds.php';

/** Only explicit numbered stages are grouped. A montage is not a set of separate stages. */
function library_editorial_stage(string $title):?array {
 if(!preg_match('/^(.+?)[ _-]+(?:fase[ _-]*|step[ _-]*|paso[ _-]*)?([1-9][0-9]?)$/iu',trim($title),$m))return null;
 return [mb_strtolower(trim($m[1])),(int)$m[2]];
}
/** Curated editorial copy, never a filename passed off as a publication. */
function library_editorial_copy(array $p):array {
 $text=mb_strtolower(implode(' ',array_merge([(string)($p['display_title']??''),(string)($p['semantic']['description']??'')],$p['tags']??[],$p['semantic']['tags']??[])));
 if(preg_match('/navidad|nadal|christmas|noel|noël/u',$text))return [
 ['title'=>'¡Felices fiestas!','body'=>'Que estos días estén llenos de ilusión, buenos momentos y personas queridas.','goal'=>'branding','layout'=>'greeting'],
 ['title'=>'Gracias por acompañarnos','body'=>'Os deseamos una Navidad llena de alegría y un nuevo año de oportunidades.','goal'=>'branding','layout'=>'greeting']];
 if(preg_match('/libro|llibre|book|poes[ií]a|poema|p[aá]gina|libreta|notebook/u',$text))return [
 ['title'=>'Versos para detener el tiempo','body'=>"Cultivo una rosa blanca\nen junio como en enero,\npara el amigo sincero\nque me da su mano franca.",'credit'=>'José Martí · Versos sencillos (1891)','goal'=>'educativo','layout'=>'literary'],
 ['title'=>'Una página para recordar','body'=>'En un lugar de la Mancha, de cuyo nombre no quiero acordarme…','credit'=>'Miguel de Cervantes · Don Quijote (1605)','goal'=>'educativo','layout'=>'literary']];
 if(preg_match('/pelota|deporte|billar|f[uú]tbol|sport|baloncesto/u',$text))return [
 ['title'=>'¿Cuánto sabes de deporte?','body'=>'¿En qué deporte se utiliza una bola blanca para golpear otras bolas?','answer'=>'El billar.','goal'=>'entretenimiento','layout'=>'quiz'],
 ['title'=>'Elige tu deporte favorito','body'=>'¿Prefieres los deportes de equipo o los individuales?','goal'=>'entretenimiento','layout'=>'split']];
 if(preg_match('/maquillaje|cosm[eé]tic|belleza/u',$text))return [['title'=>'Tu ritual, tus reglas','body'=>'¿Prefieres un maquillaje natural o un look lleno de color?','goal'=>'entretenimiento','layout'=>'split']];
 if(preg_match('/caf[eé]|coffee|t[eé] |cena|gastronom|vino|restaurant/u',$text))return [['title'=>'Un momento para disfrutar','body'=>'¿Qué eliges para desconectar: una sobremesa larga o un café tranquilo?','goal'=>'entretenimiento','layout'=>'split']];
 if(preg_match('/verano|estiu|playa|summer/u',$text))return [['title'=>'Pequeños placeres del verano','body'=>'Una tarde sin prisas, una conversación y un lugar al aire libre. ¿Cuál es tu plan favorito?','goal'=>'branding','layout'=>'greeting']];
 if(preg_match('/otoño|tardor|casta[nñ]ada|castanyada|autumn/u',$text))return [['title'=>'Bienvenido, otoño','body'=>'Vuelven los colores cálidos y las tardes de manta. ¿Qué tradición no puede faltar en tu casa?','goal'=>'entretenimiento','layout'=>'greeting']];
 if(preg_match('/zumba|baile|dansa|dance/u',$text))return [['title'=>'Muévete a tu ritmo','body'=>'Bailar es una manera de disfrutar del movimiento. ¿Qué canción no puede faltar en tu lista?','goal'=>'entretenimiento','layout'=>'split']];
 if(preg_match('/pluja|lluvia|rain/u',$text))return [['title'=>'Que la lluvia no te quite las ganas','body'=>'A veces, los mejores recuerdos nacen de los planes improvisados.','goal'=>'branding','layout'=>'greeting']];
 if(preg_match('/romantic|amor|love|pareja/u',$text))return [['title'=>'Los detalles que cuentan','body'=>'A veces, el mejor regalo es compartir tiempo. ¿Qué pequeño gesto valoras más?','goal'=>'branding','layout'=>'greeting']];
 if(preg_match('/cielo|infierno|yin|yang|blanco|negro/u',$text))return [['title'=>'Dos maneras de ver el mundo','body'=>'¿Te quedas con la calma o con la intensidad?','goal'=>'entretenimiento','layout'=>'split']];
 return [];
}
function library_editorial_plans(array $rows):array {
 $plans=[];$groups=[];
 foreach($rows as $r){
  if(!in_array($r['mime'],['image/png','image/jpeg'],true))continue;
  $p=json_decode($r['provenance'],true)?:[];$title=trim((string)($p['display_title']??''));if($title==='')continue;
  if(($p['category']??'')==='sequence'){
   $stage=library_editorial_stage($title);
   if($stage){[$group,$n]=$stage;$groups[$group][$n][]=$r;}
   continue;
  }
  if(!empty($p['transparent']))continue;
  foreach(library_editorial_copy($p) as $copyIndex=>$copy)foreach(['post','story'] as $kind){
   $key='lib-'.substr(hash('sha256','v4|'.$kind.'|'.$r['sha256'].'|'.$copyIndex),0,32);
   $plans[$key]=$copy+['kind'=>$kind,'rows'=>[$r],'tags'=>array_unique(array_merge($p['tags']??[],$p['semantic']['tags']??[]))];
  }
 }
 foreach($groups as $title=>$stages){
  ksort($stages);$n=count($stages);
  if($n<3||$n>8||array_keys($stages)!==range(1,$n)||max(array_map('count',$stages))!==1)continue;
  $images=array_map(static fn($v)=>$v[0],array_values($stages));
  $key='lib-'.substr(hash('sha256','v1|carousel|'.implode('|',array_column($images,'sha256'))),0,32);
  $plans[$key]=['kind'=>'carousel','title'=>mb_substr(ucfirst($title),0,85),'rows'=>$images,'tags'=>[$title,'proceso','evolución']];
 }
 return $plans;
}
function library_editorial_catalogue(PDO $db):array {
 $out=[];
 foreach(library_editorial_plans(reusable_background_rows($db)) as $key=>$p){
  $title=$p['title'];$kind=$p['kind'];
  $out[$key]=['kind'=>$kind,'platform'=>'instagram','title'=>$title,'headline'=>$title,'body'=>implode("\n",array_filter([$p['body']??'Observa cómo cambia de una etapa a la siguiente.',$p['credit']??'',$p['answer']??''])),'cta'=>'','goal'=>$p['goal']??'educativo','style'=>'illustration','piece'=>$kind==='carousel'?'educational':'post','format'=>$kind==='story'?'story':($kind==='carousel'?'carousel':'portrait'),'colors'=>['#29251f','#b98b37','#faf6ed'],'tags'=>$p['tags'],'points'=>$kind==='carousel'?array_map(static fn($i)=>'Etapa '.$i,range(1,count($p['rows']))):[]];
 }
 return $out;
}
function library_editorial_document(array $p,?string $format=null):array {
 $f=cd_frame($format??($p['kind']==='story'?'story':'portrait'));$pages=[];$n=count($p['rows']);$m=$f['m'];$w=$f['W']-2*$m;$top=$f['top'];$bottom=$f['bottom'];
 foreach($p['rows'] as $i=>$r){
  if($n===1&&isset($p['body'])){
   $layout=$p['layout']??'greeting';$dark=$layout==='greeting';$bg=$dark?'#24392f':'#faf6ed';$ink=$dark?'#fff9e9':'#29251f';
   $layers=[['type'=>'image','name'=>'image:background','resource'=>(int)$r['id'],'x'=>0,'y'=>0,'w'=>$f['W'],'h'=>$f['H'],'fit'=>'cover']];
   // Full-bleed original; compact contrast scrim and independently editable text.
   $panelY=$layout==='literary'?$top+50:$bottom-430;
   $panelH=$layout==='literary'?min(540,$bottom-$panelY):430;
   $layers[]=cd_rect('contrast-scrim',0,$panelY-70,$f['W'],$panelH+70,$bg,['opacity'=>.94,'fade'=>'top']);
   $layers[]=cd_rect('text-contrast',$m,$panelY,$w,$panelH,$bg,['radius'=>12,'opacity'=>.93]);
   $layers[]=cd_fit(cd_text('headline',$p['title'],$m+32,$panelY+24,$w-64,110,'editorial',800,$ink,['align'=>'center']),30,64);
   $layers[]=cd_fit(cd_text('message',$p['body'],$m+40,$panelY+145,$w-80,$panelH-225,'editorial',400,$ink,['align'=>'center']),26,48);
   if(!empty($p['credit']))$layers[]=cd_fit(cd_text('attribution',$p['credit'],$m+30,$panelY+$panelH-65,$w-60,48,'modern',600,$ink,['align'=>'center']),22,28);
   $pages[]=['background'=>$bg,'layers'=>$layers];continue;
  }
  $layers=[cd_fit(cd_text('headline',$p['title'],$m,$top,$w,145,'editorial',800,'#29251f'),30,70)];
  $layers[]=['type'=>'image','name'=>'image:stage-'.($i+1),'resource'=>(int)$r['id'],'x'=>$m,'y'=>$top+165,'w'=>$w,'h'=>$bottom-$top-270,'fit'=>'contain'];
  $layers[]=cd_text('footer',$n>1?'Etapa '.($i+1).' de '.$n:'¿Qué detalle te llama más la atención?',$m,$bottom-80,$w,65,'modern',600,'#29251f',['size'=>32]);
  $pages[]=['background'=>'#faf6ed','layers'=>$layers];
 }
 return studio_document(['format'=>$f['format'],'pages'=>$pages]);
}
function library_editorial_refresh(PDO $db,int $limit=4):int {
 if(!$db->query("SELECT GET_LOCK('studio_library_editorial',0)")->fetchColumn())return 0;
 try{$done=0;$q=$db->prepare("SELECT COUNT(*) FROM starter_assets WHERE concept=? AND role='composite' AND status='accepted'");
 foreach(library_editorial_plans(reusable_background_rows($db)) as $key=>$p){
  if($done>=$limit)break;$q->execute([$key]);if((int)$q->fetchColumn()===count($p['rows']))continue;
  try{$doc=library_editorial_document($p);$resolve=starter_library_resolver($db);[$doc,$changes]=design_autofix($doc,$resolve);$quality=design_quality($doc,$resolve)+['autofix'=>$changes,'concept'=>'editorial_series'];
   if(!empty($quality['errors'])){error_log('Library editorial quality: '.$key);continue;}
   starter_library_render($db,$key,1,$doc,$quality,(int)$p['rows'][0]['id']);$done++;
  }catch(Throwable $e){error_log('Library editorial '.$key.': '.$e->getMessage());}
 }
 return $done;}finally{$db->query("SELECT RELEASE_LOCK('studio_library_editorial')");}
}

/** Shared composition contract for preview and delivery. */
function library_editorial_destination(PDO $db,string $id,string $network):array {
 require_once __DIR__.'/NetworkProfiles.php';
 $p=library_editorial_plans(reusable_background_rows($db))[$id]??throw new InvalidArgumentException('Propuesta no disponible');
 $format=studio_proposal_format($p['kind'],$network,'portrait');
 $doc=library_editorial_document($p,$format);
 $resolve=starter_library_resolver($db);[$doc,$changes]=design_autofix($doc,$resolve);
 $quality=design_quality($doc,$resolve);
 if(!empty($quality['errors']))throw new RuntimeException('La composición de destino requiere revisión.');
 return $doc;
}
