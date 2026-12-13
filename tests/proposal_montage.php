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
 $seconds=proposal_montage_render('/usr/bin/ffmpeg',$plan,null,$out,320,568);
 $probe=media_streams('/usr/bin/ffprobe',$out);
 if($probe['video']['codec']!=='h264'||$probe['video']['width']!==320||$probe['video']['height']!==568||abs($probe['duration']-$seconds)>.2||$probe['audio'])throw new RuntimeException('Invalid real montage');
 echo "Mixed video/image proposal montage OK\n";
}finally{foreach(glob("$dir/*") as $p)unlink($p);rmdir($dir);}
