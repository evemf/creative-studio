<?php
declare(strict_types=1);
/** Editorial geometry in actual canvas pixels, excluding mobile chrome and the visual centre. */
function proposal_headline_geometry(int $w,int $h):array {
 $vertical=$h/$w>1.5;
 $x=(int)round($w*.075);
 $bottom=(int)round($h*($vertical?.77:.92));
 $height=(int)round($w*.145);
 $y=$bottom-$height;
 return ['x'=>$x,'y'=>$y,'w'=>(int)round($w*($vertical?.72:.85)),'h'=>$height,'fade_y'=>(int)round($h*($vertical?.53:.57)),'bottom'=>$bottom,'max_size'=>(int)round($w*.068)];
}
function proposal_editorial_styles():array {return ['photo','upper','lower','paper','poster','label'];}
/** Stable composition choices, with photo-led pieces that need no text on the image. */
function proposal_editorial_layout(int $batch,string $kind): string {
    $styles=$kind==='reel_video'?['photo','lower','upper']:proposal_editorial_styles();
    return $styles[(max(0,$batch)+($kind==='story_image'?1:0))%count($styles)];
}
function proposal_editorial_direction(string $style): string {
    return match($style){
        'upper'=>'Place the subject below the upper safe area; reserve calm space at upper left for a short editorial headline.',
        'lower'=>'Place the subject above the lower safe area; leave a calm lower-left text zone.',
        'paper'=>'Keep the subject within the upper and central region; the bottom editorial margin is reserved for a short title.',
        'poster'=>'Strong asymmetric graphic composition with the entire subject below the upper quarter; reserve the upper band for a bold editable masthead.',
        'label'=>'Keep the focal subject above the lower safe zone; reserve a quiet lower-left area for an inset caption card, no generated lettering.',
        default=>'Create a complete image-led composition with no reserved text space; let the image tell the story.'
    };
}
/** Shared geometry for rendering and later editing. */
function proposal_editorial_geometry(int $w,int $h,string $style): array {
    $g=proposal_headline_geometry($w,$h);
    $vertical=$h/$w>1.5;
    if($style==='upper'){
        $g['y']=(int)round($h*($vertical?.16:.09));
        $g['bottom']=$g['y']+$g['h'];
        $g['fade_y']=(int)round($h*.43);
    }elseif($style==='paper'){
        $g['fade_y']=(int)round($h*($vertical?.60:.74));
        $g['y']=$g['fade_y']+(int)round($w*.045);
        $g['bottom']=$g['y']+$g['h'];
    }
    if($style==='poster'){
        $g['y']=(int)round($h*($vertical?.16:.085));$g['h']=(int)round($w*.17);
        $g['bottom']=$g['y']+$g['h'];$g['max_size']=(int)round($w*.065);
    }elseif($style==='label'){
        $g['x']=(int)round($w*.105);$g['w']=(int)round($w*.66);
        $g['bottom']=(int)round($h*($vertical?.75:.87));$g['h']=(int)round($w*.14);
        $g['y']=$g['bottom']-$g['h'];
    }
    return $g;
}
/** Identical panel geometry for raster previews and editable design documents. */
function proposal_editorial_panel(int $w,int $h,string $style,array $g):?array {
    if($style==='poster')return ['x'=>0,'y'=>0,'w'=>$w,'h'=>$g['bottom']+(int)round($w*.045)];
    if($style==='label'){$pad=(int)round($w*.035);return ['x'=>$g['x']-$pad,'y'=>$g['y']-$pad,'w'=>$g['w']+2*$pad,'h'=>$g['h']+2*$pad];}
    return null;
}
function proposal_headline_useful(string $text,string $brand=''):bool {
 $s=mb_strtolower(trim(preg_replace('/\s+/u',' ',$text)??''));
 if(mb_strlen($s)<5||mb_strlen($s)>60)return false;
 $b=mb_strtolower(trim($brand));
 $s=rtrim($s,'.!?');
 if($b!==''&&($s===$b||in_array($s,['descubre '.$b,'descobreix '.$b,'discover '.$b,'conoce '.$b,'coneix '.$b],true)))return false;
 return !preg_match('/^(descubre|descobreix|discover|conoce|coneix)\s+eveliax$/iu',$s);
}

