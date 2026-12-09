<?php
declare(strict_types=1);
require_once __DIR__.'/ImageEngine.php';
require_once __DIR__.'/MediaTools.php';
/** Animated illustration, not a neural video. Existing image routing enforces quota and spend policy. */
function reel_motion_clip(string $ffmpeg,string $image,string $out,float $seconds,string $color,string $text):void {
 if(!is_file($image)||!getimagesize($image)||$seconds<1||$seconds>30)throw new InvalidArgumentException('Imagen o duración inválida');
 if(!preg_match('/^#[0-9a-f]{6}$/iD',$color))$color='#233c35';
 $file=tempnam(sys_get_temp_dir(),'reel-caption-');if($file===false)throw new RuntimeException('Temporal no disponible');
 try {
  $lines=wordwrap($text,30,"\n",false);file_put_contents($file,$lines);
  $filter="scale=1440:2560:force_original_aspect_ratio=increase,crop=1440:2560,zoompan=z='min(1.12,1+on*0.00025)':x='iw/2-iw/zoom/2':y='ih/2-ih/zoom/2':d=".(int)ceil($seconds*25).":s=720x1280:fps=25,drawbox=x=0:y=850:w=720:h=330:color=0x".substr($color,1)."@0.95:t=fill,drawtext=fontfile=".media_font_file().":fontsize=32:fontcolor=white:textfile=$file:expansion=none:line_spacing=8:x=(w-text_w)/2:y=900";
  media_ffmpeg($ffmpeg,['-i',$image,'-t',(string)$seconds,'-vf',$filter,'-an','-c:v','libx264','-threads','2','-pix_fmt','yuv420p',$out]);
 }finally{@unlink($file);}
}
function reel_motion_image(PDO $db,array $config,int $tenant,int $brand,int $run,int $index,array $scene,array $kit):string {
 $q=$db->prepare('SELECT id FROM users WHERE tenant_id=? ORDER BY id LIMIT 1');$q->execute([$tenant]);$user=$q->fetchColumn();if(!$user)throw new RuntimeException('Cliente sin usuario');
 $prompt='Vertical editorial illustration, no letters or logos. Brand palette '.implode(',',$kit['colors']).'. Visual concept: '.(string)($scene['visual']??$scene['on_screen_text']??$scene['narration']??'');
 $id=image_job_enqueue($db,$config,$tenant,$brand,(int)$user,['operation'=>'generate','prompt'=>mb_substr($prompt,0,1900),'width'=>720,'height'=>1280,'idem'=>'reel:'.$run.':'.$index]);
 $q=$db->prepare("UPDATE image_jobs SET status='running',attempts=attempts+1,lease_until=UTC_TIMESTAMP()+INTERVAL 5 MINUTE WHERE id=? AND tenant_id=? AND status='queued' AND next_at<=UTC_TIMESTAMP()");$q->execute([$id,$tenant]);if($q->rowCount()===1)image_job_run($db,$config,$id);
 $job=image_job_view($db,$tenant,$id);if(($job['status']??'')!=='completed'||empty($job['resource']))throw new RuntimeException('Imagen de escena '.($index+1).': '.($job['error']??$job['status']??'pendiente'));
 return image_resource_path($db,$tenant,$brand,$job['resource']);
}
