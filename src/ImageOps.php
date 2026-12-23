<?php
declare(strict_types=1);

/**
 * Pixel operations that run on the hosting itself with PHP GD.
 * Used directly (retouch, classic upscale, plain-background cut-out) and to
 * composite neural results so that only the requested region changes
 * (inpainting) or the original stays pixel-exact in the centre (outpainting).
 */

function image_ops_load(string $path, int $maxSide = 3000): GdImage {
    $info = @getimagesize($path);
    if (!$info || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > 40000000 || filesize($path) > 50 * 1024 * 1024) throw new InvalidArgumentException('Imagen inválida o demasiado grande');
    $im = @imagecreatefromstring((string)file_get_contents($path));
    if (!$im) throw new InvalidArgumentException('Imagen ilegible');
    imagepalettetotruecolor($im);
    $w = imagesx($im); $h = imagesy($im);
    if (max($w, $h) > $maxSide) {
        $s = $maxSide / max($w, $h);
        $im = imagescale($im, (int)round($w * $s), (int)round($h * $s), IMG_BICUBIC) ?: throw new RuntimeException('No se pudo reducir la imagen');
    }
    return $im;
}

function image_ops_png(GdImage $im, bool $alpha = false): string {
    if ($alpha) { imagealphablending($im, false); imagesavealpha($im, true); }
    ob_start(); imagepng($im, null, 6); return (string)ob_get_clean();
}

function image_ops_jpeg(GdImage $im, int $q = 92): string {
    ob_start(); imagejpeg($im, null, $q); return (string)ob_get_clean();
}

/**
 * Automatic photo retouch as a retoucher would start: per-channel levels with
 * 0.5 % clipping, partial grey-world white balance, gentle vibrance (boosts
 * muted colours more than saturated ones, protects skin) and a light unsharp mask.
 */
function image_auto_retouch(string $path): string {
    $im = image_ops_load($path);
    $w = imagesx($im); $h = imagesy($im);
    $hist = [array_fill(0, 256, 0), array_fill(0, 256, 0), array_fill(0, 256, 0)];
    $step = max(1, (int)floor(sqrt($w * $h / 250000)));
    $n = 0; $sum = [0, 0, 0];
    for ($y = 0; $y < $h; $y += $step) for ($x = 0; $x < $w; $x += $step) {
        $c = imagecolorat($im, $x, $y);
        $r = ($c >> 16) & 255; $g = ($c >> 8) & 255; $b = $c & 255;
        $hist[0][$r]++; $hist[1][$g]++; $hist[2][$b]++; $sum[0] += $r; $sum[1] += $g; $sum[2] += $b; $n++;
    }
    $lut = [];
    $gray = ($sum[0] + $sum[1] + $sum[2]) / (3 * max(1, $n));
    foreach ([0, 1, 2] as $ch) {
        $clip = $n * 0.005; $acc = 0; $lo = 0; $hi = 255;
        for ($i = 0; $i < 256; $i++) { $acc += $hist[$ch][$i]; if ($acc > $clip) { $lo = $i; break; } }
        $acc = 0;
        for ($i = 255; $i >= 0; $i--) { $acc += $hist[$ch][$i]; if ($acc > $clip) { $hi = $i; break; } }
        if ($hi - $lo < 32) { $lo = 0; $hi = 255; } // nearly flat channel: do not stretch noise
        $gain = 1 + 0.5 * (($gray / max(1, $sum[$ch] / max(1, $n))) - 1); // 50 % grey-world
        $gain = max(0.85, min(1.15, $gain));
        for ($i = 0; $i < 256; $i++) $lut[$ch][$i] = (int)max(0, min(255, round(($i - $lo) * 255 / max(1, $hi - $lo) * $gain)));
    }
    $out = imagecreatetruecolor($w, $h);
    for ($y = 0; $y < $h; $y++) for ($x = 0; $x < $w; $x++) {
        $c = imagecolorat($im, $x, $y);
        $r = $lut[0][($c >> 16) & 255]; $g = $lut[1][($c >> 8) & 255]; $b = $lut[2][$c & 255];
        $max = max($r, $g, $b); $min = min($r, $g, $b);
        $sat = $max === 0 ? 0 : ($max - $min) / $max;
        $skin = $r > $g && $g > $b && $r - $b > 30 && $sat < 0.6;
        $amt = $skin ? 0.04 : 0.18 * (1 - $sat);
        $avg = ($r + $g + $b) / 3;
        $r = (int)max(0, min(255, $r + ($r - $avg) * $amt));
        $g = (int)max(0, min(255, $g + ($g - $avg) * $amt));
        $b = (int)max(0, min(255, $b + ($b - $avg) * $amt));
        imagesetpixel($out, $x, $y, ($r << 16) | ($g << 8) | $b);
    }
    imageconvolution($out, [[0, -0.35, 0], [-0.35, 2.4, -0.35], [0, -0.35, 0]], 1, 0);
    return image_ops_jpeg($out, 93);
}

