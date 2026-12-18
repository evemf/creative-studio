<?php
declare(strict_types=1);
// Motion analysis on synthetic clips whose ground truth is known: a still photo, a camera push-in,
// a lateral move, independent motion with a locked camera, flicker, a hard cut, a visible seam.
// Then the virtual camera turns a still into a measurable push-in, labelled as post-production.
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/NeuralMotion.php';
$ffmpeg = trim((string)shell_exec('command -v ffmpeg')); if ($ffmpeg === '') { echo "SKIP neural motion: ffmpeg not installed\n"; exit(0); }
$n = 0; $ok = function (bool $c, string $m) use (&$n) { $n++; if (!$c) { fwrite(STDERR, "FAIL: $m\n"); exit(1); } };
$dir = sys_get_temp_dir().'/studio-motion-'.bin2hex(random_bytes(4)); mkdir($dir);
register_shutdown_function(static function () use ($dir) { foreach (glob("$dir/*") ?: [] as $f) @unlink($f); @rmdir($dir); });
const W = 352; const H = 640; const FPS = 24;

require_once __DIR__.'/fixtures/motion_clips.php';
function clip(string $file, int $frames, callable $cam, int $blobs = 0, float $flicker = 0, ?int $cutAt = null, int $seed = 7): void {
 global $ffmpeg; motion_fixture_clip($ffmpeg, $file, W, H, FPS, $frames, $cam, $blobs, $flicker, $cutAt, $seed);
}
$report = static fn(string $f, array $e = [], array $b = [], int $frames = 121) => neural_motion_report($ffmpeg, $f, ['width' => W, 'height' => H, 'fps' => FPS, 'frames' => $frames, 'boundaries' => $b], $e);
$expect = static fn(array $d) => neural_direction_expectations(neural_direction($d, 'standard'));

// 1. Still photograph, "animated" by nothing: what the brief must never accept as video.
clip("$dir/still.mp4", 121, fn($t) => [1, 0, 0]);
$r = $report("$dir/still.mp4", $expect(['camera' => 'push_in', 'motion' => 'natural']));
$ok($r['compliance']['practically_static'] && !$r['compliance']['passed'], 'a still image is reported as practically static and rejected');
$ok(in_array('camera_zoom', $r['compliance']['failed'], true) && in_array('scene_motion', $r['compliance']['failed'], true), 'both the missing push-in and the missing scene motion are named');
$ok($r['median_displacement_px_per_frame'] < 0.3, 'still: median displacement ~0 px/frame ('.$r['median_displacement_px_per_frame'].')');

// 2. Weak push-in like the reported clip (≈1.6 px/frame, 3 % zoom over the shot): measured, and below the "medium" request.
clip("$dir/weak.mp4", 121, fn($t) => [1 + 0.03 * $t, 0, 0]);
$r = $report("$dir/weak.mp4", $expect(['camera' => 'push_in', 'motion' => 'still']));
$ok($r['camera']['zoom_total'] > 0.015 && $r['camera']['zoom_total'] < 0.05, 'weak zoom measured (~3 %): '.$r['camera']['zoom_total']);
$ok(in_array('camera_zoom', $r['compliance']['failed'], true), 'a 3 % push-in does not satisfy a medium push-in (≥ 6 %)');

// 3. Clear push-in (15 %): passes, direction and magnitude right.
clip("$dir/push.mp4", 121, fn($t) => [1 + 0.15 * $t * $t * (3 - 2 * $t), 0, 0]);
$r = $report("$dir/push.mp4", $expect(['camera' => 'push_in', 'motion' => 'still']));
$ok($r['camera']['zoom_total'] > 0.09 && $r['camera']['zoom_total'] < 0.22, 'push-in of 15 % measured: '.$r['camera']['zoom_total']);
$ok($r['compliance']['passed'], 'clear push-in complies: '.json_encode($r['compliance']['failed']));
$r = $report("$dir/push.mp4", $expect(['camera' => 'pull_out', 'motion' => 'still']));
$ok(in_array('camera_zoom', $r['compliance']['failed'], true), 'a push-in is not accepted as a pull-out');

// 4. Camera trucks right → content moves left (negative pan_x).
clip("$dir/pan.mp4", 121, fn($t) => [1.05, 80 * $t, 0]);
$r = $report("$dir/pan.mp4", $expect(['camera' => 'pan_right', 'motion' => 'still']));
$ok($r['camera']['pan_x_total'] < -0.12 && abs($r['camera']['zoom_total']) < 0.03, 'lateral move measured as pan, not zoom: '.json_encode($r['camera']));
$ok($r['compliance']['passed'], 'pan right complies');
$ok(!$report("$dir/pan.mp4", $expect(['camera' => 'pan_left', 'motion' => 'still']))['compliance']['passed'], 'opposite direction rejected');

