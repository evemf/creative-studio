<?php
declare(strict_types=1);
/**
 * Direction of a neural shot: quality profile, duration, camera move and scene motion.
 * Turns them into the generation plan (model, sampler, steps, segments, upscaling) and the
 * measurable expectations that NeuralQuality checks against the encoded result.
 * Pure functions: no I/O, no remote calls.
 */

/** Quality profiles. Wan 2.2 TI2V 5B renders natively at 24 fps (121 frames = 5 s, 704×1280 at 720p).
 * A14B renders 81 frames at 16 fps (its training length); the cinematic profile needs its weights
 * on the endpoint volume (config neural_a14b_ready) and is otherwise blocked, never downgraded. */
const NEURAL_VIDEO_PROFILES = [
 'draft' => ['label' => 'Borrador', 'engine' => 'wan22_5b', 'w' => 544, 'h' => 960, 'frames' => 121, 'fps' => 24, 'steps' => 20, 'cfg' => 5.0, 'shift' => 8.0,
  'sampler' => 'uni_pc', 'scheduler' => 'simple', 'durations' => [5], 'timeout' => 600, 'upscale' => false,
  'purpose' => 'Comprobar encuadre y acción antes de gastar en calidad. No apto para publicar.'],
 'standard' => ['label' => 'Estándar', 'engine' => 'wan22_5b', 'w' => 704, 'h' => 1280, 'frames' => 121, 'fps' => 24, 'steps' => 30, 'cfg' => 5.0, 'shift' => 5.0,
  'sampler' => 'uni_pc', 'scheduler' => 'simple', 'durations' => [5, 10], 'timeout' => 1200, 'upscale' => false,
  'purpose' => '720p nativo, 24 fps. Redes sociales.'],
 'professional' => ['label' => 'Profesional', 'engine' => 'wan22_5b', 'w' => 704, 'h' => 1280, 'frames' => 121, 'fps' => 24, 'steps' => 50, 'cfg' => 5.0, 'shift' => 5.0,
  'sampler' => 'uni_pc', 'scheduler' => 'simple', 'durations' => [5, 10], 'timeout' => 1800, 'upscale' => true, 'final' => [1080, 1920],
  'purpose' => 'Pasos completos del modelo (50) y escalado neuronal a 1080×1920.'],
 'cinematic' => ['label' => 'Cinematográfico', 'engine' => 'wan22_a14b', 'w' => 720, 'h' => 1280, 'frames' => 81, 'fps' => 16, 'steps' => 40, 'cfg' => 3.5, 'shift' => 8.0,
  'sampler' => 'euler', 'scheduler' => 'simple', 'durations' => [5], 'timeout' => 2400, 'upscale' => true, 'final' => [1080, 1920], 'interpolate_to' => 24,
  'purpose' => 'Wan 2.2 A14B (dos expertos) con control de trayectoria de cámara cuando hay imagen de referencia.'],
];

/** Camera moves. 'content' = expected direction of the image content (camera left → content moves right).
 * 'pose' = native WanCameraEmbedding trajectory (Fun Camera A14B), null when only the prompt can ask for it.
 * 'virtual' = whether a reframing camera can add the move in post when the model ignores it. */