/** Classic (non-neural) 2x enlargement: bicubic + mild sharpening. Labelled as such in the interface. */
function image_classic_upscale(string $path): string {
    $im = image_ops_load($path, 2048);
    $big = imagescale($im, imagesx($im) * 2, imagesy($im) * 2, IMG_BICUBIC);
    if (!$big) throw new RuntimeException('No se pudo ampliar la imagen');
    imageconvolution($big, [[0, -0.25, 0], [-0.25, 2.0, -0.25], [0, -0.25, 0]], 1, 0);
    return image_ops_png($big);
}

/**
 * Cut-out for product shots on a plain background (studio white, paper, colour
 * sweep). Refuses busy backgrounds instead of producing a bad mask.
 */
function image_remove_flat_background(string $path): string {
    $im = image_ops_load($path, 1600);
    $w = imagesx($im); $h = imagesy($im);
    $border = [];
    for ($x = 0; $x < $w; $x += max(1, intdiv($w, 60))) { $border[] = imagecolorat($im, $x, 0); $border[] = imagecolorat($im, $x, $h - 1); }
    for ($y = 0; $y < $h; $y += max(1, intdiv($h, 60))) { $border[] = imagecolorat($im, 0, $y); $border[] = imagecolorat($im, $w - 1, $y); }
    $mean = [0, 0, 0];
    foreach ($border as $c) { $mean[0] += ($c >> 16) & 255; $mean[1] += ($c >> 8) & 255; $mean[2] += $c & 255; }
    $mean = array_map(fn($v) => $v / count($border), $mean);
    $dev = 0;
    foreach ($border as $c) $dev += abs((($c >> 16) & 255) - $mean[0]) + abs((($c >> 8) & 255) - $mean[1]) + abs(($c & 255) - $mean[2]);
    if ($dev / count($border) > 36) throw new RuntimeException('El fondo no es liso. Para fotos con fondo complejo activa el worker de imagen (IS-Net).');
    $tol = 48;
    $dist = static fn(int $c) => abs((($c >> 16) & 255) - $mean[0]) + abs((($c >> 8) & 255) - $mean[1]) + abs(($c & 255) - $mean[2]);
    // Flood fill from every border pixel through pixels close to the background colour.
    $bg = array_fill(0, $w * $h, false);
    $stack = [];
    for ($x = 0; $x < $w; $x++) { $stack[] = $x; $stack[] = ($h - 1) * $w + $x; }
    for ($y = 0; $y < $h; $y++) { $stack[] = $y * $w; $stack[] = $y * $w + $w - 1; }
    while ($stack) {
        $i = array_pop($stack);
        if ($bg[$i]) continue;
        $x = $i % $w; $y = intdiv($i, $w);
        if ($dist(imagecolorat($im, $x, $y)) > $tol) continue;
        $bg[$i] = true;
        if ($x > 0) $stack[] = $i - 1;
        if ($x < $w - 1) $stack[] = $i + 1;
        if ($y > 0) $stack[] = $i - $w;
        if ($y < $h - 1) $stack[] = $i + $w;
    }
    $kept = $w * $h - count(array_filter($bg));
    if ($kept < $w * $h * 0.03) throw new RuntimeException('No se ha encontrado ningún sujeto delante del fondo');
    $out = imagecreatetruecolor($w, $h);
    imagealphablending($out, false); imagesavealpha($out, true);
    for ($y = 0; $y < $h; $y++) for ($x = 0; $x < $w; $x++) {
        $i = $y * $w + $x; $c = imagecolorat($im, $x, $y);
        if ($bg[$i]) { imagesetpixel($out, $x, $y, 0x7F000000); continue; }
        // Soft edge: pixels next to the background get partial transparency proportional to similarity.
        $edge = ($x > 0 && $bg[$i - 1]) || ($x < $w - 1 && $bg[$i + 1]) || ($y > 0 && $bg[$i - $w]) || ($y < $h - 1 && $bg[$i + $w]);
        $a = $edge ? (int)max(0, min(100, 127 * (1 - $dist($c) / ($tol * 2.2)))) : 0;
        imagesetpixel($out, $x, $y, ($a << 24) | ($c & 0xFFFFFF));
    }
    return image_ops_png($out, true);
}

