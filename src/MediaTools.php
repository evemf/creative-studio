<?php
declare(strict_types=1);
function media_ffmpeg(string $binary,array $args,int $timeout=120):void {
 if(!is_file($binary)||!is_executable($binary)||!function_exists('proc_open'))throw new RuntimeException('FFmpeg no disponible');
 $p=proc_open(array_merge([$binary,'-nostdin','-hide_banner','-loglevel','error','-y'],$args),[0=>['file','/dev/null','r'],1=>['file','/dev/null','w'],2=>['file','/dev/null','w']],$pipes);
 if(!is_resource($p))throw new RuntimeException('Error de conversión multimedia');
 $deadline=hrtime(true)/1e9+max(10,min(900,$timeout)); // monotonic: wall-clock jumps (NTP, WSL) must not kill a render
 do{$status=proc_get_status($p);if(!$status['running'])break;if(hrtime(true)/1e9>$deadline){proc_terminate($p,9);proc_close($p);throw new RuntimeException('Tiempo máximo de conversión superado');}usleep(100000);}while(true);
 $exit=$status['exitcode'];$closed=proc_close($p);if(($exit>=0?$exit:$closed)!==0)throw new RuntimeException('Error de conversión multimedia');
}
/** Bundled OFL font for drawtext: avoids fontconfig scans and keeps renders identical across hosts. */
function media_font_file(string $family='modern',int $weight=600):string {
 $f=dirname(__DIR__)."/fonts/$family-$weight.ttf";
 if(!is_file($f)||!preg_match('#^[A-Za-z0-9_./-]+$#D',$f))throw new RuntimeException('Tipografía de render no disponible');
 return $f;
}
function media_convert_mp4(string $binary,string $input,string $output,string $aspect='9:16'):void {
 [$w,$h]=match($aspect){'9:16'=>[1080,1920],'4:5'=>[1080,1350],'1:1'=>[1080,1080],'16:9'=>[1920,1080],default=>throw new InvalidArgumentException('Proporción no válida')};
 if(!is_file($input)||filesize($input)>52428800)throw new InvalidArgumentException('Archivo inválido');
 media_ffmpeg($binary,['-i',$input,'-t','180','-map','0:v:0','-map','0:a:0?','-vf',"scale=$w:$h:force_original_aspect_ratio=decrease:force_divisible_by=2,pad=$w:$h:(ow-iw)/2:(oh-ih)/2,setsar=1",'-r','30','-c:v','libx264','-preset','veryfast','-pix_fmt','yuv420p','-c:a','aac','-movflags','+faststart',$output]);
}
/** Every stream with its type and codec plus container duration; for measured quality checks. */
function media_streams(string $ffprobe,string $path,bool $requireDuration=true):array {
 if(!is_file($ffprobe)||!is_executable($ffprobe)||!is_file($path))throw new RuntimeException('ffprobe no disponible');
 $p=proc_open([$ffprobe,'-v','error','-protocol_whitelist','file,pipe','-show_entries','stream=codec_type,codec_name,width,height,sample_rate,channels:format=duration,format_name','-of','json',$path],[0=>['file','/dev/null','r'],1=>['pipe','w'],2=>['file','/dev/null','w']],$pipes);
 if(!is_resource($p))throw new RuntimeException('ffprobe no disponible');
 stream_set_blocking($pipes[1],false);$out='';$deadline=hrtime(true)/1e9+30;$exit=-1;
 try{
  do{
   $chunk=fread($pipes[1],8192);if($chunk===false)throw new RuntimeException('Error leyendo multimedia');$out.=$chunk;
   if(strlen($out)>262144||hrtime(true)/1e9>$deadline)throw new RuntimeException('Límite de análisis multimedia superado');
   $status=proc_get_status($p);if(!$status['running']){$exit=$status['exitcode'];$out.=(string)stream_get_contents($pipes[1],262145-strlen($out));break;}
   if($chunk==='')usleep(20000);
  }while(true);
 }catch(Throwable $e){proc_terminate($p,9);throw $e;}
 finally{fclose($pipes[1]);$closed=proc_close($p);}
 if(($exit>=0?$exit:$closed)!==0||strlen($out)>262144)throw new RuntimeException('Archivo multimedia no válido');
 $j=json_decode($out,true);if(!is_array($j)||($requireDuration&&!is_numeric($j['format']['duration']??null)))throw new RuntimeException('Archivo multimedia no válido');
 $r=['duration'=>is_numeric($j['format']['duration']??null)?(float)$j['format']['duration']:NAN,'format'=>(string)($j['format']['format_name']??''),'video'=>null,'audio'=>null];
 foreach($j['streams']??[] as $s){$t=$s['codec_type']??'';if($t==='video'&&!$r['video'])$r['video']=['codec'=>(string)($s['codec_name']??''),'width'=>(int)($s['width']??0),'height'=>(int)($s['height']??0)];elseif($t==='audio'&&!$r['audio'])$r['audio']=['codec'=>(string)($s['codec_name']??''),'sample_rate'=>(int)($s['sample_rate']??0),'channels'=>(int)($s['channels']??0)];}
 return $r;
}
