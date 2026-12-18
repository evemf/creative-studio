<?php
declare(strict_types=1);
/**
 * The brand's real uploaded mark on a finished composition, without distortion and without a backing box.
 * It goes only where it does not collide with the composition's text and where it stays legible on the
 * actual pixels; otherwise it is left out (the caption and signature still carry the brand).
 */

/** Average colour of a zone given in page fractions. */
function library_zone_rgb(GdImage $im, float $fx, float $fy, float $fw, float $fh): array {
    $w = imagesx($im); $h = imagesy($im); $t = [0, 0, 0]; $n = 0;
    for ($i = 0; $i < 6; $i++) for ($j = 0; $j < 6; $j++) {
        $c = imagecolorsforindex($im, imagecolorat($im, max(0, min($w - 1, (int)(($fx + ($i + .5) * $fw / 6) * $w))), max(0, min($h - 1, (int)(($fy + ($j + .5) * $fh / 6) * $h)))));
        $t[0] += $c['red']; $t[1] += $c['green']; $t[2] += $c['blue']; $n++;
    }
    return array_map(static fn($v) => $v / $n, $t);
}
/** How a logo file looks: an opaque uniform backdrop (e.g. a JPEG on white) or transparent, and its ink luminance. */
function library_logo_look(string $file): ?array {
    $im = @imagecreatefromstring((string)file_get_contents($file)); if (!$im) return null;
    $w = imagesx($im); $h = imagesy($im); $edge = []; $alpha = 0; $ink = 0.0; $inkN = 0;
    foreach ([[0, 0], [$w - 1, 0], [0, $h - 1], [$w - 1, $h - 1], [(int)($w / 2), 0], [(int)($w / 2), $h - 1], [0, (int)($h / 2)], [$w - 1, (int)($h / 2)]] as [$x, $y]) { $c = imagecolorsforindex($im, imagecolorat($im, $x, $y)); $edge[] = $c; $alpha += $c['alpha']; }
    $backdrop = null;
    if ($alpha / count($edge) < 20) {
        $avg = [array_sum(array_column($edge, 'red')) / 8, array_sum(array_column($edge, 'green')) / 8, array_sum(array_column($edge, 'blue')) / 8];
        $spread = 0; foreach ($edge as $c) $spread = max($spread, abs($c['red'] - $avg[0]) + abs($c['green'] - $avg[1]) + abs($c['blue'] - $avg[2]));
        if ($spread < 60) $backdrop = $avg;
    }
    for ($i = 0; $i < 24; $i++) for ($j = 0; $j < 24; $j++) {
        $c = imagecolorsforindex($im, imagecolorat($im, (int)(($i + .5) * $w / 24), (int)(($j + .5) * $h / 24)));
        if ($c['alpha'] > 100) continue;
        if ($backdrop && abs($c['red'] - $backdrop[0]) + abs($c['green'] - $backdrop[1]) + abs($c['blue'] - $backdrop[2]) < 45) continue;
        $ink += (.2126 * $c['red'] + .7152 * $c['green'] + .0722 * $c['blue']) / 255; $inkN++;
    }
    imagedestroy($im);
    return ['backdrop' => $backdrop, 'ink' => $inkN ? $ink / $inkN : .5];
}
/** Luminance samples of a zone (page fractions): a mean hides the bright patch behind a pale mark. */
function library_zone_lums(GdImage $im, float $fx, float $fy, float $fw, float $fh): array {
    $w = imagesx($im); $h = imagesy($im); $out = [];
    for ($i = 0; $i < 8; $i++) for ($j = 0; $j < 8; $j++) { $c = imagecolorsforindex($im, imagecolorat($im, max(0, min($w - 1, (int)(($fx + ($i + .5) * $fw / 8) * $w))), max(0, min($h - 1, (int)(($fy + ($j + .5) * $fh / 8) * $h))))); $out[] = (.2126 * $c['red'] + .7152 * $c['green'] + .0722 * $c['blue']) / 255; }
    return $out;
}
function library_logo_fits(array $look, array $zone, array $lums = []): bool {
    if ($look['backdrop']) return abs($zone[0] - $look['backdrop'][0]) + abs($zone[1] - $look['backdrop'][1]) + abs($zone[2] - $look['backdrop'][2]) < 54;
    $lums = $lums ?: [(.2126 * $zone[0] + .7152 * $zone[1] + .0722 * $zone[2]) / 255];
    $ok = 0; foreach ($lums as $l) { $hi = max($l, $look['ink']) + .05; $lo = min($l, $look['ink']) + .05; if ($hi / $lo >= 2.2) $ok++; }
    return $ok / count($lums) >= .9;
}

/** Corner candidates (x, y) for a logo of lw×lh, skipping the bands where the layout puts its text. */
function production_brand_mark_slots(int $w,int $h,int $lw,int $lh,int $pad,string $layout):array {
 $vertical=$h>$w*1.5;$left=(int)round($w*.065);$right=$w-$left-$lw-2*$pad;
 // 9:16 keeps clear of the platform's own top bar and bottom controls.
 $top=$vertical?(int)round($h*.12):(int)round($h*.055);$bottom=(int)round($h*($vertical?.73:.84))-$lh-2*$pad;
 return match($layout){
  'upper','poster'=>[[$left,$bottom],[$right,$bottom]],
  'lower','label','paper'=>[[$left,$top],[$right,$top]],
  default=>[[$left,$top],[$right,$top],[$left,$bottom],[$right,$bottom]],
 };
}

