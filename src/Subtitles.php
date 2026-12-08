<?php
declare(strict_types=1);
require_once __DIR__.'/Text.php';
function subtitle_time(float $seconds): string {
 if($seconds<0||$seconds>180)throw new InvalidArgumentException('Duración inválida');
 $ms=(int)round($seconds*1000);
 return sprintf('%02d:%02d:%02d,%03d',intdiv($ms,3600000),intdiv($ms%3600000,60000),intdiv($ms%60000,1000),$ms%1000);
}
/** SRT from scene timings; long lines are split in chunks of ~42 characters, as social platforms recommend. */
function scene_subtitles(array $scenes): string {
 if(count($scenes)>60)throw new InvalidArgumentException('Demasiadas escenas');
 $time=0.0;$index=0;$out=[];
 foreach($scenes as $scene){
  $duration=$scene['duration']??$scene['duration_seconds']??null;
  if(!is_numeric($duration)||$duration<0.5||$duration>30||$time+$duration>180)throw new InvalidArgumentException('Duración inválida');
  $duration=(float)$duration;
  $text=trim(strip_tags((string)($scene['text']??$scene['narration']??'')));$text=preg_replace('/\s+/u',' ',$text);
  if(strlen($text)>2000)throw new InvalidArgumentException('Texto demasiado largo');
  if($text!==''){
   $words=explode(' ',$text);$chunks=[];$cur='';
   foreach($words as $w){if($cur!==''&&studio_text_length($cur.' '.$w)>42){$chunks[]=$cur;$cur=$w;}else $cur=trim($cur.' '.$w);}
   if($cur!=='')$chunks[]=$cur;
   $groups=array_chunk($chunks,2);$slice=$duration/count($groups);
   foreach($groups as $g=>$lines){$a=$time+$g*$slice;$out[]=++$index."\n".subtitle_time($a).' --> '.subtitle_time(min($time+$duration,$a+$slice))."\n".implode("\n",$lines);}
  }
  $time+=$duration;
 }
 return implode("\n\n",$out)."\n";
}
