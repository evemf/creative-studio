<?php
declare(strict_types=1);
/** Apply the real uploaded mark, without distorting its aspect ratio. */
function production_brand_mark_canvas(string $path,int $w,int $h,string $layout):GdImage {
 if($w<320||$h<320||$w*$h>12000000)throw new InvalidArgumentException('Dimensiones de composición no válidas');
 $info=@getimagesize($path);if(!$info||$info[0]*$info[1]>12000000)throw new RuntimeException('Logo inválido');
 $logo=match($info['mime']){'image/png'=>@imagecreatefrompng($path),'image/jpeg'=>@imagecreatefromjpeg($path),default=>false};
 if(!$logo)throw new RuntimeException('No se pudo leer el logo de la marca');
 $canvas=imagecreatetruecolor($w,$h);
 try{
  imagealphablending($canvas,false);imagesavealpha($canvas,true);imagefill($canvas,0,0,imagecolorallocatealpha($canvas,0,0,0,127));
  $scale=min($w*.17/$info[0],$h*.075/$info[1]);$lw=max(1,(int)round($info[0]*$scale));$lh=max(1,(int)round($info[1]*$scale));
  $vertical=$h>$w*1.5;$pad=max(8,(int)round($w*.012));$x=(int)round($w*.065);$y=$vertical?(int)round($h*.12):(int)round($h*.055);
  if(in_array($layout,['upper','poster'],true))$y=(int)round($h*($vertical?.73:.84))-$lh-2*$pad;
  imagefilledrectangle($canvas,$x,$y,$x+$lw+2*$pad,$y+$lh+2*$pad,imagecolorallocatealpha($canvas,255,255,255,8));
  imagealphablending($canvas,true);imagecopyresampled($canvas,$logo,$x+$pad,$y+$pad,0,0,$lw,$lh,$info[0],$info[1]);return $canvas;
 }catch(Throwable $e){imagedestroy($canvas);throw $e;}finally{imagedestroy($logo);}
}
function production_brand_mark_apply(array $cfg,string $file,string $logo,int $w,int $h,string $layout,bool $video,float $seconds=0):void {
 $canvas=production_brand_mark_canvas($logo,$w,$h,$layout);$png=$file.'.brand.png';$tmp=$file.'.brand.mp4';
 try{
  if(!$video){
   $im=imagecreatefromjpeg($file);if(!$im)throw new RuntimeException('No se pudo leer la composición');
   try{imagealphablending($im,true);imagecopy($im,$canvas,0,0,0,0,$w,$h);if(!imagejpeg($im,$file,93))throw new RuntimeException('No se pudo aplicar la marca');}finally{imagedestroy($im);}
  }else{
   if(!imagepng($canvas,$png))throw new RuntimeException('No se pudo preparar la marca');
   media_ffmpeg(production_ffmpeg($cfg),['-i',$file,'-i',$png,'-filter_complex_threads','1','-filter_complex','[0:v][1:v]overlay=0:0[v]','-map','[v]','-map','0:a?','-c:a','copy','-c:v','libx264','-preset','veryfast','-crf','18','-threads','2','-pix_fmt','yuv420p','-movflags','+faststart',$tmp],(int)ceil(60+$seconds*8));
   if(!rename($tmp,$file))throw new RuntimeException('No se pudo aplicar la marca al vídeo');
  }
 }finally{imagedestroy($canvas);@unlink($png);@unlink($tmp);}
}
