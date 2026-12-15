<?php
declare(strict_types=1);
require_once __DIR__.'/../src/CreativeProject.php';
require_once __DIR__.'/../src/MediaTools.php';
$scene=['duration'=>4,'asset'=>1,'clipVolume'=>.7,'overlays'=>[['asset'=>2,'x'=>20,'y'=>25,'scale'=>30,'opacity'=>.9,'rotation'=>0,'end'=>['x'=>80,'y'=>70,'scale'=>60,'opacity'=>.2,'rotation'=>45]]]];
$doc=creative_project(['scenes'=>[$scene]],[1,2]);$s=$doc['scenes'][0];
if($s['clipVolume']!==.7||$s['overlays'][0]['end']['x']!==80.0||$s['overlays'][0]['end']['opacity']!==.2)throw new RuntimeException('Layer animation and audio gain not saved');
if(creative_project($doc,[1,2])!==$doc)throw new RuntimeException('Layer round trip');
try{creative_project(['scenes'=>[$scene]],[1]);throw new RuntimeException('Unauthorized overlay accepted');}catch(InvalidArgumentException){}
$presenter=['asset'=>2,'sourceStart'=>1.5,'volume'=>.8,'background'=>'green','keyStrength'=>42,'x'=>76,'y'=>72,'scale'=>42];
$pd=creative_project(['scenes'=>[['duration'=>4,'asset'=>1,'overlays'=>[$presenter]]]],[1,2]);
$l=$pd['scenes'][0]['overlays'][0];
if($l['sourceStart']!==1.5||$l['volume']!==.8||$l['background']!=='green'||$l['keyStrength']!==42.0)throw new RuntimeException('Presenter layer lost');
if(creative_project($pd,[1,2])!==$pd)throw new RuntimeException('Presenter round trip');
require_once __DIR__.'/../src/PresenterLesson.php';
$lesson=presenter_lesson_document('9:16','ca');
if(count($lesson['scenes'])!==5||$lesson['scenes'][1]['text']!=='1. Defineix què vols saber'||$lesson['scenes'][0]['overlays']!==[])throw new RuntimeException('Editable lesson starter');
$legacy=creative_project(['scenes'=>[['duration'=>3]]],[]);
if($legacy['scenes'][0]['overlays']!==[]||$legacy['scenes'][0]['clipVolume']!==0.0)throw new RuntimeException('Legacy projects must stay silent');
$dir=sys_get_temp_dir().'/studio-layer-test-'.bin2hex(random_bytes(6));mkdir($dir,0700);
try{
 media_ffmpeg('/usr/bin/ffmpeg',['-f','lavfi','-i','color=c=blue:s=320x320:r=30','-f','lavfi','-i','sine=frequency=440:sample_rate=44100','-t','1','-c:v','libx264','-threads','2','-pix_fmt','yuv420p','-c:a','aac',$dir.'/in.mp4']);
 media_convert_mp4('/usr/bin/ffmpeg',$dir.'/in.mp4',$dir.'/square.mp4','1:1');
 $v=media_streams('/usr/bin/ffprobe',$dir.'/square.mp4');
 if($v['video']['width']!==1080||$v['video']['height']!==1080||!$v['audio'])throw new RuntimeException('Square MP4 conversion failed');
 media_ffmpeg('/usr/bin/ffmpeg',['-ss','0.2','-i',$dir.'/in.mp4','-t','0.5','-map','0:a:0','-vn','-ac','2','-ar','44100','-c:a','pcm_s16le','-f','wav',$dir.'/clip.wav'],60);
 $a=media_streams('/usr/bin/ffprobe',$dir.'/clip.wav');
 if(!$a['audio']||abs($a['duration']-.5)>.03)throw new RuntimeException('Original clip audio extraction failed');
}finally{foreach(glob($dir.'/*') as $f)@unlink($f);@rmdir($dir);}
echo "Reel layers, keyframes, clip audio and square MP4 conversion OK\n";
