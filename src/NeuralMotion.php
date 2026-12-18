<?php
declare(strict_types=1);
require_once __DIR__.'/MediaTools.php';
require_once __DIR__.'/NeuralDirection.php';

/**
 * Motion evidence for a generated clip, CPU only and bounded (a few hundred ms per clip):
 *  - optical flow by block matching (2-level pyramid, sub-pixel refinement) on sampled frame pairs,
 *  - global camera motion = robust similarity fit (pan, zoom, roll) of the flow field,
 *  - local motion = what remains after removing the camera (independent motion of scene elements),
 *  - temporal coherence: flicker, cuts and segment seams, motion-compensated residual,
 *  - compliance with the requested direction.
 * Measurements, not taste: semantic adherence to the prompt and aesthetics stay with human review.
 */
const NEURAL_MOTION_BLOCK = 16;
const NEURAL_MOTION_RADIUS = 5; // at half resolution → ±10 analysis px per pair

/** Analysis size: 128 px on the short side, 16-aligned, same aspect as the clip. */
function neural_motion_size(int $w, int $h): array {
 $short = 128; $long = (int)(round(max($w, $h) / min($w, $h) * $short / 16) * 16);
 return $w <= $h ? [$short, min(256, $long)] : [min(256, $long), $short];
}

/** Decode the given frame indices (one ffmpeg call) as 8-bit luminance at analysis size. */
function neural_motion_frames(string $ffmpeg, string $path, array $indices, int $aw, int $ah): array {
 $indices = array_values(array_unique(array_map('intval', $indices))); sort($indices);
 if (!$indices || count($indices) > 40) throw new InvalidArgumentException('Muestras de movimiento no válidas');
 $tmp = tempnam(sys_get_temp_dir(), 'studio-motion-'); if ($tmp === false) throw new RuntimeException('Temporal no disponible');
 try {
  $select = implode('+', array_map(static fn($n) => 'eq(n\,'.$n.')', $indices));
  media_ffmpeg($ffmpeg, ['-i', $path, '-map', '0:v:0', '-vf', 'select='.$select.',scale='.$aw.':'.$ah.':flags=area,format=gray', '-fps_mode', 'passthrough', '-an', '-threads', '1', '-f', 'rawvideo', $tmp], 60);
  $raw = (string)file_get_contents($tmp); $size = $aw * $ah;
  if (strlen($raw) !== $size * count($indices)) throw new RuntimeException('No se pudieron decodificar las muestras de movimiento');
  $out = []; foreach ($indices as $k => $n) $out[$n] = array_values(unpack('C*', substr($raw, $k * $size, $size)));
  return $out;
 } finally { @unlink($tmp); }
}

/** Every frame as tiny luminance thumbnails (32 px wide): cheap full-length scan for cuts, seams and flicker. */
function neural_motion_thumbs(string $ffmpeg, string $path, int $w, int $h, int $frames): array {
 $tw = 32; $th = max(8, (int)(round($h / $w * $tw / 2) * 2)); $size = $tw * $th;
 if ($frames > 2000) throw new InvalidArgumentException('Clip demasiado largo para el análisis');
 $tmp = tempnam(sys_get_temp_dir(), 'studio-thumbs-'); if ($tmp === false) throw new RuntimeException('Temporal no disponible');
 try {
  media_ffmpeg($ffmpeg, ['-i', $path, '-map', '0:v:0', '-vf', 'scale='.$tw.':'.$th.':flags=area,format=gray', '-fps_mode', 'passthrough', '-an', '-threads', '1', '-f', 'rawvideo', $tmp], 60);
  $raw = (string)file_get_contents($tmp); $n = intdiv(strlen($raw), $size); $out = [];
  for ($i = 0; $i < $n; $i++) $out[] = array_values(unpack('C*', substr($raw, $i * $size, $size)));
  return $out;
 } finally { @unlink($tmp); }
}