const NEURAL_CAMERA_MOVES = [
 'static' => ['label' => 'Cámara fija', 'prompt' => 'locked-off static camera on a tripod, the frame does not move', 'pose' => 'Static', 'content' => ['static' => true], 'virtual' => false],
 'push_in' => ['label' => 'Acercamiento (dolly in)', 'prompt' => 'the camera dollies forward toward the subject in one continuous move, the subject grows larger in frame', 'pose' => 'Zoom In', 'content' => ['zoom' => 1], 'virtual' => true],
 'pull_out' => ['label' => 'Alejamiento (dolly out)', 'prompt' => 'the camera pulls back in one continuous move, revealing more of the surroundings', 'pose' => 'Zoom Out', 'content' => ['zoom' => -1], 'virtual' => true],
 'pan_left' => ['label' => 'Travelling a la izquierda', 'prompt' => 'lateral tracking shot, the camera trucks to the left across the scene', 'pose' => 'Pan Left', 'content' => ['x' => 1], 'virtual' => true],
 'pan_right' => ['label' => 'Travelling a la derecha', 'prompt' => 'lateral tracking shot, the camera trucks to the right across the scene', 'pose' => 'Pan Right', 'content' => ['x' => -1], 'virtual' => true],
 'tilt_up' => ['label' => 'Grúa hacia arriba', 'prompt' => 'crane shot, the camera rises vertically and reveals what is above', 'pose' => 'Pan Up', 'content' => ['y' => 1], 'virtual' => true],
 'tilt_down' => ['label' => 'Grúa hacia abajo', 'prompt' => 'crane shot, the camera descends vertically', 'pose' => 'Pan Down', 'content' => ['y' => -1], 'virtual' => true],
 'orbit' => ['label' => 'Órbita alrededor del sujeto', 'prompt' => 'arc shot, the camera orbits around the subject, foreground and background shift with strong parallax', 'pose' => null, 'content' => ['orbit' => true], 'virtual' => false],
 'roll' => ['label' => 'Giro (roll)', 'prompt' => 'the camera rolls slowly clockwise around its axis', 'pose' => 'ClockWise (CW)', 'content' => ['rotate' => 1], 'virtual' => false],
 'handheld' => ['label' => 'Cámara en mano', 'prompt' => 'handheld documentary camera with natural micro movements and slight sway', 'pose' => null, 'content' => ['handheld' => true], 'virtual' => false],
 'tracking' => ['label' => 'Seguimiento del sujeto', 'prompt' => 'tracking shot, the camera follows the moving subject and keeps it framed', 'pose' => null, 'content' => ['tracking' => true], 'virtual' => false],
];
/** Intensity scales the prompt wording, the Fun Camera speed, the virtual move and the required minimum. */
const NEURAL_CAMERA_INTENSITY = [
 'subtle' => ['label' => 'Suave', 'adverb' => 'slow, gentle', 'speed' => 0.7, 'amplitude' => 0.07, 'min_factor' => 0.5],
 'medium' => ['label' => 'Media', 'adverb' => 'steady, clearly noticeable', 'speed' => 1.0, 'amplitude' => 0.12, 'min_factor' => 1.0],
 'strong' => ['label' => 'Intensa', 'adverb' => 'fast, dynamic, dramatic', 'speed' => 1.6, 'amplitude' => 0.2, 'min_factor' => 1.8],
];
/** Independent motion of the scene's own elements (people, fabric, water, foliage, smoke…). */
const NEURAL_SCENE_MOTION = [
 'still' => ['label' => 'Escena quieta (solo cámara)', 'prompt' => 'the subject and the scene stay still', 'active_fraction' => 0.0],
 'natural' => ['label' => 'Movimiento natural', 'prompt' => 'visible moving elements respond naturally to their surroundings, with coherent timing, weight and inertia; stationary objects remain stable', 'active_fraction' => 0.12],
 'lively' => ['label' => 'Movimiento intenso', 'prompt' => 'energetic, clearly visible independent motion of the subject and of the background elements, continuous action throughout the shot', 'active_fraction' => 0.25],
];
/** Pinned Wan 2.2 A14B weights (Comfy-Org repackaging, fp8 scaled) for the endpoint volume (gpu-workers/comfyui/models-a14b.txt). */
const NEURAL_A14B = [
 't2v' => ['high' => 'wan2.2_t2v_high_noise_14B_fp8_scaled.safetensors', 'low' => 'wan2.2_t2v_low_noise_14B_fp8_scaled.safetensors'],
 'i2v' => ['high' => 'wan2.2_i2v_high_noise_14B_fp8_scaled.safetensors', 'low' => 'wan2.2_i2v_low_noise_14B_fp8_scaled.safetensors'],
 'camera' => ['high' => 'wan2.2_fun_camera_high_noise_14B_fp8_scaled.safetensors', 'low' => 'wan2.2_fun_camera_low_noise_14B_fp8_scaled.safetensors'],
 'vae' => 'wan_2.1_vae.safetensors', 'encoder' => 'umt5_xxl_fp8_e4m3fn_scaled.safetensors',
 'model' => 'Wan-AI/Wan2.2-A14B (T2V/I2V) · alibaba-pai/Wan2.2-Fun-A14B-Control-Camera', 'license' => 'Apache-2.0',
];
const NEURAL_UPSCALER = ['file' => 'RealESRGAN_x2plus.pth', 'model' => 'xinntao/Real-ESRGAN x2plus', 'license' => 'BSD-3-Clause'];