/** Blend the neural edit into the original only where the (feathered) mask is white. */
function image_composite_inpaint(string $srcPath, string $edited, string $maskPath): string {
    $src = image_ops_load($srcPath);
    $w = imagesx($src); $h = imagesy($src);
    $res = @imagecreatefromstring($edited) ?: throw new RuntimeException('Resultado ilegible');
    $res = imagescale($res, $w, $h, IMG_BICUBIC);
    $mask = @imagecreatefromstring((string)file_get_contents($maskPath)) ?: throw new RuntimeException('Máscara ilegible');
    $m = imagescale($mask, $w, $h, IMG_BILINEAR_FIXED);
    imagefilter($m, IMG_FILTER_GRAYSCALE);
    for ($i = 0; $i < 4; $i++) imagefilter($m, IMG_FILTER_GAUSSIAN_BLUR); // feather the brush edge
    [$x0, $y0, $x1, $y1] = [$w, $h, -1, -1];
    $step = 4;
    for ($y = 0; $y < $h; $y += $step) for ($x = 0; $x < $w; $x += $step) if ((imagecolorat($m, $x, $y) & 255) > 8) { $x0 = min($x0, $x); $y0 = min($y0, $y); $x1 = max($x1, $x); $y1 = max($y1, $y); }
    if ($x1 < 0) throw new InvalidArgumentException('La máscara está vacía');
    $x0 = max(0, $x0 - $step * 4); $y0 = max(0, $y0 - $step * 4); $x1 = min($w - 1, $x1 + $step * 4); $y1 = min($h - 1, $y1 + $step * 4);
    for ($y = $y0; $y <= $y1; $y++) for ($x = $x0; $x <= $x1; $x++) {
        $a = (imagecolorat($m, $x, $y) & 255) / 255;
        if ($a < 0.01) continue;
        $o = imagecolorat($src, $x, $y); $e = imagecolorat($res, $x, $y);
        $r = (int)round((($o >> 16) & 255) * (1 - $a) + (($e >> 16) & 255) * $a);
        $g = (int)round((($o >> 8) & 255) * (1 - $a) + (($e >> 8) & 255) * $a);
        $b = (int)round(($o & 255) * (1 - $a) + ($e & 255) * $a);
        imagesetpixel($src, $x, $y, ($r << 16) | ($g << 8) | $b);
    }
    return image_ops_jpeg($src, 93);
}

/** Geometry of the original inside the outpainted frame (contain, centred). */
function image_outpaint_geometry(int $sw, int $sh, array $target): array {
    [$tw, $th] = $target;
    $s = min($tw / $sw, $th / $sh) * 0.999;
    $dw = (int)floor($sw * $s); $dh = (int)floor($sh * $s);
    return [intdiv($tw - $dw, 2), intdiv($th - $dh, 2), $dw, $dh];
}

