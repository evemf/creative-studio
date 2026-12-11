<?php
declare(strict_types=1);
require_once __DIR__.'/CreativeDirector.php';
require_once __DIR__.'/CreativeProject.php';
require_once __DIR__.'/NetworkProfiles.php';

/** Original sample copy, not scraped from social platforms. All copy remains editable. */
function creative_pack_examples():array {
 return [
 'airport_board'=>['name'=>'Terminal · Pizarra verde','piece'=>'educational','headline'=>'Tres pasos para organizar tu día','body'=>'Una idea clara, una acción cada vez.','points'=>['Define tu prioridad','Prepara lo necesario','Revisa el resultado'],'cta'=>'Guarda esta guía','offer'=>'','kicker'=>'MICROFORMACIÓN'],
 'whiteboard'=>['name'=>'¿Sabías que? · Pizarra blanca','piece'=>'educational','headline'=>'¿Sabías que puedes organizar tus tareas en tres pasos?','body'=>'Una pequeña rutina para ordenar el día.','points'=>['Anota las tareas pendientes','Elige la prioridad del día','Revisa qué queda por hacer'],'cta'=>'Guárdalo para mañana','offer'=>'','kicker'=>'MICROFORMACIÓN'],
 'promo_series'=>['name'=>'Campaña promocional · Impacto','piece'=>'promo','headline'=>'Una novedad que merece tu atención','body'=>'Descubre la colección y encuentra tu favorito.','points'=>['Descubre las novedades','Elige tu combinación','Consulta las condiciones'],'cta'=>'Descubre la colección','offer'=>'','kicker'=>'NUEVA COLECCIÓN']
 ];
}
function creative_pack_brief(array $input,string $style,string $network,string $format):array {
 $example=creative_pack_examples()[$style]??throw new InvalidArgumentException('Colección no válida');
 $format=studio_network_format($network,$format);
 return cd_brief(['pack_style'=>$style,'piece'=>$example['piece'],'format'=>$format,'platform'=>$network,'headline'=>$input['headline']??'','body'=>$input['body']??'','points'=>$input['points']??[],'cta'=>$input['cta']??'','offer'=>$style==='promo_series'?($input['offer']??''):'','kicker'=>$input['kicker']??'','image_mode'=>'none','photos'=>$input['photos']??[]]);
}
function creative_pack_copy(array $b):string {
 return mb_substr(implode("\n\n",array_filter([$b['headline'],$b['body'],implode("\n",array_map(fn($p)=>'• '.$p,$b['points'])),$b['cta']])),0,2200);
}
/** Semantic adaptation, not a crop of a flattened graphic. Exactly 30 seconds initially. */
function creative_pack_reel(array $b,array $kit,int $seconds=30):array {
 $style=$b['pack_style'];$white=$style==='whiteboard';$airport=$style==='airport_board';$roles=cd_brand_roles($kit);
 $texts=array_values(array_filter([$b['headline'],...$b['points'],$b['cta']?:$b['body']],fn($s)=>trim($s)!==''));
 if($seconds===10){if(!$airport||count($b['points'])!==2)throw new InvalidArgumentException('El reel de 10 segundos necesita exactamente dos líneas de texto (una por pantalla).');foreach($b['points'] as $pt)if(mb_strlen($pt)>90)throw new InvalidArgumentException('Cada pantalla de 5 segundos admite hasta 90 caracteres.');$texts=$b['points'];}elseif($seconds!==30)throw new InvalidArgumentException('Duración no disponible');
 $n=count($texts);$half=$seconds*2;$base=intdiv($half,$n);$extra=$half%$n;$scenes=[];
 foreach($texts as $i=>$text){
  $bg=$airport?'#123d30':($white?'#ffffff':($i%2?$roles['accent']:$roles['dark']));
  $ink=$white?'#202a36':cd_ensure_contrast(cd_best_ink($bg),$bg,7);
  $scenes[]=['duration'=>($base+($i<$extra?1:0))/2,'asset'=>0,'text'=>$text,'visual'=>'','color'=>$bg,'textColor'=>$ink,'textBg'=>$bg,'textStyle'=>'title','textPos'=>'middle','font'=>$airport?'condensed':($white?'script':'impact'),'motion'=>'none','transition'=>'cut','boardStyle'=>$style,'boardAccent'=>cd_ensure_contrast($roles['accent'],$bg,4.5),'textAnimation'=>$airport?'none':($white?'write':'pop')];
 }
 if(!$white&&!empty($b['photos'])){ $scenes[0]['asset']=(int)$b['photos'][0];$scenes[0]['textStyle']='subtitle';$scenes[0]['textSize']=60;$scenes[0]['textColor']='#ffffff';$scenes[0]['textBg']='#000000'; }
 return creative_project(['aspect'=>'9:16','platform'=>$b['platform'],'caption'=>creative_pack_copy($b),'logo'=>!empty($kit['logo']),'scenes'=>$scenes],array_map('intval',$b['photos']??[]));
}
function creative_pack_auto_plan(array $b,string $language,bool $personal):array {
 if($b['pack_style']!=='whiteboard')throw new InvalidArgumentException('La producción narrada automática se reserva a la pizarra.');
 if(!in_array($language,['ca','es','en'],true)||($personal&&$language!=='ca'))throw new InvalidArgumentException('Idioma de locución no válido.');
 if(mb_strlen($b['headline'])>80||count($b['points'])<2||count($b['points'])>6)throw new InvalidArgumentException('Para vídeo narrado: titular hasta 80 caracteres y de 2 a 6 pasos.');
 foreach($b['points'] as $pt)if(mb_strlen($pt)>110)throw new InvalidArgumentException('Cada paso del vídeo admite hasta 110 caracteres.');
 $steps=array_map(fn($p)=>['text'=>$p,'narration'=>$p],$b['points']);
 // A CTA is optional and is spoken after the final step rather than inventing additional content.
 if($b['cta']!=='')$steps[count($steps)-1]['narration'].='. '.$b['cta'];
 $item=['kind'=>'whiteboard_video','platform'=>$b['platform'],'subject'=>$b['headline'],'title'=>$b['headline'],'steps'=>$steps,'style'=>'white','format'=>'story','width'=>1080,'height'=>1920,'seconds'=>30,'narration_language'=>$language,'social_caption'=>creative_pack_copy($b),'pack_style'=>'whiteboard'];
 if($personal)$item['voice']='ca-personal';
 return ['request'=>$b['headline'],'language'=>$language,'subject'=>$b['headline'],'items'=>[$item],'notes'=>[],'unsupported'=>[]];
}
/** Built-in, original background; rasterised only when a user asks to store it as a brand asset. */
function creative_pack_board_background():array {
 $W=1080;$H=1920;
 return studio_document(['format'=>'story','pages'=>[['background'=>'#123d30','layers'=>[
   cd_rect('Marco metálico',18,18,$W-36,$H-36,'#a8b3b0',['radius'=>14]),
   cd_rect('Superficie verde',36,36,$W-72,$H-72,'#123d30',['radius'=>6]),
   cd_rect('Bandeja',56,$H-56,$W-112,17,'#b8c2bd',['radius'=>4]),
   cd_rect('Borrador · base',100,$H-91,148,34,'#c69b61',['radius'=>4]),
   cd_rect('Borrador · fieltro',108,$H-103,132,27,'#343c39',['radius'=>5]),
   cd_rect('Tiza blanca',$W-230,$H-76,105,19,'#f8f6e8',['radius'=>5])
 ]]]]);
}
function creative_pack_sample(string $style):array {
 $e=creative_pack_examples()[$style]??throw new InvalidArgumentException('Colección no válida');
 $b=creative_pack_brief($e,$style,'instagram','carousel');
 $kit=['colors'=>$style==='whiteboard'?['#20364b','#227b78','#ffffff']:['#151022','#b90072','#ffcb42','#ffffff'],'logo'=>null,'handle'=>'','configured'=>false];
 return cd_proposals($b,['kit'=>$kit,'brand'=>['name'=>'','context'=>''],'engine'=>false,'variation'=>0])[0]['document'];
}