/** Normalize copy consistently across history, agents and the gallery. */
function proposal_copy_key(string $text): string {
 return trim(preg_replace('/[^\p{L}\p{N}]+/u',' ',mb_strtolower(trim($text),'UTF-8'))??'');
}
/** Screen copy is a distinct editorial deliverable: a full insight, never a clipped caption. */
function proposal_screen_body(array $spec):string {
 $title=proposal_copy_key((string)($spec['visual_hook']??$spec['title']??''));
 $cta=proposal_copy_key((string)($spec['cta']??$spec['editorial_cta']??''));
 $raw=trim((string)($spec['screen_body']??''));
 $caption=trim((string)($spec['social_caption']??''));
 $sentences=preg_split('/(?<=[.!?])\s+|\R+/u',$caption,-1,PREG_SPLIT_NO_EMPTY)?:[];
 $options=array_merge([$raw],$sentences);
 // A long sentence may introduce a self-contained explanation after a colon. Keep that whole clause, never clip words.
 foreach($sentences as $sentence)if(mb_strlen($sentence)>140&&preg_match('/[:;]\s+(.+[.!?])$/u',$sentence,$m))$options[]=mb_strtoupper(mb_substr($m[1],0,1)).mb_substr($m[1],1);
 foreach($options as $option){
  $option=trim(preg_replace('/\s+/u',' ',$option)??'');$key=proposal_copy_key($option);
  if(mb_strlen($option)<36||mb_strlen($option)>140||count(preg_split('/\s+/u',$key,-1,PREG_SPLIT_NO_EMPTY))<6||$key===$title||$key===$cta||str_contains($option,'#')||preg_match('~https?://~i',$option))continue;
  if(!preg_match('/[.!?]$/u',$option))continue;
  return $option;
 }
 return '';
}
/** Model/verified cultural copy plus evidence that the actual export contains text. */
function proposal_screen_ready(array $spec,array $qa):bool {
 if(empty($spec['editorial_quality']['passed'])||!in_array($spec['editorial_origin']??'',['model','model_repair','curated_fact','public_source_discovery'],true))return false;
 if(!proposal_complete_copy((string)($spec['title']??''),(string)($spec['social_caption']??''),'')||count(preg_split('/\s+/u',proposal_copy_key((string)$spec['social_caption']),-1,PREG_SPLIT_NO_EMPTY))<15)return false;
 $proof=$qa['editorial_screen']??[];
 if(($proof['revision']??0)!==1)return false;
 if(!empty($spec['engagement_meme']))return !empty($proof['meme'])&&trim((string)($spec['meme_caption']['top']??''))!==''&&trim((string)($spec['meme_caption']['bottom']??''))!=='';
 $body=proposal_screen_body($spec);
 return $body!==''&&($proof['title']??null)===($spec['visual_hook']??null)&&($proof['body']??null)===$body;
}
/** A render is not a complete proactive proposal without usable copy.
 * Drafts and manually requested assets may be edited independently. */
function proposal_complete_copy(string $title,string $caption,string $brand):bool {
 $copy=proposal_copy_key($caption);
 return proposal_headline_useful($title,$brand)&&count(preg_split('/\s+/u',$copy,-1,PREG_SPLIT_NO_EMPTY))>=6&&mb_strlen($caption)<=2200&&$copy!==proposal_copy_key($title)&&!in_array($copy,['texto pendiente de revision','texto a revisar','text pendent de revisió','text pending review'],true);
}
/** A single admission policy for inventory and visible automatic proposals.
 * Old material stays accessible in Contents; an explicit human approval can override visual advice. */
