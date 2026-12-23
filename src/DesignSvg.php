<?php
declare(strict_types=1);
require_once __DIR__.'/DesignStudio.php';
require_once __DIR__.'/DesignRender.php';

/** Native SVG from our validated layer model, never from untrusted SVG markup.
 * Only shapes and text: mixed or special-effects documents keep their PNG export.
 */
function design_svg_supported(array $doc):bool {
 foreach($doc['pages']??[] as $p)foreach($p['layers']??[] as $l){
  if(!empty($l['hidden']))continue;
  if(!in_array($l['type']??'',['text','rect','circle','line'],true)||!empty($l['shadow'])||!empty($l['fade'])||design_layer_has_effects($l))return false;
 }
 return !empty($doc['pages']);
}
function design_svg_page(array $doc,int $page):string {
 $doc=studio_document($doc);if(!isset($doc['pages'][$page])||!design_svg_supported($doc))throw new InvalidArgumentException('El diseño requiere exportación PNG.');
 [$w,$h]=DESIGN_FORMATS[$doc['format']];$p=$doc['pages'][$page];
 $esc=static fn(string $s):string=>htmlspecialchars($s,ENT_QUOTES|ENT_XML1|ENT_SUBSTITUTE,'UTF-8');
 $n=static fn(float $v):string=>rtrim(rtrim(number_format($v,3,'.',''),'0'),'.')?:'0';
 $svg='<svg xmlns="http://www.w3.org/2000/svg" width="'.$w.'" height="'.$h.'" viewBox="0 0 '.$w.' '.$h.'">';
 $fill=$p['background'];if($p['background2']!==''){$svg.='<defs><linearGradient id="background" x1="0" y1="0" x2="0" y2="1"><stop stop-color="'.$fill.'"/><stop offset="1" stop-color="'.$p['background2'].'"/></linearGradient></defs>';$fill='url(#background)';}
 $svg.='<rect width="'.$w.'" height="'.$h.'" fill="'.$fill.'"/>';
 foreach($p['layers'] as $l){if($l['hidden'])continue;
  [$x,$y,$lw,$lh]=[$l['x'],$l['y'],$l['w'],$l['h']];
  $svg.='<g opacity="'.$n($l['opacity']).'" transform="rotate('.$n($l['rotation']).' '.$n($x+$lw/2).' '.$n($y+$lh/2).')" fill="'.$l['color'].'">';
  $stroke=$l['stroke']!==''&&$l['strokeWidth']>0?' stroke="'.$l['stroke'].'" stroke-width="'.$n($l['strokeWidth']).'"':'';
  if($l['type']==='circle')$svg.='<ellipse cx="'.$n($x+$lw/2).'" cy="'.$n($y+$lh/2).'" rx="'.$n($lw/2).'" ry="'.$n($lh/2).'"'.$stroke.'/>';
  elseif(in_array($l['type'],['rect','line'],true))$svg.='<rect x="'.$n($x).'" y="'.$n($y).'" width="'.$n($lw).'" height="'.$n($lh).'" rx="'.$n(min($l['radius'],$lw/2,$lh/2)).'"'.$stroke.'/>';
  else{
   $block=DesignRenderer::textBlock($l);$size=$l['size'];$ascent=DesignRenderer::ascentRatio($block['file'])*$size;
   // Real family first (works where installed), then a generic fallback; each line is pinned to the width
   // measured with the real font (textLength), so a substitute font can never overflow a pill or the frame.
   $generic=match($l['font']){'classic','editorial','display'=>'serif','mono'=>'monospace','script'=>'cursive',default=>'sans-serif'};
   $real=preg_replace('/^[^·]*·\s*/u','',(string)(STUDIO_FONTS[$l['font']][0]??''));
   $family=$real!==''?"'".preg_replace('/[^A-Za-z0-9 \-]/','',$real)."', ".$generic:$generic;
   $anchor=match($l['align']){'center'=>'middle','right'=>'end',default=>'start'};$tx=$x+match($l['align']){'center'=>$lw/2,'right'=>$lw,default=>0};
   // Text pill (CTA): same geometry as DesignRenderer::text so SVG and PNG exports match.
   if($l['bg']!==''){$pad=$size*0.35;$wmax=min($lw,max(1.0,$block['widest']));$bx=$x+match($l['align']){'center'=>($lw-$wmax)/2,'right'=>$lw-$wmax,default=>0};
    $svg.='<rect x="'.$n($bx-$pad).'" y="'.$n($y-$pad*0.6).'" width="'.$n($wmax+$pad*2).'" height="'.$n(count($block['lines'])*$size*$l['lineHeight']+$pad*1.2).'" rx="'.$n($l['radius']>0?$l['radius']:$pad*0.8).'" fill="'.$l['bg'].'"/>';}
   $svg.='<text xml:space="preserve" font-family="'.$family.'" font-size="'.$n($size).'" font-weight="'.$l['weight'].'" letter-spacing="'.$n($l['letterSpacing']).'" text-anchor="'.$anchor.'"'.($l['italic']?' font-style="italic"':'').$stroke.'>';
   foreach($block['lines'] as $i=>$line){$lw2=DesignRenderer::textWidth($line,$block['file'],$size,$block['spacing']);
    $svg.='<tspan x="'.$n($tx).'" y="'.$n($y+$ascent+$i*$size*$l['lineHeight']).'"'.($lw2>0?' textLength="'.$n($lw2).'" lengthAdjust="spacingAndGlyphs"':'').'>'.$esc($line).'</tspan>';}
   $svg.='</text>';
  }$svg.='</g>';
 }return $svg.'</svg>';
}
/** Inline image response only; sandbox and no external content even when opened directly. */
function design_svg_response(string $svg,bool $download=false):void {
 header('Content-Type: image/svg+xml; charset=utf-8');
 header("Content-Security-Policy: default-src 'none'; sandbox");
 header('X-Content-Type-Options: nosniff');header('Cache-Control: private, no-store');
 if($download)header('Content-Disposition: attachment; filename="creative-studio.svg"');
 echo $svg;
}
