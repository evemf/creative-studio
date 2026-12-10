<?php
declare(strict_types=1);
// Build the shared starter library once for the whole platform (never per client).
//   php bin/starter-library.php                      build / resume variant 1
//   php bin/starter-library.php --only=id1,id2       selected concepts
//   php bin/starter-library.php --variant=2          renewal: a new variant for diversity
//   php bin/starter-library.php --status             inventory, quality and cost
// Zero-charge routes only: Cloudflare Workers Free (hard daily limit) and local FFmpeg.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/StarterLibrary.php';
$db = db(); $config = studio_config();
$opt = [];
foreach (array_slice($argv, 1) as $a) {
    if (str_starts_with($a, '--only=')) $opt['only'] = array_filter(explode(',', substr($a, 7)));
    elseif (str_starts_with($a, '--variant=')) $opt['variant'] = (int)substr($a, 10);
    elseif ($a === '--force') $opt['force'] = true;
    elseif ($a === '--status') $opt['status'] = true;
    else { fwrite(STDERR, "Opción desconocida: $a\n"); exit(2); }
}
if (!empty($opt['status'])) {
    foreach ($db->query("SELECT role,status,COUNT(*) n,SUM(units) units,ROUND(AVG(elapsed_ms)) ms,SUM(bytes) bytes,ROUND(AVG(JSON_EXTRACT(quality,'$.score')),2) score FROM starter_assets GROUP BY role,status ORDER BY role,status") as $r)
        printf("%-10s %-9s %3d  neuronas=%-6d media=%5.1fs  %6.1f MB  puntuación=%s\n", $r['role'], $r['status'], $r['n'], $r['units'], $r['ms'] / 1000, $r['bytes'] / 1048576, $r['score'] ?? '—');
    $u = $db->prepare('SELECT units FROM image_engine_usage WHERE engine=? AND day=?'); $u->execute(['cloudflare', gmdate('Y-m-d')]);
    echo 'Cuota Cloudflare usada hoy: ', (int)$u->fetchColumn(), " neuronas\n";
    exit(0);
}
$t0 = microtime(true);
$r = starter_library_build($db, $config, $opt);
printf("\nResumen: %d imágenes nuevas, %d composiciones, %d vídeos, %d conceptos ya completos, %d rechazadas en total, %d neuronas, %.1f s\n",
    $r['generated'], $r['composites'], $r['videos'], $r['skipped'], $r['rejected'], $r['units'], microtime(true) - $t0);
foreach ($r['errors'] as $e) echo "  pendiente: $e\n";
exit($r['errors'] ? 1 : 0);
