<?php
declare(strict_types=1);
require_once __DIR__.'/../src/DesignSvg.php';
$doc=studio_document(['format'=>'square','pages'=>[['background'=>'#ffffff','layers'=>[
 ['type'=>'rect','x'=>10,'y'=>10,'w'=>100,'h'=>100,'color'=>'#123456'],
 ['type'=>'text','x'=>10,'y'=>150,'w'=>900,'h'=>200,'color'=>'#000000','size'=>40,'text'=>'<script>alert(1)</script> & text'],
]]]]);
$svg=design_svg_page($doc,0);
if(!str_contains($svg,'<rect')||!str_contains($svg,'&lt;script&gt;')||str_contains($svg,'<script>')||!str_contains($svg,'&amp;'))throw new RuntimeException('Invalid native vector export');
$doc['pages'][0]['layers'][0]['type']='image';
if(design_svg_supported($doc))throw new RuntimeException('Mixed document must retain raster export');
echo "Native SVG security and geometry checks OK\n";

require_once __DIR__.'/../src/EditorialPresets.php';
foreach(['vector-moon','vector-growth','vector-code','vector-reading'] as $id){
 $doc=editorial_preset_document($id);
 if(!design_svg_supported($doc))throw new RuntimeException('Vector preset is not native: '.$id);
 $art=array_filter($doc['pages'][0]['layers'],static fn($l)=>$l['name']==='vector-art');
 if(count($art)<5||!str_contains(design_svg_page($doc,0),'<svg'))throw new RuntimeException('Missing themed vector art: '.$id);
}
// CTA pills are drawn and every line is pinned to its measured width, so substitute fonts cannot overflow.
$svg=design_svg_page(editorial_preset_document('vector-moon'),0);
if(substr_count($svg,'textLength="')<3||!str_contains($svg,'lengthAdjust="spacingAndGlyphs"'))throw new RuntimeException('Text lines must be pinned to their measured width');
$x=new DOMDocument();if(!$x->loadXML($svg))throw new RuntimeException('Vector export must be well-formed XML');
echo "Thematic vector presets OK\n";
