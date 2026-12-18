<?php
declare(strict_types=1);
// Synthetic video fixtures for motion-analysis tests (GD + FFmpeg, no network, no GPU).
/** Textured backdrop (random shapes) larger than the frame, so the camera can move over it. */
function motion_fixture_texture(int $seed, int $W, int $H): GdImage {
 mt_srand($seed); $im = imagecreatetruecolor(2 * $W, 2 * $H);
 imagefill($im, 0, 0, imagecolorallocate($im, 120, 110, 100));
 for ($i = 0; $i < 900; $i++) {
  $c = imagecolorallocate($im, mt_rand(20, 235), mt_rand(20, 235), mt_rand(20, 235)); $x = mt_rand(0, 2 * $W); $y = mt_rand(0, 2 * $H); $s = mt_rand(6, 40);
  mt_rand(0, 1) ? imagefilledellipse($im, $x, $y, $s, (int)($s * 0.7), $c) : imagefilledrectangle($im, $x, $y, $x + $s, $y + (int)($s / 2), $c);
 }
 return $im;
}
/** Synthetic clip with known ground truth. $cam(t) => [zoom, offsetX, offsetY] in output px; $blobs: independent movers;
 * $flicker: exposure pumping; $cutAt: hard cut frame; $scaleTo: [w, h] to deliver at another size (rendered at $W×$H). */
function motion_fixture_clip(string $ffmpeg, string $file, int $W, int $H, int $fps, int $frames, callable $cam, int $blobs = 0, float $flicker = 0, ?int $cutAt = null, int $seed = 7, ?array $scaleTo = null): void {
 $tex = motion_fixture_texture($seed, $W, $H); $tex2 = motion_fixture_texture($seed + 100, $W, $H); $tmp = sys_get_temp_dir().'/studio-fixture-'.bin2hex(random_bytes(4)); mkdir($tmp);
 for ($f = 0; $f < $frames; $f++) {
  $t = $f / ($frames - 1); [$z, $ox, $oy] = $cam($t); $src = $cutAt !== null && $f >= $cutAt ? $tex2 : $tex;
  $im = imagecreatetruecolor($W, $H); $sw = 2 * $W / (1.6 * $z); $sh = 2 * $H / (1.6 * $z);
  imagecopyresampled($im, $src, 0, 0, (int)round($W - $sw / 2 + $ox), (int)round($H - $sh / 2 + $oy), $W, $H, (int)round($sw), (int)round($sh));
  mt_srand(99);
  for ($b = 0; $b < $blobs; $b++) { // each mover follows its own path and speed
   $bx = mt_rand(30, $W - 30); $by = mt_rand(30, $H - 30); $sp = mt_rand(40, 90); $ph = mt_rand(0, 628) / 100;
   $x = (int)($bx + $sp * sin($ph + 6.3 * $t * ($b % 3 + 1))); $y = (int)($by + $sp * cos($ph + 5.1 * $t * ($b % 2 + 1)));
   imagefilledellipse($im, $x, $y, 34, 34, imagecolorallocate($im, ($b * 47) % 256, 230 - ($b * 31) % 200, ($b * 89) % 256));
   imagefilledrectangle($im, $x - 6, $y - 6, $x + 6, $y + 6, imagecolorallocate($im, 10, 10, 10));
  }
  if ($flicker > 0 && $f % 8 < 4) imagefilter($im, IMG_FILTER_BRIGHTNESS, (int)$flicker);
  imagepng($im, sprintf('%s/%04d.png', $tmp, $f), 1);
 }
 $vf = $scaleTo ? ['-vf', 'scale='.$scaleTo[0].':'.$scaleTo[1].':flags=lanczos'] : [];
 media_ffmpeg($ffmpeg, array_merge(['-framerate', (string)$fps, '-i', $tmp.'/%04d.png'], $vf, ['-c:v', 'libx264', '-pix_fmt', 'yuv420p', '-crf', '18', $file]), 180);
 foreach (glob("$tmp/*") ?: [] as $x) unlink($x); rmdir($tmp);
}
