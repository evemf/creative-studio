<?php
declare(strict_types=1);
/*
 * Re-measure an existing video resource with the motion analysis, at no cost (CPU only, nothing is sent anywhere,
 * nothing is changed in the database). Use it to judge clips generated before directed shots existed, e.g.:
 *
 *   php bin/neural-video-qa.php 54                                   technical motion measurement
 *   php bin/neural-video-qa.php 54 --camera=push_in --motion=natural what the prompt asked: commercial verdict
 *
 * Options: --camera=static|push_in|pull_out|pan_left|pan_right|tilt_up|tilt_down|orbit|roll|handheld|tracking
 *          --intensity=subtle|medium|strong  --motion=still|natural|lively  --boundary=FRAME (10 s chains)  --json
 */
if (PHP_SAPI !== 'cli') exit(1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/Assets.php';
require_once __DIR__.'/../src/NeuralQuality.php';
require_once __DIR__.'/../src/NeuralMotion.php';
$id = 0; $o = [];
foreach (array_slice($argv, 1) as $a) {
 if (preg_match('/^--(camera|intensity|motion|boundary)=([a-z_0-9]+)$/D', $a, $m)) $o[$m[1]] = $m[2];
 elseif ($a === '--json') $o['json'] = true;
 elseif (ctype_digit($a) && $id === 0) $id = (int)$a;
 else { fwrite(STDERR, "Opción no válida: $a\n"); exit(2); }
}
if ($id < 1) { fwrite(STDERR, "Uso: php bin/neural-video-qa.php RESOURCE_ID [--camera=push_in --motion=natural --intensity=medium] [--boundary=120] [--json]\n"); exit(2); }
$cfg = studio_config(); $db = db();
$q = $db->prepare("SELECT id,filename,mime,provenance FROM brand_resources WHERE id=?"); $q->execute([$id]); $r = $q->fetch(PDO::FETCH_ASSOC);
if (!$r || $r['mime'] !== 'video/mp4' || !preg_match('/^[a-f0-9]{48}$/D', (string)$r['filename'])) { fwrite(STDERR, "Recurso $id no encontrado o no es un MP4\n"); exit(1); }
$path = asset_root().'/'.$r['filename']; if (!is_file($path)) { fwrite(STDERR, "Archivo del recurso $id no disponible\n"); exit(1); }
$clip = neural_motion_probe((string)($cfg['ffprobe_binary'] ?? '/usr/bin/ffprobe'), $path) + ['boundaries' => isset($o['boundary']) ? [(int)$o['boundary']] : []];
$expect = []; $direction = null;
if (isset($o['camera']) || isset($o['motion'])) {
 $direction = neural_direction(array_filter(['camera' => $o['camera'] ?? null, 'intensity' => $o['intensity'] ?? null, 'motion' => $o['motion'] ?? null]), 'standard');
 $expect = neural_direction_expectations($direction);
}
$m = neural_motion_report((string)($cfg['ffmpeg_binary'] ?? '/usr/bin/ffmpeg'), $path, $clip, $expect);
$verdict = $direction ? neural_quality_commercial($m) : null;
if (isset($o['json'])) { echo json_encode(['resource' => $id, 'clip' => $clip, 'direction' => $direction, 'motion' => $m, 'commercial' => $verdict], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), "\n"; exit(0); }
$c = $m['camera']; $l = $m['local']; $co = $m['coherence'];
printf("Recurso %d · %d×%d · %.2f s · %d fotogramas a %s fps\n", $id, $clip['width'], $clip['height'], $clip['frames'] / $clip['fps'], $clip['frames'], $clip['fps']);
printf("Desplazamiento mediano: %.2f px/fotograma\n", $m['median_displacement_px_per_frame']);
printf("Cámara (total del plano): zoom %+.1f %% · lateral %+.1f %% · vertical %+.1f %% · giro %+.1f° · vaivén %.3f\n", 100 * $c['zoom_total'], 100 * $c['pan_x_total'], 100 * $c['pan_y_total'], $c['roll_total_deg'], $c['shake']);
printf("Movimiento propio de la escena: %.0f %% de los bloques (máx. %.0f %%), en %d de %d tramos\n", 100 * $l['active_fraction_median'], 100 * $l['active_fraction_max'], $l['sustained_pairs'], $m['analysis']['pairs']);
printf("Coherencia: parpadeo %.1f · cortes %d%s\n", $co['flicker_luma_max'], $co['hard_cuts'], $co['seam'] ? ' · unión '.($co['seam']['visible'] ? 'visible' : 'invisible') : '');
echo $m['compliance']['practically_static'] ? "→ Prácticamente estático: no es vídeo de calidad.\n" : "→ Con movimiento medible.\n";
if ($verdict) echo 'Calidad comercial: ', $verdict['status'] === 'candidate' ? 'candidata (pendiente de revisión visual)' : 'no alcanzada — '.implode('; ', $verdict['reasons']), "\n";
else echo "Sin --camera/--motion solo se mide; para un veredicto comercial indica lo que pedía el prompt.\n";
