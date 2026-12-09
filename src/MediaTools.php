<?php
declare(strict_types=1);
function media_ffmpeg(string $binary,array $args):void {
 if(!is_file($binary)||!is_executable($binary)||!function_exists('proc_open'))throw new RuntimeException('FFmpeg no disponible');
 $p=proc_open(array_merge([$binary,'-nostdin','-hide_banner','-loglevel','error','-y'],$args),[0=>['file','/dev/null','r'],1=>['file','/dev/null','w'],2=>['file','/dev/null','w']],$pipes);
 if(!is_resource($p))throw new RuntimeException('Error de conversión multimedia');
 $deadline=microtime(true)+120;
 do{$status=proc_get_status($p);if(!$status['running'])break;if(microtime(true)>$deadline){proc_terminate($p,9);proc_close($p);throw new RuntimeException('Tiempo máximo de conversión superado');}usleep(100000);}while(true);
 $exit=$status['exitcode'];$closed=proc_close($p);if(($exit>=0?$exit:$closed)!==0)throw new RuntimeException('Error de conversión multimedia');
}
/** Bundled OFL font for drawtext: avoids fontconfig scans and keeps renders identical across hosts. */
function media_font_file(string $family='modern',int $weight=600):string {
 $f=dirname(__DIR__)."/fonts/$family-$weight.ttf";
 if(!is_file($f)||!preg_match('#^[A-Za-z0-9_./-]+$#D',$f))throw new RuntimeException('Tipografía de render no disponible');
 return $f;
}
function media_convert_mp4(string $binary,string $input,string $output):void {
 if(!is_file($input)||filesize($input)>52428800)throw new InvalidArgumentException('Archivo inválido');
 media_ffmpeg($binary,['-i',$input,'-t','180','-map','0:v:0','-map','0:a:0?','-vf','scale=1080:1920:force_original_aspect_ratio=decrease:force_divisible_by=2,pad=1080:1920:(ow-iw)/2:(oh-ih)/2,setsar=1','-r','30','-c:v','libx264','-preset','veryfast','-pix_fmt','yuv420p','-c:a','aac','-movflags','+faststart',$output]);
}