/** Input for the model: original centred, borders pre-filled with a blurred stretch of it. */
function image_outpaint_canvas(string $srcPath, array $target): string {
    $src = image_ops_load($srcPath);
    [$tw, $th] = $target;
    $c = imagecreatetruecolor($tw, $th);
    imagecopyresampled($c, $src, 0, 0, 0, 0, $tw, $th, imagesx($src), imagesy($src));
    $small = imagescale($c, max(8, intdiv($tw, 16)), max(8, intdiv($th, 16)));
    imagecopyresampled($c, $small, 0, 0, 0, 0, $tw, $th, imagesx($small), imagesy($small));
    [$x, $y, $dw, $dh] = image_outpaint_geometry(imagesx($src), imagesy($src), $target);
    imagecopyresampled($c, $src, $x, $y, 0, 0, $dw, $dh, imagesx($src), imagesy($src));
    $s = min(1, 512 / max($tw, $th));
    $out = imagescale($c, max(64, (int)round($tw * $s)), max(64, (int)round($th * $s)), IMG_BICUBIC);
    return image_ops_png($out);
}

/** Keep the original pixels in the centre and blend a 24 px seam into the generated surroundings. */
function image_composite_outpaint(string $srcPath, string $generated, array $target): string {
    $src = image_ops_load($srcPath);
    [$tw, $th] = $target;
    $gen = @imagecreatefromstring($generated) ?: throw new RuntimeException('Resultado ilegible');
    $out = imagescale($gen, $tw, $th, IMG_BICUBIC);
    [$x, $y, $dw, $dh] = image_outpaint_geometry(imagesx($src), imagesy($src), $target);
    $inner = imagescale($src, $dw, $dh, IMG_BICUBIC);
    $seam = max(1, min(24, intdiv(min($dw, $dh), 10)));
    for ($j = 0; $j < $dh; $j++) for ($i = 0; $i < $dw; $i++) {
        $d = min($i, $j, $dw - 1 - $i, $dh - 1 - $j);
        $o = imagecolorat($inner, $i, $j);
        if ($d >= $seam) { imagesetpixel($out, $x + $i, $y + $j, $o); continue; }
        $a = ($d + 1) / ($seam + 1);
        $g = imagecolorat($out, $x + $i, $y + $j);
        $r = (int)round((($o >> 16) & 255) * $a + (($g >> 16) & 255) * (1 - $a));
        $gg = (int)round((($o >> 8) & 255) * $a + (($g >> 8) & 255) * (1 - $a));
        $b = (int)round(($o & 255) * $a + ($g & 255) * (1 - $a));
        imagesetpixel($out, $x + $i, $y + $j, ($r << 16) | ($gg << 8) | $b);
    }
    return image_ops_jpeg($out, 93);
}

/** Detail-aware cover crop for new automatic image slots. This is a pixel
 * heuristic, not semantic subject detection. Flat images stay centred. */
