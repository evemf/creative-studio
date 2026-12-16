<?php
require_once __DIR__.'/../src/TeachingBoard.php';
foreach(DESIGN_FORMATS as $format=>[$w,$h])foreach(['chalk','paper','digital','white'] as $style){$d=teaching_board(['title'=>'¿Qué es una API?','steps'=>['Petición','Procesamiento','Respuesta'],'format'=>$format,'style'=>$style],['logo'=>12]);if(count($d['pages'])!==3)throw new RuntimeException('Páginas');foreach($d['pages'] as $p)foreach($p['layers'] as $l)if($l['x']<0||$l['y']<0||$l['x']+$l['w']>$w||$l['y']+$l['h']>$h)throw new RuntimeException('Fuera de lienzo');if(count($d['pages'][2]['layers'])<=count($d['pages'][0]['layers']))throw new RuntimeException('Progresión');}try{teaching_board(['title'=>'X','steps'=>['X']]);throw new RuntimeException('Aceptó un paso');}catch(InvalidArgumentException){}echo "OK teaching boards: 16 combinaciones, progresión, geometría y rechazo\n";

$presets=teaching_presets();if(count($presets)<6||count(teaching_template_entries())!==count($presets))throw new RuntimeException('Faltan plantillas');
foreach($presets as $key=>$p){
 $input=['title'=>$p['title'],'steps'=>$p['steps'],'format'=>$p['format'],'style'=>$p['style'],'design'=>$p,'background_resource'=>isset(teaching_photo_catalog()[$p['style']])?42:0];
 $d=teaching_board($input);$video=teaching_reel_document($input,'instagram');
 if(count($video['scenes'])!==count($p['steps'])+2||$video['scenes'][0]['text']!==$p['title']||$video['platform']!=='instagram')throw new RuntimeException('Secuencia formativa incorrecta');
 if(isset(teaching_photo_catalog()[$p['style']])&&($d['pages'][0]['layers'][0]['resource']!==42||$video['scenes'][0]['asset']!==42||$video['scenes'][0]['motion']!=='none'))throw new RuntimeException('Fondo no conservado');
 if(!str_contains(teaching_preset_svg($key),'<svg'))throw new RuntimeException('Vista previa no disponible');
}
try{teaching_board(['title'=>'X','steps'=>['A','B'],'style'=>'photo_chalk','format'=>'wide']);throw new LogicException('Pizarra deformada');}catch(InvalidArgumentException){}
echo "OK teaching presets, editable reel and background\n";

require_once __DIR__.'/../src/EditorialPresets.php';
foreach(editorial_presets() as $id=>$p)foreach(array_unique([$p['format'],'story']) as $format){
 $doc=editorial_preset_document($id,[],$format);[$w,$h]=DESIGN_FORMATS[$format];
 if($p['kind']==='carousel'&&count($doc['pages'])<3)throw new RuntimeException('Falta el carrusel editable');
 foreach($doc['pages'] as $page)foreach($page['layers'] as $l)if($l['x']<0||$l['y']<0||$l['x']+$l['w']>$w+.01||$l['y']+$l['h']>$h+.01)throw new RuntimeException('Capa fuera del lienzo: '.$id);
 if(extension_loaded('gd')){$r=new DesignRenderer(static fn(array $layer)=>null);$im=$r->page($doc,0,180,1);if(strlen($r->encode($im,'png'))<100)throw new RuntimeException('Vista previa inválida');imagedestroy($im);}
}
echo "OK editorial preset documents and preview renderer\n";

require_once __DIR__.'/../src/TeachingDelivery.php';
$long="Desenvolupadora web amb zero inspiració artística i l'etern neguit de voler abastar-ho tot sense acabar de dominar res.";
$in=['title'=>'Què és EveliaX?','steps'=>[$long,'Un guionista que improvisa.'],'format'=>'story','style'=>'chalk','design'=>['layout'=>'single','footer'=>'El projecte més estable d’una vida en fase beta.']];
$video=teaching_reel_document($in,'instagram');if(!str_contains($video['scenes'][1]['text'],$long)||!str_contains(teaching_delivery_caption($in,'instagram'),$long))throw new RuntimeException('Se ha perdido texto');
try{teaching_board(array_replace($in,['steps'=>[str_repeat('à',241),'B']]));throw new LogicException('Límite no aplicado');}catch(InvalidArgumentException){}
echo "OK teaching long Catalan text and delivery caption\n";

