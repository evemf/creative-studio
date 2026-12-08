<?php
declare(strict_types=1);
/**
 * Real neural inference through the platform: starts gpu-workers/image on CPU,
 * registers it as the "worker" engine and runs background removal and ×4
 * upscaling as queued jobs (HTTP, auth, storage, provenance).
 * Needs Python with gpu-workers/image/requirements.txt and the models in
 * STUDIO_IMAGE_MODELS (default $HOME/.local/share/eveliax-studio/models, created by `python models.py`).
 */
require __DIR__.'/bootstrap.php';
require_once TEST_ROOT.'/src/ImageEngine.php';

$remote = rtrim(getenv('STUDIO_TEST_IMAGE_URL') ?: '', '/');
if ($remote !== '') {
    $token = getenv('STUDIO_TEST_IMAGE_TOKEN') ?: '';
    if (!preg_match('~^https://[a-zA-Z0-9.-]+(?::[0-9]{1,5})?$~D', $remote) || strlen($token) < 32 || (getenv('STUDIO_TEST_IMAGE_FREE_CONFIRMED') !== 'yes' && getenv('STUDIO_TEST_IMAGE_OWNED_CONFIRMED') !== 'yes' && getenv('STUDIO_TEST_IMAGE_FIXED_CONFIRMED') !== 'yes')) {
        echo "BLOCKED: endpoint HTTPS, token y confirmación de hardware propio, gratuito o cuota fija autorizada requeridos\n"; exit(77);
    }
    $url = $remote;
    $attestation = getenv('STUDIO_TEST_IMAGE_FIXED_CONFIRMED') === 'yes' ? 'fixed_hosting' : (getenv('STUDIO_TEST_IMAGE_OWNED_CONFIRMED') === 'yes' ? 'owned_hardware' : 'free_hardware');
    $db = test_db_fresh();
} else {
$models = getenv('STUDIO_IMAGE_MODELS') ?: ((getenv('HOME') ?: sys_get_temp_dir()).'/.local/share/eveliax-studio/models');
$python = is_executable(TEST_ROOT.'/.venv/bin/python3') ? TEST_ROOT.'/.venv/bin/python3' : 'python3';
exec(escapeshellarg($python).' -c "import onnxruntime, fastapi, uvicorn, PIL" 2>/dev/null', $o, $code);
if ($code !== 0 || !is_file("$models/isnet-general-use.onnx") || !is_file("$models/realesr-general-x4v3.pth")) {
    echo "BLOCKED: worker neuronal no disponible: configura STUDIO_TEST_IMAGE_URL o instala el worker local opcional\n";
    exit(77);
}
$db = test_db_fresh();
$token = bin2hex(random_bytes(20));
$port = 19000 + random_int(0, 900);
$proc = proc_open([$python, '-m', 'uvicorn', 'server:app', '--port', (string)$port, '--app-dir', TEST_ROOT.'/gpu-workers/image'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', 'php://stderr', 'w']], $pipes, TEST_ROOT, ['WORKER_TOKEN' => $token, 'MODEL_DIR' => $models, 'PATH' => getenv('PATH')]);
register_shutdown_function(fn() => is_resource($proc) && proc_terminate($proc));
$ready = false;
for ($i = 0; $i < 120; $i++) {
    $socket = @fsockopen('127.0.0.1', $port);
    if ($socket) { fclose($socket); $ready = true; break; }
    if (!proc_get_status($proc)['running']) break;
    usleep(250000);
}
check($ready, 'El worker local no ha arrancado; revisa stderr');
    $url = 'http://127.0.0.1:'.$port;
    $attestation = 'owned_hardware';
}
$config = array_replace(studio_config(), ['image_engine_secrets' => ['worker' => $token]]);
$t = test_tenant($db, 'Real');
$db->prepare('INSERT INTO users(tenant_id,email,password) VALUES(?,?,?)')->execute([$t, 'r@test', 'x']); $u = (int)$db->lastInsertId();
$db->prepare('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)')->execute([$t, 'Marca', '']); $brand = (int)$db->lastInsertId();
image_engine_save($db, 'worker', ['url' => $url, 'daily_cap' => 100, 'attestation' => $attestation, 'evidence' => 'Prueba de integración en infraestructura sin cargos por petición confirmada por el operador', 'enabled' => 1], $u);
check(image_engine_route($db, $config, 'remove_bg')['engine'] === 'worker', 'neural worker preferred over flat-background fallback');
check(image_engine_route($db, $config, 'upscale')['model'] === 'realesr-general-x4v3', 'Real-ESRGAN preferred over classic resampling');

// A product photo on a textured, uneven backdrop (the flat-background tool refuses it).
$im = imagecreatetruecolor(640, 800);
for ($y = 0; $y < 800; $y++) for ($x = 0; $x < 640; $x += 4) imagefilledrectangle($im, $x, $y, $x + 3, $y, imagecolorallocate($im, 150 + ($y >> 3) % 60 + random_int(0, 25), 140 + ($x >> 4) % 40, 120 + random_int(0, 30)));
imagefilledrectangle($im, 250, 220, 390, 660, imagecolorallocate($im, 40, 110, 60)); imagefilledrectangle($im, 295, 140, 345, 220, imagecolorallocate($im, 30, 30, 35));
ob_start(); imagepng($im); $bytes = ob_get_clean();
$src = image_store_resource($db, $t, $brand, $bytes, 'producto', []);
$start = microtime(true);
$j = image_job_enqueue($db, $config, $t, $brand, $u, ['operation' => 'remove_bg', 'source' => $src]);
image_jobs_work($db, $config, 1, $t);
$v = image_job_view($db, $t, $j);
check($v['status'] === 'completed', 'remove_bg via worker: '.$v['error']);
$cut = imagecreatefrompng(image_resource_path($db, $t, $brand, $v['resource']));
$alpha = fn($x, $y) => 127 - ((imagecolorat($cut, $x, $y) >> 24) & 0x7F);
check($alpha(320, 450) > 110 && $alpha(20, 20) < 20 && $alpha(600, 780) < 20, sprintf('real cut-out: subject %d, corners %d/%d (0–127)', $alpha(320, 450), $alpha(20, 20), $alpha(600, 780)));
$t1 = microtime(true) - $start;
$small = imagescale($im, 160, 200);
ob_start(); imagepng($small); $sb = ob_get_clean();
$src2 = image_store_resource($db, $t, $brand, $sb, 'pequeña', []);
$j2 = image_job_enqueue($db, $config, $t, $brand, $u, ['operation' => 'upscale', 'source' => $src2, 'scale' => 4]);
image_jobs_work($db, $config, 1, $t);
$v2 = image_job_view($db, $t, $j2);
check($v2['status'] === 'completed', 'upscale via worker: '.$v2['error']);
$d = getimagesize(image_resource_path($db, $t, $brand, $v2['resource']));
check($d[0] === 640 && $d[1] === 800, 'x4 size');
$prov = json_decode((string)$db->query('SELECT provenance FROM brand_resources WHERE id='.$v2['resource'])->fetchColumn(), true);
check($prov['model'] === 'realesr-general-x4v3' && str_contains($prov['license'], 'BSD'), 'provenance and licence');
$bad = image_engine_save($db, 'worker', ['url' => $url, 'daily_cap' => 100, 'attestation' => $attestation, 'evidence' => 'Prueba de integración en infraestructura sin cargos por petición confirmada por el operador', 'enabled' => 1], $u);
$j3 = image_job_enqueue($db, array_replace(studio_config(), ['image_engine_secrets' => ['worker' => str_repeat('z', 40)]]), $t, $brand, $u, ['operation' => 'remove_bg', 'source' => $src2]);
image_jobs_work($db, array_replace(studio_config(), ['image_engine_secrets' => ['worker' => str_repeat('z', 40)]]), 1, $t);
check(image_job_view($db, $t, $j3)['status'] === 'failed', 'wrong token rejected by the worker');
printf("Image worker real inference OK (%d checks; IS-Net + Real-ESRGAN; recorte %.1f s)\n", test_checks(), $t1);
