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