/**
 * Transparent canvas with the mark placed, or null when no candidate position keeps it legible.
 * @param GdImage|list<GdImage>|null $backgrounds the composition (or video frames) the mark will sit on
 */
function production_brand_mark_canvas(string $path,int $w,int $h,string $layout,GdImage|array|null $backgrounds=null):?GdImage {
 if($w<320||$h<320||$w*$h>12000000)throw new InvalidArgumentException('Dimensiones de composición no válidas');
 if($layout==='meme')return null; // captions fill top and bottom: the brand signs in the post text instead
 $info=@getimagesize($path);if(!$info||$info[0]*$info[1]>12000000)throw new RuntimeException('Logo inválido');
 $look=library_logo_look($path);if(!$look)throw new RuntimeException('No se pudo leer el logo de la marca');
 $scale=min($w*.17/$info[0],$h*.075/$info[1]);$lw=max(1,(int)round($info[0]*$scale));$lh=max(1,(int)round($info[1]*$scale));
 $pad=max(8,(int)round($w*.012));$frames=$backgrounds===null?[]:(is_array($backgrounds)?$backgrounds:[$backgrounds]);
 $chosen=null;
 foreach(production_brand_mark_slots($w,$h,$lw,$lh,$pad,$layout) as [$x,$y]){
  $fits=true;
  foreach($frames as $f){
   $fx=($x+$pad)/$w;$fy=($y+$pad)/$h;$fw=$lw/$w;$fh=$lh/$h;
   if(!library_logo_fits($look,library_zone_rgb($f,$fx,$fy,$fw,$fh),$look['backdrop']?[]:library_zone_lums($f,$fx,$fy,$fw,$fh))){$fits=false;break;}
  }
  if($fits){$chosen=[$x,$y];break;}
 }
 if($chosen===null)return null;
 $logo=match($info['mime']){'image/png'=>@imagecreatefrompng($path),'image/jpeg'=>@imagecreatefromjpeg($path),default=>false};
 if(!$logo)throw new RuntimeException('No se pudo leer el logo de la marca');
 $canvas=imagecreatetruecolor($w,$h);
 try{
  imagealphablending($canvas,false);imagesavealpha($canvas,true);imagefill($canvas,0,0,imagecolorallocatealpha($canvas,0,0,0,127));
  imagealphablending($canvas,true);imagecopyresampled($canvas,$logo,$chosen[0]+$pad,$chosen[1]+$pad,0,0,$lw,$lh,$info[0],$info[1]);return $canvas;
 }catch(Throwable $e){imagedestroy($canvas);throw $e;}finally{imagedestroy($logo);}
}

/** Stamp the mark when it fits. Returns whether it was applied. */
function production_brand_mark_apply(array $cfg,string $file,string $logo,int $w,int $h,string $layout,bool $video,float $seconds=0):bool {
 $png=$file.'.brand.png';$tmp=$file.'.brand.mp4';$frames=[];$canvas=null;
 try{
  if(!$video){
   $im=imagecreatefromjpeg($file);if(!$im)throw new RuntimeException('No se pudo leer la composición');
   try{
    $canvas=production_brand_mark_canvas($logo,$w,$h,$layout,$im);if(!$canvas)return false;
    imagealphablending($im,true);imagecopy($im,$canvas,0,0,0,0,$w,$h);if(!imagejpeg($im,$file,93))throw new RuntimeException('No se pudo aplicar la marca');
   }finally{imagedestroy($im);}
   return true;
  }
  // A video changes under the mark: it must stay legible on frames across the whole clip.
  foreach([.15,.5,.85] as $k=>$at){$jpg=$file.'.mark'.$k.'.jpg';
   try{media_ffmpeg(production_ffmpeg($cfg),['-ss',sprintf('%.2f',max(0,$seconds*$at)),'-i',$file,'-frames:v','1','-vf','scale='.$w.':'.$h,$jpg],30);if(is_file($jpg)&&($f=@imagecreatefromjpeg($jpg)))$frames[]=$f;}catch(Throwable){}finally{@unlink($jpg);}
  }
  if(!$frames)return false;
  $canvas=production_brand_mark_canvas($logo,$w,$h,$layout,$frames);if(!$canvas)return false;
  if(!imagepng($canvas,$png))throw new RuntimeException('No se pudo preparar la marca');
  media_ffmpeg(production_ffmpeg($cfg),['-i',$file,'-i',$png,'-filter_complex_threads','1','-filter_complex','[0:v][1:v]overlay=0:0[v]','-map','[v]','-map','0:a?','-c:a','copy','-c:v','libx264','-preset','veryfast','-crf','18','-threads','2','-pix_fmt','yuv420p','-movflags','+faststart',$tmp],(int)ceil(60+$seconds*8));
  if(!rename($tmp,$file))throw new RuntimeException('No se pudo aplicar la marca al vídeo');
  return true;
 }finally{if($canvas)imagedestroy($canvas);foreach($frames as $f)imagedestroy($f);@unlink($png);@unlink($tmp);}
}