/** Frame-to-frame scan: hard cuts (isolated spikes), exposure pumping (luminance oscillation), seams. */
function neural_motion_temporal(array $thumbs, array $boundaries): array {
 $n = count($thumbs); if ($n < 3) return ['diffs' => [], 'cuts' => 0, 'flicker' => 0.0, 'seam' => null];
 $luma = array_map(static fn($f) => array_sum($f) / count($f), $thumbs); $diff = [0.0]; $hist = [0.0];
 for ($i = 1; $i < $n; $i++) {
  $d = 0; foreach ($thumbs[$i] as $k => $v) $d += abs($v - $thumbs[$i - 1][$k]); $diff[] = $d / count($thumbs[$i]);
  $hist[] = array_sum(array_map(static fn($x, $y) => abs($x - $y), neural_motion_hist($thumbs[$i]), neural_motion_hist($thumbs[$i - 1])));
 }
 $med = neural_motion_median(array_slice($diff, 1)); $spike = static fn(int $i) => $diff[$i] > max(14.0, 8 * $med) || ($diff[$i] > max(10.0, 5 * $med) && $hist[$i] > 0.35);
 $cuts = 0; for ($i = 1; $i < $n; $i++) if ($spike($i) && !in_array($i, $boundaries, true)) $cuts++;
 // Oscillation around the local trend: steady brightening during a pan is not flicker, pumping is.
 $flicker = 0.0; for ($i = 1; $i < $n - 1; $i++) $flicker = max($flicker, abs($luma[$i] - ($luma[$i - 1] + $luma[$i + 1]) / 2));
 $seam = null;
 foreach ($boundaries as $b) if ($b >= 1 && $b < $n) { $seam = ['frame_change' => round($diff[$b], 2), 'typical_change' => round($med, 2), 'hist_change' => round($hist[$b], 3)];
  $seam['visible'] = $diff[$b] > max(10.0, 4 * $med) || $hist[$b] > 0.5; }
 return ['cuts' => $cuts, 'flicker' => round($flicker, 2), 'seam' => $seam, 'median_change' => round($med, 2)];
}

function neural_motion_half(array $img, int $w, int $h): array {
 $o = []; $hw = intdiv($w, 2);
 for ($y = 0; $y < intdiv($h, 2); $y++) for ($x = 0; $x < $hw; $x++) { $i = 2 * $y * $w + 2 * $x; $o[] = ($img[$i] + $img[$i + 1] + $img[$i + $w] + $img[$i + $w + 1]) * 0.25; }
 return $o;
}

/** Mean absolute difference of a block of $a at (x,y) against $b displaced by (dx,dy). */
function neural_motion_sad(array $a, array $b, int $w, int $x, int $y, int $dx, int $dy, int $size, int $step): float {
 $s = 0.0; $n = 0;
 for ($j = 0; $j < $size; $j += $step) { $ra = ($y + $j) * $w + $x; $rb = ($y + $j + $dy) * $w + $x + $dx; for ($i = 0; $i < $size; $i += $step) { $s += abs($a[$ra + $i] - $b[$rb + $i]); $n++; } }
 return $s / $n;
}

/** Block flow from $a to $b: [x, y (block centre), u, v (analysis px), residual (grey levels), texture]. */
function neural_motion_flow(array $a, array $b, int $w, int $h): array {
 $B = NEURAL_MOTION_BLOCK; $R = NEURAL_MOTION_RADIUS; $m = 2 * $R + 2;
 $ha = neural_motion_half($a, $w, $h); $hb = neural_motion_half($b, $w, $h); $hw = intdiv($w, 2);
 $out = [];
 for ($y = $m; $y + $B + $m <= $h; $y += $B) for ($x = $m; $x + $B + $m <= $w; $x += $B) {
  $sum = 0; $sq = 0; for ($j = 0; $j < $B; $j += 2) for ($i = 0; $i < $B; $i += 2) { $v = $a[($y + $j) * $w + $x + $i]; $sum += $v; $sq += $v * $v; }
  $tex = sqrt(max(0, $sq / 64 - ($sum / 64) ** 2));
  if ($tex < 3.0) continue; // flat sky or wall: no reliable motion
  $best = [INF, 0, 0]; $x2 = intdiv($x, 2); $y2 = intdiv($y, 2);
  for ($dy = -$R; $dy <= $R; $dy++) for ($dx = -$R; $dx <= $R; $dx++) { $s = neural_motion_sad($ha, $hb, $hw, $x2, $y2, $dx, $dy, intdiv($B, 2), 1); if ($s < $best[0]) $best = [$s, $dx, $dy]; }
  $fx = 2 * $best[1]; $fy = 2 * $best[2]; $fine = [INF, $fx, $fy];
  for ($dy = $fy - 1; $dy <= $fy + 1; $dy++) for ($dx = $fx - 1; $dx <= $fx + 1; $dx++) { $s = neural_motion_sad($a, $b, $w, $x, $y, $dx, $dy, $B, 2); if ($s < $fine[0]) $fine = [$s, $dx, $dy]; }
  [$c, $u, $v] = $fine;
  // Sub-pixel: parabola through the cost at −1, 0, +1 on each axis.
  $sub = static function (float $l, float $c, float $r): float { $d = $l - 2 * $c + $r; return $d > 1e-6 ? max(-0.5, min(0.5, ($l - $r) / (2 * $d))) : 0.0; };
  $u += $sub(neural_motion_sad($a, $b, $w, $x, $y, $u - 1, $v, $B, 2), $c, neural_motion_sad($a, $b, $w, $x, $y, $u + 1, $v, $B, 2));
  $v += $sub(neural_motion_sad($a, $b, $w, $x, $y, (int)round($u), $v - 1, $B, 2), $c, neural_motion_sad($a, $b, $w, $x, $y, (int)round($u), $v + 1, $B, 2));
  $out[] = [$x + $B / 2, $y + $B / 2, $u, $v, $c, $tex];
 }
 return $out;
}

