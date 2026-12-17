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
