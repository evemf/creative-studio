<?php
declare(strict_types=1);
require __DIR__.'/../src/DesignQuality.php';
require __DIR__.'/../src/EditorialPresets.php';
function newspaper_assert(bool $ok,string $why):void {if(!$ok)throw new RuntimeException($why);}
$kit=['colors'=>['#ffffff','#bd2449','#111111'],'configured'=>true,'heading_font'=>'impact','body_font'=>'modern','handle'=>'@studio','logo'=>null];
$ctx=['kit'=>$kit,'brand'=>['name'=>'EveliaX','context'=>''],'engine'=>false,'variation'=>0];
$body='Una idea clara permite explicar un proyecto sin perder los detalles que importan. La composición de una publicación debe ordenar el contenido, respetar la lectura y dar a cada información su lugar.';
foreach(['square','portrait','story','carousel','vertical_carousel'] as $format)foreach([false,true] as $photo)foreach([0,1] as $variation){
 $b=cd_brief(['pack_style'=>'newspaper','piece'=>'post','format'=>$format,'headline'=>'Una manera diferente de contar nuestras historias','body'=>$body,'kicker'=>'ACTUALIDAD','cta'=>'Descubre más','points'=>in_array($format,['carousel','vertical_carousel'],true)?['Primer detalle','Segundo detalle']:[],'photos'=>$photo?[42]:[],'image_mode'=>$photo?'brand':'none']);
 $ps=cd_proposals($b,array_replace($ctx,['variation'=>$variation]));$p=$ps[0];$doc=$p['document'];
 newspaper_assert(count($ps)===1&&$p['concept']==='newspaper'&&!$p['slots'],'Selected editable concept');
 newspaper_assert($p['fonts']['head']==='classic'&&$p['fonts']['body']==='editorial','Editorial typefaces');
 $layers=$doc['pages'][0]['layers'];newspaper_assert(in_array('headline',array_column($layers,'name'),true),'Native headline');
 newspaper_assert(in_array('image',array_column($layers,'type'),true)===$photo,'Optional real photo');
 if(!$photo){$cols=array_values(array_filter($layers,fn($l)=>str_starts_with($l['name'],'Columna ')));newspaper_assert(implode(' ',array_column($cols,'text'))===$body,'No lost words in columns');}
 [$fixed]=design_autofix($doc);$quality=design_quality($fixed);
 newspaper_assert($quality['errors']===0,$format.' '.$variation.' '.json_encode($quality['issues'],JSON_UNESCAPED_UNICODE));
 $r=new DesignRenderer(fn()=>null);$im=$r->page($fixed,0,360,1);$bytes=$r->encode($im,'png');imagedestroy($im);
 newspaper_assert(getimagesizefromstring($bytes)[0]===360,'Real PNG export');
}
$b=cd_brief(['headline'=>'Notícia de prova','visual'=>'estil periodístic','format'=>'story','body'=>'Un text en català.','image_mode'=>'none']);
newspaper_assert($b['pack_style']==='newspaper','Automatic explicit style recognition');
$b=cd_brief(['headline'=>'Una noticia','pack_style'=>'newspaper','format'=>'story','body'=>$body,'image_mode'=>'generate']);
$p=cd_proposals($b,array_replace($ctx,['engine'=>true]))[0];
newspaper_assert(count($p['slots'])===1&&$p['slots'][0]['slot']==='hero','Optional generated image slot');
foreach(['newspaper-post','newspaper-story'] as $id){$d=editorial_preset_document($id);newspaper_assert(count($d['pages'])===1,'Catalogue template');}
echo "Newspaper layouts: editable native layers, five formats, optional photos, generation slots and PNG export OK\n";