/** Robust similarity fit u = tx + a·x − b·y, v = ty + b·x + a·y (x, y from the centre); iteratively reweighted. */
function neural_motion_fit(array $flow, int $w, int $h): array {
 if (count($flow) < 8) return ['tx' => 0.0, 'ty' => 0.0, 'a' => 0.0, 'b' => 0.0, 'residuals' => [], 'inliers' => 0.0, 'reliable' => false];
 $cx = $w / 2; $cy = $h / 2; $wt = array_fill(0, count($flow), 1.0); $p = [0.0, 0.0, 0.0, 0.0];
 for ($it = 0; $it < 4; $it++) {
  $N = array_fill(0, 4, array_fill(0, 4, 0.0)); $r = array_fill(0, 4, 0.0);
  foreach ($flow as $k => [$x, $y, $u, $v]) {
   if ($wt[$k] <= 0) continue; $x -= $cx; $y -= $cy;
   foreach ([[[1, 0, $x, -$y], $u], [[0, 1, $y, $x], $v]] as [$row, $obs]) for ($i = 0; $i < 4; $i++) { $r[$i] += $wt[$k] * $row[$i] * $obs; for ($j = 0; $j < 4; $j++) $N[$i][$j] += $wt[$k] * $row[$i] * $row[$j]; }
  }
  $sol = neural_motion_solve($N, $r); if ($sol === null) break; $p = $sol;
  $res = []; foreach ($flow as $k => [$x, $y, $u, $v]) { $x -= $cx; $y -= $cy; $res[$k] = hypot($u - ($p[0] + $p[2] * $x - $p[3] * $y), $v - ($p[1] + $p[3] * $x + $p[2] * $y)); }
  $sorted = $res; sort($sorted); $med = $sorted[intdiv(count($sorted), 2)];
  $limit = max(0.6, 2.5 * $med); foreach ($res as $k => $e) $wt[$k] = $e <= $limit ? 1.0 : 0.0;
 }
 $res = []; foreach ($flow as $k => [$x, $y, $u, $v]) { $x -= $cx; $y -= $cy; $res[] = hypot($u - ($p[0] + $p[2] * $x - $p[3] * $y), $v - ($p[1] + $p[3] * $x + $p[2] * $y)); }
 return ['tx' => $p[0], 'ty' => $p[1], 'a' => $p[2], 'b' => $p[3], 'residuals' => $res, 'inliers' => array_sum($wt) / count($wt), 'reliable' => true];
}

function neural_motion_solve(array $A, array $b): ?array {
 $n = count($b);
 for ($c = 0; $c < $n; $c++) {
  $piv = $c; for ($r = $c + 1; $r < $n; $r++) if (abs($A[$r][$c]) > abs($A[$piv][$c])) $piv = $r;
  if (abs($A[$piv][$c]) < 1e-9) return null;
  [$A[$c], $A[$piv]] = [$A[$piv], $A[$c]]; [$b[$c], $b[$piv]] = [$b[$piv], $b[$c]];
  for ($r = $c + 1; $r < $n; $r++) { $f = $A[$r][$c] / $A[$c][$c]; for ($k = $c; $k < $n; $k++) $A[$r][$k] -= $f * $A[$c][$k]; $b[$r] -= $f * $b[$c]; }
 }
 $x = array_fill(0, $n, 0.0);
 for ($r = $n - 1; $r >= 0; $r--) { $s = $b[$r]; for ($k = $r + 1; $k < $n; $k++) $s -= $A[$r][$k] * $x[$k]; $x[$r] = $s / $A[$r][$r]; }
 return $x;
}

