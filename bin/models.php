<?php
declare(strict_types=1);
/**
 * Model centre from the command line.
 *   php bin/models.php list              registry with status and licence
 *   php bin/models.php health            live runtime health (read-only)
 *   php bin/models.php check-updates     compare pinned revisions with Hugging Face (read-only)
 *   php bin/models.php evaluate speech   real Piper + Whisper evaluation, stored in model_evaluations
 */
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/ModelRegistry.php';
require_once __DIR__.'/../src/ImageEngine.php';
if (PHP_SAPI !== 'cli') exit(1);
$db = db(); $config = studio_config();
switch ($argv[1] ?? 'list') {
    case 'list':
        foreach (model_registry() as $k => $m) printf("%-16s %-10s %-14s %-34s %s\n", $k, $m['status'], $m['task'], mb_strimwidth($m['weights'], 0, 34, '…'), $m['label']);
        break;
    case 'health':
        foreach (model_runtime_health($db, $config) as $k => $h) printf("%s %-16s %s\n", $h['ok'] ? 'OK  ' : 'FALLA', $k, $h['detail']);
        break;
    case 'check-updates':
        foreach (model_check_updates($db) as $k => $r) echo $k.': '.(isset($r['error']) ? 'error '.$r['error'] : ($r['update'] ? 'NUEVA revisión '.$r['latest'] : 'al día').' · '.$r['license'])."\n";
        break;
    case 'evaluate':
        if (($argv[2] ?? '') !== 'speech') { fwrite(STDERR, "Evaluaciones disponibles: speech\n"); exit(2); }
        foreach (model_evaluate_speech($db, $config, 0) as $lang => $r) printf("%s recall=%.2f rtf=%s oído: %s\n", $lang, $r['recall'], $r['rtf'] ?? '-', $r['heard']);
        break;
    default:
        fwrite(STDERR, "Uso: php bin/models.php list|health|check-updates|evaluate speech\n"); exit(2);
}
