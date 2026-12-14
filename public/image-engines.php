<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/AdminNavigation.php';
require_once __DIR__.'/../src/ImageEngine.php';
// Superadministration of image engines: activation, cost attestation, real tests and usage.
session_boot();
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; frame-ancestors 'none'; form-action 'self'; base-uri 'none'");
$db = db();
$ctx = auth_require_platform_admin($db);
$uid = (int)$ctx['user']['id'];
$config = studio_config();
$csrf = $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$msg = ''; $err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) throw new InvalidArgumentException('Sesión caducada');
        $engine = (string)($_POST['engine'] ?? '');
        if (!isset(image_engine_catalog()[$engine])) throw new InvalidArgumentException('Motor desconocido');
        if (($_POST['action'] ?? '') === 'save') {
            $cat = image_engine_catalog()[$engine] ?? throw new InvalidArgumentException('Motor desconocido');
            $secret = trim((string)($_POST['secret'] ?? ''));
            if ($secret !== '' && strlen($secret) < 20) throw new InvalidArgumentException('Clave demasiado corta');
            if ($engine === 'local') throw new InvalidArgumentException('Motor sin configuración');
            $db->beginTransaction();
            try {
                image_engine_save($db, $engine, $_POST, $uid);
                if ($secret !== '') service_store_key($db, $config, $cat['secret'], $secret, $uid);
                $db->commit();
            } catch (Throwable $e) {
                if ($db->inTransaction()) $db->rollBack();
                throw $e;
            }
            $msg = 'Conexión guardada. La disponibilidad depende de la autorización y la prueba del motor.';
        }
        if (!in_array($_POST['action'] ?? '', ['save','test'], true)) throw new InvalidArgumentException('Acción no válida');
        if (($_POST['action'] ?? '') === 'test') { $r = image_engine_test($db, $config, $engine); $msg = $r['ok'] ? 'Prueba real superada: '.$r['detail'] : ''; $err = $r['ok'] ? '' : 'Prueba fallida: '.$r['detail']; }
    } catch (Throwable $e) { $err = $e instanceof InvalidArgumentException || $e instanceof RuntimeException ? $e->getMessage() : 'No se pudo guardar'; }
}

/** Real acceptance test of an engine (one tiny call). Result stored for the dashboard. */
function image_engine_test(PDO $db, array $config, string $engine): array {
    $start = microtime(true);
    $tmp = null;
    try {
        $why = image_engine_blocker($db, $config, $engine);
        if ($why !== null) throw new RuntimeException($why);
        $st = image_engine_state($db, $engine);
        $tmp = tempnam(sys_get_temp_dir(), 'imgt');
        if ($tmp === false) throw new RuntimeException('No se pudo crear el archivo temporal');
        $im = imagecreatetruecolor(256, 256); imagefilledrectangle($im, 0, 0, 255, 255, imagecolorallocate($im, 250, 250, 250)); imagefilledellipse($im, 128, 128, 120, 120, imagecolorallocate($im, 200, 60, 40)); imagepng($im, $tmp);
        if ($engine === 'cloudflare') {
            if (!image_engine_reserve($db, 'cloudflare', image_engine_units('cloudflare', CF_KLEIN, 512, 512), (int)$st['settings']['daily_cap'])) throw new RuntimeException('Tope diario alcanzado');
            $bytes = image_cf_execute($st['settings'] + ['base_url' => $config['cloudflare_api_base'] ?? null], image_engine_secret($db, $config, 'cloudflare'), CF_KLEIN, 'generate', 'a ceramic coffee cup on a marble table, morning light, editorial photograph', ['width' => 512, 'height' => 512, 'seed' => 7], null, [], null);
        } elseif ($engine === 'worker') {
            $secret = image_engine_secret($db, $config, 'worker');
            $bytes = image_worker_execute($st['settings'], $secret, 'remove_bg', [], $tmp, null);
            $cut = @getimagesizefromstring($bytes);
            if (!$cut || $cut['mime'] !== 'image/png' || $cut[0] !== 256 || $cut[1] !== 256) throw new RuntimeException('Recorte neuronal: formato o dimensiones incorrectos');
            $up = @getimagesizefromstring(image_worker_execute($st['settings'], $secret, 'upscale', ['scale' => 2], $tmp, null));
            if (!$up || $up['mime'] !== 'image/png' || $up[0] !== 512 || $up[1] !== 512) throw new RuntimeException('Superresolución: formato o dimensiones incorrectos');
            if (!empty($st['settings']['advanced_retouch'])) {
                $ret = @getimagesizefromstring(image_worker_execute($st['settings'], $secret, 'retouch', [], $tmp, null));
                if (!$ret || $ret['mime'] !== 'image/png' || $ret[0] !== 256 || $ret[1] !== 256) throw new RuntimeException('Retoque OpenCV: formato o dimensiones incorrectos');
            }
        } else {
            $bytes = image_local_execute('retouch', [], $tmp);
        }
        $info = @getimagesizefromstring($bytes);
        if (!$info) throw new RuntimeException('La respuesta no es una imagen');
        $r = ['ok' => true, 'detail' => ($engine === 'worker' ? 'Recorte + ampliación x2'.(!empty($st['settings']['advanced_retouch']) ? ' + retoque OpenCV' : '').' · ' : '').sprintf('%s %dx%d en %.1f s', $info['mime'], $info[0], $info[1], microtime(true) - $start), 'at' => gmdate('c'), 'sample' => 'data:'.$info['mime'].';base64,'.base64_encode($bytes)];
    } catch (Throwable $e) {
        $r = ['ok' => false, 'detail' => $e->getMessage(), 'at' => gmdate('c')];
    } finally {
        if (is_string($tmp) && is_file($tmp)) unlink($tmp);
    }
    $db->prepare("INSERT INTO image_engines(id,enabled,settings,last_test) VALUES(?,0,'{}',?) ON DUPLICATE KEY UPDATE last_test=VALUES(last_test)")->execute([$engine, json_encode(array_diff_key($r, ['sample' => 1]))]);
    $_SESSION['engine_sample'][$engine] = $r['sample'] ?? null;
    return $r;
}

