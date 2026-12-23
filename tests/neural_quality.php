<?php
declare(strict_types=1);
require __DIR__.'/../src/NeuralQuality.php';
function neural_qa_assert(bool $ok):void{if(!$ok)throw new RuntimeException('Neural QA regression');}
function neural_qa_reject(callable $fn):void{try{$fn();}catch(RuntimeException $e){return;}throw new LogicException('Expected neural admission rejection');}
$blank=str_repeat("\x44",96*96*3);
$pattern=str_repeat("\x00\x00\x00\xff\xff\xff",96*96/2);
$shift=str_repeat("\xff\xff\xff\x00\x00\x00",96*96/2);
neural_qa_assert(!neural_quality_measure([$blank])['passed']);
neural_qa_assert(!neural_quality_measure([$pattern,$pattern])['passed']);
neural_qa_assert(neural_quality_measure([$pattern,$shift])['passed']);
neural_qa_assert(neural_quality_measure([$pattern])['passed']);
$mixed=neural_quality_measure([$pattern,$pattern,$shift,$blank]);
neural_qa_assert($mixed['passed']&&$mixed['uniform_samples']===1&&$mixed['near_static_pairs']===1&&count($mixed['review_warnings'])===2);
$dir=sys_get_temp_dir().'/neural-qa-'.bin2hex(random_bytes(6));mkdir($dir,0700);
try{
 $motion="$dir/motion.mp4";$frozen="$dir/frozen.mp4";$image="$dir/image.png";
 media_ffmpeg('/usr/bin/ffmpeg',['-f','lavfi','-i','testsrc2=s=320x576:r=24','-t','2','-c:v','libx264','-threads','1','-pix_fmt','yuv420p',$motion]);
 media_ffmpeg('/usr/bin/ffmpeg',['-i',$motion,'-frames:v','1','-threads','1',$image]);
 media_ffmpeg('/usr/bin/ffmpeg',['-loop','1','-framerate','24','-i',$image,'-t','2','-c:v','libx264','-threads','1','-pix_fmt','yuv420p',$frozen]);
 $q=neural_quality_inspect([],$motion,'video',['width'=>320,'height'=>576,'frames'=>48,'fps'=>24]);
 neural_qa_assert($q['passed']&&$q['sample_count']===5);
 $qa=neural_quality_inspect([],$motion,'video',['camera_motion_check'=>true]);neural_qa_assert(isset($qa['local_motion_pairs'])&&count($qa['local_motion_samples'])===4);
 neural_qa_reject(fn()=>neural_quality_inspect([],$frozen,'video',['require_local_motion'=>true]));
 neural_qa_assert(neural_quality_inspect([],$image,'image')['passed']);
 neural_qa_reject(fn()=>neural_quality_inspect([],$frozen,'video'));
 neural_qa_reject(fn()=>neural_quality_inspect([],$motion,'video',['width'=>480,'height'=>832]));
 neural_qa_reject(fn()=>neural_quality_inspect([],$motion,'video',['frames'=>121,'fps'=>24]));
 echo "Neural output admission: moving clip, frozen clip, image, geometry and duration verified\n";
}finally{foreach(glob("$dir/*") as $p)unlink($p);rmdir($dir);}

require_once __DIR__.'/../src/VisualReview.php';
$review=visual_review_validate(['relevance'=>100,'composition'=>45,'technical'=>100,'artifacts'=>100,'issues'=>[]]);
neural_qa_assert($review['recommendation']==='improve');
$review=visual_review_validate(['relevance'=>90,'composition'=>85,'technical'=>90,'artifacts'=>85,'issues'=>[]]);
neural_qa_assert($review['recommendation']==='review');
$brief=visual_review_brief(['title'=>'Headline','screen_body'=>'Exact visible editorial sentence.','image_prompt'=>str_repeat('visual ',400),'social_caption'=>'Useful caption','creative_concept'=>['visual_intent'=>'Metaphor for the subject']]);
neural_qa_assert(str_contains($brief,'Exact visible editorial sentence.')&&str_contains($brief,'Useful caption')&&str_contains($brief,'Metaphor for the subject')&&mb_strlen($brief)<=1900);
echo "Creative visual review checks the actual message and critical dimensions\n";
