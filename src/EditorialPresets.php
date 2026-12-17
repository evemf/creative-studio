<?php
declare(strict_types=1);
require_once __DIR__.'/DesignStudio.php';
require_once __DIR__.'/CreativeDirector.php';
function editorial_presets():array {
 return [
 'newspaper-post'=>['name'=>'Periódico · noticia de papel','title'=>'Las ideas también merecen su espacio','kind'=>'post','format'=>'portrait','goal'=>'informativo','style'=>'typography'],
 'newspaper-story'=>['name'=>'Periódico · edición vertical','title'=>'Las ideas también merecen su espacio','kind'=>'story','format'=>'story','goal'=>'informativo','style'=>'typography'],
 'magazine'=>['name'=>'Portada de revista · editorial','title'=>'El valor de hacer las cosas bien','kind'=>'post','format'=>'portrait','goal'=>'branding','style'=>'typography'],
 'menu'=>['name'=>'Carta de autor · gastronomía','title'=>'Sabores con historia','kind'=>'post','format'=>'portrait','goal'=>'comercial','style'=>'typography'],
 'comparison'=>['name'=>'Comparativa · antes y después','title'=>'Del caos a la claridad','kind'=>'carousel','format'=>'portrait','goal'=>'educativo','style'=>'data'],
 'launch'=>['name'=>'Lanzamiento · cartel tipográfico','title'=>'Una nueva etapa empieza aquí','kind'=>'story','format'=>'story','goal'=>'comercial','style'=>'typography'],
 'case-study'=>['name'=>'Caso práctico · ficha de proyecto','title'=>'Un problema. Una solución.','kind'=>'carousel','format'=>'portrait','goal'=>'informativo','style'=>'data'],
 ]+editorial_extended_presets();
}
function editorial_extended_presets():array {
 // Curated art direction and copy structure, not merely recoloured duplicates.
 $rows=[
 ['brand-manifesto','Manifiesto de marca','Lo que nos mueve','post','branding','swiss_grid','paper','post','Escribe una convicción que distingue a tu negocio.',[],'Conoce nuestra filosofía'],
 ['announcement-poster','Anuncio tipográfico','Una fecha para recordar','post','informativo','type_poster','pop','announcement','Presenta la novedad con sus datos confirmados.',[],'Consulta los detalles'],
 ['original-quote','Frase de autor','Las pequeñas decisiones importan','post','branding','quote_mark','tonal','quote','Añade una frase propia y su contexto.',[],'Comparte tu reflexión'],
 ['vector-moon','Ilustración · astronomía','La Luna también cambia de aspecto','post','educativo','geo_illustration','deep','post','Vemos distintas partes de su mitad iluminada a lo largo del mes.',[],'Mira al cielo esta noche'],
 ['vector-growth','Ilustración · crecimiento','Crecer requiere tiempo','story','branding','geo_illustration','paper','post','Los pequeños cambios sostenidos también cuentan.',[],'¿Qué estás cultivando?'],
 ['vector-code','Ilustración · tecnología','El código también comunica','post','educativo','geo_illustration','pop','post','Los nombres claros ayudan a entender y mantener un programa.',[],'Revisa un nombre hoy'],
 ['vector-reading','Ilustración · aprendizaje','Aprender no es solo leer','story','educativo','geo_illustration','deep','post','Explica con tus palabras lo que acabas de leer.',[],'Prueba con una idea'],
 ['bauhaus-tip','Ilustración geométrica','Una idea, muchas posibilidades','post','educativo','geo_illustration','pop','post','Explica un consejo útil para tu público.',[],'Ponlo en práctica'],
 ['story-countdown','Cuenta atrás editorial','El momento se acerca','story','comercial','type_poster','deep','announcement','Añade fecha y hora confirmadas.',[],'Activa tu recordatorio'],
 ['story-faq','Pregunta frecuente','¿Cómo podemos ayudarte?','story','educativo','lesson_notes','tonal','educational','Responde una duda real.', ['Explica la pregunta','Aclara la respuesta'],'Envíanos tu consulta'],
 ['story-event','Agenda de evento','Nos vemos muy pronto','story','informativo','airport_board','deep','announcement','Añade lugar, fecha y horario.',[],'Consulta la agenda'],
 ['story-community','Conversación con tu comunidad','Queremos escucharte','story','branding','geo_illustration','paper','post','Plantea una pregunta abierta para tu audiencia.',[],'Cuéntanos qué opinas'],
 ['carousel-checklist','Lista de comprobación','Antes de empezar','carousel','educativo','lesson_notes','paper','educational','',['Define el objetivo','Reúne lo necesario','Comprueba el resultado'],'Guarda esta lista'],
 ['carousel-guide','Guía paso a paso','De la intención a la acción','carousel','educativo','steps_path','tonal','educational','',['Identifica el primer paso','Aplica el método','Evalúa lo aprendido'],'Consulta la guía'],
 ['carousel-collection','Colección promocional','Una selección con intención','carousel','comercial','promo_series','deep','promo','',['Presenta la primera opción','Explica la segunda alternativa','Ayuda a elegir según la necesidad'],'Descubre la colección'],
 ['carousel-news','Resumen de actualidad','Lo que necesitas saber','carousel','informativo','newspaper','paper','announcement','',['Explica el hecho confirmado','Describe el contexto','Resume los próximos pasos'],'Lee más información'],
 ];
 $out=[];foreach($rows as [$id,$name,$title,$kind,$goal,$concept,$strategy,$piece,$body,$points,$cta]){
  $out[$id]=['name'=>$name,'title'=>$title,'kind'=>$kind,'format'=>$kind==='story'?'story':'portrait','goal'=>$goal,'style'=>cd_concepts()[$concept]['family'],'art_direction'=>['concept'=>$concept,'strategy'=>$strategy],'piece'=>$piece,'body'=>$body,'points'=>$points,'cta'=>$cta];
 }return $out;
}
function editorial_preset_document(string $id,array $kit=[],?string $format=null):array {
 $p=editorial_presets()[$id]??throw new InvalidArgumentException('Plantilla no disponible');
 $format??=$p['format'];if(!isset(DESIGN_FORMATS[$format]))throw new InvalidArgumentException('Formato no disponible');
 if(isset($p['art_direction'])){
  $brief=cd_brief(['platform'=>'instagram','piece'=>$p['piece'],'format'=>$p['kind']==='carousel'?($format==='story'?'vertical_carousel':'carousel'):$format,'headline'=>$p['title'],'body'=>$p['body'],'points'=>$p['points'],'cta'=>$p['cta'],'image_mode'=>'none']);
  $proposals=cd_proposals($brief,['kit'=>$kit,'brand'=>['name'=>'','context'=>''],'engine'=>false,'variation'=>0,'art_direction'=>$p['art_direction']]);
  return $proposals[0]['document'];
 }
 if(str_starts_with($id,'newspaper-')){
  [$w,$h]=DESIGN_FORMATS[$format];$frame=$format==='wide'?['format'=>'wide','W'=>$w,'H'=>$h,'m'=>80,'top'=>80,'bottom'=>$h-80]:cd_frame($format);
  $pal=cd_newspaper_palette(cd_palette(cd_brand_roles($kit),'paper'),'paper');
  $page=cd_newspaper_page(['frame'=>$frame,'pal'=>$pal,'brand_name'=>'Studio','handle'=>$kit['handle']??'','images'=>[],'copy'=>['role'=>'single','kicker'=>'EDICIÓN ESPECIAL','headline'=>$p['title'],'body'=>'Cada proyecto empieza con una pregunta. El trabajo consiste en convertirla en una idea clara y darle forma. La atención a los detalles hace que el mensaje llegue a quien lo necesita.','cta'=>'Descubre más','offer'=>'']],0,1);
  return studio_document(['format'=>$format,'pages'=>[$page]]);
 }
 [$w,$h]=DESIGN_FORMATS[$format];$unit=min($w,$h);
 $roles=cd_brand_roles($kit?:['colors'=>match($id){'magazine'=>['#263e3a','#a45136','#f6efe0'],'menu'=>['#543529','#bf8154','#f8edda'],'comparison'=>['#264c4e','#db9d56','#f3eee4'],'launch'=>['#29234d','#d5ed73','#f7f5e9'],default=>['#29384e','#c78656','#f3efe8']}]);$pal=cd_palette($roles,'paper');$dark=cd_palette($roles,'deep');$bg=$pal['bg'];$ink=$pal['ink'];$accent=$pal['accent'];$soft=$pal['soft'];
 $r=static fn($x,$y,$ww,$hh,$color,$extra=[])=>array_replace(['type'=>'rect','x'=>$x*$w,'y'=>$y*$h,'w'=>$ww*$w,'h'=>$hh*$h,'color'=>$color],$extra);
 $t=static fn($value,$x,$y,$ww,$hh,$size,$color,$extra=[])=>array_replace(['type'=>'text','text'=>$value,'x'=>$x*$w,'y'=>$y*$h,'w'=>$ww*$w,'h'=>$hh*$h,'size'=>$size*$unit,'color'=>$color,'font'=>'modern','weight'=>600,'lineHeight'=>1.12],$extra);
 $circle=static fn($x,$y,$d,$color)=>['type'=>'circle','x'=>$x*$w,'y'=>$y*$h,'w'=>$d*$unit,'h'=>$d*$unit,'color'=>$color];
 $page=static fn($background,$layers)=>['background'=>$background,'layers'=>$layers];
 $foot=static fn($label)=>[$r(.08,.88,.84,.003,$accent),$t($label,.08,.91,.7,.045,.023,$ink,['weight'=>600,'letterSpacing'=>2])];
 $pages=[];
 if($id==='magazine'){
  $pages[]=$page($bg,[$t('STUDIO / EDITORIAL',.08,.07,.84,.055,.027,$accent,['letterSpacing'=>5,'weight'=>800]),$r(.08,.14,.84,.003,$ink),$t("El valor de\nhacer las cosas\nbien.",.08,.19,.84,.37,.09,$ink,['font'=>'editorial','weight'=>600]),$r(.08,.62,.48,.19,$soft),$t('01',.12,.64,.34,.15,.13,$accent,['font'=>'editorial','weight'=>400]),$t('El cuidado de los detalles también comunica.',.61,.64,.31,.16,.034,$ink,['weight'=>400]),...$foot('IDEAS QUE IMPORTAN')]);
 }elseif($id==='menu'){
  $pages[]=$page($bg,[$r(.045,.035,.91,.93,$accent,['opacity'=>.1]),$t('GASTRONOMÍA / DE AUTOR',.10,.07,.80,.045,.025,$accent,['align'=>'center','letterSpacing'=>4]),$t("Sabores\ncon historia",.10,.17,.80,.24,.095,$ink,['font'=>'editorial','align'=>'center']),$r(.32,.43,.36,.003,$accent),$t('Una propuesta para disfrutar sin prisas.',.14,.47,.72,.10,.036,$ink,['align'=>'center','weight'=>400]),$t('1   Entrante',.14,.62,.72,.065,.037,$ink),$r(.14,.69,.72,.002,$accent),$t('2   Plato principal',.14,.72,.72,.065,.037,$ink),$t('Personaliza con tu carta y precios reales',.10,.86,.80,.06,.025,$ink,['align'=>'center','weight'=>400])]);
 }elseif($id==='launch'){
  $pages[]=$page($dark['bg'],[$circle(.57,.05,.34,$dark['accent']),$t('NUEVA ETAPA',.09,.16,.80,.05,.031,$dark['ink'],['letterSpacing'=>5]),$t("Lo nuevo\nempieza\nhoy.",.09,.28,.82,.39,.115,$dark['ink'],['font'=>'condensed','weight'=>800]),$r(.09,.73,.82,.095,$dark['accent']),$t('Descúbrelo',.12,.755,.76,.05,.038,$dark['on_accent'],['align'=>'center','weight'=>800]),$t('Añade tu mensaje y fecha reales',.09,.86,.82,.06,.026,$dark['ink'],['weight'=>400])]);
 }else{
  $case=$id==='case-study';$label=$case?'CASO PRÁCTICO':'ANTES / DESPUÉS';
  $pages[]=$page($dark['bg'],[$t($label,.08,.08,.84,.06,.029,$dark['accent'],['letterSpacing'=>4]),$t($case?"Un problema.\nUna solución.":"Del caos\na la claridad.",.08,.24,.84,.38,.095,$dark['ink'],['font'=>'editorial']),$r(.08,.72,.84,.005,$dark['accent']),$t('Desliza para descubrir el proceso →',.08,.78,.84,.12,.038,$dark['ink'])]);
  foreach(($case?[['01','El contexto','Explica el reto concreto del proyecto.'],['02','La solución','Describe la decisión y el método utilizado.'],['03','El resultado','Añade resultados verificables y próximos pasos.']]:[['01','Antes','Describe el punto de partida real.'],['02','Después','Muestra qué ha cambiado y por qué.']]) as [$number,$title,$body]){
   $pages[]=$page($bg,[$t($label,.08,.07,.84,.045,.024,$accent,['letterSpacing'=>3]),$t($number,.08,.16,.30,.23,.17,$accent,['font'=>'editorial','weight'=>400]),$r(.44,.16,.48,.20,$soft),$t($title,.08,.44,.84,.16,.08,$ink,['font'=>'editorial']),$t($body,.08,.64,.84,.16,.042,$ink,['weight'=>400]),...$foot('PROCESO / '.$number)]);
  }
 }
 return studio_document(['format'=>$format,'pages'=>$pages]);
}
function editorial_template_entries():array {
 $out=[];foreach(editorial_presets() as $id=>$p){$out[]=['source'=>'editorial_preset','content_language'=>'es','id'=>$id,'kind'=>$p['kind'],'platform'=>'instagram','title'=>$p['name'],'caption'=>$p['title'],'brand'=>'Diseño editorial','brand_id'=>0,'updated'=>'2000-01-01 00:00:00','preview'=>'editorial-preview.php?id='.$id.(str_starts_with($id,'vector-')?'&svg=1':''),'mime'=>str_starts_with($id,'vector-')?'image/svg+xml':'image/png','vector'=>str_starts_with($id,'vector-'),'pages'=>$p['kind']==='carousel'?(isset($p['points'])?count($p['points'])+2:($id==='case-study'?4:3)):1,'pending'=>0,'publication'=>0,'edit'=>'design.php?template='.$id,'status'=>'Plantilla editable','has_media'=>false,'style'=>$p['style'],'goal'=>$p['goal']];}return $out;
}
