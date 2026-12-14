<?php
declare(strict_types=1);
require_once __DIR__.'/../src/CampaignReels.php';
function reel_check(bool $ok):void{if(!$ok)throw new RuntimeException('Campaign reel test failed');}
$scenes=[['visual'=>'Chef arranging a plate','duration_seconds'=>5],['visual'=>'Guests raising glasses','duration_seconds'=>5],['visual'=>'Close-up of diced onion','duration_seconds'=>5]];
$plan=campaign_reel_plan($scenes);reel_check(count($plan)===3&&array_sum(array_column($plan,'duration_seconds'))===15.0);
try{campaign_reel_plan([$scenes[0],$scenes[0],$scenes[2]]);throw new LogicException('Expected duplicate rejection');}catch(InvalidArgumentException){}
try{campaign_reel_plan([$scenes[0]]);throw new LogicException('Expected incomplete rejection');}catch(InvalidArgumentException){}
$continuation=$scenes;$continuation[1]['continuity']='continue';
reel_check(campaign_reel_plan($continuation)[1]['continuity']==='continue');
$continuation[0]['continuity']='continue';
try{campaign_reel_plan($continuation);throw new LogicException('Expected first-shot continuity rejection');}catch(InvalidArgumentException){}
echo "Storyboard validates distinct timed scenes and continuation mode\n";
$local=campaign_reel_local_plan(['title'=>'Automatiza tu negocio','caption'=>'Revisa las tareas repetitivas. Empieza por una tarea sencilla.','visuals'=>'Equipo trabajando'],'Marca de prueba');
reel_check(count($local)===3&&$local[0]['on_screen_text']==='Automatiza tu negocio'&&$local[1]['on_screen_text']==='Revisa las tareas repetitivas.');
reel_check(!campaign_reel_local_allowed(['allow_autonomous_render'=>true],['require_motion_clips'=>true]));
reel_check(!campaign_reel_local_allowed(['campaign_reel_editorial_fallback'=>false],[]));
reel_check(!campaign_reel_local_allowed(['campaign_reel_editorial_fallback'=>true],['require_neural_video'=>true]));
reel_check(!campaign_reel_local_allowed(['campaign_reel_editorial_fallback'=>true,'ffmpeg_binary'=>'/nonexistent/ffmpeg'],[]));
$renderAvailable=is_executable(production_ffmpeg([]))&&is_executable(production_ffprobe([]));
reel_check(campaign_reel_local_allowed([],[])===$renderAvailable);
reel_check(campaign_reel_local_allowed(['allow_autonomous_render'=>false],[])===$renderAvailable);
$ca=campaign_reel_local_plan(['title'=>'Automatitza les tasques','script'=>'Comença per una tasca. Revisa el resultat.'],'Marca');
reel_check($ca[0]['on_screen_text']==='Automatitza les tasques'&&$ca[1]['on_screen_text']==='Comença per una tasca.'&&$ca[2]['on_screen_text']==='Revisa el resultat.');

if(in_array('--media',$argv,true)){
 $dir=sys_get_temp_dir().'/campaign-reels-'.bin2hex(random_bytes(6));mkdir($dir);$clips=[];
 try{
  foreach(['red','green','blue'] as $i=>$color){$path="$dir/$i.mp4";media_ffmpeg('/usr/bin/ffmpeg',['-f','lavfi','-i','color=c='.$color.':s=320x240:r=25','-t','2','-c:v','libx264','-pix_fmt','yuv420p',$path]);$clips[]=['path'=>$path,'seconds'=>2];}
  $qa=campaign_reel_render([],$clips,"$dir/final.mp4");reel_check($qa['scenes']===3&&abs($qa['duration']-6)<.5);
  try{campaign_reel_render([],[$clips[0],$clips[0],$clips[2]],"$dir/duplicate.mp4");throw new LogicException('Expected duplicate bytes rejection');}catch(InvalidArgumentException){}
  campaign_reel_continuity_frame([],$clips[0]['path'],2.0,"$dir/continuity.jpg");
  reel_check(getimagesize("$dir/continuity.jpg")['mime']==='image/jpeg');
  echo "Real three-clip H.264/AAC vertical montage and continuity frame passed\n";
  $image="$dir/image.png";media_ffmpeg('/usr/bin/ffmpeg',['-f','lavfi','-i','color=c=orange:s=320x240','-frames:v','1','-threads','1',$image]);
  $mixed=[$clips[0]];
  campaign_reel_local_image_clip([],$image,"$dir/local-image.mp4",2,'Una idea clara','#233c35',2);$mixed[]=['path'=>"$dir/local-image.mp4",'seconds'=>2];
  educational_clip('/usr/bin/ffmpeg',['on_screen_text'=>'Una tarea cada vez','duration_seconds'=>2],"$dir/local-graphic.mp4",'#805c35',2);$mixed[]=['path'=>"$dir/local-graphic.mp4",'seconds'=>2];
  $qa=campaign_reel_render([],$mixed,"$dir/mixed.mp4");reel_check($qa['scenes']===3&&abs($qa['duration']-6)<.5);
  echo "Mixed real video, animated image and editorial graphics passed\n";

 }finally{foreach(glob("$dir/*") as $p)unlink($p);rmdir($dir);}
}


$story=campaign_reel_plan($scenes);
$story[1]['continuity']='continue';$story[0]['resource']=11;$story[1]['resource']=22;$story[1]['continuity_reference']=23;$story[2]['resource']=33;
$rev=campaign_reel_revision($story);
$changed=campaign_reel_revise($story,0,'Chef gently places herbs on a white plate','macro tracking');
reel_check(campaign_reel_revision_indices($story,0)===[0,1]);
reel_check(!isset($changed[0]['resource'],$changed[1]['continuity_reference'])&&$changed[0]['regenerate_requested']&&$changed[1]['regenerate_requested']);
reel_check($changed[2]===$story[2]&&campaign_reel_revision($changed)!==$rev);
reel_check($story[0]['resource']===11&&$story[1]['resource']===22);
try{campaign_reel_revise($story,0,$story[2]['visual'],'wide');throw new LogicException('Expected duplicate shot rejection');}catch(InvalidArgumentException){}
echo "Selective storyboard revisions preserve independent assets and invalidate continuity descendants\n";


reel_check(campaign_reel_route_seconds(['frames'=>73,'fps'=>24])===3.0);
reel_check(campaign_reel_route_seconds(['frames'=>81,'fps'=>16])===5.0);
reel_check(campaign_reel_route_seconds(['frames'=>121,'fps'=>24])===5.0);
reel_check(campaign_reel_route_seconds(['frames'=>81,'fps'=>0])===null);
echo "Neural storyboard duration bounded by actual model output\n";
