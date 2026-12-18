<?php
declare(strict_types=1);
// Directed shot graphs: profiles, 10 s chaining, Fun-Camera trajectories, neural upscaling, and refusals.
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/NeuralJobs.php';
$n = 0; $ok = function (bool $c, string $m) use (&$n) { $n++; if (!$c) { fwrite(STDERR, "FAIL: $m\n"); exit(1); } };
$bad = function (callable $f, string $m) use ($ok) { try { $f(); $ok(false, $m); } catch (InvalidArgumentException) { $ok(true, $m); } };
preg_match('/ALLOWED_NODES = \{(.*?)\}/s', (string)file_get_contents(__DIR__.'/../gpu-workers/comfyui/handler.py'), $m); preg_match_all('/"([A-Za-z0-9]+)"/', $m[1], $allowed);
$ok(!array_diff(NeuralVideoWorkflow::NODES, $allowed[1]), 'every node the builder may emit is allowed by the GPU worker: '.implode(',', array_diff(NeuralVideoWorkflow::NODES, $allowed[1])));
$cls = static fn(array $g, string $c) => array_values(array_filter($g, static fn($x) => $x['class_type'] === $c));
$ref = 'studio-'.str_repeat('c', 32).'.png';

// The four profiles are offered with their purpose, and the old two keep their keys.
$ok(array_keys(NEURAL_PRESETS) === ['draft', 'standard', 'professional', 'cinematic'], 'four quality profiles');
foreach (NEURAL_PRESETS as $k => $p) $ok(isset($p['w'], $p['h'], $p['frames'], $p['fps'], $p['steps'], $p['timeout'], $p['label']) && ($p['frames'] - 1) % 4 === 0, "profile $k complete");
$ok(NEURAL_PRESETS['standard']['steps'] > 20 && NEURAL_PRESETS['draft']['frames'] >= 121, 'no profile below the 5 s / 20+ step floor that produced the static #7 clip');

// Standard 5 s: one 5B pass, directed prompt, official negative, profile sampler settings.
$d = neural_direction(['camera' => 'push_in', 'intensity' => 'medium', 'motion' => 'natural'], 'standard');
$g = neural_wan22_graph('A street food stall at night', 7, 'standard', true, null, $d);
$ks = $cls($g, 'KSampler'); $txt = $cls($g, 'CLIPTextEncode');
$ok(count($ks) === 1 && $ks[0]['inputs']['steps'] === 30 && $ks[0]['inputs']['cfg'] == 5 && $ks[0]['inputs']['sampler_name'] === 'uni_pc' && $ks[0]['inputs']['seed'] === 7, 'standard: 30 steps, cfg 5, uni_pc');
$ok(str_contains($txt[0]['inputs']['text'], 'dollies forward') && str_contains($txt[0]['inputs']['text'], 'A street food stall at night'), 'camera move written into the prompt');
$ok(str_contains($txt[1]['inputs']['text'], '静态') || str_contains($txt[1]['inputs']['text'], 'static'), 'negative prompt rejects static output');
$ok($cls($g, 'Wan22ImageToVideoLatent')[0]['inputs']['length'] === 121, '121 frames at 24 fps = 5 s');

// Standard 10 s: two chained segments continue from the last frame, joined without repeating it.
$d10 = neural_direction(['camera' => 'pan_left', 'duration' => 10], 'standard');
$g = neural_wan22_graph('A harbour at dawn, boats rocking', 9, 'standard', true, $ref, $d10);
$ks = $cls($g, 'KSampler'); $from = $cls($g, 'ImageFromBatch'); $join = $cls($g, 'ImageBatch');
$ok(count($ks) === 2 && $ks[1]['inputs']['seed'] === 10, 'second segment has its own seed');
$ok(count($from) === 2 && $from[0]['inputs']['batch_index'] === -1 && $from[1]['inputs']['batch_index'] === 1 && count($join) === 1, 'continuation from last frame, seam frame not duplicated');
$plan = neural_shot_plan('standard', $d10, true, true);
$ok($plan['clip']['frames'] === 241 && $plan['clip']['boundaries'] === [120], '10 s clip: 241 frames, seam at 120');
$ok(neural_direction_timeout($d10, 'standard') === 2400, 'timeout and cost scale with segments');

// Professional: Real-ESRGAN x2 then exact 1080×1920.
$g = neural_wan22_graph('A florist arranging tulips', 3, 'professional', true, $ref, neural_direction([], 'professional'));
$up = $cls($g, 'UpscaleModelLoader'); $sc = $cls($g, 'ImageScale'); $last = end($sc);
$ok(count($up) === 1 && $up[0]['inputs']['model_name'] === 'RealESRGAN_x2plus.pth' && $last['inputs']['width'] === 1080 && $last['inputs']['height'] === 1920, 'professional: neural ×2 upscale to 1080×1920');
$ok(neural_shot_plan('professional', neural_direction(['duration' => 10], 'professional'), true, true)['upscale'] === 'lanczos', '10 s professional resizes with lanczos (declared, not neural)');