function proposal_auto_ready(array $spec,array $prov,string $brand,string $caption,bool $approved=false):bool {
 $title=(string)($spec['title']??$spec['subject']??'');
 if(!proposal_complete_copy($title,$caption,$brand))return false;
 if(!empty($prov['visual_hook'])&&!proposal_headline_useful((string)$prov['visual_hook'],$brand))return false;
 if($approved)return true;
 if(!empty($spec['composition_fallback']))return false;
 if(isset($spec['editorial_quality'])&&empty($spec['editorial_quality']['passed']))return false;
 if(count(preg_split('/\s+/u',proposal_copy_key($caption),-1,PREG_SPLIT_NO_EMPTY))<15)return false;
 if(preg_match('/^(descubre|descobreix|discover|conoce|coneix|unlock|transforma|revoluciona)\b/u',proposal_copy_key($title)))return false;
 if(($spec['visual_review']['status']??'')==='reviewed'&&($spec['visual_review']['recommendation']??'')==='improve')return false;
 return true;
}
function proposal_original_identity(array $row,array $prov):string {
 $original=(int)($prov['video_resource']??0)?:((int)($prov['image_resource']??0)?:((int)($row['source_resource_id']??0)));
 return $original?'resource:'.$original:(!empty($row['result_sha256'])?'sha:'.$row['result_sha256']:'resource:'.(int)$row['resource_id']);
}
function proposal_fresh_copy(string $title,string $caption,string $brand,array $seen):bool {
 $key=proposal_copy_key($title);$copy=proposal_copy_key($caption);
 if(!proposal_complete_copy($title,$caption,$brand))return false;
 foreach($seen as $prior){
  $old=proposal_copy_key((string)($prior['title']??''));$body=proposal_copy_key((string)($prior['caption']??''));
  if(($old!==''&&$old===$key)||($body!==''&&$body===$copy))return false;
 }
 return true;
}
/** Inspect the actual crop, not the filename or prompt. A noisy/bright title
 * zone is not a suitable place for text. Prefer a clean image over a bad overlay.
 * A cheap bounded luminance/edge sample is not object or face detection. */
function proposal_zone_score(GdImage $im,array $g):float {
 $w=imagesx($im);$h=imagesy($im);$samples=[];$edges=0.;$n=0;
 for($row=0;$row<6;$row++){
  $previous=null;
  for($col=0;$col<16;$col++){
   $x=max(0,min($w-1,(int)($g['x']+($col+.5)*$g['w']/16)));
   $y=max(0,min($h-1,(int)($g['y']+($row+.5)*$g['h']/6)));
   $c=imagecolorsforindex($im,imagecolorat($im,$x,$y));
   $v=(.2126*$c['red']+.7152*$c['green']+.0722*$c['blue'])/255;
   $samples[]=$v;if($previous!==null){$edges+=abs($v-$previous);$n++;}$previous=$v;
  }
 }
 $mean=array_sum($samples)/count($samples);$variance=0.;
 foreach($samples as $v)$variance+=($v-$mean)**2;
 return sqrt($variance/count($samples))+.6*$edges/max(1,$n)+.22*$mean;
}
/** Scrim strength for white text over the measured zone: a dark, calm zone keeps the photograph
 * visible instead of covering half of it with a flat dark gradient; bright or busy zones stay protected. */
