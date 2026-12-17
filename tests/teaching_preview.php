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
if(in_array('--render',$argv,true)){
 $work=sys_get_temp_dir().'/studio-teaching-test-'.bin2hex(random_bytes(8));mkdir($work,0700);
 try{teaching_preview_render('cinema-story','es',$work.'/result.mp4',$work);}finally{foreach(glob($work.'/*')?:[] as $f)unlink($f);rmdir($work);}
}
echo "Teaching preview pages and playable reel contract OK\n";