/** Validated direction with defaults. Unknown keys or values are refused, never silently replaced. */
function neural_direction(array $d = [], string $preset = 'standard'): array {
 $profile = NEURAL_VIDEO_PROFILES[$preset] ?? throw new InvalidArgumentException('Perfil de calidad no válido');
 $out = ['camera' => $d['camera'] ?? 'push_in', 'intensity' => $d['intensity'] ?? 'medium', 'motion' => $d['motion'] ?? 'natural',
  'duration' => (int)($d['duration'] ?? 5), 'camera_assist' => array_key_exists('camera_assist', $d) ? (bool)$d['camera_assist'] : true];
 if (array_diff(array_keys($d), array_keys($out))) throw new InvalidArgumentException('Dirección de vídeo no válida');
 if (!isset(NEURAL_CAMERA_MOVES[$out['camera']])) throw new InvalidArgumentException('Movimiento de cámara no válido');
 if (!isset(NEURAL_CAMERA_INTENSITY[$out['intensity']])) throw new InvalidArgumentException('Intensidad de cámara no válida');
 if (!isset(NEURAL_SCENE_MOTION[$out['motion']])) throw new InvalidArgumentException('Movimiento de escena no válido');
 if (!in_array($out['duration'], $profile['durations'], true)) throw new InvalidArgumentException('Duración no disponible en el perfil '.$profile['label'].' ('.implode(' o ', $profile['durations']).' s)');
 if ($out['camera'] === 'static' && $out['motion'] === 'still') throw new InvalidArgumentException('Una cámara fija con escena quieta no es un vídeo: pide movimiento de cámara o de escena');
 return $out;
}

/** Segments chained by continuing from the last frame of the previous one (native ImageFromBatch). */
function neural_direction_segments(array $direction, string $preset): int {
 $p = NEURAL_VIDEO_PROFILES[$preset];
 return max(1, (int)round($direction['duration'] / ($p['frames'] / $p['fps'])));
}

/** Total frames delivered by the model (before any interpolation) and their rate. */
function neural_direction_frames(array $direction, string $preset): array {
 $p = NEURAL_VIDEO_PROFILES[$preset]; $n = neural_direction_segments($direction, $preset);
 return ['frames' => $p['frames'] + ($n - 1) * ($p['frames'] - 1), 'fps' => $p['fps'], 'segments' => $n, 'boundaries' => $n > 1 ? [$p['frames'] - 1] : []];
}

/** Hard execution limit (s) for the quote and the worker: per segment, plus upscaling. */
function neural_direction_timeout(array $direction, string $preset): int {
 $p = NEURAL_VIDEO_PROFILES[$preset];
 $n = neural_direction_segments($direction, $preset);
 // Neural upscaling runs only on single-segment shots (10 s chains are resized with lanczos).
 return $p['timeout'] * $n + ($p['upscale'] && $n === 1 ? 300 : 0);
}

/** Structured prompt in the vocabulary Wan was trained on: scene, camera, scene motion, look.
 * Keeps the user's text first and in its language; direction is appended in English. */
function neural_direction_prompt(string $scene, array $direction, string $preset): string {
 $scene = trim(preg_replace('/\s+/u', ' ', $scene) ?? '');
 if (!preg_match('//u', $scene) || mb_strlen($scene) < 3) throw new InvalidArgumentException('Describe el vídeo (3–2000 caracteres)');
 $cam = NEURAL_CAMERA_MOVES[$direction['camera']]; $int = NEURAL_CAMERA_INTENSITY[$direction['intensity']];
 $camera = $direction['camera'] === 'static' ? $cam['prompt'] : 'Camera: '.$cam['prompt'].', a '.$int['adverb'].' move that lasts the whole shot';
 $look = in_array($preset, ['professional', 'cinematic'], true)
  ? 'Intentional cinematic composition, lighting and depth of field appropriate to the described scene, stable subject identity and consistent textures'
  : 'Realistic, well lit, sharp detail';
 $prompt = rtrim($scene, '. ').'. '.$camera.'. Motion: '.NEURAL_SCENE_MOTION[$direction['motion']]['prompt'].'. '.$look.'. Smooth, continuous, temporally consistent motion, natural physics, no text.';
 if (mb_strlen($prompt) > 2000) throw new InvalidArgumentException('Describe el vídeo (3–2000 caracteres)');
 return $prompt;
}

/** What the result must show, in units NeuralQuality measures over the whole clip:
 * zoom/pan as a fraction of the frame, rotation in degrees, share of textured blocks moving on their own. */
