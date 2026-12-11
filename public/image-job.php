<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/ImageEngine.php';
require_once __DIR__.'/../src/ArtDirection.php';
require_once __DIR__.'/../src/BrandKit.php';
// JSON API for image operations, shared by the image lab and Design Studio.
//   POST  csrf, brand, operation, prompt, source, references[], mask (data URL), target (format), scale, width, height
//   GET   ?id=<job>[&advance=1]
session_boot();
$db = db();
$ctx = auth_require_role($db, 'editor');
$tenant = (int)$ctx['tenant'];
$uid = (int)$ctx['user']['id'];
$csrf = $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
session_write_close();
header('Content-Type: application/json');
header('Cache-Control: no-store');
$reply = function (int $code, array $body): never { http_response_code($code); echo json_encode($body, JSON_UNESCAPED_UNICODE); exit; };
$config = studio_config();
try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) $reply(403, ['error' => 'Sesión caducada: recarga la página']);
        $brand = (int)($_POST['brand'] ?? 0);
        $req = ['operation' => (string)($_POST['operation'] ?? ''), 'prompt' => (string)($_POST['prompt'] ?? ''), 'source' => (int)($_POST['source'] ?? 0),
            'references' => array_map('intval', (array)($_POST['references'] ?? [])), 'scale' => (int)($_POST['scale'] ?? 2), 'idem' => (string)($_POST['nonce'] ?? '')];
        if($req['operation']==='generate'&&($_POST['brand_scene']??'')!==''){
            $q=$db->prepare('SELECT id FROM brands WHERE id=? AND tenant_id=?');$q->execute([$brand,$tenant]);if(!$q->fetchColumn())throw new InvalidArgumentException('Marca no disponible');
            $req['prompt']=brand_scene_prompt((string)$_POST['brand_scene'],$req['prompt'],brand_kit($db,$tenant,$brand)['colors']??[]);
        }
        $formats = ['story' => [1080, 1920], 'portrait' => [1080, 1350], 'square' => [1080, 1080], 'wide' => [1920, 1080]];
        $fmt = (string)($_POST['format'] ?? 'portrait');
        if (!isset($formats[$fmt])) throw new InvalidArgumentException('Formato no válido');
        [$fw, $fh] = $formats[$fmt];
        $s = 1280 / max($fw, $fh);
        $req['width'] = intdiv((int)round($fw * $s), 16) * 16; $req['height'] = intdiv((int)round($fh * $s), 16) * 16;
        if ($req['operation'] === 'outpaint') $req['target'] = [$req['width'], $req['height']];
        if ($req['operation'] === 'inpaint') {
            $m = (string)($_POST['mask'] ?? '');
            if (!str_starts_with($m, 'data:image/png;base64,')) throw new InvalidArgumentException('Pinta la zona que quieres cambiar');
            $req['mask'] = base64_decode(substr($m, 22), true) ?: '';
        }
        $id = image_job_enqueue($db, $config, $tenant, $brand, $uid, $req);
        audit($db, $uid, $tenant, 'image.job', 'image_job:'.$id, ['operation' => $req['operation']]);
        $reply(200, ['job' => image_job_view($db, $tenant, $id)]);
    }
    $id = (int)($_GET['id'] ?? 0);
    if (!empty($_GET['advance'])) { @set_time_limit(150); image_jobs_work($db, $config, 1, $tenant); }
    $view = image_job_view($db, $tenant, $id);
    if (!$view) $reply(404, ['error' => 'Operación no encontrada']);
    $reply(200, ['job' => $view]);
} catch (InvalidArgumentException | RuntimeException $e) {
    $reply(400, ['error' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('image-job: '.$e->getMessage());
    $reply(500, ['error' => 'No se pudo procesar la imagen']);
}
