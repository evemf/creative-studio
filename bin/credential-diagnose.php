<?php
declare(strict_types=1);
/** Read-only credential diagnosis (same as Superadministración → Servicios). Never prints keys. */
if (PHP_SAPI !== 'cli') exit(1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/CredentialDiagnostics.php';
$db = db(); $config = studio_config();
$d = credential_runpod_diagnose($db, $config);
if (in_array('--json', $argv, true)) { echo json_encode($d, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n"; exit($d['verdict'] === 'ok' ? 0 : 1); }
echo "== Entorno\n"; foreach ($d['environment'] as $k => $v) printf("  %-12s %s\n", $k, $v);
echo "== RunPod · fuente efectiva: {$d['effective']} · {$d['verdict']}\n   {$d['verdict_text']}\n";
foreach ($d['sources'] as $s) {
    printf("-- %s: %s%s%s\n", $s['label'], $s['present'] ? 'presente' : 'ausente', $s['hint'] !== '' ? " · termina en {$s['hint']} · huella {$s['fingerprint']}" : '', $s['updated_at'] !== '' ? " · guardada {$s['updated_at']}" : '');
    if ($s['decrypt'] === 'error') echo "   descifrado: ERROR · {$s['decrypt_detail']}\n";
    if ($s['account']) echo "   cuenta (GraphQL): {$s['account']['state']} · {$s['account']['text']}\n";
    foreach ($s['endpoints'] as $e) echo "   {$e['capability']} {$e['endpoint']}: {$e['state']} · {$e['text']}\n";
    if ($s['verdict'] !== '') echo "   veredicto: {$s['verdict']} · {$s['verdict_text']}\n";
}
foreach ($d['notes'] as $n) echo "!! $n\n";
echo "Sin trabajos enviados, sin cambios en claves ni en autorizaciones de gasto.\n";
exit($d['verdict'] === 'ok' ? 0 : 1);