foreach(teaching_sound_catalog() as $key=>$s){$wav=teaching_sound_wav($key);if(substr($wav,0,4)!=='RIFF'||substr($wav,8,4)!=='WAVE'||strlen($wav)!==44+2*(int)round(22050*$s['seconds']))throw new RuntimeException('Sonido inválido');}
echo "OK original procedural sound pack\n";

require_once __DIR__.'/../src/PresenterLesson.php';
foreach(presenter_lesson_styles() as $style=>$label)foreach(['es','ca','en','fr'] as $lang){$p=presenter_lesson_document('9:16',$lang,$style,$style==='photo_chalk'?42:0);if(count($p['scenes'])!==5||$p['narration']!==null||$p['music']!==null||!$p['script'])throw new RuntimeException('Invalid optional presenter lesson');if($style==='photo_chalk'&&array_column($p['scenes'],'asset')!==[42,42,42,42,42])throw new RuntimeException('Photo not reused');}
try{presenter_lesson_document('1:1','ca','photo_chalk',42);throw new LogicException('Photo aspect accepted');}catch(InvalidArgumentException){}
echo "OK micro-lesson styles and optional audio/presenter\\n";

foreach(['editorial'=>'lesson_editorial','culture'=>'lesson_culture'] as $style=>$board){foreach(['9:16','4:5','1:1','16:9'] as $aspect){$p=presenter_lesson_document($aspect,'ca',$style);$s=$p['scenes'][1];if($s['boardStyle']!==$board||$s['lessonNumber']!=='1'||!$s['lessonTitle']||!$s['lessonLabel']||$s['overlays']!==[])throw new RuntimeException('Invalid editorial lesson');if(creative_project($p,[])!==$p)throw new RuntimeException('Lesson metadata round trip');}}
echo "OK editorial presenter compositions\n";

foreach(teaching_presenter_examples() as $p){$v=teaching_reel_document(['title'=>$p['title'],'steps'=>$p['steps'],'format'=>'story','style'=>$p['style'],'design'=>$p],'instagram');if($v['scenes'][1]['boardStyle']!==$p['presenter_layout']||$v['scenes'][1]['lessonNumber']!=='1'||$v['scenes'][1]['text']!==$p['steps'][0]||$v['narration']!==null)throw new RuntimeException('Presenter preset must remain editable and optional');}

foreach(['ca','en'] as $lang){$p=teaching_presenter_examples($lang)['presenter-web'];if($p['content_language']!==$lang||$p['title']==='¿Qué es una API?')throw new RuntimeException('Locale not applied');$entries=teaching_template_entries($lang);if(!str_contains(teaching_preset_svg('presenter-web',$lang),htmlspecialchars($p['title'],ENT_QUOTES|ENT_XML1,'UTF-8'))&&$lang==='en')throw new RuntimeException('Localized preview missing');}

foreach(teaching_photo_catalog() as $style=>$spec){$path=teaching_photo_path($style);if(!is_file($path)||asset_type($path)!==$spec['mime'])throw new RuntimeException('Invalid background '.$style);$d=teaching_board(['title'=>'Una idea','steps'=>['Primer paso','Segundo paso'],'style'=>$style,'format'=>$spec['format'],'background_resource'=>42,'design'=>['layout'=>'single']]);if($d['pages'][0]['layers'][0]['resource']!==42)throw new RuntimeException('Background lost '.$style);}
echo "OK all five original backgrounds\n";

foreach(teaching_template_entries() as $entry){if(!in_array($entry['kind'],['carousel','reel'],true))continue;if(count($entry['preview_pages'])!==$entry['pages'])throw new RuntimeException('Missing preview pages');if($entry['pages']>1&&teaching_preset_svg($entry['id'],'es',0)===teaching_preset_svg($entry['id'],'es',1))throw new RuntimeException('Repeated page preview');}
