<?php
declare(strict_types=1);
require __DIR__.'/../src/TeachingPreviewVideo.php';
foreach(['es','ca','en'] as $lang){
 $entries=array_column(teaching_template_entries($lang),null,'id');
 foreach(teaching_presets($lang) as $id=>$p){
  $e=$entries[$id];
  if($p['kind']==='carousel'){
   if(count($e['preview_pages'])!==count($p['steps']))throw new RuntimeException('Missing carousel pages');
   $seen=[];foreach($p['steps'] as $i=>$step){$svg=teaching_preset_svg($id,$lang,$i);$seen[]=hash('sha256',$svg);if(!str_contains($svg,($i+1).' / '.count($p['steps'])))throw new RuntimeException('Missing page counter');}
   if(count(array_unique($seen))!==count($seen))throw new RuntimeException('Duplicate slide');
  }
  if($p['kind']==='reel'&&($e['mime']!=='video/mp4'||!str_starts_with($e['preview'],'teaching-video-preview.php?')||!$e['poster']))throw new RuntimeException('Non-playable reel');
 }
}
$kitchen=teaching_presets('ca')['presenter-kitchen'];
foreach($kitchen['steps'] as $i=>$step){
 $svg=teaching_preset_svg('presenter-kitchen','ca',$i);
 if(!str_contains($svg,'#cb4b36')||!str_contains($svg,($i+1).' / '.count($kitchen['steps'])))throw new RuntimeException('Culinary example missing themed illustration or progress');
}
if(in_array('--render',$argv,true)){
 $work=sys_get_temp_dir().'/studio-teaching-test-'.bin2hex(random_bytes(8));mkdir($work,0700);
 try{teaching_preview_render('cinema-story','es',$work.'/result.mp4',$work);}finally{foreach(glob($work.'/*')?:[] as $f)unlink($f);rmdir($work);}
}


// Native video playback relies on range requests and must not receive the whole file for a partial request.
$bytes=pack('N',24).'ftyp'.str_repeat('x',16);
$_SERVER['HTTP_RANGE']='bytes=4-7';$_SERVER['REQUEST_METHOD']='GET';ob_start();studio_mp4_preview_response($bytes);$result=ob_get_clean();if($result!=='ftyp'||http_response_code()!==206)throw new RuntimeException('Partial preview response broken');
$_SERVER['HTTP_RANGE']='bytes=99-100';ob_start();studio_mp4_preview_response($bytes);$result=ob_get_clean();if($result!==''||http_response_code()!==416)throw new RuntimeException('Invalid range not rejected');
unset($_SERVER['HTTP_RANGE']);$_SERVER['REQUEST_METHOD']='HEAD';ob_start();studio_mp4_preview_response($bytes);$result=ob_get_clean();if($result!=='')throw new RuntimeException('HEAD response has media body');

echo "Teaching preview pages, playable reel and HTTP byte range contracts OK\n";