// Cinematic: A14B two experts; real camera trajectory when there is a reference image.
$dc = neural_direction(['camera' => 'push_in', 'intensity' => 'strong'], 'cinematic');
$g = neural_wan22_graph('A dancer in a sunlit studio', 5, 'cinematic', true, $ref, $dc);
$adv = $cls($g, 'KSamplerAdvanced'); $cam = $cls($g, 'WanCameraEmbedding');
$ok(count($adv) === 2 && $adv[0]['inputs']['end_at_step'] === $adv[1]['inputs']['start_at_step'] && $adv[1]['inputs']['add_noise'] === 'disable', 'A14B high/low noise experts hand over without discontinuity');
$ok(count($cam) === 1 && $cam[0]['inputs']['camera_pose'] === 'Zoom In' && $cam[0]['inputs']['speed'] > 1, 'Fun-Camera trajectory: Zoom In, strong speed');
$units = array_column(array_column($cls($g, 'UNETLoader'), 'inputs'), 'unet_name');
$ok($units === [NEURAL_A14B['camera']['high'], NEURAL_A14B['camera']['low']], 'camera-control experts loaded');
$g = neural_wan22_graph('A dancer in a sunlit studio', 5, 'cinematic', true, null, $dc);
$ok(!$cls($g, 'WanCameraEmbedding') && $cls($g, 'EmptyHunyuanLatentVideo'), 'without a reference image: A14B text-to-video, camera by prompt');
$ok(neural_shot_plan('cinematic', $dc, true, true)['interpolate_to'] === 24, 'cinematic 16 fps is offered to measured interpolation');
$ok(str_contains((string)neural_video_blocker(new PDO('sqlite::memory:'), [], 'cinematic'), 'A14B'), 'cinematic blocked until the A14B weights are declared ready, never downgraded');

// The brief's own words choose the move; nothing invented when nothing is said.
$ok(neural_direction_from_text('Plano con lento acercamiento a la taza') === ['camera' => 'push_in'], 'es: acercamiento → push_in');
$ok(neural_direction_from_text("Travelling que segueix la ciclista pel carrer ple de multitud") === ['camera' => 'tracking', 'motion' => 'lively'], 'ca: travelling + multitud');
$ok(neural_direction_from_text('Slow zoom out from the harbour') === ['camera' => 'pull_out'], 'en: zoom out → pull_out');
$ok(neural_direction_from_text('Un restaurante japonés lleno de clientes') === [], 'nothing said → defaults apply');
$ok(neural_direction_from_text('Cámara fija, escena quieta') === ['camera' => 'static'], 'static camera with still scene never produces an invalid direction');
// Refusals.
$bad(fn() => neural_direction(['camera' => 'static', 'motion' => 'still']), 'a locked camera on a still scene is not a video');
$bad(fn() => neural_direction(['duration' => 10], 'draft'), 'draft has no 10 s');
$bad(fn() => neural_direction(['duration' => 10], 'cinematic'), 'cinematic 10 s exceeds the per-request ceiling');
$bad(fn() => neural_direction(['camera' => 'dolly_zoom']), 'unknown camera move refused');
$bad(fn() => neural_direction(['speed' => 3]), 'unknown key refused');
$bad(fn() => NeuralVideoWorkflow::shot(['engine' => 'wan22_5b', 'w' => 700, 'h' => 1280, 'frames' => 121, 'fps' => 24, 'steps' => 30, 'cfg' => 5, 'shift' => 5, 'sampler' => 'uni_pc', 'scheduler' => 'simple', 'segments' => 1, 'reference' => false, 'models' => NEURAL_WAN22]), 'unaligned width refused');
$bad(fn() => NeuralVideoWorkflow::shot(['engine' => 'wan22_5b', 'w' => 704, 'h' => 1280, 'frames' => 121, 'fps' => 24, 'steps' => 30, 'cfg' => 5, 'shift' => 5, 'sampler' => 'evil', 'scheduler' => 'simple', 'segments' => 1, 'reference' => false, 'models' => NEURAL_WAN22]), 'unknown sampler refused');
$bad(fn() => neural_job_enqueue(new PDO('sqlite::memory:'), 1, 1, 1, 'A cinematic shot', 'cinematic', null), 'A14B profiles need a direction');
foreach (NEURAL_VIDEO_PROFILES as $k => $p) foreach ($p['durations'] as $s) $ok(neural_direction_timeout(neural_direction(['duration' => $s], $k), $k) <= 3600, "$k $s s within the 3600 s ceiling");
// The acceptance run measures the model, not post-production, and quotes exactly what the job will run.
require_once __DIR__.'/../src/ModelOperations.php';
$ok(MODEL_TEST_VIDEO_PRESET === 'standard' && MODEL_TEST_VIDEO_DIRECTION['camera_assist'] === false && neural_direction(MODEL_TEST_VIDEO_DIRECTION, 'standard') === MODEL_TEST_VIDEO_DIRECTION, 'video acceptance: standard profile, directed, no virtual camera');
$ok(model_operations_specs()['video']['units'] === neural_timeout('standard', 'wan22_ti2v', MODEL_TEST_VIDEO_DIRECTION), 'acceptance quote units equal the job timeout');
$ok(str_contains(file_get_contents(__DIR__.'/../src/ModelAcceptance.php'), 'MODEL_TEST_VIDEO_PROMPT,MODEL_TEST_VIDEO_PRESET,null,$nonce,\'wan22_ti2v\',MODEL_TEST_VIDEO_DIRECTION'), 'acceptance enqueues the directed shot');
echo "Neural directed shots OK ($n checks)\n";