function neural_motion_hist(array $img): array { $h = array_fill(0, 16, 0); foreach ($img as $v) $h[$v >> 4]++; $n = count($img); return array_map(static fn($c) => $c / $n, $h); }
function neural_motion_median(array $v): float { if (!$v) return 0.0; sort($v); $n = count($v); return $n % 2 ? (float)$v[intdiv($n, 2)] : ($v[$n / 2 - 1] + $v[$n / 2]) / 2; }

/**
 * Motion report for an encoded clip. $clip: width, height, fps, frames (as delivered), boundaries (seam frame indices).
 * $expect: neural_direction_expectations() or [] (technical measurement only).
 */
function neural_motion_report(string $ffmpeg, string $path, array $clip, array $expect = []): array {
 $W = (int)$clip['width']; $H = (int)$clip['height']; $fps = (float)$clip['fps']; $N = (int)$clip['frames'];
 if ($W < 64 || $H < 64 || $fps <= 0 || $N < 9) throw new InvalidArgumentException('Clip no analizable');
 [$aw, $ah] = neural_motion_size($W, $H); $scale = $W / $aw;
 $gap = max(2, (int)round($fps / 3)); /* 1/3 s: displacements well above the block-matching noise floor */ $anchors = []; $K = 8;
 for ($k = 0; $k < $K; $k++) $anchors[] = min($N - 1 - $gap, (int)round(($N - 1) * (0.04 + 0.88 * $k / ($K - 1))));
 $pairs = []; foreach (array_unique($anchors) as $f) $pairs[] = [$f, $f + $gap];
 $need = []; foreach ($pairs as [$p, $q]) { $need[] = $p; $need[] = $q; }
 $frames = neural_motion_frames($ffmpeg, $path, $need, $aw, $ah);
 $rows = []; $local = []; $disp = []; $warp = [];
 foreach ($pairs as [$p, $q]) {
  $flow = neural_motion_flow($frames[$p], $frames[$q], $aw, $ah); $fit = neural_motion_fit($flow, $aw, $ah);
  $per = $fps / ($q - $p);
  $active = 0; foreach ($fit['residuals'] as $e) { $local[] = $e * $scale * $per; if ($e * $per / $aw >= 0.015) $active++; /* own motion ≥ 1.5 % of the frame width per second, at any resolution */ }
  foreach ($flow as $f) { $disp[] = hypot($f[2], $f[3]) * $scale / ($q - $p); $warp[] = $f[4]; }
  $rows[] = ['frame' => $p, 'blocks' => count($flow), 'reliable' => $fit['reliable'], 'inliers' => round($fit['inliers'], 3),
   'zoom_per_s' => $fit['a'] * $per, 'pan_x_per_s' => $fit['tx'] / $aw * $per, 'pan_y_per_s' => $fit['ty'] / $ah * $per, 'roll_deg_per_s' => rad2deg(atan($fit['b'])) * $per,
   'local_active_fraction' => $flow ? $active / count($flow) : 0.0];
 }
 $reliable = array_values(array_filter($rows, static fn($r) => $r['reliable']));
 $duration = $N / $fps; $mean = static fn(string $k) => $reliable ? array_sum(array_column($reliable, $k)) / count($reliable) : 0.0;
 $zoom = $mean('zoom_per_s') * $duration; $panX = $mean('pan_x_per_s') * $duration; $panY = $mean('pan_y_per_s') * $duration; $roll = $mean('roll_deg_per_s') * $duration;
 $panSeries = array_column($reliable, 'pan_x_per_s'); $panMean = $panSeries ? array_sum($panSeries) / count($panSeries) : 0.0;
 $shake = $panSeries ? sqrt(array_sum(array_map(static fn($v) => ($v - $panMean) ** 2, $panSeries)) / count($panSeries)) : 0.0;
 $activeSeries = array_column($rows, 'local_active_fraction');
 $camera = ['zoom_total' => round($zoom, 4), 'pan_x_total' => round($panX, 4), 'pan_y_total' => round($panY, 4), 'roll_total_deg' => round($roll, 2),
  'magnitude' => round(max(abs($zoom), abs($panX), abs($panY), abs($roll) / 45), 4), 'shake' => round($shake, 4), 'reliable_pairs' => count($reliable)];
 $localReport = ['active_fraction_median' => round(neural_motion_median($activeSeries), 4), 'active_fraction_max' => round($activeSeries ? max($activeSeries) : 0.0, 4),
  'residual_median_px_s' => round(neural_motion_median($local), 2), 'sustained_pairs' => count(array_filter($activeSeries, static fn($v) => $v >= 0.08))];
 $scan = neural_motion_temporal(neural_motion_thumbs($ffmpeg, $path, $W, $H, $N), array_map('intval', (array)($clip['boundaries'] ?? [])));
 $coherence = ['flicker_luma_max' => $scan['flicker'], 'hard_cuts' => $scan['cuts'], 'frame_change_median' => $scan['median_change'], 'warp_residual_median' => round(neural_motion_median($warp), 2), 'seam' => $scan['seam']];
 $report = ['camera' => $camera, 'local' => $localReport, 'coherence' => $coherence, 'median_displacement_px_per_frame' => round(neural_motion_median($disp), 2),
  'analysis' => ['size' => [$aw, $ah], 'pairs' => count($rows), 'frame_gap' => $gap, 'method' => 'block_matching_pyramid_subpixel+robust_similarity_fit']];
 $report['compliance'] = neural_motion_compliance($report, $expect);
 return $report;
}

