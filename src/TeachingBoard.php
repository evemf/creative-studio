<?php
declare(strict_types=1);
require_once __DIR__.'/DesignStudio.php';
require_once __DIR__.'/TeachingPresets.php';
require_once __DIR__.'/Assets.php';
/** Editable teaching boards; no AI calls or external assets required. */
function teaching_board(array $input,array $kit=[]):array {
 $format=(string)($input['format']??'story'); if(!isset(DESIGN_FORMATS[$format]))throw new InvalidArgumentException('Formato inválido');
 $styles=['photo_chalk'=>['#184934','#184934','#f9f4e3','#e6ce84'],'chalk'=>['#19382e','#10271f','#f4f0db','#f2d18a'],'paper'=>['#f5f0e5','#e7dfce','#252f38','#a34725'],'digital'=>['#101c33','#233b55','#f4f7ff','#82e1d5'],'white'=>['#ffffff','#edf1f3','#243744','#176eab']];
 $photos=teaching_photo_catalog();foreach($photos as $key=>$spec)$styles[$key]=$spec['colors'];
 $style=(string)($input['style']??'chalk'); if(!isset($styles[$style]))throw new InvalidArgumentException('Estilo inválido');
 [$bg,$bg2,$fg,$accent]=$styles[$style]; [$w,$h]=DESIGN_FORMATS[$format];
 $photoSpec=$photos[$style]??null;$photo=$photoSpec!==null;if($photo&&$format!==$photoSpec['format'])throw new InvalidArgumentException('El fondo fotográfico requiere su formato original.');$background=(int)($input['background_resource']??0);
 $title=trim((string)($input['title']??'')); $steps=$input['steps']??[];
 if($title===''||studio_text_length($title)>80||!is_array($steps)||count($steps)<2||count($steps)>6)throw new InvalidArgumentException('Título de hasta 80 caracteres y entre 2 y 6 pasos');
 foreach($steps as &$s){if(!is_string($s)||trim($s)===''||studio_text_length($s)>240)throw new InvalidArgumentException('Cada paso debe tener entre 1 y 240 caracteres');$s=trim($s);}unset($s);
 // Optional editor controls. Keep the legacy document layout for other callers.
 if(!empty($input['design'])&&is_array($input['design'])){
  $d=$input['design'];
  $num=static fn($k,$min,$max,$def)=>is_numeric($d[$k]??null)?max($min,min($max,(float)$d[$k])):$def;
  $pick=static fn($k,$options,$def)=>is_string($d[$k]??null)&&in_array($d[$k],$options,true)?$d[$k]:$def;
  $fonts=array_keys(STUDIO_FONTS);$font=$pick('font',$fonts,in_array($style,['chalk','photo_chalk'],true)?'script':($style==='paper'?'editorial':'modern'));$titleFont=$pick('title_font',$fonts,$font);
  if(!empty($d['custom'])){foreach(['bg','fg','accent'] as $key){if(is_string($d[$key]??null)&&preg_match('/^#[a-f0-9]{6}$/iD',$d[$key])){$key=$d[$key];}}$bg2=$bg;}
  $unit=min($w,$h)/1080;$margin=$w*max($photo?$photoSpec['margin']*100:5,$num('margin',5,22,10))/100;$top=$h*max($photo?$photoSpec['top']*100:5,$num('top',5,22,12))/100;$width=$w-2*$margin;
  $titleSize=min($num('title_size',36,150,90)*$unit,$width*.22);$bodySize=$num('body_size',24,100,54)*$unit;
  $line=$num('line',1,1.8,1.25);$gap=$h*$num('gap',1,6,2.5)/100;$align=$pick('align',['left','center'],'left');$layout=$pick('layout',['list','cards','single'],'list');
  $footer=is_string($d['footer']??null)?studio_text_prefix($d['footer'],80):'';
  $count=count($steps);$single=$layout==='single';$cols=!$single&&$format==='wide'?min(3,$count):1;$rows=$single?1:(int)ceil($count/$cols);
  $titleLines=max(1,(int)ceil(studio_text_length($title)*$titleSize*.56/$width));
  $titleH=$titleLines*$titleSize*1.12;$bodyTop=$top+$titleH+$h*.055;
  $bodyHeight=max($h*.13,$h*($photo?($photoSpec['bottom']-($footer!==''?.065:.02)):($footer!=='' ? .80 : .86))-$bodyTop);$cellW=($width-($cols-1)*$margin*.35)/$cols;$cellH=max(30,($bodyHeight-($rows-1)*$gap)/$rows);
  $numberW=min(70*$unit,$cellW*.12);$pad=$layout==='cards'?min(24*$unit,$cellW*.05):0;$bodyWidth=max(50,$cellW-$numberW-2*$pad-12*$unit);
  foreach($steps as $value){while($bodySize>18*$unit&&ceil(studio_text_length($value)*$bodySize*.58/$bodyWidth)*$bodySize*$line>$cellH-2*$pad-8*$unit)$bodySize-=1.5*$unit;}
  $text=static fn($x,$y,$ww,$hh,$value,$size,$color,$face,$weight=400,$a='left',$lh=1.2)=>['type'=>'text','x'=>$x,'y'=>$y,'w'=>max(1,$ww),'h'=>max(1,$hh),'text'=>$value,'size'=>$size,'color'=>$color,'font'=>$face,'weight'=>$weight,'align'=>$a,'lineHeight'=>$lh];
  $rect=static fn($x,$y,$ww,$hh,$color,$radius=0)=>['type'=>'rect','x'=>$x,'y'=>$y,'w'=>$ww,'h'=>$hh,'color'=>$color,'radius'=>$radius,'locked'=>true];
  $pages=[];
  for($n=1;$n<=$count;$n++){
   $layers=[];if($photo&&$background)$layers[]=['type'=>'image','x'=>0,'y'=>0,'w'=>$w,'h'=>$h,'resource'=>$background,'fit'=>'contain','locked'=>true,'name'=>$photoSpec['label']];if($style==='chalk'||($style==='photo_chalk'&&!$background)){$edge=max(16,$w*.021);foreach([[0,0,$w,$edge],[0,$h-$edge,$w,$edge],[0,0,$edge,$h],[$w-$edge,0,$edge,$h]] as $e)$layers[]=$rect(...array_merge($e,['#96754b']));}
   $layers[]=$text($margin,$top,$width,$titleH+8,$title,$titleSize,$fg,$titleFont,600,$align,1.12);
   $layers[]=$rect($margin,$top+$titleH+16*$unit,$width*.28,4*$unit,$accent);
   for($j=$single?$n-1:0;$j<$n;$j++){
    $x=$margin+($single?0:$j%$cols)*($cellW+$margin*.35);$y=$bodyTop+($single?0:floor($j/$cols))*($cellH+$gap);
    if($layout==='cards')$layers[]=$rect($x,$y,$cellW,$cellH,$accent,16*$unit)+['opacity'=>.09];
    $yy=$y+$pad+($single?$cellH*.25:0);
    $layers[]=$text($x+$pad,$yy,$numberW,60*$unit,(string)($j+1),32*$unit,$accent,$font,600,'center');
    $layers[]=$text($x+$pad+$numberW+8*$unit,$yy,$bodyWidth,max(1,$cellH-2*$pad),$steps[$j],$bodySize,$fg,$font,400,$align,$line);
   }
   if($footer!=='')$layers[]=$text($margin,$h*($photo?$photoSpec['bottom']-.035:.88),$width,$h*.06,$footer,30*$unit,$accent,$font,600,'center');
   $pages[]=['background'=>$bg,'background2'=>$bg2,'layers'=>$layers];
  }
  return studio_document(['format'=>$format,'pages'=>$pages]);
 }
 $margin=$w*($photo?$photoSpec['margin']:.09); $top=$h*($photo?$photoSpec['top']:.17); $bottom=$h*($photo?$photoSpec['bottom']-.05:.79); $width=$w-2*$margin; $font=in_array($style,['chalk','photo_chalk'],true)?'script':($kit['body_font']??'modern');
 $rect=fn($x,$y,$ww,$hh,$color,$radius=0)=>['type'=>'rect','x'=>$x,'y'=>$y,'w'=>$ww,'h'=>$hh,'color'=>$color,'radius'=>$radius,'locked'=>true];
 $text=fn($x,$y,$ww,$hh,$value,$size,$color,$weight=400)=>['type'=>'text','x'=>$x,'y'=>$y,'w'=>$ww,'h'=>$hh,'text'=>$value,'size'=>$size,'color'=>$color,'font'=>$font,'weight'=>$weight,'lineHeight'=>1.12];
 $pages=[]; $wide=$format==='wide'; $cols=$wide?count($steps):2; $rows=(int)ceil(count($steps)/$cols); $cellW=$width/$cols; $cellH=($bottom-$top-$h*.18)/$rows;
 for($n=1;$n<=count($steps);$n++){
  $layers=[];
  if($photo&&$background)$layers[]=['type'=>'image','x'=>0,'y'=>0,'w'=>$w,'h'=>$h,'resource'=>$background,'fit'=>'contain','locked'=>true,'name'=>$photoSpec['label']];
  if($style==='chalk'||($style==='photo_chalk'&&!$background)){foreach([[0,0,$w,12],[0,$h-12,$w,12],[0,0,12,$h],[ $w-12,0,12,$h]] as $edge)$layers[]=$rect(...array_merge($edge,['#96754b']));}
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

/** Import a fixed, locally supplied Studio background only into the selected brand.
 * Preserve provenance and require rights review before publishing. */
function teaching_photo_resource(PDO $db,int $tenant,int $brand,string $style='photo_chalk'):int {
 $spec=teaching_photo_catalog()[$style]??throw new InvalidArgumentException('Fondo no disponible');$file=teaching_photo_path($style);
 if(!is_file($file)||asset_type($file)!==$spec['mime'])throw new InvalidArgumentException('La pizarra fotográfica todavía no está instalada en Studio. Elige la pizarra clásica o incorpora el archivo original.');
 $hash=hash_file('sha256',$file);$size=filesize($file);if(!$hash||!$size||$size>3000000)throw new InvalidArgumentException('Fondo fotográfico no válido.');
 $to=null;$db->beginTransaction();try{
  $q=$db->prepare('SELECT id FROM brands WHERE id=? AND tenant_id=? FOR UPDATE');$q->execute([$brand,$tenant]);if(!$q->fetchColumn())throw new InvalidArgumentException('Marca no disponible.');
  $q=$db->prepare("SELECT id,filename FROM brand_resources WHERE tenant_id=? AND brand_id=? AND source_provider='starter' AND JSON_UNQUOTE(JSON_EXTRACT(provenance,'$.teaching_background_sha256'))=?");$q->execute([$tenant,$brand,$hash]);
  foreach($q->fetchAll() as $r)if(preg_match('/^[a-f0-9]{48}$/D',$r['filename'])&&is_file(asset_root().'/'.$r['filename'])&&hash_equals($hash,hash_file('sha256',asset_root().'/'.$r['filename']))){$db->commit();return (int)$r['id'];}
  asset_require_space($size);$name=bin2hex(random_bytes(24));$to=asset_root().'/'.$name;if(!copy($file,$to)||!chmod($to,0600))throw new RuntimeException('No se pudo importar el fondo.');
  $meta=json_encode(['teaching_background_sha256'=>$hash,'origin'=>'studio_template','rights_review_required'=>true],JSON_THROW_ON_ERROR);
  $db->prepare('INSERT INTO brand_resources(tenant_id,brand_id,filename,original_name,mime,bytes,provenance,source_provider,source_license) VALUES(?,?,?,?,?,?,?,?,?)')->execute([$tenant,$brand,$name,$spec['file'],$spec['mime'],$size,$meta,'starter','Recurso aportado a Studio; derechos pendientes de revisión']);
  $id=(int)$db->lastInsertId();$db->commit();return $id;
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();if($to&&is_file($to))@unlink($to);throw $e;}
}
function teaching_reel_document(array $input,string $platform):array {
 require_once __DIR__.'/CreativeProject.php';
 // Validate the shared lesson before creating a timeline.
 $design=teaching_board($input);$d=$input['design']??[];$style=$input['style']??'chalk';$bg=$design['pages'][0]['background'];
 $photoSpec=teaching_photo_catalog()[$style]??null;
 [$fg,$accent]=match($style){'chalk','photo_chalk'=>['#f9f4e3','#e6ce84'],'paper'=>['#293746','#a34725'],'white'=>['#243744','#176eab'],default=>['#f4f7ff','#82e1d5']};
 if($photoSpec)[$bg,,$fg,$accent]=$photoSpec['colors'];
 if(!empty($d['custom'])){foreach(['fg','accent'] as $key)if(is_string($d[$key]??null)&&preg_match('/^#[a-f0-9]{6}$/iD',$d[$key]))$$key=$d[$key];}
 $font=in_array($style,['chalk','photo_chalk'],true)?'script':($style==='paper'?'editorial':'modern');if(isset(STUDIO_FONTS[$d['font']??'']))$font=$d['font'];
 $titleFont=isset(STUDIO_FONTS[$d['title_font']??''])?$d['title_font']:$font;
 $seconds=is_numeric($d['seconds']??null)?max(2,min(15,(float)$d['seconds'])):5;
 $background=(int)($input['background_resource']??0);
 $base=['asset'=>$background,'duration'=>$seconds,'textStyle'=>'title','textPos'=>'middle','color'=>$bg,'textColor'=>$fg,'boardAccent'=>$accent,'boardStyle'=>$photoSpec?'none':(in_array($style,['chalk'],true)?'airport_board':($style==='white'?'whiteboard':'none')),'motion'=>'none','transition'=>'fade','transitionDuration'=>.35,'fit'=>'contain','textAnimation'=>in_array($style,['chalk','photo_chalk'],true)?'write':'fade'];
 $scenes=[];$scenes[]=array_replace($base,['text'=>$input['title'],'font'=>$titleFont,'textSize'=>(int)max(24,min(100,(is_numeric($d['title_size']??null)?(float)$d['title_size']:90)*2/3)),'transition'=>'cut','duration'=>3]);
 foreach($input['steps'] as $i=>$step)$scenes[]=array_replace($base,['text'=>sprintf('%d',$i+1)."\n".trim($step),'font'=>$font,'textSize'=>(int)max(24,min(100,(is_numeric($d['body_size']??null)?(float)$d['body_size']:54)*2/3))]);
 if(is_string($d['footer']??null)&&trim($d['footer'])!=='')$scenes[]=array_replace($base,['text'=>studio_text_prefix(trim($d['footer']),80),'font'=>$font,'textSize'=>42,'duration'=>3]);
 $layout=$d['presenter_layout']??'';if(in_array($layout,['lesson_editorial','lesson_culture'],true)){
  $dark=$layout==='lesson_culture';$bg=$dark?'#273a33':'#f3eddf';$fg=$dark?'#f3e8cd':'#252525';$accent=$dark?'#c5a363':'#aa8b50';$panel=$dark?'#f3e8cd':'#ded8c9';
  if(!empty($d['custom']))foreach(['bg','fg','accent'] as $key)if(is_string($d[$key]??null)&&preg_match('/^#[a-f0-9]{6}$/iD',$d[$key]))$key=$d[$key];
  foreach($scenes as $i=>&$s){$isStep=$i>0&&$i<=count($input['steps']);$s=array_replace($s,['color'=>$bg,'textColor'=>$fg,'textBg'=>$panel,'boardAccent'=>$accent,'boardStyle'=>$layout,'textPos'=>'top','lessonLabel'=>match($d['language']??'es'){'ca'=>$dark?'CULTURA GENERAL':'MICROFORMACIÓ','en'=>$dark?'GENERAL KNOWLEDGE':'MICRO-LESSON',default=>$dark?'CULTURA GENERAL':'MICROFORMACIÓN'},'lessonTitle'=>$input['title'],'lessonFooter'=>trim((string)($d['footer']??'')),'lessonNumber'=>$isStep?(string)$i:'','text'=>$isStep?trim($input['steps'][$i-1]):$s['text'],'transition'=>'cut','textAnimation'=>'fade']);}unset($s);
 }
 $aspect=match($input['format']??'story'){'wide'=>'16:9','portrait'=>'4:5','square'=>'1:1',default=>'9:16'};
 return creative_project(['aspect'=>$aspect,'platform'=>$platform,'caption'=>$input['title']."\n\n".implode("\n",$input['steps']),'script'=>$input['title']."\n".implode("\n",$input['steps']),'scenes'=>$scenes],$background?[$background]:[]);
}