function neural_direction_expectations(array $direction): array {
 $content = NEURAL_CAMERA_MOVES[$direction['camera']]['content']; $f = NEURAL_CAMERA_INTENSITY[$direction['intensity']]['min_factor'];
 $e = ['camera' => $direction['camera'], 'intensity' => $direction['intensity'], 'motion' => $direction['motion']];
 if (!empty($content['static'])) $e['max_camera'] = 0.035;
 if (isset($content['zoom'])) $e['zoom'] = ['sign' => $content['zoom'], 'min' => round(0.06 * $f, 4)];
 if (isset($content['x'])) $e['pan_x'] = ['sign' => $content['x'], 'min' => round(0.06 * $f, 4)];
 if (isset($content['y'])) $e['pan_y'] = ['sign' => $content['y'], 'min' => round(0.06 * $f, 4)];
 if (isset($content['rotate'])) $e['rotation'] = ['sign' => $content['rotate'], 'min' => round(3.0 * $f, 2)];
 if (!empty($content['orbit'])) { $e['any_camera'] = round(0.04 * $f, 4); $e['parallax'] = true; }
 if (!empty($content['tracking'])) $e['any_camera'] = round(0.03 * $f, 4);
 if (!empty($content['handheld'])) $e['shake'] = true;
 $e['local_active_fraction'] = NEURAL_SCENE_MOTION[$direction['motion']]['active_fraction'];
 return $e;
}

/** Camera move and scene motion named in a brief (es/ca/en). Only what is explicitly written; [] when nothing is. */
function neural_direction_from_text(string $text): array {
 $t = mb_strtolower($text); $out = [];
 $moves = [
  'pull_out' => ['alejamiento', 'se aleja', 'zoom out', 'pull out', 'pull back', 'dolly out', 'allunyament', "s'allunya"],
  'push_in' => ['acercamiento', 'se acerca', 'zoom in', 'push in', 'push-in', 'dolly in', 'apropament', "s'apropa", 'acostament'],
  'orbit' => ['órbita', 'orbita', 'orbital', 'gira alrededor', 'gira al voltant', 'orbit', 'arc shot'],
  'tracking' => ['travelling', 'tracking', 'seguimiento', 'sigue al', 'segueix', 'follows the'],
  'pan_left' => ['paneo a la izquierda', 'panorámica a la izquierda', "panoràmica cap a l'esquerra", 'pan left'],
  'pan_right' => ['paneo a la derecha', 'panorámica a la derecha', 'panoràmica cap a la dreta', 'pan right'],
  'tilt_up' => ['tilt up', 'tilt hacia arriba', 'tilt cap amunt'], // «cámara baja» means a low angle, not a move: not matched
  'tilt_down' => ['tilt down', 'tilt hacia abajo', 'tilt cap avall'],
  'handheld' => ['cámara en mano', 'càmera en mà', 'handheld', 'hand-held'],
  'static' => ['cámara fija', 'plano fijo', 'càmera fixa', 'pla fix', 'locked-off', 'static camera', 'tripod shot'],
 ];
 foreach ($moves as $move => $words) foreach ($words as $w) if (str_contains($t, $w)) { $out['camera'] = $move; break 2; }
 foreach (['lively' => ['dinámic', 'dinàmic', 'energétic', 'energètic', 'lively', 'bullicio', 'multitud', 'crowd', 'frenétic'], 'still' => ['escena quieta', 'sin movimiento en la escena', 'escena immòbil', 'still life', 'bodegón', 'bodegó']] as $m => $words)
  foreach ($words as $w) if (str_contains($t, $w)) { $out['motion'] = $m; break 2; }
 if (($out['camera'] ?? null) === 'static' && ($out['motion'] ?? null) === 'still') unset($out['motion']);
 return $out;
}

/** Planner shot vocabulary (CinematicDirection.php) ↔ measurable neural camera moves. */
const NEURAL_FROM_CINEMATIC = ['locked' => 'static', 'tracking' => 'tracking', 'dolly_in' => 'push_in', 'dolly_out' => 'pull_out', 'pan' => 'pan_right', 'orbit' => 'orbit', 'tilt' => 'tilt_up', 'crane' => 'tilt_up', 'handheld' => 'handheld'];
const NEURAL_TO_CINEMATIC = ['static' => 'locked', 'tracking' => 'tracking', 'push_in' => 'dolly_in', 'pull_out' => 'dolly_out', 'pan_left' => 'pan', 'pan_right' => 'pan', 'orbit' => 'orbit', 'tilt_up' => 'tilt', 'tilt_down' => 'tilt', 'handheld' => 'handheld'];