/** Each requested property checked against the measurement; the clip is a commercial candidate only if all pass. */
function neural_motion_compliance(array $r, array $e): array {
 $checks = []; $c = $r['camera']; $l = $r['local']; $co = $r['coherence'];
 $add = static function (string $name, string $want, $got, bool $ok) use (&$checks) { $checks[] = ['check' => $name, 'expected' => $want, 'measured' => $got, 'passed' => $ok]; };
 foreach (['zoom' => 'zoom_total', 'pan_x' => 'pan_x_total', 'pan_y' => 'pan_y_total'] as $key => $field) if (isset($e[$key])) {
  $v = $c[$field] * $e[$key]['sign'];
  $add('camera_'.$key, ($e[$key]['sign'] > 0 ? '≥ +' : '≤ −').$e[$key]['min'].' del encuadre', $c[$field], $c['reliable_pairs'] >= 3 && $v >= $e[$key]['min']);
 }
 if (isset($e['rotation'])) $add('camera_roll', '≥ '.$e['rotation']['min'].'°', $c['roll_total_deg'], $c['roll_total_deg'] * $e['rotation']['sign'] >= $e['rotation']['min']);
 if (isset($e['max_camera'])) $add('camera_static', '≤ '.$e['max_camera'], $c['magnitude'], $c['magnitude'] <= $e['max_camera']);
 if (isset($e['any_camera'])) $add('camera_moves', '≥ '.$e['any_camera'], $c['magnitude'], $c['magnitude'] >= $e['any_camera']);
 if (!empty($e['parallax'])) $add('parallax', 'movimiento local ≥ 0.10 de los bloques', $l['active_fraction_median'], $l['active_fraction_median'] >= 0.10);
 if (!empty($e['shake'])) $add('handheld', 'oscilación ≥ 0.01 del ancho/s', $c['shake'], $c['shake'] >= 0.01);
 $needLocal = (float)($e['local_active_fraction'] ?? 0);
 if ($needLocal > 0) $add('scene_motion', '≥ '.$needLocal.' de los bloques con movimiento propio, en ≥ 3 tramos', $l['active_fraction_median'].' ('.$l['sustained_pairs'].' tramos)', $l['active_fraction_median'] >= $needLocal && $l['sustained_pairs'] >= 3);
 $static = $c['magnitude'] < 0.02 && $l['active_fraction_max'] < 0.05 && $r['median_displacement_px_per_frame'] < 0.5;
 $add('not_static', 'movimiento perceptible', $static ? 'prácticamente estático' : 'con movimiento', !$static);
 $add('flicker', 'oscilación de luminancia ≤ 6', $co['flicker_luma_max'], $co['flicker_luma_max'] <= 6);
 $add('no_cuts', 'sin cortes bruscos', $co['hard_cuts'], $co['hard_cuts'] === 0);
 if ($co['seam'] !== null) $add('seamless', 'unión de segmentos invisible', $co['seam'], !$co['seam']['visible']);
 $failed = array_values(array_filter($checks, static fn($k) => !$k['passed']));
 return ['checks' => $checks, 'passed' => !$failed, 'failed' => array_column($failed, 'check'), 'practically_static' => $static];
}

/** Reframing camera added in post (FFmpeg) when the model ignored the requested move. Labelled as such, never as neural.
 * Works on a 2× lanczos copy so the slow move does not step on whole pixels. */
