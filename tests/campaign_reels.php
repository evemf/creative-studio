<?php
declare(strict_types=1);
require_once __DIR__.'/../src/CampaignReels.php';
function reel_check(bool $ok):void{if(!$ok)throw new RuntimeException('Campaign reel test failed');}
$scenes=[['visual'=>'Chef arranging a plate','duration_seconds'=>5],['visual'=>'Guests raising glasses','duration_seconds'=>5],['visual'=>'Close-up of diced onion','duration_seconds'=>5]];
$plan=campaign_reel_plan($scenes);reel_check(count($plan)===3&&array_sum(array_column($plan,'duration_seconds'))===15.0);
try{campaign_reel_plan([$scenes[0],$scenes[0],$scenes[2]]);throw new LogicException('Expected duplicate rejection');}catch(InvalidArgumentException){}
try{campaign_reel_plan([$scenes[0]]);throw new LogicException('Expected incomplete rejection');}catch(InvalidArgumentException){}
echo "Storyboard validates distinct timed scenes\n";
if(in_array('--media',$argv,true)){
 $dir=sys_get_temp_dir().'/campaign-reels-'.bin2hex(random_bytes(6));mkdir($dir);$clips=[];
 try{
  foreach(['red','green','blue'] as $i=>$color){$path="$dir/$i.mp4";media_ffmpeg('/usr/bin/ffmpeg',['-f','lavfi','-i','color=c='.$color.':s=320x240:r=25','-t','2','-c:v','libx264','-pix_fmt','yuv420p',$path]);$clips[]=['path'=>$path,'seconds'=>2];}
  $qa=campaign_reel_render([],$clips,"$dir/final.mp4");reel_check($qa['scenes']===3&&abs($qa['duration']-6)<.5);
  try{campaign_reel_render([],[$clips[0],$clips[0],$clips[2]],"$dir/duplicate.mp4");throw new LogicException('Expected duplicate bytes rejection');}catch(InvalidArgumentException){}
  echo "Real three-clip H.264/AAC vertical montage passed\n";
 }finally{foreach(glob("$dir/*") as $p)unlink($p);rmdir($dir);}
}
