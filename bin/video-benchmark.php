<?php
declare(strict_types=1);
/*
 * Neural video comparison: same scenarios across engines and quality profiles, measured with the same metrics.
 *
 *   php bin/video-benchmark.php --plan                 matrix, availability and maximum cost. No spend, no change.
 *   php bin/video-benchmark.php --report               measured results of benchmark jobs already run. No spend.
 *   php bin/video-benchmark.php --enqueue --tenant=T --brand=B --actor=U --profiles=standard,cinematic --confirm-max-usd=1.234
 *       queues the matrix for the chosen profiles. Refused unless --confirm-max-usd equals the plan's total maximum
 *       exactly; each job still needs the usual spend grant, budget and balance before the worker sends it to RunPod.
 *
 * Only commercially usable licences are in the matrix (see docs/VIDEO-NEURONAL-CALIDAD.md for the excluded ones).
 */
if (PHP_SAPI !== 'cli') exit(1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/NeuralJobs.php';
require_once __DIR__.'/../src/NeuralMotion.php';

const VIDEO_BENCH_SCENARIOS = [
 'product' => ['prompt' => 'A barista pours steamed milk into a cup on a wooden café counter, the milk stream ripples into latte art, steam rises and drifts, morning sunlight', 'direction' => ['camera' => 'push_in', 'intensity' => 'medium', 'motion' => 'natural']],
 'street' => ['prompt' => 'A cyclist rides along a narrow Barcelona street at golden hour, pedestrians cross, shop awnings flutter in the wind', 'direction' => ['camera' => 'tracking', 'intensity' => 'medium', 'motion' => 'lively']],
 'landscape' => ['prompt' => 'Waves roll onto a rocky Mediterranean beach under a cloudy sky, sea spray, pine trees sway on the cliff', 'direction' => ['camera' => 'pan_right', 'intensity' => 'medium', 'motion' => 'natural']],
 'portrait' => ['prompt' => 'A ceramist shapes clay on a spinning wheel in a sunlit workshop, hands wet with slip, dust floating in the light', 'direction' => ['camera' => 'orbit', 'intensity' => 'subtle', 'motion' => 'natural']],
];
const VIDEO_BENCH_REFERENCE_RATE = 209; // µUSD/s, RunPod endpoints measured on 2026-12-17 (only used when no tariff is configured)

$args = []; foreach (array_slice($argv, 1) as $a) { if (!preg_match('/^--([a-z-]+)(?:=([A-Za-z0-9_.,-]+))?$/D', $a, $m)) { fwrite(STDERR, "Opción no válida: $a\n"); exit(2); } $args[$m[1]] = $m[2] ?? true; }
$cfg = studio_config(); $db = db();
$profiles = isset($args['profiles']) ? explode(',', (string)$args['profiles']) : array_keys(NEURAL_VIDEO_PROFILES);
foreach ($profiles as $p) if (!isset(NEURAL_VIDEO_PROFILES[$p])) { fwrite(STDERR, "Perfil desconocido: $p\n"); exit(2); }

function video_bench_plan(PDO $db, array $cfg, array $profiles): array {
 $rows = []; $total = 0;
 foreach ($profiles as $p) foreach (VIDEO_BENCH_SCENARIOS as $name => $s) {
  $d = neural_direction($s['direction'], $p); $quote = neural_video_quote($db, $p, 'wan22_ti2v', $d);
  $timeout = neural_direction_timeout($d, $p); $max = $quote ? (int)$quote['max_total'] : ($timeout + 65) * VIDEO_BENCH_REFERENCE_RATE;
  $blocker = neural_video_blocker($db, $cfg, $p, 'wan22_ti2v', $d);
  $rows[] = ['profile' => $p, 'engine' => NEURAL_VIDEO_PROFILES[$p]['engine'], 'scenario' => $name, 'direction' => $d, 'timeout_s' => $timeout, 'max_micros' => $max, 'tariff' => $quote ? 'configurada' : 'referencia 0,000209 USD/s', 'available' => $blocker === null, 'blocker' => $blocker];
  $total += $max;
 }
 return [$rows, $total];
}

if (isset($args['plan']) || isset($args['enqueue'])) {
 [$rows, $total] = video_bench_plan($db, $cfg, $profiles);
 if (isset($args['plan'])) {
  foreach ($rows as $r) printf("%-12s %-10s %-9s %-10s %5d s  máx %.3f USD (%s)  %s\n", $r['profile'], $r['engine'], $r['scenario'], $r['direction']['camera'], $r['timeout_s'], $r['max_micros'] / 1e6, $r['tariff'], $r['available'] ? 'disponible' : 'bloqueado: '.mb_substr((string)$r['blocker'], 0, 90));
  printf("Total máximo de la matriz: %.3f USD (%d trabajos). Nada se ha encolado ni gastado.\n", $total / 1e6, count($rows));
  exit(0);
 }
 foreach (['tenant', 'brand', 'actor', 'confirm-max-usd'] as $k) if (!isset($args[$k])) { fwrite(STDERR, "Falta --$k\n"); exit(2); }
 if (sprintf('%.3f', $total / 1e6) !== sprintf('%.3f', (float)$args['confirm-max-usd'])) { fwrite(STDERR, sprintf("El máximo confirmado no coincide con el plan (%.3f USD). No se encola nada.\n", $total / 1e6)); exit(1); }
 if ($blocked = array_filter($rows, fn($r) => !$r['available'])) { fwrite(STDERR, "Hay perfiles bloqueados; quítalos de --profiles. No se encola nada.\n"); exit(1); }
 foreach ($rows as $r) {
  $id = neural_job_enqueue($db, (int)$args['tenant'], (int)$args['brand'], (int)$args['actor'], VIDEO_BENCH_SCENARIOS[$r['scenario']]['prompt'], $r['profile'], null, 'video-benchmark:'.gmdate('Ymd').':'.$r['scenario'], 'wan22_ti2v', $r['direction']);
  printf("Encolado #%d %s/%s (pendiente de autorización de gasto)\n", $id, $r['profile'], $r['scenario']);
 }
 audit($db, (int)$args['actor'], (int)$args['tenant'], 'video_benchmark.enqueue', 'neural_jobs', ['profiles' => $profiles, 'max_micros' => $total]);
 exit(0);
}

if (isset($args['report'])) {
 $q = $db->query("SELECT j.id,j.preset,j.direction,j.quality_status,j.cost_micros,r.provenance FROM neural_jobs j JOIN brand_resources r ON r.id=j.result_resource_id AND r.tenant_id=j.tenant_id WHERE j.status='done' AND j.direction IS NOT NULL ORDER BY j.preset,j.id");
 printf("%-6s %-12s %-10s %-10s %8s %8s %8s %8s %7s %-10s %s\n", 'job', 'perfil', 'cámara', 'veredicto', 'zoom%', 'lat%', 'local%', 'px/f', 'parp.', 'cámara de', 'coste USD');
 foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $j) {
  $p = json_decode((string)$j['provenance'], true) ?: []; $m = $p['neural_quality']['motion'] ?? null; if (!$m) continue;
  printf("%-6d %-12s %-10s %-10s %8.1f %8.1f %8.0f %8.2f %7.1f %-10s %s\n", $j['id'], $j['preset'], json_decode((string)$j['direction'], true)['camera'] ?? '?', (string)$j['quality_status'],
   100 * $m['camera']['zoom_total'], 100 * $m['camera']['pan_x_total'], 100 * $m['local']['active_fraction_median'], $m['median_displacement_px_per_frame'], $m['coherence']['flicker_luma_max'], $p['camera_motion_source'] ?? '?', $j['cost_micros'] === null ? '—' : sprintf('%.3f', $j['cost_micros'] / 1e6));
 }
 echo "Mediciones automáticas; realismo, estética y fidelidad al prompt requieren revisión visual.\n";
 exit(0);
}
fwrite(STDERR, "Uso: php bin/video-benchmark.php --plan | --report | --enqueue … (ver cabecera)\n"); exit(2);