function neural_virtual_camera(string $ffmpeg, string $in, string $out, string $move, string $intensity, int $w, int $h, float $fps, int $frames): array {
 $c = NEURAL_CAMERA_MOVES[$move] ?? throw new InvalidArgumentException('Movimiento no válido'); $amp = NEURAL_CAMERA_INTENSITY[$intensity]['amplitude'] ?? throw new InvalidArgumentException('Intensidad no válida');
 if (!$c['virtual']) throw new InvalidArgumentException('Este movimiento no se puede simular sin paralaje real');
 $p = '(on/'.max(1, $frames - 1).')'; $e = '('.$p.'*'.$p.'*(3-2*'.$p.'))'; $z = 1 + $amp; $cxp = 'iw/2-iw/zoom/2'; $cyp = 'ih/2-ih/zoom/2';
 [$zx, $xx, $yx] = match ($move) {
  'push_in' => ['1+'.$amp.'*'.$e, $cxp, $cyp], 'pull_out' => ['1+'.$amp.'*(1-'.$e.')', $cxp, $cyp],
  'pan_left' => [(string)$z, '(iw-iw/zoom)*(1-'.$e.')', $cyp], 'pan_right' => [(string)$z, '(iw-iw/zoom)*'.$e, $cyp],
  'tilt_up' => [(string)$z, $cxp, '(ih-ih/zoom)*(1-'.$e.')'], 'tilt_down' => [(string)$z, $cxp, '(ih-ih/zoom)*'.$e],
 };
 $vf = 'scale='.(2 * $w).':'.(2 * $h).':flags=lanczos,zoompan=z=\''.$zx.'\':x=\''.$xx.'\':y=\''.$yx.'\':d=1:s='.$w.'x'.$h.':fps='.rtrim(rtrim(sprintf('%.3F', $fps), '0'), '.').',format=yuv420p';
 media_ffmpeg($ffmpeg, ['-i', $in, '-map', '0:v:0', '-vf', $vf, '-c:v', 'libx264', '-preset', 'medium', '-crf', '17', '-movflags', '+faststart', '-an', $out], 600);
 return ['method' => 'virtual_camera_post', 'move' => $move, 'amplitude' => $amp, 'note' => 'Movimiento de cámara añadido en postproducción (reencuadre), no generado por el modelo'];
}

/** Motion-compensated frame-rate conversion (FFmpeg minterpolate, not neural). Kept only if coherence does not degrade. */
function neural_interpolate(string $ffmpeg, string $in, string $out, float $fps): void {
 media_ffmpeg($ffmpeg, ['-i', $in, '-map', '0:v:0', '-vf', 'minterpolate=fps='.$fps.':mi_mode=mci:mc_mode=aobmc:me_mode=bidir:vsbmc=1,format=yuv420p', '-c:v', 'libx264', '-preset', 'medium', '-crf', '17', '-movflags', '+faststart', '-an', $out], 900);
}

/** Width, height, fps and frame count of an MP4's first video stream (ffprobe packet count; bounded). */
function neural_motion_probe(string $ffprobe, string $path): array {
 if (!is_file($ffprobe) || !is_executable($ffprobe) || !is_file($path)) throw new RuntimeException('ffprobe no disponible');
 $p = proc_open([$ffprobe, '-v', 'error', '-protocol_whitelist', 'file', '-select_streams', 'v:0', '-count_packets', '-show_entries', 'stream=width,height,r_frame_rate,nb_read_packets', '-of', 'json', $path], [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
 if (!is_resource($p)) throw new RuntimeException('ffprobe no disponible');
 $out = (string)stream_get_contents($pipes[1], 65536); fclose($pipes[1]); if (proc_close($p) !== 0) throw new RuntimeException('Archivo multimedia no válido');
 $s = json_decode($out, true)['streams'][0] ?? null; if (!is_array($s)) throw new RuntimeException('Sin pista de vídeo');
 [$num, $den] = array_map('intval', explode('/', (string)($s['r_frame_rate'] ?? '0/1')) + [1 => 1]);
 $fps = $den > 0 ? $num / $den : 0.0; $frames = (int)($s['nb_read_packets'] ?? 0);
 if ($fps <= 0 || $frames < 1 || (int)$s['width'] < 1) throw new RuntimeException('Pista de vídeo no válida');
 return ['width' => (int)$s['width'], 'height' => (int)$s['height'], 'fps' => round($fps, 3), 'frames' => $frames];
}
