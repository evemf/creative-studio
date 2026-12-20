<?php
declare(strict_types=1);
require_once __DIR__.'/../src/CreativePacks.php';
require_once __DIR__.'/../src/DesignQuality.php';
require_once __DIR__.'/../src/AutoProposals.php';
$assert=static function(bool $v,string $label):void{if(!$v)throw new RuntimeException($label);};
$kit=['colors'=>['#251e19','#b78a43','#ffffff'],'heading_font'=>'impact','body_font'=>'modern','logo'=>null,'handle'=>'','configured'=>true];
foreach(creative_pack_examples() as $style=>$example){
 $sample=creative_pack_sample($style);$assert(count($sample['pages'])===5,'Five pages in sample');
 $renderer=new DesignRenderer(static fn()=>null);
 foreach($sample['pages'] as $i=>$pg){
  $assert(in_array('headline',array_column($pg['layers'],'name'),true),'Editable headline');
  $im=$renderer->page($sample,$i,360,1);$bytes=$renderer->encode($im,'png');imagedestroy($im);
  $dim=getimagesizefromstring($bytes);$assert($dim[0]===360&&$dim[1]===450,'Actual rendered sample page');
 }
 foreach(['instagram','facebook','tiktok','linkedin'] as $network){
  $b=creative_pack_brief($example,$style,$network,'carousel');$doc=creative_pack_reel($b,$kit);
  $assert(array_sum(array_column($doc['scenes'],'duration'))===30||array_sum(array_column($doc['scenes'],'duration'))===30.0,'30-second editable timeline');
  $assert($doc['platform']===$network&&$doc['scenes'][0]['text']===$b['headline'],'Destination and original copy');
  $assert($doc['scenes'][0]['boardStyle']===($style==='editorial_series'?'none':$style)&&$doc['scenes'][0]['textAnimation']===($style==='airport_board'?'none':($style==='whiteboard'?'write':'pop')),'Persistent visual hook');
  $ps=cd_proposals($b,['kit'=>$kit,'brand'=>['name'=>'Marca','context'=>''],'engine'=>false,'variation'=>0]);
  $assert(count($ps)===1&&count($ps[0]['document']['pages'])===5&&!$ps[0]['slots'],'Fully composed local pack');
  [$fixed]=design_autofix($ps[0]['document']);$quality=design_quality($fixed);
  $assert($quality['errors']===0,'Graphic review: '.$style.'/'.$network.' '.json_encode($quality['issues']));
 }
}
$autoInput=creative_pack_examples()['airport_board'];$autoInput['format']='story';$autoInput['visual']='airport_board · terminal de aeropuerto';$autoInput['image_mode']='none';
$autoBrief=cd_brief($autoInput);$chosen=cd_choose($autoBrief,$kit,'Servicios profesionales',false);
$assert($chosen['choices'][0]['concept']==='airport_board','Automatic art direction selects terminal when explicitly relevant');
$shortInput=creative_pack_examples()['airport_board'];$shortInput['points']=['Primera pantalla','Segunda pantalla'];
$short=creative_pack_reel(creative_pack_brief($shortInput,'airport_board','instagram','story'),$kit,10);
$assert(array_column($short['scenes'],'duration')===[5,5]&&array_column($short['scenes'],'text')===$shortInput['points'],'Two exact five-second scenes');
$background=creative_pack_board_background();$assert($background['format']==='story'&&!in_array('text',array_column($background['pages'][0]['layers'],'type'),true),'Reusable blank board');
$airport=creative_pack_brief(creative_pack_examples()['airport_board'],'airport_board','instagram','story');
$airportDoc=cd_proposals($airport,['kit'=>$kit,'brand'=>['name'=>'Marca','context'=>''],'engine'=>false,'variation'=>0])[0]['document'];
$assert(in_array('Botón CTA',array_column($airportDoc['pages'][0]['layers'],'name'),true),'Airport CTA is a native layer');
$assert(in_array('Contenido 1',array_column($airportDoc['pages'][0]['layers'],'name'),true),'Airport data rows are native layers');
$b=creative_pack_brief(creative_pack_examples()['whiteboard'],'whiteboard','instagram','carousel');
$p=creative_pack_auto_plan($b,'ca',true);$assert($p['items'][0]['voice']==='ca-personal'&&$p['items'][0]['style']==='white'&&count($p['items'][0]['steps'])===3,'Narrated worker plan');
try{creative_pack_auto_plan($b,'es',true);throw new RuntimeException('Invalid language accepted');}catch(InvalidArgumentException){}
foreach(AUTO_STOCK_TOPICS as $topic=>$label){$slot=auto_proposal_plan(['id'=>1,'topic'=>$topic,'platform'=>'instagram','mode'=>'neural','shared'=>1,'requested_kind'=>'post'],[])['items'][0];$assert(!isset($slot['visual_hook'])&&!isset($slot['social_caption']),'Planning never manufactures static social copy');}
$dir=sys_get_temp_dir().'/studio-pack-test-'.bin2hex(random_bytes(6));mkdir($dir,0700);
try{
 $im=imagecreatetruecolor(720,1280);imagefill($im,0,0,imagecolorallocate($im,20,110,170));imagejpeg($im,$dir.'/still.jpg');imagedestroy($im);
 $layout=production_overlay_hook_still($dir.'/still.jpg',720,1280,'El café empieza aquí',$kit);
 $assert($layout['size']>=40,'Hook text size');$im=imagecreatefromjpeg($dir.'/still.jpg');$assert((imagecolorat($im,80,730)&0xffffff)!==(imagecolorat($im,10,10)&0xffffff),'Hook really drawn');imagedestroy($im);
 media_ffmpeg('/usr/bin/ffmpeg',['-f','lavfi','-i','color=c=blue:s=720x1280:r=30','-t','3','-c:v','libx264','-threads','2','-pix_fmt','yuv420p',$dir.'/clip.mp4']);
 production_overlay_hook_video([], $dir.'/clip.mp4',720,1280,'El café empieza aquí',$kit,3);
 $v=media_streams('/usr/bin/ffprobe',$dir.'/clip.mp4');
 $assert(abs($v['duration']-3)<.2&&$v['video']['width']===720&&$v['video']['height']===1280,'Real MP4 overlay export');
}finally{foreach(glob($dir.'/*') as $f)@unlink($f);@rmdir($dir);}
echo "Creative packs: rendered PNGs, editable timelines, brand review and real MP4 hooks OK\n";

$assert(studio_network_hashtags('instagram','#Diseño #diseño #fyp #Web #UX #Accesibilidad #Frontend #Extra')===['#Diseño','#Web','#UX','#Accesibilidad','#Frontend'],'Bounded deduplicated tags');
$assert(str_contains(studio_network_editorial_caption('linkedin','Un texto útil','#Diseño #UX'),'#UX'),'Tags persist in delivery caption');
