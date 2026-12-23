<?php
declare(strict_types=1);
require __DIR__.'/../src/DirectProduction.php';
$cfg=['ffmpeg_binary'=>'/usr/bin/ffmpeg','ffprobe_binary'=>'/usr/bin/ffprobe'];
$spec=['title'=>'Diseño que resuelve problemas','social_caption'=>'Una composición clara ayuda a explicar una idea de manera visual.','contextual_auto'=>true];
$scenes=proposal_motion_scenes($spec,'Studio',['colors'=>['#1b2024','#a17d3d','#f6f1e7'],'heading_font'=>'modern']);
if(count($scenes)!==3)throw new RuntimeException('Missing original motion scenes');
if(count(array_unique(array_column($scenes,'textAnimation')))<2)throw new RuntimeException('Motion entrances must vary');
$doc=creative_project_test($scenes);
function creative_project_test(array $scenes):array{require_once __DIR__.'/../src/CreativeProject.php';return creative_project(['scenes'=>$scenes,'aspect'=>'9:16'],[]);}
if(count($doc['scenes'])!==3)throw new RuntimeException('Not editable');
if(proposal_motion_allowed($cfg,$spec+['require_neural_video'=>true],'reel_video'))throw new RuntimeException('Explicit neural request must not be substituted');
if(is_executable('/usr/bin/ffmpeg')&&is_executable('/usr/bin/ffprobe')){
 $out=sys_get_temp_dir().'/proposal-motion-test-'.bin2hex(random_bytes(6)).'.mp4';
 try{$duration=proposal_motion_render($cfg,$scenes,$out,720,1280);$p=media_streams('/usr/bin/ffprobe',$out);if(!production_qa_video($p,720,1280,$duration,false,'motion_graphics')['passed'])throw new RuntimeException('Invalid real export');}finally{@unlink($out);}
}
echo "Motion graphics: original editable scenes and MP4 OK\n";

$withCta=proposal_motion_scenes($spec+['editorial_cta'=>'Prueba una composición.'],'Studio',['colors'=>['#1b2024','#a17d3d','#f6f1e7'],'heading_font'=>'modern']);
if($withCta[2]['text']!=='Prueba una composición.')throw new RuntimeException('Editorial closing lost');

$direct=proposal_motion_scenes($spec+['screen_body'=>'La jerarquía visual permite distinguir la información importante.'],'Studio',['colors'=>['#1b2024','#a17d3d','#f6f1e7']]);
if(($direct[1]['text']??'')!=='La jerarquía visual permite distinguir la información importante.')throw new RuntimeException('Verified screen copy lost');
if(proposal_motion_scenes(['title'=>'Una idea clara','social_caption'=>'Una frase bastante larga pero sin final claro','contextual_auto'=>true],'Studio',[])!==[])throw new RuntimeException('Incomplete sentence should not be animated');

if(is_executable('/usr/bin/ffmpeg')&&is_executable('/usr/bin/ffprobe')&&function_exists('imagecreatetruecolor')){
 $image=sys_get_temp_dir().'/motion-photo-'.bin2hex(random_bytes(6)).'.png';$video=$image.'.mp4';
 $im=imagecreatetruecolor(400,300);imagefill($im,0,0,imagecolorallocate($im,200,30,40));imagepng($im,$image);imagedestroy($im);
 try{$duration=proposal_motion_render($cfg,$scenes,$video,720,1280,$image);if(!production_qa_video(media_streams('/usr/bin/ffprobe',$video),720,1280,$duration,false,'motion_graphics')['passed'])throw new RuntimeException('Photo panel export invalid');}
 finally{@unlink($image);@unlink($video);}
}