$usage = $db->query('SELECT engine, units, requests FROM image_engine_usage WHERE day=UTC_DATE()')->fetchAll(PDO::FETCH_UNIQUE);
$jobs = $db->query("SELECT engine, status, COUNT(*) n FROM image_jobs WHERE created_at>UTC_TIMESTAMP()-INTERVAL 7 DAY GROUP BY engine, status")->fetchAll();
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Motores de imagen</title>
<link rel="stylesheet" href="fonts/fonts.css"><link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css"><link rel="stylesheet" href="identity.css?v=10"><link rel="stylesheet" href="graphic-create.css"><script src="studio.js?v=24" defer></script><link rel="stylesheet" href="workspace-compact.css?v=1"><link rel="stylesheet" href="image-engines.css?v=3"><link rel="stylesheet" href="platform-nav.css?v=1"></head>
<body><main class="gx">
<?= auth_banner($db) ?><?=platform_navigation($db,'image-engines.php')?>
<header class="gx-head"><h1>Motores de imagen</h1>
<p>Generación, retoque y procesamiento · <a href="infrastructure.php">Infraestructura</a> · <a href="providers.php">Inteligencia textual</a> · <a href="engine-options.php">Herramientas creativas</a></p></header>
<?php if ($msg): ?><p class="gx-engine on" role="status"><?= h($msg) ?></p><?php endif; ?><?php if ($err): ?><p class="gx-alert" role="alert"><?= h($err) ?></p><?php endif; ?>
<section class="engine-list">
<?php foreach (image_engine_catalog() as $id => $cat): $st = image_engine_state($db, $id); $block = image_engine_blocker($db, $config, $id); $hasKey = $id !== 'local' && image_engine_secret($db, $config, $id) !== ''; ?>
<article class="engine-panel"><div class="gx-body">
<div class="engine-heading"><h3><?= h($id === 'cloudflare' ? 'Cloudflare · Generación de imágenes' : ($id === 'worker' ? 'Worker propio · Retoque neuronal' : 'Procesamiento básico (no neuronal)')) ?></h3><span class="engine-state <?= $block === null && !empty($st['last_test']['ok']) ? 'ready' : 'pending' ?>"><?= $block !== null ? 'No configurado / bloqueado' : (empty($st['last_test']) ? 'Pendiente de prueba' : (!empty($st['last_test']['ok']) ? 'Prueba superada' : 'Prueba fallida')) ?></span></div>
<?php if ($id === 'local'): ?><p>Herramientas auxiliares de píxeles (PHP GD). La prueba usa un patrón sintético; no acredita generación creativa ni superresolución neuronal.</p><?php endif; ?>
<?php if ($id === 'worker' && $block !== null): ?><p>Requiere un servidor remoto con el worker de retoque instalado. <a href="infrastructure.php">Preparar infraestructura</a></p><?php endif; ?>
<?php if ($block !== null): ?><p class="gx-warn"><?= h($block) ?></p><?php endif; ?>
<?php if ($id !== 'local'): $used = (int)($usage[$id]['units'] ?? 0); $cap = (int)($st['settings']['daily_cap'] ?? 0); ?><p class="engine-usage">Hoy: <?= $used ?> / <?= $cap ?> <?= h($cat['unit']) ?><?php if ($cap > 0): ?><progress aria-label="Consumo diario" value="<?= min($used,$cap) ?>" max="<?= $cap ?>"></progress><?php endif; ?></p><?php endif; ?><details><summary>Modelos y licencias</summary><ul><?php foreach ($cat['models'] as $model => $m): ?><li><strong><?= h($model) ?></strong>: <?= h(implode(', ', array_map(fn($o) => IMAGE_OPERATIONS[$o], $m['ops']))) ?> · <?= h($m['license']) ?></li><?php endforeach; ?>
<li><?= h($cat['privacy']) ?></li>
<?php if ($id !== 'local'): $u = $usage[$id] ?? ['units' => 0, 'requests' => 0]; ?><li>Hoy: <?= (int)$u['units'] ?> <?= h($cat['unit']) ?> en <?= (int)$u['requests'] ?> peticiones (tope <?= (int)($st['settings']['daily_cap'] ?? 0) ?>).</li><?php endif; ?>
<?php if ($st['last_test']): ?><li>Última prueba real: <?= $st['last_test']['ok'] ? 'superada' : 'fallida' ?> · <?= h($st['last_test']['detail']) ?> · <?= h($st['last_test']['at']) ?></li><?php endif; ?></ul></details>
<?php if (!empty($_SESSION['engine_sample'][$id])): ?><img src="<?= h($_SESSION['engine_sample'][$id]) ?>" alt="Resultado de la prueba" width="180"><?php endif; ?>
<?php if ($st['last_test']): ?><p>Última prueba: <?= h($st['last_test']['detail']) ?> · <?= h($st['last_test']['at']) ?></p><?php endif; ?>
<?php if ($id !== 'local'): ?>
<p class="engine-key-status"><?= $hasKey ? 'Credencial guardada · cifrada' : 'Token pendiente de guardar' ?></p>
<details class="engine-config" <?= $id === 'cloudflare' && !$hasKey ? 'open' : '' ?>><summary><?= $hasKey ? 'Editar conexión' : 'Configurar conexión' ?></summary><form method="post" class="gx-form"><input type="hidden" name="csrf" value="<?= h($csrf) ?>"><input type="hidden" name="engine" value="<?= $id ?>"><input type="hidden" name="action" value="save">
<?php if ($id === 'cloudflare'): ?><label>ID de cuenta de Cloudflare<input name="account_id" value="<?= h($st['settings']['account_id'] ?? '') ?>" pattern="[a-f0-9]{32}"></label><details><summary>Cuota y autorización</summary><label>Tope diario de neuronas (máx. 10.000 gratuitas)<input name="daily_cap" type="number" min="100" max="10000" value="<?= (int)($st['settings']['daily_cap'] ?? 9000) ?>"></label>
<?php else: ?><label class="gx-force"><input type="checkbox" name="advanced_retouch" value="1" <?= !empty($st['settings']['advanced_retouch']) ? 'checked' : '' ?>> Retoque avanzado OpenCV (requiere worker actualizado)</label><label>URL del worker<input name="url" value="<?= h($st['settings']['url'] ?? '') ?>" placeholder="https://tu-usuario-eveliax-image.hf.space"></label><details><summary>Cuota y autorización</summary><label>Peticiones diarias máximas<input name="daily_cap" type="number" min="10" max="5000" value="<?= (int)($st['settings']['daily_cap'] ?? 500) ?>"></label><?php endif; ?>
<label>Declaración de coste autorizado<select name="attestation"><option value="">Sin declarar (bloqueado)</option><?php foreach ($cat['attestations'] as $a): ?><option value="<?= $a ?>" <?= $st['attestation'] === $a ? 'selected' : '' ?>><?= h(IMAGE_ENGINE_ATTESTATIONS[$a]) ?></option><?php endforeach; ?></select></label>
<label>Evidencia comprobada<input name="evidence" value="<?= h($st['evidence']) ?>" placeholder="Qué has comprobado, dónde y cuándo"></label>
</details><label class="gx-force"><input type="checkbox" name="enabled" value="1" <?= $st['enabled'] ? 'checked' : '' ?>> Activado</label>
<?php if ($hasKey): ?><details><summary>Sustituir token</summary><?php endif; ?><label><?= $id === 'cloudflare' ? 'Token de API (Workers AI)' : 'Token del worker' ?><input name="secret" type="password" autocomplete="new-password" minlength="20" placeholder="<?= $hasKey ? 'Nuevo token' : 'Pega el token de API' ?>"></label><?php if ($hasKey): ?></details><?php endif; ?><button class="gx-btn">Guardar conexión</button></form></details>
<?php endif; ?>
<form method="post" class="gx-actions"><input type="hidden" name="csrf" value="<?= h($csrf) ?>"><input type="hidden" name="engine" value="<?= $id ?>"><button class="gx-btn" name="action" value="test" <?= $block !== null ? 'disabled' : '' ?>>Probar motor</button></form>
</div></article>
<?php endforeach; ?>
</section>
<section class="gx-recent"><h2>Últimos 7 días</h2><?php foreach ($jobs as $j): ?><p><?= h($j['engine']) ?> · <?= h($j['status']) ?>: <?= (int)$j['n'] ?></p><?php endforeach; ?><?php if (!$jobs): ?><p>Sin operaciones todavía.</p><?php endif; ?></section>
</main></body></html>
