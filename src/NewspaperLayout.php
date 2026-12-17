<?php
declare(strict_types=1);

/** Original, editable print-inspired typesetting using the existing self-hosted fonts. */
function cd_newspaper_palette(array $pal,string $strategy):array {
 $pal['bg']=$strategy==='tonal'?'#f1ece2':'#fbfaf6';
 $pal['ink']='#211f1c';$pal['muted']='#49433d';$pal['soft']='#e5ded2';
 $pal['accent']=cd_ensure_contrast($pal['accent_raw'],$pal['bg'],4.5);
 $pal['on_accent']=cd_best_ink($pal['accent']);
 return $pal;
}

/** Split on a word boundary near the midpoint, preserving every word. */
function cd_newspaper_columns(string $body):array {
 $body=trim($body);if($body==='')return [];
 if(studio_text_length($body)<85)return [$body];
 $words=preg_split('/\s+/u',$body,-1,PREG_SPLIT_NO_EMPTY)?:[];
 if(count($words)<2)return [$body];
 $half=studio_text_length($body)/2;$best=1;$distance=INF;
 for($i=1;$i<count($words);$i++){
  $d=abs(studio_text_length(implode(' ',array_slice($words,0,$i)))-$half);
  if($d<$distance){$best=$i;$distance=$d;}
 }
 return [implode(' ',array_slice($words,0,$best)),implode(' ',array_slice($words,$best))];
}

/** Safe-zone-aware semantic layout; all text, rules and photos are native editor layers. */
function cd_newspaper_page(array $c,int $i,int $n):array {
 $f=$c['frame'];$copy=$c['copy'];$p=cd_newspaper_palette($c['pal'],$c['pal']['strategy']??'paper');
 $m=$f['m'];$w=$f['W']-2*$m;$top=$f['top'];$bottom=$f['bottom'];$height=$bottom-$top;
 $ink=$p['ink'];$accent=$p['accent'];$layers=[];
 $mast=trim((string)($c['brand_name']??''));$section=trim((string)($copy['kicker']??''));
 if($mast===''){$mast=$section!==''?$section:'STUDIO';$section='';}
 $label=studio_text_prefix($mast,48);
 $logoW=!empty($c['logo'])?(int)round(min(200,56*max(0.3,min(6.0,(float)($c['logo_aspect']??2.4))))):0;
 if($logoW)$layers[]=['type'=>'image','name'=>'logo','resource'=>$c['logo'],'x'=>$m,'y'=>$top-4,'w'=>$logoW,'h'=>56,'fit'=>'contain','focusX'=>0];
 $layers[]=cd_fit(cd_text('Cabecera',$label,$m+($logoW?$logoW+16:0),$top,$w-155-($logoW?$logoW+16:0),49,'classic',600,$ink,['lineHeight'=>1.05]),24,43);
 if($n>1)$layers[]=cd_text('Número de página',sprintf('%d / %d',$i+1,$n),$m+$w-140,$top+9,140,34,'modern',600,$accent,['size'=>26,'align'=>'right']);
 $layers[]=cd_rect('Filete de cabecera',$m,$top+57,$w,4,$ink);
 $layers[]=cd_rect('Filete fino',$m,$top+65,$w,2,$ink);
 $y=$top+83;
 if($section!==''){
  $s=cd_fit(cd_text('Sección',$section,$m,$y,$w,39,'modern',800,$accent,['lineHeight'=>1.05,'uppercase'=>true]),23,30);
  $layers[]=$s;$y+=max(39,$s['h'])+13;
 }
 $headline=cd_fit(cd_text('headline',(string)$copy['headline'],$m,$y,$w,$height*.29,'classic',600,$ink,['lineHeight'=>1.04]),37,100);
 $headline['h']=ceil(DesignRenderer::textBlock($headline)['height'])+3;
 $layers[]=$headline;$y+=$headline['h']+20;
 $layers[]=cd_rect('Filete del titular',$m,$y,$w,2,$ink);$y+=22;
 $footer=$bottom-54;$available=max(1,$footer-$y-18);
 $body=trim((string)($copy['body']??''));
 $photo=isset($c['images']['hero'])&&in_array($copy['role'],['single','cover'],true);
 $variant=($p['strategy']??'paper')==='tonal';$gap=30;
 if($photo&&$body!==''){
  $tw=round($w*.56);$iw=$w-$tw-$gap;
  $bl=cd_fit(cd_text('Cuerpo de noticia',$body,0,$y,$tw,$available,'editorial',400,$ink,['lineHeight'=>1.23]),24,37);
  if($bl['h']<=$available+1&&$available>=100){
   $bl['x']=$variant?$m+$iw+$gap:$m;$layers[]=$bl;
   $layers[]=cd_image($c,'hero',$variant?$m:$m+$tw+$gap,$y,$iw,$available);
   $layers[]=cd_rect('Separador vertical',$variant?$m+$iw+$gap/2:$m+$tw+$gap/2,$y,2,$available,$p['muted']);
  }else{
   $photoH=max(80,round($available*.23));$textY=$y+$photoH+18;
   $layers[]=cd_image($c,'hero',$m,$y,$w,$photoH);
   $cols=cd_newspaper_columns($body);$cw=count($cols)>1?($w-$gap)/2:$w;
   foreach($cols as $j=>$part)$layers[]=cd_fit(cd_text('Columna '.($j+1),$part,$m+$j*($cw+$gap),$textY,$cw,max(1,$footer-$textY-18),'editorial',400,$ink,['lineHeight'=>1.2]),22,34);
  }
 }elseif($photo){
  $layers[]=cd_image($c,'hero',$m,$y,$w,$available);
 }elseif($body!==''){
  $cols=cd_newspaper_columns($body);$cw=count($cols)>1?($w-$gap)/2:$w;
  foreach($cols as $j=>$part)$layers[]=cd_fit(cd_text('Columna '.($j+1),$part,$m+$j*($cw+$gap),$y,$cw,$available,'editorial',400,$ink,['lineHeight'=>1.24]),24,43);
  if(count($cols)>1)$layers[]=cd_rect('Separador de columnas',$m+$cw+$gap/2,$y,2,$available,$p['muted']);
 }else{
  $layers=array_merge($layers,cd_fill_space(['pal'=>['accent_raw'=>$accent]+$p+$c['pal']]+$c,$m,$y,$w,$available,$i,$ink,$accent));
 }
 $layers[]=cd_rect('Filete de pie',$m,$footer,$w,3,$ink);
 $cta=trim((string)($copy['cta']??''));$handle=trim((string)($c['handle']??''));
 if($cta!=='')$layers[]=cd_fit(cd_text('Llamada a la acción',$cta,$m,$footer+12,$handle!==''?$w*.65:$w,39,'modern',800,$accent,['lineHeight'=>1.05]),22,30);
 if($handle!=='')$layers[]=cd_fit(cd_text('Firma',$handle,$m+($cta!==''?$w*.69:0),$footer+12,$cta!==''?$w*.31:$w,39,'modern',600,$ink,['align'=>'right','lineHeight'=>1.05]),22,28);
 return ['background'=>$p['bg'],'layers'=>$layers];
}