function proposal_scrim_strength(GdImage $im,array $g):float {
 if(proposal_zone_bright_calm($im,$g))return 0.0;
 $w=imagesx($im);$h=imagesy($im);$sum=0.;$n=0;$edges=0.;
 for($row=0;$row<6;$row++){$prev=null;for($col=0;$col<16;$col++){
  $c=imagecolorsforindex($im,imagecolorat($im,max(0,min($w-1,(int)($g['x']+($col+.5)*$g['w']/16))),max(0,min($h-1,(int)($g['y']+($row+.5)*$g['h']/6)))));
  $v=(.2126*$c['red']+.7152*$c['green']+.0722*$c['blue'])/255;$sum+=$v;$n++;if($prev!==null)$edges+=abs($v-$prev);$prev=$v;}}
 $mean=$sum/max(1,$n);$edges/=max(1,$n-6);
 if($mean<.22&&$edges<.06)return .45;
 if($mean<.38&&$edges<.09)return .65;
 return .92;
}
/** Scrim tone of a file in the destination frame (cover crop), as the raster compositor measures it. */
function proposal_file_crop(string $file,int $w,int $h):?GdImage {
 if(!($src=@imagecreatefromstring((string)file_get_contents($file))))return null;
 $im=imagecreatetruecolor($w,$h);$sw=imagesx($src);$sh=imagesy($src);$scale=max($w/$sw,$h/$sh);$cw=(int)round($w/$scale);$ch=(int)round($h/$scale);
 imagecopyresampled($im,$src,0,0,(int)(($sw-$cw)/2),(int)(($sh-$ch)/2),$w,$h,$cw,$ch);imagedestroy($src);return $im;
}
/** The text zone is chosen on the destination crop: a 4:5 choice can land on the subject once reframed to 9:16. */
function proposal_file_layout(string $file,int $w,int $h,string $preferred):string {
 if(!($im=proposal_file_crop($file,$w,$h)))return $preferred;
 try{return proposal_choose_image_layout($im,$preferred);}finally{imagedestroy($im);}
}
function proposal_file_tone(string $file,int $w,int $h,string $style):array {
 if(!in_array($style,['upper','lower'],true)||!($im=proposal_file_crop($file,$w,$h)))return [];
 $g=proposal_editorial_geometry($w,$h,$style);$out=['color'=>proposal_scrim_color($im,['x'=>0,'y'=>$g['y'],'w'=>$w,'h'=>$g['h']]),'opacity'=>proposal_scrim_strength($im,$g)];imagedestroy($im);return $out;
}
/** A deep shade of the photograph's own colour under the text, so a gradient never reads as a coloured card. */
function proposal_scrim_color(GdImage $im,array $g):string {
 $w=imagesx($im);$h=imagesy($im);$t=[0,0,0];$n=0;
 for($row=0;$row<4;$row++)for($col=0;$col<8;$col++){$c=imagecolorsforindex($im,imagecolorat($im,max(0,min($w-1,(int)($g['x']+($col+.5)*$g['w']/8))),max(0,min($h-1,(int)($g['y']+($row+.5)*$g['h']/4)))));$t[0]+=$c['red'];$t[1]+=$c['green'];$t[2]+=$c['blue'];$n++;}
 $t=array_map(static fn($v)=>$v/max(1,$n),$t);$max=max(1.,...$t);
 // Keep the hue, cap saturation and bring it down to an almost-black shade.
 return sprintf('#%02x%02x%02x',...array_map(static fn($v)=>(int)round(10+18*($v/$max)),$t));
}
/** [deviation, edge activity, mean luminance] of a zone: the parts of proposal_zone_score. */
function proposal_zone_stats(GdImage $im,array $g):array {
 $w=imagesx($im);$h=imagesy($im);$samples=[];$edges=0.;$n=0;
 for($row=0;$row<6;$row++){$previous=null;for($col=0;$col<16;$col++){
  $c=imagecolorsforindex($im,imagecolorat($im,max(0,min($w-1,(int)($g['x']+($col+.5)*$g['w']/16))),max(0,min($h-1,(int)($g['y']+($row+.5)*$g['h']/6)))));
  $v=(.2126*$c['red']+.7152*$c['green']+.0722*$c['blue'])/255;$samples[]=$v;if($previous!==null){$edges+=abs($v-$previous);$n++;}$previous=$v;}}
 $mean=array_sum($samples)/count($samples);$var=0.;foreach($samples as $v)$var+=($v-$mean)**2;
 return [sqrt($var/count($samples)),$edges/max(1,$n),$mean];
}
/** A bright, calm zone carries dark type without any scrim, like printed editorial pages. */
function proposal_zone_bright_calm(GdImage $im,array $g):bool {
 [$dev,$edges,$mean]=proposal_zone_stats($im,$g);
 return $mean>=.62&&$dev+.6*$edges<=.09;
}
function proposal_choose_image_layout(GdImage $im,string $preferred):string {
 if($preferred==='photo')return 'photo';
 $w=imagesx($im);$h=imagesy($im);
 // An inset caption card must not sit on the subject: move it to a calm upper zone when one exists.
 if($preferred==='label'&&proposal_zone_score($im,proposal_editorial_geometry($w,$h,'label'))>.35&&proposal_zone_score($im,proposal_editorial_geometry($w,$h,'upper'))<=.23)return 'upper';
 if($preferred==='paper'||$preferred==='poster'||$preferred==='label')return $preferred;
 $scores=[];foreach(['upper','lower'] as $style){$g=proposal_editorial_geometry($w,$h,$style);[$dev,$edges]=proposal_zone_stats($im,$g);
  // Dark zones need calm for white type; bright calm zones take dark type, so judge them on calm alone.
  $scores[$style]=(proposal_zone_bright_calm($im,$g)?$dev+.6*$edges+.1:proposal_zone_score($im,$g))+($style===$preferred?0:.025);}
 asort($scores);$best=array_key_first($scores);
 return $scores[$best]<=.23?$best:'photo';
}
/** Rebuild the design from the unflattened original and editable headline/scrim layers. */
/** $tone: ['color'=>hex,'opacity'=>0..1] measured on the original, so the editable scrim matches the raster. */
function proposal_image_document(int $resource,int $w,int $h,string $hook,array $kit,string $style='lower',array $tone=[],string $body=''):array {
 require_once __DIR__.'/DesignStudio.php';
 require_once __DIR__.'/CreativeDirector.php';
 $format=$h/$w>1.5?'story':($h>$w?'portrait':($w>$h?'wide':'square'));
 [$W,$H]=DESIGN_FORMATS[$format];$g=proposal_editorial_geometry($W,$H,$style);
 $roles=cd_brand_roles($kit);
 $layers=[['type'=>'image','name'=>'image:original','resource'=>$resource,'x'=>0,'y'=>0,'w'=>$W,'h'=>$H,'fit'=>'cover']];
 if(trim($body)!==''&&trim($hook)!=='')return proposal_publication_document($resource,$format,$hook,$body,$kit,$style,$tone);
 if(trim($hook)!==''&&$style!=='photo'){
  if($panel=proposal_editorial_panel($W,$H,$style,$g)){
   $layers[]=cd_rect('editorial-panel',$panel['x'],$panel['y'],$panel['w'],$panel['h'],$roles['dark']);
  }elseif($style==='paper'){
   $layers[]=cd_rect('editorial-paper',0,$g['fade_y'],$W,$H-$g['fade_y'],$roles['light']);
  }else{
   $upper=$style==='upper';
   if(($tone['opacity']??.92)>0)$layers[]=cd_rect('headline-scrim',0,$upper?0:$g['fade_y'],$W,$upper?$g['fade_y']:$H-$g['fade_y'],$tone['color']??$roles['dark'],['fade'=>$upper?'up':'down','opacity'=>(float)($tone['opacity']??.92)]);
  }
  // Same pixel scale as the raster (GD points × 4/3); fitted with room for two lines, then anchored to the band's bottom like the raster.
  $grow=(int)round($g['h']*.4);
  $headline=cd_fit(cd_text('headline',$hook,$g['x'],$g['y']-$grow,$g['w'],$g['h']+$grow,$kit['heading_font']??'modern',$style==='paper'?600:700,$style==='paper'?cd_ensure_contrast($roles['dark'],$roles['light'],7.0):((($tone['opacity']??1)<=0)?($tone['color']??'#1a1a1a'):'#ffffff'),['lineHeight'=>1.12,'shadow'=>$style!=='paper'&&(($tone['opacity']??1)>0)]),40,(int)round($g['max_size']*96/72));
  $need=(int)ceil(DesignRenderer::textBlock($headline)['height']);$headline['y']=$g['y']+$g['h']-$need;$headline['h']=$need;$layers[]=$headline;
 }
 return studio_document(['format'=>$format,'pages'=>[['background'=>$roles['dark'],'layers'=>$layers]]]);
}
/** A real editorial composition, reused for the preview, export and editable draft. */
function proposal_publication_document(int $resource,string $format,string $title,string $body,array $kit,string $style,array $tone=[]):array {
 [$w,$h]=DESIGN_FORMATS[$format];$vertical=$h/$w>1.5;
 $roles=cd_brand_roles($kit);$upper=in_array($style,['upper','poster'],true);$light=$style==='paper';
 $x=(int)round($w*.075);$width=(int)round($w*($vertical?.77:.85));
 $top=(int)round($h*($upper?($vertical?.14:.05):($vertical?.52:.55)));
 $bottom=(int)round($h*($upper?($vertical?.40:.47):($vertical?.79:.96)));
 $height=$bottom-$top;$gap=(int)round($w*.019);
 $titleHeight=(int)round($height*.42);
 $ink=$light?cd_ensure_contrast($roles['dark'],$roles['light'],7.0):'#ffffff';
 $background=$light?$roles['light']:(!empty($kit['colors'])?$roles['dark']:($tone['color']??'#202020'));
 $titleLayer=cd_fit(cd_text('headline',$title,$x,$top,$width,$titleHeight,$kit['heading_font']??'modern',700,$ink,['lineHeight'=>1.08]),48,80);
 $titleMetrics=DesignRenderer::textBlock($titleLayer);
 $bodyY=$top+(int)ceil($titleMetrics['height'])+$gap;
 $bodyLayer=cd_fit(cd_text('editorial-body',$body,$x,$bodyY,$width,$bottom-$bodyY,$kit['body_font']??'modern',400,$ink,['lineHeight'=>1.16]),40,52);
 $bodyMetrics=DesignRenderer::textBlock($bodyLayer);
 if($titleMetrics['height']>$titleHeight+1||$titleMetrics['widest']>$width+1||$bodyY+$bodyMetrics['height']>$bottom+1||$bodyMetrics['widest']>$width+1)throw new RuntimeException('Texto editorial demasiado largo para la zona segura.');
 $pad=(int)round($w*.036);
 $panelY=$upper?0:$top-$pad;$panelH=$upper?$bottom+$pad:$h-$panelY;
 $layers=[['type'=>'image','name'=>'image:original','resource'=>$resource,'x'=>0,'y'=>0,'w'=>$w,'h'=>$h,'fit'=>'cover']];
 $layers[]=cd_rect('editorial-panel',0,$panelY,$w,$panelH,$background);
 $layers[]=$titleLayer;$layers[]=$bodyLayer;
 return studio_document(['format'=>$format,'pages'=>[['background'=>$background,'layers'=>$layers]]]);
}

