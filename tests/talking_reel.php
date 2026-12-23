<?php
declare(strict_types=1);
require_once __DIR__.'/../src/TalkingReel.php';
function tr_check(bool $v):void{if(!$v)throw new RuntimeException('Talking reel assertion failed');}
$text="Què és un projecte?\nUna història en català.";
$d=talking_reel_document($text,42,45.8);
tr_check($d['aspect']==='9:16'&&$d['script']===$text&&$d['caption']===$text&&count($d['scenes'])===2);
tr_check($d['scenes'][0]['duration']===30&&$d['scenes'][1]['duration']===15.5&&$d['scenes'][1]['sourceStart']===30.0);
tr_check($d['scenes'][0]['clipVolume']===1.0&&$d['scenes'][0]['asset']===42&&!$d['subtitles']);
$d=talking_reel_document($text);tr_check(count($d['scenes'])===2&&$d['scenes'][0]['text']==='Què és un projecte?'&&$d['subtitles']);
try{talking_reel_document($text,42,91);throw new RuntimeException('Expected rejection');}catch(InvalidArgumentException){}
try{talking_reel_document('');throw new RuntimeException('Expected rejection');}catch(InvalidArgumentException){}
$native=talking_reel_document($text,42,3,'linkedin','4:5');tr_check($native['platform']==='linkedin'&&$native['aspect']==='4:5');
tr_check(talking_reel_format('facebook','16:9')===[1280,720]);
try{talking_reel_format('tiktok','1:1');throw new RuntimeException('Expected format rejection');}catch(InvalidArgumentException){}
foreach(['kinetic','lower_third','editorial'] as $style){$project=creative_project(['scenes'=>[['duration'=>3,'text'=>'Hola','textStyle'=>$style]]],[]);tr_check($project['scenes'][0]['textStyle']===$style);}
$keyed=talking_reel_document($text,42,45.8,'instagram','9:16',true);
tr_check($keyed['scenes'][0]['asset']===0&&$keyed['scenes'][0]['overlays'][0]['asset']===42&&$keyed['scenes'][0]['overlays'][0]['background']==='green');
tr_check($keyed['scenes'][1]['overlays'][0]['sourceStart']===30.0&&$keyed['scenes'][1]['overlays'][0]['volume']===1.0&&$keyed['scenes'][1]['clipVolume']===0.0);
echo "Talking reel script, native timeline, motion typography, source audio and keyed overlay OK\n";

if(in_array('--media',$argv,true)){
 $in=tempnam(sys_get_temp_dir(),'tr-in-');$out=tempnam(sys_get_temp_dir(),'tr-out-');
 try{
  media_ffmpeg('/usr/bin/ffmpeg',['-f','lavfi','-i','color=c=blue:s=320x240:r=15','-f','lavfi','-i','sine=frequency=440:sample_rate=44100','-t','1','-c:v','libvpx','-c:a','libopus','-f','webm',$in],30);
  $info=talking_reel_convert($in,$out,[]);
  tr_check($info['video']['width']===720&&$info['video']['height']===1280&&$info['audio']['codec']==='aac'&&$info['duration']>=0.5);
  echo "Real WebM camera-style clip converted to vertical H.264/AAC MP4\n";
 }finally{@unlink($in);@unlink($out);}
}

require_once __DIR__.'/../src/NetworkProfiles.php';
tr_check(studio_design_launch_option('tiktok','carousel')===['Secuencia de fotos · 9:16','story',5,'feed']);
tr_check(studio_design_launch_option('instagram','story')[3]==='story');
tr_check(!isset(studio_design_launch_options('linkedin')['story']));
tr_check(studio_design_launch_option('instagram','cover')[3]==='feed');
try{studio_design_launch_option('tiktok','post');throw new RuntimeException('Expected format rejection');}catch(InvalidArgumentException){}
