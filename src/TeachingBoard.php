<?php
declare(strict_types=1);
require_once __DIR__.'/DesignStudio.php';
/** Editable teaching boards; no AI calls or external assets required. */
function teaching_board(array $input,array $kit=[]):array {
 $format=(string)($input['format']??'story'); if(!isset(DESIGN_FORMATS[$format]))throw new InvalidArgumentException('Formato inválido');
 $styles=['chalk'=>['#19382e','#10271f','#f4f0db','#f2d18a'],'paper'=>['#f5f0e5','#e7dfce','#252f38','#a34725'],'digital'=>['#101c33','#233b55','#f4f7ff','#82e1d5'],'white'=>['#ffffff','#edf1f3','#243744','#176eab']];
 $style=(string)($input['style']??'chalk'); if(!isset($styles[$style]))throw new InvalidArgumentException('Estilo inválido');
 [$bg,$bg2,$fg,$accent]=$styles[$style]; [$w,$h]=DESIGN_FORMATS[$format];
 $title=trim((string)($input['title']??'')); $steps=$input['steps']??[];
 if($title===''||studio_text_length($title)>80||!is_array($steps)||count($steps)<2||count($steps)>6)throw new InvalidArgumentException('Título de hasta 80 caracteres y entre 2 y 6 pasos');
 foreach($steps as &$s){if(!is_string($s)||trim($s)===''||studio_text_length($s)>110)throw new InvalidArgumentException('Cada paso debe tener entre 1 y 110 caracteres');$s=trim($s);}unset($s);
 // Optional editor controls. Keep the legacy document layout for other callers.
 if(!empty($input['design'])&&is_array($input['design'])){
  $d=$input['design'];
  $num=static fn($k,$min,$max,$def)=>is_numeric($d[$k]??null)?max($min,min($max,(float)$d[$k])):$def;
  $pick=static fn($k,$options,$def)=>is_string($d[$k]??null)&&in_array($d[$k],$options,true)?$d[$k]:$def;
  $fonts=array_keys(STUDIO_FONTS);$font=$pick('font',$fonts,$style==='chalk'?'script':($style==='paper'?'editorial':'modern'));$titleFont=$pick('title_font',$fonts,$font);
  if(!empty($d['custom'])){foreach(['bg','fg','accent'] as $key){if(is_string($d[$key]??null)&&preg_match('/^#[a-f0-9]{6}$/iD',$d[$key])){$key=$d[$key];}}$bg2=$bg;}
  $unit=min($w,$h)/1080;$margin=$w*$num('margin',5,22,10)/100;$top=$h*$num('top',5,22,12)/100;$width=$w-2*$margin;
  $titleSize=min($num('title_size',36,150,90)*$unit,$width*.22);$bodySize=$num('body_size',24,100,54)*$unit;
  $line=$num('line',1,1.8,1.25);$gap=$h*$num('gap',1,6,2.5)/100;$align=$pick('align',['left','center'],'left');$layout=$pick('layout',['list','cards','single'],'list');
  $footer=is_string($d['footer']??null)?studio_text_prefix($d['footer'],80):'';
  $count=count($steps);$single=$layout==='single';$cols=!$single&&$format==='wide'?min(3,$count):1;$rows=$single?1:(int)ceil($count/$cols);
  $titleLines=max(1,(int)ceil(studio_text_length($title)*$titleSize*.56/$width));
  $titleH=$titleLines*$titleSize*1.12;$bodyTop=$top+$titleH+$h*.055;
  $bodyHeight=max($h*.13,$h*($footer!=='' ? .80 : .86)-$bodyTop);$cellW=($width-($cols-1)*$margin*.35)/$cols;$cellH=max(30,($bodyHeight-($rows-1)*$gap)/$rows);
  $numberW=min(70*$unit,$cellW*.12);$pad=$layout==='cards'?min(24*$unit,$cellW*.05):0;$bodyWidth=max(50,$cellW-$numberW-2*$pad-12*$unit);
  foreach($steps as $value){while($bodySize>18*$unit&&ceil(studio_text_length($value)*$bodySize*.58/$bodyWidth)*$bodySize*$line>$cellH-2*$pad-8*$unit)$bodySize-=1.5*$unit;}
  $text=static fn($x,$y,$ww,$hh,$value,$size,$color,$face,$weight=400,$a='left',$lh=1.2)=>['type'=>'text','x'=>$x,'y'=>$y,'w'=>max(1,$ww),'h'=>max(1,$hh),'text'=>$value,'size'=>$size,'color'=>$color,'font'=>$face,'weight'=>$weight,'align'=>$a,'lineHeight'=>$lh];
  $rect=static fn($x,$y,$ww,$hh,$color,$radius=0)=>['type'=>'rect','x'=>$x,'y'=>$y,'w'=>$ww,'h'=>$hh,'color'=>$color,'radius'=>$radius,'locked'=>true];
  $pages=[];
  for($n=1;$n<=$count;$n++){
   $layers=[];if($style==='chalk'){$edge=max(16,$w*.021);foreach([[0,0,$w,$edge],[0,$h-$edge,$w,$edge],[0,0,$edge,$h],[$w-$edge,0,$edge,$h]] as $e)$layers[]=$rect(...array_merge($e,['#96754b']));}
   $layers[]=$text($margin,$top,$width,$titleH+8,$title,$titleSize,$fg,$titleFont,600,$align,1.12);
   $layers[]=$rect($margin,$top+$titleH+16*$unit,$width*.28,4*$unit,$accent);
   for($j=$single?$n-1:0;$j<$n;$j++){
    $x=$margin+($single?0:$j%$cols)*($cellW+$margin*.35);$y=$bodyTop+($single?0:floor($j/$cols))*($cellH+$gap);
    if($layout==='cards')$layers[]=$rect($x,$y,$cellW,$cellH,$accent,16*$unit)+['opacity'=>.09];
    $yy=$y+$pad+($single?$cellH*.25:0);
    $layers[]=$text($x+$pad,$yy,$numberW,60*$unit,(string)($j+1),32*$unit,$accent,$font,600,'center');
    $layers[]=$text($x+$pad+$numberW+8*$unit,$yy,$bodyWidth,max(1,$cellH-2*$pad),$steps[$j],$bodySize,$fg,$font,400,$align,$line);
   }
   if($footer!=='')$layers[]=$text($margin,$h*.88,$width,$h*.08,$footer,30*$unit,$accent,$font,600,'center');
   $pages[]=['background'=>$bg,'background2'=>$bg2,'layers'=>$layers];
  }
  return studio_document(['format'=>$format,'pages'=>$pages]);
 }
 $margin=$w*.09; $top=$h*.17; $bottom=$h*.79; $width=$w-2*$margin; $font=$style==='chalk'?'script':($kit['body_font']??'modern');
 $rect=fn($x,$y,$ww,$hh,$color,$radius=0)=>['type'=>'rect','x'=>$x,'y'=>$y,'w'=>$ww,'h'=>$hh,'color'=>$color,'radius'=>$radius,'locked'=>true];
 $text=fn($x,$y,$ww,$hh,$value,$size,$color,$weight=400)=>['type'=>'text','x'=>$x,'y'=>$y,'w'=>$ww,'h'=>$hh,'text'=>$value,'size'=>$size,'color'=>$color,'font'=>$font,'weight'=>$weight,'lineHeight'=>1.12];
 $pages=[]; $wide=$format==='wide'; $cols=$wide?count($steps):2; $rows=(int)ceil(count($steps)/$cols); $cellW=$width/$cols; $cellH=($bottom-$top-$h*.18)/$rows;
 for($n=1;$n<=count($steps);$n++){
  $layers=[];
  if($style==='chalk'){foreach([[0,0,$w,12],[0,$h-12,$w,12],[0,0,12,$h],[ $w-12,0,12,$h]] as $edge)$layers[]=$rect(...array_merge($edge,['#96754b']));}
  $layers[]=$text($margin,$top,$width,$h*.13,$title,min($w*.055,$h*.065),$fg,800)+['align'=>'center'];
  $layers[]=$rect($w*.24,$top+$h*.135,$w*.52,4,$accent);
  for($i=0;$i<$n;$i++){ $x=$margin+($i%$cols)*$cellW; $y=$top+$h*.18+floor($i/$cols)*$cellH;
   $diam=min($cellW*.18,$cellH*.25); $layers[]=['type'=>'circle','x'=>$x+$cellW*.5-$diam/2,'y'=>$y,'w'=>$diam,'h'=>$diam,'color'=>$bg,'stroke'=>$accent,'strokeWidth'=>4];
   $layers[]=$text($x,$y+$diam*.1,$cellW,$diam,(string)($i+1),$diam*.53,$accent,600)+['align'=>'center'];
   $layers[]=$text($x+$cellW*.06,$y+$diam+8,$cellW*.88,$cellH-$diam-8,$steps[$i],min($cellW*.075,$cellH*.15),$fg,400)+['align'=>'center'];
   if($i>0&&$i%$cols!==0)$layers[]=$text($x-$cellW*.09,$y,$cellW*.18,$diam,'→',$diam*.55,$accent,600)+['align'=>'center'];
  }
  $layers[]=$text($margin,$bottom+10,$width,$h*.045,$n.' / '.count($steps),min(28,$h*.025),$accent,600);
  if(!empty($kit['logo']))$layers[]=['type'=>'image','x'=>$w*.73,'y'=>$h*.12,'w'=>$w*.18,'h'=>$h*.025,'resource'=>(int)$kit['logo'],'fit'=>'contain','locked'=>true];
  $pages[]=['background'=>$bg,'background2'=>$bg2,'layers'=>$layers];
 }
 return studio_document(['format'=>$format,'pages'=>$pages]);
}
