<?php
declare(strict_types=1);
require_once __DIR__.'/MediaTools.php';
require_once __DIR__.'/CreativeDirector.php';
require_once __DIR__.'/ProposalComposition.php';
require_once __DIR__.'/MotionStudio.php';

/** Original typography-based motion graphics, not synthetic photographic footage. */
function proposal_motion_allowed(array $cfg,array $spec,string $kind):bool {
 return in_array($kind,['story_video','reel_video'],true)&&!empty($spec['contextual_auto'])&&empty($spec['shared_editorial'])
 &&($cfg['campaign_reel_editorial_fallback']??true)===true&&empty($spec['require_neural_video'])&&empty($spec['require_motion_clips'])
 &&($spec['material']['mode']??'auto')==='auto'&&empty($spec['audio'])&&empty($spec['audio_spec'])&&is_executable(production_ffmpeg($cfg))&&is_executable(production_ffprobe($cfg));
}
function proposal_motion_scenes(array $spec,string $brand,array $kit):array {
 $title=trim((string)($spec['visual_hook']??$spec['title']??$spec['subject']??''));$caption=trim((string)($spec['social_caption']??''));
 if(!proposal_complete_copy($title,$caption,$brand))return [];
 // Work only with the approved candidate copy. Never invent business facts.
 $copy=proposal_screen_body($spec);
 if($copy==='')return [];
 $roles=cd_brand_roles($kit);$font=$kit['heading_font']??'modern';
 // Palette variation across three distinct scenes, preserving contrast.
 $cta=trim((string)($spec['editorial_cta']??''));
 // Render the verified screen sentence, rather than a truncated caption.
 $texts=[$title,$copy,$cta!==''&&mb_strlen($cta)<=100?$cta:mb_strimwidth($brand,0,70,'…')];
 $scenes=[];foreach($texts as $i=>$text){
  $bg=$i===1?$roles['light']:$roles['dark'];$ink=cd_ensure_contrast($i===1?$roles['dark']:$roles['light'],$bg,7.0);
  $scenes[]=['asset'=>0,'duration'=>[3,4,2.5][$i],'text'=>$text,'color'=>$bg,'textColor'=>$ink,'textBg'=>$bg,'textPos'=>'middle','textStyle'=>'title','textSize'=>$i===1?52:72,'font'=>$font,'textAnimation'=>['pop','fade','pop'][$i],'motion'=>'none','transition'=>'cut','logoPlacement'=>'hidden','fit'=>'contain','clipVolume'=>0,'boardAccent'=>$roles['accent']];
 }
 return $scenes;
}
/** FFmpeg with separate text files: no shell or user-provided filter expressions. */
function proposal_motion_render(array $cfg,array $scenes,string $out,int $w,int $h,?string $image=null):float {
 if(count($scenes)!==3||$w<320||$h<320||$w>1920||$h>1920||$w%2||$h%2)throw new InvalidArgumentException('Composición tipográfica no válida.');
 $args=[];$filters=[];$labels=[];$files=[];$total=0.;
 // Optional authorized still is an editorial panel, not synthetic subject motion.
 $photo=$image!==null&&$h>=$w*1.35&&is_file($image)&&getimagesize($image)!==false;
 try{
  foreach($scenes as $i=>$s){
   $duration=(float)$s['duration'];$total+=$duration;
   $font=media_font_file($s['font'],800);
   // Measure the actual bundled font instead of relying on character count.
   $size=(int)round($w*($i===1?.056:.08));$fit=null;
   // The explanation scene is indented past its accent bar, so it wraps narrower.
   $measure=$i===1?$w*.72:$w*.78;
   for(;$size>=30;$size-=2){$lines=DesignRenderer::wrap((string)$s['text'],$font,(float)$size,$measure);if($lines&&count($lines)<=4&&count($lines)*$size*1.35<=$h*.28&&max(array_map(fn($line)=>DesignRenderer::textWidth($line,$font,(float)$size),$lines))<=$measure){$fit=['size'=>$size,'lines'=>$lines];break;}}
   if(!$fit)throw new RuntimeException('Texto no cabe en la escena animada.');
   $file=tempnam(sys_get_temp_dir(),'studio-motion-');if($file===false)throw new RuntimeException('Temporal no disponible.');
   $files[]=$file;if(!preg_match('#^[A-Za-z0-9_./-]+$#D',$file))throw new RuntimeException('Ruta temporal inválida.');
   file_put_contents($file,implode("\n",$fit['lines']));
   $bg=substr($s['color'],1);$ink=substr($s['textColor'],1);$accent=substr($s['boardAccent'],1);
   foreach([$bg,$ink,$accent] as $hex)if(!preg_match('/^[0-9a-f]{6}$/iD',$hex))throw new InvalidArgumentException('Paleta no válida.');
   $args=array_merge($args,['-f','lavfi','-i',"color=c=0x$bg:s={$w}x{$h}:r=30:d=$duration"]);
   $x=(int)round($w*.1);$thick=max(3,(int)round($w*.005));$spacing=(int)round($fit['size']*.2);
   // Decoration is anchored to the text block it belongs to, never floating at a fixed height.
   $blockH=(int)round(count($fit['lines'])*$fit['size']*1.2+(count($fit['lines'])-1)*$spacing);$top=(int)round(($h-$blockH)/2);$bottom=$top+$blockH;
   $hasPhoto=$photo&&$i===1;
   if($hasPhoto){$top+=(int)round($h*.18);$bottom+=(int)round($h*.18);}
   $textX=$i===1?$x+(int)round($w*.06):$x;
   $decoration=match($i){
    0=>"drawbox=x=$x:y=".max(0,$top-(int)round($fit['size']*.9)).":w=".((int)round($w*.12)).":h=$thick:color=0x$accent:t=fill",
    1=>"drawbox=x=$x:y=".max(0,$top-(int)round($fit['size']*.15)).":w=".max($thick,(int)round($w*.012)).":h=".($blockH+(int)round($fit['size']*.3)).":color=0x$accent:t=fill",
    default=>"drawbox=x=$x:y=".min($h-$thick,$bottom+(int)round($fit['size']*.6)).":w=".((int)round($w*.2)).":h=$thick:color=0x$accent:t=fill"
   };
   $travel=(int)round($w*.075);
   // Three different entrances with eased movement and a calm reading hold.
   $offset=$i===1?"-$travel*pow(max(0\\,1-t/0.55)\\,3)":($i===0?"$travel*pow(max(0\\,1-t/0.55)\\,3)":"-$travel*pow(max(0\\,1-t/0.7)\\,3)");
   $xMotion=$i===1?"$textX+$offset":(string)$textX;
   $yMotion=$i===1?($hasPhoto?'(h-text_h)/2+h*0.18':'(h-text_h)/2'):"(h-text_h)/2+$offset";
   $input="[$i:v]";
   if($hasPhoto){
    $pw=(int)floor($w*.8/2)*2;$ph=(int)floor($h*.36/2)*2;$py=(int)round($h*.13);
    $filters[]="[3:v]scale=$pw:$ph:force_original_aspect_ratio=decrease,pad=$pw:$ph:(ow-iw)/2:(oh-ih)/2:color=0x$bg,setsar=1,format=yuv420p[photo]";
    $filters[]="[$i:v][photo]overlay=x=$x:y='$py-24*pow(max(0\\,1-t/0.55)\\,3)':shortest=1[panel]";
    $input='[panel]';
   }
   // Animate an accent glyph independently of the copy, in the safe lower margin.
   $symbolSize=(int)round($w*.065);$symbolY=(int)round($h*.79);$symbolX=(int)round($w*.1);
   $symbol=$i===0?'→':($i===1?'＋':'•');
   $symbolFile=tempnam(sys_get_temp_dir(),'studio-motion-');if($symbolFile===false)throw new RuntimeException('Temporal no disponible.');
   $files[]=$symbolFile;if(!preg_match('#^[A-Za-z0-9_./-]+$#D',$symbolFile))throw new RuntimeException('Ruta temporal inválida.');
   file_put_contents($symbolFile,$symbol);
   $glyph="drawtext=fontfile=$font:textfile=$symbolFile:expansion=none:fontsize=$symbolSize:fontcolor=0x$accent:x='$symbolX+12*sin(t*2)':y=$symbolY:alpha='min(1\\,t/0.4)'";
   $glyph=$hasPhoto?'':','.$glyph;
   $filter="$input$decoration,drawtext=fontfile=$font:textfile=$file:expansion=none:fontsize=".$fit['size'].":fontcolor=0x$ink:line_spacing=$spacing:x='$xMotion':y='$yMotion':alpha='min(1\,min(t/0.25\,($duration-t)/0.25))'$glyph,setsar=1,format=yuv420p[v$i]";
   $filters[]=$filter;$labels[]="[v$i]";
  }
  if($photo)$args=array_merge($args,['-loop','1','-framerate','30','-t',(string)$scenes[1]['duration'],'-i',$image]);
  $filters[]=implode('',$labels).'concat=n=3:v=1:a=0[v]';
  media_ffmpeg(production_ffmpeg($cfg),array_merge($args,['-filter_complex_threads','1','-filter_complex',implode(';',$filters),'-map','[v]','-t',(string)$total,'-r','30','-c:v','libx264','-preset','veryfast','-threads','2','-crf','20','-pix_fmt','yuv420p','-movflags','+faststart',$out]),180);
  return $total;
 }finally{foreach($files as $file)@unlink($file);}
}
/** Animated piece in the brand's own compositions; null leaves the simpler typographic video as fallback. */
function proposal_motion_designed(PDO $db,array $cfg,array $row,array $spec,array $scenes,?int $image,string $out,int $w,int $h):?array {
 $tenant=(int)$row['tenant_id'];$brand=(int)$row['brand_id'];$id=(int)$row['id'];
 try{
  $kit=brand_visual_kit($db,$tenant,$brand);$resolve=design_media_resolver($db,$tenant,$brand);$photos=$image?[$image]:[];
  if($image){
   // A second authorised picture of the brand gives the middle of the story its own image.
   require_once __DIR__.'/CreativeSources.php';$allowed=array_values(array_intersect(creative_sources($db,$tenant,$brand),['brand','library']));
   $more=$allowed?creative_local_resource($db,$tenant,$brand,['title'=>(string)($spec['title']??''),'visuals'=>(string)($spec['image_prompt']??'')],'image',$allowed,production_recent_visuals($db,$tenant,$brand,$id)+[$image=>true],true):null;
   if(!empty($more['resource'])&&(int)$more['resource']!==$image)$photos[]=(int)$more['resource'];
  }
  $close=(string)$scenes[2]['text'];
  $board=motion_storyboard(motion_script((string)$scenes[0]['text'],(string)$scenes[1]['text'],$close===$kit['name']?'':$close,(string)$kit['name']),$kit,(string)($spec['platform']??'instagram'),motion_format($w,$h),'motion:'.$id,$photos,$resolve);
  if(!$board)return null;
  $seconds=motion_render($cfg,$board,$kit,$out,$w,$h,$resolve);
  $list=[];$used=[];
  foreach($board['scenes'] as $i=>$s){
   $list[]=['asset'=>0,'duration'=>$s['seconds'],'text'=>$s['text'],'color'=>$s['document']['pages'][0]['background'],'textAnimation'=>$i%2?'fade':'pop']+$scenes[min($i,2)];
   foreach($s['document']['pages'][0]['layers'] as $l)if(in_array((int)($l['resource']??0),$photos,true))$used[(int)$l['resource']]=true;
  }
  return ['seconds'=>$seconds,'scenes'=>$list,'documents'=>array_column($board['scenes'],'document'),'families'=>array_column($board['scenes'],'family'),'resources'=>array_keys($used)];
 }catch(Throwable $e){if($e instanceof PDOException)throw $e;error_log('Motion composition: '.$e->getMessage());return null;}
}
function production_motion_graphic(PDO $db,array $cfg,array $row,array $spec,?int $image=null):bool {
 $tenant=(int)$row['tenant_id'];$brand=(int)$row['brand_id'];$id=(int)$row['id'];
 if(!proposal_motion_allowed($cfg,$spec,$row['kind']))return production_item_block($db,$id,'No existe una ruta de vídeo compatible.');
 $q=$db->prepare('SELECT name FROM brands WHERE id=? AND tenant_id=?');$q->execute([$brand,$tenant]);$name=$q->fetchColumn();
 if(!$name)throw new InvalidArgumentException('Marca no disponible.');
 $scenes=proposal_motion_scenes($spec,(string)$name,brand_kit($db,$tenant,$brand));
 if(!$scenes)return production_item_block($db,$id,'El guion necesita un titular y texto originales antes de animarlo.');
 $out=sys_get_temp_dir().'/studio-motion-'.bin2hex(random_bytes(12)).'.mp4';
 try{
  $w=(int)$spec['width'];$h=(int)$spec['height'];$imagePath=null;
  if($h>=$w*1.35){
   require_once __DIR__.'/CreativeSources.php';
   if(!$image){
    $allowed=array_values(array_intersect(creative_sources($db,$tenant,$brand),['brand','library']));
    if($allowed){
     $need=['title'=>(string)($spec['title']??''),'visuals'=>(string)($spec['image_prompt']??'')];
     $pick=creative_local_resource($db,$tenant,$brand,$need,'image',$allowed,production_recent_visuals($db,$tenant,$brand,$id),true);
     $image=(int)($pick['resource']??0);
    }
   }
   if($image){[$candidate]=production_resource_file($db,$tenant,$brand,$image,['image/jpeg','image/png']);if(getimagesize($candidate)!==false)$imagePath=$candidate;}
  }
  if(!$imagePath)$image=null;
  $hook=$scenes[0]['text'];$body=$scenes[1]['text'];
  $designed=proposal_motion_designed($db,$cfg,$row,$spec,$scenes,$image,$out,$w,$h);
  if($designed){$seconds=$designed['seconds'];$scenes=$designed['scenes'];$used=$designed['resources'];$image=$used[0]??null;}
  else{$seconds=proposal_motion_render($cfg,$scenes,$out,$w,$h,$imagePath);$used=$image?[$image]:[];if($image)$scenes[1]['asset']=$image;}
  if($used)$spec['composition_resources']=$used;
  if($designed)$spec['composition']=['family'=>$designed['families'][0],'families'=>$designed['families'],'motion'=>true];
  $spec['visual_hook']=$hook;$spec['screen_body']=$body;
  $qa=production_qa_video(media_streams(production_ffprobe($cfg),$out),$w,$h,$seconds,false,'motion_graphics');
  if(!$qa['passed'])throw new RuntimeException('Control de calidad: '.implode('; ',$qa['failures']));
  $qa['notes'][]='Animación gráfica original de '.count($scenes).' escenas, no vídeo neuronal.';
  if(empty($spec['engagement_meme']))$qa['editorial_screen']=['revision'=>1,'title'=>$hook,'body'=>$body];
  $spec['motion']='motion_graphics';$spec['seconds']=$seconds;$spec['motion_graphic_attempted']=true;
  $db->prepare("UPDATE production_items SET status='waiting',spec=? WHERE id=? AND tenant_id=? AND brand_id=? AND status IN ('pending','waiting')")->execute([json_encode($spec,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$id,$tenant,$brand]);
  $resource=production_store($db,$tenant,$brand,$out,'video/mp4','motion-'.$id.'.mp4',['origin'=>'production_item:'.$id,'motion'=>'motion_graphics','motion_scenes'=>$scenes]+($designed?['motion_documents'=>$designed['documents']]:[])+['composed_with'=>'ffmpeg','generated'=>true,'license'=>$image?'Composición editorial; derechos del recurso original conservados':'Composición original de Studio','image_resource'=>$image,'rights_review_required'=>(bool)$image]);
  return production_item_ready($db,$id,$resource,hash_file('sha256',$out),$qa,$spec);
 }finally{@unlink($out);}
}
/** Recover an old blocked automatic reel once, without resubmitting its provider jobs. */
function production_recover_motion(PDO $db,array $cfg,?int $tenant=null):int {
 if(($cfg['campaign_reel_editorial_fallback']??true)!==true||!is_executable(production_ffmpeg($cfg))||!is_executable(production_ffprobe($cfg)))return 0;
 $scope=$tenant?' AND i.tenant_id='.(int)$tenant:'';
 $rows=$db->query("SELECT i.*,o.user_id FROM production_items i JOIN production_orders o ON o.id=i.order_id AND o.tenant_id=i.tenant_id AND o.brand_id=i.brand_id JOIN tenants t ON t.id=i.tenant_id AND t.active=1 WHERE i.kind IN ('reel_video','story_video') AND i.status IN ('failed','blocked') AND i.result_resource_id IS NULL AND i.publication_id IS NULL AND (i.lease_until IS NULL OR i.lease_until<UTC_TIMESTAMP()) AND JSON_UNQUOTE(JSON_EXTRACT(i.spec,'$.contextual_auto'))='true' AND JSON_EXTRACT(i.spec,'$.motion_graphic_attempted') IS NULL AND (i.error LIKE 'No hay un clip válido%' OR i.error LIKE 'El vídeo neuronal no se completó (failed)%' OR i.error LIKE 'Imagen:%' OR i.error LIKE 'Vídeo:%' OR i.error LIKE 'Vídeo neuronal:%' OR i.error LIKE 'La imagen no se pudo generar:%' OR i.error LIKE 'El vídeo neuronal no se pudo generar: failed%' OR i.error LIKE 'Generación propia: failed%' OR i.error LIKE 'No hay un recurso adecuado%')$scope ORDER BY i.updated_at DESC,i.id DESC LIMIT 8")->fetchAll();
 foreach($rows as $row){
  $spec=json_decode($row['spec'],true)?:[];if(!proposal_motion_allowed($cfg,$spec,$row['kind']))continue;
  $spec['motion_graphic_attempted']=true;$claim=$db->prepare("UPDATE production_items SET status='waiting',spec=?,lease_until=UTC_TIMESTAMP()+INTERVAL 10 MINUTE WHERE id=? AND tenant_id=? AND status=? AND (lease_until IS NULL OR lease_until<UTC_TIMESTAMP())");
  $claim->execute([json_encode($spec,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$row['id'],$row['tenant_id'],$row['status']]);if($claim->rowCount()!==1)continue;
  try{production_motion_graphic($db,$cfg,$row,$spec);}catch(Throwable $e){production_item_fail($db,(int)$row['id'],$e->getMessage());}
  finally{$db->prepare('UPDATE production_items SET lease_until=NULL WHERE id=? AND tenant_id=?')->execute([$row['id'],$row['tenant_id']]);production_order_refresh($db,(int)$row['order_id']);}
  return 1;
 }
 return 0;
}
