<?php
declare(strict_types=1);
require __DIR__.'/../src/ProposalMontage.php';
$dir=sys_get_temp_dir().'/proposal-montage-'.bin2hex(random_bytes(6));mkdir($dir,0700);
try{
 $a="$dir/a.mp4";$b="$dir/b.png";$out="$dir/out.mp4";
 media_ffmpeg('/usr/bin/ffmpeg',['-f','lavfi','-i','testsrc2=s=320x240:r=30','-t','5','-c:v','libx264','-threads','1','-pix_fmt','yuv420p',$a]);
 media_ffmpeg('/usr/bin/ffmpeg',['-f','lavfi','-i','color=c=orange:s=320x240','-frames:v','1','-threads','1',$b]);
 $first=['resource'=>1,'path'=>$a,'type'=>'video','duration'=>5];
 $plan=proposal_montage_plan([$first,['resource'=>2,'path'=>$b,'type'=>'image']],8);
 if(count($plan)!==2||abs(array_sum(array_column($plan,'seconds'))-8)>.01||$plan[0]['start']<=0)throw new RuntimeException('Invalid edit plan');
 if(proposal_montage_plan([$first,$first],8)!==[])throw new RuntimeException('Repeated shot accepted');
 $duplicate="$dir/copy.mp4";copy($a,$duplicate);
 if(proposal_montage_plan([$first,['resource'=>3,'path'=>$duplicate,'type'=>'video','duration'=>5]],8)!==[])throw new RuntimeException('Repeated bytes accepted');
 $short=$first;$short['duration']=1.2;
 if(proposal_montage_plan([$short,['resource'=>2,'path'=>$b,'type'=>'image']],8)!==[])throw new RuntimeException('Too-short clip accepted');
 $seconds=proposal_montage_render('/usr/bin/ffmpeg',$plan,null,$out,320,568);
 $probe=media_streams('/usr/bin/ffprobe',$out);
 if($probe['video']['codec']!=='h264'||$probe['video']['width']!==320||$probe['video']['height']!==568||abs($probe['duration']-$seconds)>.2||$probe['audio'])throw new RuntimeException('Invalid real montage');
 $av="$dir/av.mp4";$mix="$dir/mix.mp4";$mute="$dir/mute.mp4";
 media_ffmpeg('/usr/bin/ffmpeg',['-i',$a,'-f','lavfi','-i','sine=frequency=440:sample_rate=48000','-t','5','-c:v','copy','-c:a','aac',$av]);
 $audible=proposal_montage_plan([['resource'=>4,'path'=>$av,'type'=>'video','duration'=>5,'has_audio'=>true],['resource'=>2,'path'=>$b,'type'=>'image']],8);
 proposal_montage_render('/usr/bin/ffmpeg',$audible,null,$mix,320,568);
 if(!media_streams('/usr/bin/ffprobe',$mix)['audio'])throw new RuntimeException('Original clip audio lost');
 $bed="$dir/bed.wav";$mixedBed="$dir/bed-mix.mp4";media_ffmpeg('/usr/bin/ffmpeg',['-f','lavfi','-i','sine=frequency=220:sample_rate=48000','-t','2',$bed]);proposal_montage_render('/usr/bin/ffmpeg',$audible,$bed,$mixedBed,320,568);if(!media_streams('/usr/bin/ffprobe',$mixedBed)['audio'])throw new RuntimeException('Audio bed missing');
 proposal_montage_render('/usr/bin/ffmpeg',$audible,null,$mute,320,568,false);
 if(media_streams('/usr/bin/ffprobe',$mute)['audio'])throw new RuntimeException('Explicit mute ignored');
 require_once __DIR__.'/../src/ProposalNarration.php';
 $narration="$dir/narration.wav";$long="$dir/long.wav";
 media_ffmpeg('/usr/bin/ffmpeg',['-f','lavfi','-i','sine=frequency=880:sample_rate=48000','-t','2',$narration]);
 media_ffmpeg('/usr/bin/ffmpeg',['-f','lavfi','-i','sine=frequency=880:sample_rate=48000','-t','10',$long]);
 foreach([$out,$mix] as $video){
  $duration=media_streams('/usr/bin/ffprobe',$video)['duration'];
  proposal_narration_mix('/usr/bin/ffmpeg','/usr/bin/ffprobe',$video,$narration);
  $p=media_streams('/usr/bin/ffprobe',$video);
  if(!$p['audio']||!$p['video']||abs($p['duration']-$duration)>.12)throw new RuntimeException('Narration mix failed');
  $hash=hash_file('sha256',$video);
  try{proposal_narration_mix('/usr/bin/ffmpeg','/usr/bin/ffprobe',$video,$long);throw new LogicException('Truncated speech accepted');}catch(RuntimeException){}
  if(hash_file('sha256',$video)!==$hash)throw new RuntimeException('Original damaged by rejected narration');
 }
 echo "Complete narration mixing with and without original audio OK\n";
 echo "Mixed video/image proposal montage OK\n";
}finally{foreach(glob("$dir/*") as $p)unlink($p);rmdir($dir);}