/** Read the verified original, never the flattened composite, when making a draft editable. */
function proposal_seed_image_document(PDO $db,int $tenant,int $brand,int $publication,array $provenance):void {
 $id=(int)($provenance['image_resource']??0);if(!$id)return;
 require_once __DIR__.'/LicenseRegistry.php';
 $q=$db->prepare("SELECT * FROM brand_resources WHERE id=? AND tenant_id=? AND brand_id=? AND mime IN ('image/jpeg','image/png')");
 $q->execute([$id,$tenant,$brand]);$r=$q->fetch();if(!$r)return;
 studio_license_assert_sources([studio_license_resource($r)]);
 $name=$r['filename'];
 if(!is_string($name)||!preg_match('/^[a-f0-9]{48}$/D',$name)||!is_file(asset_root().'/'.$name))return;
 $q=$db->prepare('SELECT name FROM brands WHERE tenant_id=? AND id=?');$q->execute([$tenant,$brand]);$brandName=(string)$q->fetchColumn();
 $hook=trim((string)($provenance['visual_hook']??''));if(!proposal_headline_useful($hook,$brandName))$hook='';
 $q=$db->prepare('SELECT filename FROM publication_assets WHERE publication_id=? AND tenant_id=? ORDER BY position LIMIT 1');$q->execute([$publication,$tenant]);$output=$q->fetchColumn();
 if(!is_string($output)||!preg_match('/^[a-f0-9]{48}$/D',$output)||!($dim=@getimagesize(asset_root().'/'.$output)))return;
 $layout=(string)($provenance['editorial_layout']??'lower');$doc=proposal_image_document($id,(int)$dim[0],(int)$dim[1],$hook,brand_kit($db,$tenant,$brand),$layout,proposal_file_tone(asset_root().'/'.$name,(int)$dim[0],(int)$dim[1],$layout),(string)($provenance['screen_body']??''));
 // The composed piece is stored with its layers: the draft opens exactly what was previewed and exported.
 $stored=null;if(!empty($provenance['composition'])){require_once __DIR__.'/CompositionEngine.php';$allowed=[$id,(int)($provenance['logo_resource']??0)];$sources=$db->prepare("SELECT * FROM brand_resources WHERE id=? AND tenant_id=? AND brand_id=? AND mime IN ('image/jpeg','image/png')");foreach(array_slice(array_unique(array_map('intval',(array)($provenance['composition_resources']??[]))),0,2) as $extra){$sources->execute([$extra,$tenant,$brand]);$r2=$sources->fetch();if(!$r2||!preg_match('/^[a-f0-9]{48}$/D',(string)$r2['filename'])||!is_file(asset_root().'/'.$r2['filename']))throw new InvalidArgumentException('Falta un recurso original del collage.');studio_license_assert_sources([studio_license_resource($r2)]);$allowed[]=$extra;}$stored=composition_stored($provenance['composition'],$allowed);}
 if($stored!==null)$doc=$stored;
 elseif(!empty($provenance['meme_caption'])&&is_array($provenance['meme_caption'])){
  $doc=proposal_image_document($id,(int)$dim[0],(int)$dim[1],'',brand_kit($db,$tenant,$brand),'photo');
  [$W,$H]=DESIGN_FORMATS[$doc['format']];
  foreach(['top'=>.06,'bottom'=>.76] as $band=>$y){$text=mb_substr(trim((string)($provenance['meme_caption'][$band]??'')),0,80);if($text==='')continue;
   $doc['pages'][0]['layers'][]=cd_fit(cd_text('meme-'.$band,$text,(int)($W*.07),(int)($H*$y),(int)($W*.86),(int)($H*.17),'modern',700,'#ffffff',['shadow'=>true,'lineHeight'=>1.1]),32,(int)($W*.075));}
  $doc=studio_document($doc);
 }
 // Reconstruct identity as separate editable layers instead of losing the mark from the flattened export.
 if($stored===null&&empty($provenance['scene_logo_reference'])){require_once __DIR__.'/LibraryEditorial.php';$doc=library_editorial_brand($doc,brand_kit($db,$tenant,$brand)+['name'=>$brandName],design_media_resolver($db,$tenant,$brand))??$doc;}
 $db->prepare('INSERT INTO studio_documents(publication_id,tenant_id,document,revision) VALUES(?,?,?,1) ON DUPLICATE KEY UPDATE revision=revision')->execute([$publication,$tenant,json_encode($doc,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
}

/**
 * Exposure of a photograph on a coarse grid: share of clipped highlights (all channels near white) and of
 * crushed shadows. A blown sky or window reads as a flat white hole on a phone; a deliberate white studio
 * backdrop is reported the same way and left to review rather than silently accepted.
 */
function proposal_image_exposure(string|GdImage $image):array {
 $im=is_string($image)?@imagecreatefromstring((string)file_get_contents($image)):$image;if(!$im)return ['clipped'=>0.0,'crushed'=>0.0,'overexposed'=>false,'underexposed'=>false];
 $w=imagesx($im);$h=imagesy($im);$n=0;$clip=0;$dark=0;$top=0;$topN=0;
 for($i=0;$i<48;$i++)for($j=0;$j<48;$j++){$c=imagecolorat($im,(int)(($i+.5)*$w/48),(int)(($j+.5)*$h/48));$r=($c>>16)&255;$g=($c>>8)&255;$b=$c&255;$n++;
  if(min($r,$g,$b)>=248){$clip++;if($j<16)$top++;}if(max($r,$g,$b)<=12)$dark++;if($j<16)$topN++;}
 if(is_string($image))imagedestroy($im);
 $clipped=$clip/$n;$crushed=$dark/$n;
 // A blown region concentrated in the upper third (sky, window) is the typical failure even below the global share.
 return ['clipped'=>round($clipped,3),'crushed'=>round($crushed,3),'overexposed'=>$clipped>=.18||($topN&&$top/$topN>=.4),'underexposed'=>$crushed>=.45];
}