function image_auto_focus(string $path, float $frameW, float $frameH): array {
    $center = ['focusX'=>0.5,'focusY'=>0.5];
    if ($frameW <= 0 || $frameH <= 0) return $center;
    $info = @getimagesize($path);
    if (!$info || $info[0] < 2 || $info[1] < 2 || $info[0]*$info[1] > 16000000 || filesize($path)>25*1024*1024) return $center;
    $ratio = $info[0]/$info[1]; $target = $frameW/$frameH;
    if (abs(log($ratio/$target)) < 0.1) return $center;
    $src = @imagecreatefromstring((string)file_get_contents($path));
    if (!$src) return $center;
    $w=max(2,(int)round(96*min(1,$ratio))); $h=max(2,(int)round(96*min(1,1/$ratio)));
    $im=imagecreatetruecolor($w,$h);
    imagefill($im,0,0,imagecolorallocate($im,128,128,128));
    imagecopyresampled($im,$src,0,0,0,0,$w,$h,imagesx($src),imagesy($src));
    imagedestroy($src);
    $l=[];
    for($y=0;$y<$h;$y++)for($x=0;$x<$w;$x++){
        $v=imagecolorat($im,$x,$y);
        $l[$y][$x]=0.2126*(($v>>16)&255)+0.7152*(($v>>8)&255)+0.0722*($v&255);
    }
    imagedestroy($im);
    $horizontal=$ratio>$target;
    $n=$horizontal?$w:$h;
    $window=max(1,min($n-1,(int)round($n*min($target/$ratio,$ratio/$target))));
    $weights=array_fill(0,$n,0.0);
    for($y=1;$y<$h;$y++)for($x=1;$x<$w;$x++){
        $e=abs($l[$y][$x]-$l[$y][$x-1])+abs($l[$y][$x]-$l[$y-1][$x]);
        $weights[$horizontal?$x:$y]+=min(80.0,$e);
    }
    $total=array_sum($weights);
    if($total < $w*$h*0.5) return $center;
    $best=-INF;$bestAt=($n-$window)/2;
    for($i=0;$i<=$n-$window;$i++){
        $focus=$i/($n-$window);
        $score=array_sum(array_slice($weights,$i,$window))/$total-0.12*abs($focus-0.5);
        if($score>$best+1e-8 || (abs($score-$best)<1e-8&&abs($focus-0.5)<abs($bestAt/($n-$window)-0.5))){
            $best=$score;$bestAt=$i;
        }
    }
    $focus=round($bestAt/($n-$window),3);
    return $horizontal?['focusX'=>$focus,'focusY'=>0.5]:['focusX'=>0.5,'focusY'=>$focus];
}


/** Technical evidence only, not a claim of artistic quality. Record the actual
 * pixels and target crop without additional inference or a paid retry. */
function image_ops_generated_review(string $bytes,int $targetW=0,int $targetH=0):array {
 $info=@getimagesizefromstring($bytes);
 if(!$info||$info[0]*$info[1]>40000000)return ['status'=>'unavailable'];
 $im=@imagecreatefromstring($bytes);if(!$im)return ['status'=>'unavailable'];
 $sample=imagecreatetruecolor(48,48);
 imagecopyresampled($sample,$im,0,0,0,0,48,48,imagesx($im),imagesy($im));imagedestroy($im);
 $sum=[0,0,0];$sq=[0,0,0];$dark=0;$bright=0;$n=48*48;
 for($y=0;$y<48;$y++)for($x=0;$x<48;$x++){
  $p=imagecolorat($sample,$x,$y);$rgb=[($p>>16)&255,($p>>8)&255,$p&255];
  foreach($rgb as $i=>$v){$sum[$i]+=$v;$sq[$i]+=$v*$v;}
  $lum=.2126*$rgb[0]+.7152*$rgb[1]+.0722*$rgb[2];if($lum<8)$dark++;if($lum>247)$bright++;
 }
 imagedestroy($sample);$spread=0.;
 foreach($sum as $i=>$v)$spread=max($spread,sqrt(max(0,$sq[$i]/$n-($v/$n)**2)));
 $crop=$targetW>0&&$targetH>0?1-min(($info[0]/$info[1])/($targetW/$targetH),($targetW/$targetH)/($info[0]/$info[1])):null;
 $issues=[];
 if($spread<1.5)$issues[]='Imagen casi uniforme: comprobar si falta el sujeto.';
 if($bright/$n>.85||$dark/$n>.85)$issues[]='Amplia zona muy clara u oscura: comprobar si es intencional.';
 if($crop!==null&&$crop>.20)$issues[]='El recorte al formato final puede ocultar parte de la composición.';
 return ['status'=>'measured','width'=>$info[0],'height'=>$info[1],'channel_spread'=>round($spread,2),'dark_fraction'=>round($dark/$n,3),'bright_fraction'=>round($bright/$n,3),'crop_fraction'=>$crop===null?null:round($crop,3),'review_warnings'=>$issues,'assessment'=>'technical_only'];
}
