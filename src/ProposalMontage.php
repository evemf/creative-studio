<?php
declare(strict_types=1);
require_once __DIR__.'/MediaTools.php';

/** Bounded, deterministic editorial edit. It neither requests a model nor repeats a clip. */
function proposal_montage_plan(array $shots,float $target):array {
 if(!is_finite($target)||$target<4||$target>90||count($shots)<2||count($shots)>8)return [];
 $seen=[];$valid=[];
 foreach($shots as $s){
  $id=(int)($s['resource']??0);$type=$s['type']??'';$path=$s['path']??null;
  if(!$id||isset($seen[$id])||!is_string($path)||!is_file($path)||!in_array($type,['video','image'],true))return [];
  $hash=hash_file('sha256',$path);if(!$hash||isset($seen[$hash]))return [];
  $seen[$id]=$seen[$hash]=true;
  $available=$type==='image'?4.0:(float)($s['duration']??0)-.12;
  if(!is_finite($available)||$available<1.5)return [];
  $s['available']=min(8.0,$available);$valid[]=$s;
 }
 $totalFrames=(int)floor(min(60.0,$target)*30);
 $availableFrames=array_map(static fn($s)=>(int)floor($s['available']*30),$valid);
 $frames=array_map(static fn($n)=>min($n,(int)floor($totalFrames/count($valid))),$availableFrames);
 $remaining=min($totalFrames,array_sum($availableFrames))-array_sum($frames);
 foreach($frames as $i=>&$n){$extra=min($remaining,$availableFrames[$i]-$n);$n+=$extra;$remaining-=$extra;}unset($n);
 if(min($frames)<45||array_sum($frames)<120)return [];
 foreach($valid as $i=>&$s){$s['seconds']=$frames[$i]/30;$s['start']=$s['type']==='video'?max(0,floor(((float)$s['duration']-$s['seconds'])*.35*30)/30):0.0;unset($s['available']);}unset($s);
 return $valid;
}
function proposal_montage_render(string $ffmpeg,array $shots,?string $audio,string $output,int $w,int $h,bool $preserveSourceAudio=true):float {
 if(count($shots)<2||count($shots)>8||$w<320||$h<320||$w>1920||$h>1920||$w%2||$h%2)throw new InvalidArgumentException('Montaje no válido.');
 $args=[];$filters=[];$labels=[];$seconds=0.0;$audioLabels=[];$hasSourceAudio=$preserveSourceAudio&&(bool)array_filter($shots,static fn($s)=>$s['type']==='video'&&!empty($s['has_audio']));
 foreach(array_values($shots) as $i=>$s){
  $duration=(float)$s['seconds'];$start=(float)$s['start'];$frames=(int)round($duration*30);
  if(!is_finite($duration)||!is_finite($start)||$start<0||$duration<1.5||$duration>8||!is_file($s['path']))throw new InvalidArgumentException('Plano no válido.');
  $seconds+=$frames/30;
  if($s['type']==='video'){
   if($start+$duration>(float)$s['duration']+.01)throw new InvalidArgumentException('El recorte supera el clip.');
   $args=array_merge($args,['-ss',(string)$start,'-i',$s['path']]);
   $filter="[$i:v]scale=$w:$h:force_original_aspect_ratio=increase:force_divisible_by=2,crop=$w:$h,fps=30,setsar=1,trim=end_frame=$frames,setpts=PTS-STARTPTS,format=yuv420p[v$i]";
  }elseif($s['type']==='image'){
   $args=array_merge($args,['-loop','1','-framerate','30','-t',(string)($duration+.1),'-i',$s['path']]);
   $bw=(int)ceil($w*1.12/2)*2;$bh=(int)ceil($h*1.12/2)*2;$step=round(.08/$frames,8);
   $filter="[$i:v]scale=$bw:$bh:force_original_aspect_ratio=increase:force_divisible_by=2,crop=$bw:$bh,zoompan=z='min(1.08,1+on*$step)':x='iw/2-iw/zoom/2':y='ih/2-ih/zoom/2':d=1:s={$w}x{$h}:fps=30,setsar=1,trim=end_frame=$frames,setpts=PTS-STARTPTS,format=yuv420p[v$i]";
  }else throw new InvalidArgumentException('Formato de plano no válido.');
  $filters[]=$filter;$labels[]="[v$i]";
  if($hasSourceAudio){$gain=$audio?0.9:1.0;if($s['type']==='video'&&!empty($s['has_audio']))$filters[]="[$i:a:0]aresample=48000,aformat=sample_fmts=fltp:channel_layouts=stereo,asetpts=PTS-STARTPTS,apad,atrim=duration=$duration,volume={$gain}[sa$i]";else $filters[]="anullsrc=r=48000:cl=stereo,atrim=duration=$duration,asetpts=PTS-STARTPTS[sa$i]";$audioLabels[]="[sa$i]";}
 }
 $filters[]=implode('',$labels).'concat=n='.count($shots).':v=1:a=0[v]';
 $map=['-map','[v]'];
 if($hasSourceAudio)$filters[]=implode('',$audioLabels).'concat=n='.count($shots).':v=0:a=1[source_audio]';
 if($audio){$i=count($shots);$args=array_merge($args,['-stream_loop','-1','-i',$audio]);$fade=max(0,$seconds-.5);$filters[]="[$i:a]aformat=sample_rates=48000:channel_layouts=stereo,atrim=duration=$seconds,afade=t=in:d=0.25,afade=t=out:st=$fade:d=0.5,asetpts=PTS-STARTPTS".($hasSourceAudio?',volume=0.18':'').'[bed]';if($hasSourceAudio)$filters[]='[source_audio][bed]amix=inputs=2:duration=first:normalize=0,alimiter=limit=0.95[a]';else $filters[]='[bed]anull[a]';}
 elseif($hasSourceAudio)$filters[]='[source_audio]anull[a]';
 if($audio||$hasSourceAudio)$map=array_merge($map,['-map','[a]','-c:a','aac','-b:a','192k']);
 media_ffmpeg($ffmpeg,array_merge($args,['-filter_complex_threads','1','-filter_complex',implode(';',$filters)],$map,['-t',(string)$seconds,'-r','30','-c:v','libx264','-threads','2','-preset','veryfast','-crf','18','-pix_fmt','yuv420p','-movflags','+faststart',$output]),min(600,(int)ceil(60+$seconds*8)));
 return $seconds;
}