// 5. Locked camera, independent movers: local motion, no camera motion.
clip("$dir/local.mp4", 121, fn($t) => [1, 0, 0], 14);
$r = $report("$dir/local.mp4", $expect(['camera' => 'static', 'motion' => 'natural']));
$ok($r['camera']['magnitude'] < 0.03, 'locked camera stays static despite moving elements: '.$r['camera']['magnitude']);
$ok($r['local']['active_fraction_median'] >= 0.12 && $r['compliance']['passed'], 'independent scene motion measured: '.json_encode($r['local']));
// Camera move + independent motion together: both recovered.
clip("$dir/both.mp4", 121, fn($t) => [1 + 0.14 * $t, 0, 0], 14);
$r = $report("$dir/both.mp4", $expect(['camera' => 'push_in', 'motion' => 'natural']));
$ok($r['compliance']['passed'], 'push-in and scene motion recovered together: '.json_encode($r['compliance']['failed']).json_encode($r['camera']).json_encode($r['local']));

// 6. Coherence: exposure pumping and a hard cut.
clip("$dir/flicker.mp4", 121, fn($t) => [1 + 0.15 * $t, 0, 0], 0, 40);
$r = $report("$dir/flicker.mp4", $expect(['camera' => 'push_in', 'motion' => 'still']));
$ok(in_array('flicker', $r['compliance']['failed'], true), 'exposure pumping detected: '.$r['coherence']['flicker_luma_max']);
clip("$dir/cut.mp4", 121, fn($t) => [1 + 0.15 * $t, 0, 0], 0, 0, 55);
$ok($report("$dir/cut.mp4")['coherence']['hard_cuts'] >= 1, 'hard cut detected');

// 7. Two segments: a smooth continuation passes the seam check, a jump does not.
clip("$dir/seam-ok.mp4", 241, fn($t) => [1 + 0.2 * $t, 0, 0], 8);
$ok(!$report("$dir/seam-ok.mp4", [], [120], 241)['coherence']['seam']['visible'], 'continuous 10 s chain has no visible seam');
clip("$dir/seam-bad.mp4", 241, fn($t) => [1 + 0.2 * $t, 0, 0], 8, 0, 120);
$ok($report("$dir/seam-bad.mp4", [], [120], 241)['coherence']['seam']['visible'], 'a jump at the segment boundary is reported');

// 8. Virtual camera on the still: measurable push-in, labelled as post-production.
$meta = neural_virtual_camera($ffmpeg, "$dir/still.mp4", "$dir/virtual.mp4", 'push_in', 'medium', W, H, FPS, 121);
$r = $report("$dir/virtual.mp4", $expect(['camera' => 'push_in', 'motion' => 'still']));
$ok($r['camera']['zoom_total'] >= 0.06 && $r['compliance']['passed'], 'virtual push-in measured: '.$r['camera']['zoom_total']);
$ok($meta['method'] === 'virtual_camera_post' && str_contains($meta['note'], 'postproducción'), 'virtual move is labelled as post-production');
$r = $report("$dir/virtual.mp4", $expect(['camera' => 'push_in', 'motion' => 'natural']));
$ok(!$r['compliance']['passed'] && in_array('scene_motion', $r['compliance']['failed'], true), 'a reframed still is still not accepted when scene motion was requested');
try { neural_virtual_camera($ffmpeg, "$dir/still.mp4", "$dir/x.mp4", 'orbit', 'medium', W, H, FPS, 121); $ok(false, 'orbit cannot be faked'); } catch (InvalidArgumentException) { $ok(true, 'orbit (needs real parallax) is never simulated'); }
// Frame-rate conversion (cinematic 16 → 24 fps): real frame count read back, not assumed.
motion_fixture_clip($ffmpeg, "$dir/16.mp4", 176, 320, 16, 81, fn($t) => [1 + 0.1 * $t, 0, 0], 4);
neural_interpolate($ffmpeg, "$dir/16.mp4", "$dir/24.mp4", 24);
$pr = neural_motion_probe('/usr/bin/ffprobe', "$dir/24.mp4");
$ok($pr['fps'] == 24 && abs($pr['frames'] / 24 - 81 / 16) < 0.2, 'interpolated to 24 fps, same duration: '.json_encode($pr));
echo "Neural motion analysis OK ($n checks)\n";
