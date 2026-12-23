<?php
declare(strict_types=1);
require_once __DIR__.'/Assets.php';
require_once __DIR__.'/Services.php';
require_once __DIR__.'/SpendGuard.php';
require_once __DIR__.'/ImageOps.php';

/**
 * Image engine for the graphic department.
 *
 * One registry, one queue and one selection rule for every image operation:
 * generation, generation from reference photos, instruction edits, inpainting,
 * outpainting, background removal, upscaling and retouching.
 *
 * Engines (chosen in December 2026, see PROJECT_STATE.md §Fase 1):
 *  - cloudflare: Workers AI, FLUX.2 [klein] 4B (Apache-2.0 weights; text-to-image,
 *    editing and up to 4 reference images) and FLUX.1 [schnell] (Apache-2.0).
 *    Free plan = 10,000 neurons/day; above it the API fails instead of billing.
 *    Blocked until the operator attests that the account is on Workers Free.
 *  - worker: our own container (gpu-workers/image): rembg/IS-Net background
 *    removal and Real-ESRGAN upscaling. Runs on a free Hugging Face CPU Space
 *    or the operator's own machine; blocked until that is attested.
 *  - local: PHP GD on the hosting itself (always available, zero cost): photo
 *    retouch, classic 2x resampling and removal of plain backgrounds.
 *
 * Nothing is ever silently replaced: if no engine can do an operation, the job
 * is refused with the reason and what to configure.
 */
const IMAGE_OPERATIONS = [
    'generate' => 'Generar imagen',
    'reference' => 'Generar desde fotos de referencia',
    'edit' => 'Editar con instrucciones',
    'inpaint' => 'Rellenar una zona',
    'outpaint' => 'Ampliar el encuadre',
    'remove_bg' => 'Quitar el fondo',
    'upscale' => 'Mejorar resolución',
    'retouch' => 'Retoque automático',
];
const CF_KLEIN = '@cf/black-forest-labs/flux-2-klein-4b';
const CF_SCHNELL = '@cf/black-forest-labs/flux-1-schnell';
const IMAGE_ENGINE_ATTESTATIONS = [
    'provider_hard_limit' => 'Plan gratuito con límite duro del proveedor (Cloudflare Workers Free)',
    'owned_hardware' => 'Hardware propio sin facturación externa',
    'fixed_hosting' => 'Servidor de cuota fija autorizado, sin cargos por petición ni escalado automático',
    'free_hardware' => 'Hardware gratuito del proveedor (Hugging Face Space «CPU basic»)',
];

function image_engine_catalog(): array {
    return [
        'cloudflare' => [
            'label' => 'Cloudflare Workers AI · FLUX.2 [klein] 4B',
            'cost' => 'free_quota', 'unit' => 'neuronas', 'free_daily' => 10000,
            'secret' => 'cloudflare_ai', 'attestations' => ['provider_hard_limit'],
            'privacy' => 'Cloudflare declara «zero data retention» para estos modelos.',
            'models' => [
                CF_KLEIN => ['ops' => ['generate', 'reference', 'edit', 'inpaint', 'outpaint'], 'quality' => 84, 'license' => 'Apache-2.0 (pesos FLUX.2 [klein] 4B)', 'max_refs' => 4],
                CF_SCHNELL => ['ops' => ['generate'], 'quality' => 70, 'license' => 'Apache-2.0 (pesos FLUX.1 [schnell])', 'max_refs' => 0],
            ],
            'pricing' => 'https://developers.cloudflare.com/workers-ai/platform/pricing/',
        ],
        'worker' => [
            'label' => 'Worker de imagen propio · rembg (IS-Net) + Real-ESRGAN + verificación de identidad (YuNet + SFace)',
            'cost' => 'free_hardware', 'unit' => 'peticiones', 'free_daily' => 0,
            'secret' => 'image_worker', 'attestations' => ['owned_hardware', 'free_hardware', 'fixed_hosting'],
            'privacy' => 'Las imágenes solo viajan a tu propio worker.',
            'models' => [
                'isnet-general-use' => ['ops' => ['remove_bg'], 'quality' => 86, 'license' => 'rembg MIT · IS-Net Apache-2.0', 'max_refs' => 0],
                'realesr-general-x4v3' => ['ops' => ['upscale'], 'quality' => 82, 'license' => 'Real-ESRGAN BSD-3-Clause', 'max_refs' => 0],
                'opencv-retouch' => ['ops' => ['retouch'], 'quality' => 80, 'license' => 'OpenCV Apache-2.0 · procesamiento no generativo', 'max_refs' => 0],
            ],
        ],
        'local' => [
            'label' => 'Procesamiento básico de píxeles (PHP GD, no neuronal)',
            'cost' => 'free', 'unit' => 'peticiones', 'free_daily' => 0,
            'secret' => '', 'attestations' => [],
            'privacy' => 'No sale del servidor.',
            'models' => [
                'gd-retouch' => ['ops' => ['retouch'], 'quality' => 70, 'license' => 'Código propio', 'max_refs' => 0],
                'gd-lanczos' => ['ops' => ['upscale'], 'quality' => 45, 'license' => 'Código propio (no neuronal)', 'max_refs' => 0],
                'gd-flat-background' => ['ops' => ['remove_bg'], 'quality' => 40, 'license' => 'Código propio (solo fondos lisos)', 'max_refs' => 0],
            ],
        ],
    ];
}

/** Stored settings of an engine merged with the catalog. */
function image_engine_state(PDO $db, string $id): array {
    $s = $db->prepare('SELECT * FROM image_engines WHERE id=?');
    $s->execute([$id]);
    $row = $s->fetch() ?: [];
    return [
        'enabled' => $id === 'local' || !empty($row['enabled']),
        'settings' => json_decode((string)($row['settings'] ?? '{}'), true) ?: [],
        'attestation' => (string)($row['attestation'] ?? ''),
        'attested_at' => $row['attested_at'] ?? null,
        'evidence' => (string)($row['evidence'] ?? ''),
        'exhausted_until' => $row['exhausted_until'] ?? null,
        'last_test' => json_decode((string)($row['last_test'] ?? 'null'), true),
    ];
}

function image_engine_save(PDO $db, string $id, array $input, int $userId): void {
    $cat = image_engine_catalog()[$id] ?? throw new InvalidArgumentException('Motor desconocido');
    if ($id === 'local') throw new InvalidArgumentException('El procesado local no necesita configuración');
    $settings = [];
    if ($id === 'cloudflare') {
        $acc = trim((string)($input['account_id'] ?? ''));
        if ($acc !== '' && !preg_match('/^[a-f0-9]{32}$/D', $acc)) throw new InvalidArgumentException('El ID de cuenta de Cloudflare tiene 32 caracteres hexadecimales');
        $cap = (int)($input['daily_cap'] ?? 9000);
        if ($cap < 100 || $cap > 10000) throw new InvalidArgumentException('El tope diario debe estar entre 100 y 10.000 neuronas (cuota gratuita)');
        $settings = ['account_id' => $acc, 'daily_cap' => $cap];
    } else {
        $url = rtrim(trim((string)($input['url'] ?? '')), '/');
        if ($url !== '' && !preg_match('~^(https://[a-zA-Z0-9.-]+(:[0-9]{1,5})?|http://(127\.0\.0\.1|localhost|[a-z0-9][a-z0-9_-]{0,62})(:[0-9]{1,5})?)$~D', $url)) throw new InvalidArgumentException('URL del worker: HTTPS, localhost o un nombre interno de Docker (p. ej. http://eveliax-image:7860)');
        $settings = ['url' => $url, 'daily_cap' => max(10, min(5000, (int)($input['daily_cap'] ?? 500))), 'advanced_retouch' => !empty($input['advanced_retouch'])];
    }
    $att = (string)($input['attestation'] ?? '');
    if ($att !== '' && !in_array($att, $cat['attestations'], true)) throw new InvalidArgumentException('Declaración de coste no válida para este motor');
    $evidence = trim((string)($input['evidence'] ?? ''));
    if ($att !== '' && mb_strlen($evidence) < 10) throw new InvalidArgumentException('Describe la evidencia (p. ej. «Panel Cloudflare: plan Workers Free, sin método de pago, 06/12/2026»)');
    $enabled = !empty($input['enabled']);
    $db->prepare('INSERT INTO image_engines(id,enabled,settings,attestation,attested_at,evidence) VALUES(?,?,?,?,?,?)
        ON DUPLICATE KEY UPDATE enabled=VALUES(enabled),settings=VALUES(settings),attestation=VALUES(attestation),attested_at=VALUES(attested_at),evidence=VALUES(evidence)')
        ->execute([$id, (int)$enabled, json_encode($settings), $att, $att !== '' ? gmdate('Y-m-d') : null, mb_substr($evidence, 0, 255)]);
    audit($db, $userId, null, 'image_engine.save', 'engine:'.$id, ['enabled' => $enabled, 'attestation' => $att]);
}

/**
 * Why an engine cannot run now (null = it can). Checks enablement, credentials,
 * cost attestation (≤ 90 days), emergency stop and the provider's daily window.
 */
function image_engine_blocker(PDO $db, array $config, string $id): ?string {
    $cat = image_engine_catalog()[$id];
    if ($id === 'local') return null;
    $st = image_engine_state($db, $id);
    if (!$st['enabled']) return 'Motor desactivado';
    if ($id === 'cloudflare' && empty($st['settings']['account_id'])) return 'Falta el ID de cuenta de Cloudflare';
    if ($id === 'worker' && empty($st['settings']['url'])) return 'Falta la URL del worker';
    if (image_engine_secret($db, $config, $id) === '') return 'Falta la credencial en Superadministración › Servicios';
    if (!in_array($st['attestation'], $cat['attestations'], true)) return 'Sin declaración de coste autorizado: bloqueado para evitar cargos';
    $d = $st['attested_at'] ? DateTimeImmutable::createFromFormat('!Y-m-d', (string)$st['attested_at'], new DateTimeZone('UTC')) : false;
    if (!$d || $d < new DateTimeImmutable('-'.FREE_QUOTA_ATTESTATION_MAX_AGE_DAYS.' days', new DateTimeZone('UTC'))) return 'La declaración de coste ha caducado (90 días): revísala';
    if ((new SpendGuard($db))->stopped($id)) return 'Parada de emergencia activa';
    if ($st['exhausted_until'] && strtotime($st['exhausted_until'].' UTC') > time()) return 'Cuota gratuita del día agotada (se reanuda a las 00:00 UTC)';
    return null;
}

function image_engine_secret(PDO $db, array $config, string $id): string {
    $svc = image_engine_catalog()[$id]['secret'] ?? '';
    if ($svc === '') return '';
    if (isset($config['image_engine_secrets'][$id])) return (string)$config['image_engine_secrets'][$id]; // isolated tests
    try { return service_key($db, $config, $svc); } catch (Throwable) { return ''; }
}

/** Estimated provider units for one call (Cloudflare neurons, published per-tile rates). */
function image_engine_units(string $engine, string $model, int $w, int $h, int $refs = 0): int {
    if ($engine !== 'cloudflare') return 1;
    $tiles = (int)(ceil($w / 512) * ceil($h / 512));
    if ($model === CF_SCHNELL) return (int)ceil($tiles * 4.80 + 4 * 9.60);
    return (int)ceil($tiles * 26.05 + $refs * 5.37);
}

/** Success rate of the last 50 finished jobs of an engine/model (null = no history). */
function image_engine_history(PDO $db, string $engine, string $model,?string $operation=null): ?float {
    $sql="SELECT status FROM image_jobs WHERE engine=? AND model=? AND status IN ('completed','failed')";
    $args=[$engine,$model];if($operation!==null){$sql.=" AND operation=?";$args[]=$operation;}
    $s = $db->prepare($sql." ORDER BY id DESC LIMIT 50");
    $s->execute($args);
    $r = $s->fetchAll(PDO::FETCH_COLUMN);
    return $r ? count(array_filter($r, fn($x) => $x === 'completed')) / count($r) : null;
}

/**
 * Pick the engine/model for an operation. Considers capability, availability,
 * cost (only zero-charge routes), quality, references needed and history.
 * Returns the choice, the reasons and the rejected alternatives.
 */
function image_engine_route(PDO $db, array $config, string $op, int $refs = 0, string $profile = 'quality'): array {
    if (!isset(IMAGE_OPERATIONS[$op])) throw new InvalidArgumentException('Operación de imagen no válida');
    $best = null; $rejected = [];
    foreach (image_engine_catalog() as $engine => $cat) {
        foreach ($cat['models'] as $model => $m) {
            if (!in_array($op, $m['ops'], true)) continue;
            if ($model === 'opencv-retouch' && empty(image_engine_state($db, 'worker')['settings']['advanced_retouch'])) continue;
            if ($refs > $m['max_refs']) { $rejected[] = [$cat['label'].' · '.$model, 'No admite '.$refs.' imágenes de referencia']; continue; }
            $why = image_engine_blocker($db, $config, $engine);
            if ($why !== null) { $rejected[] = [$cat['label'].' · '.$model, $why]; continue; }
            $hist = image_engine_history($db, $engine, $model,$op);
            $score = $m['quality'] + ($hist === null ? 0 : (int)round(($hist - 0.9) * 40));
            if ($profile === 'economy' && $engine === 'cloudflare') $score -= $model === CF_KLEIN ? 10 : 0;
            if (!$best || $score > $best['score']) $best = ['engine' => $engine, 'model' => $model, 'score' => $score, 'label' => $cat['label'], 'license' => $m['license'], 'history' => $hist];
        }
    }
    if (!$best) {
        $detail = implode('; ', array_map(fn($r) => $r[0].': '.$r[1], $rejected)) ?: 'ningún motor admite esta operación';
        throw new RuntimeException(IMAGE_OPERATIONS[$op].' no está disponible ahora. '.$detail.'. No se ha realizado ningún cargo ni se ha sustituido el resultado.');
    }
    $best['rejected'] = $rejected;
    return $best;
}

/** Reserve provider units in the global daily ledger. False = would exceed the cap. */
function image_engine_reserve(PDO $db, string $engine, int $units, int $cap): bool {
    $day = gmdate('Y-m-d');
    $db->prepare('INSERT INTO image_engine_usage(engine,day,units,requests) VALUES(?,?,0,0) ON DUPLICATE KEY UPDATE units=units')->execute([$engine, $day]);
    $s = $db->prepare('UPDATE image_engine_usage SET units=units+?, requests=requests+1 WHERE engine=? AND day=? AND units+?<=?');
    $s->execute([$units, $engine, $day, $units, $cap]);
    return $s->rowCount() === 1;
}

function image_engine_release(PDO $db, string $engine, int $units): void {
    $db->prepare('UPDATE image_engine_usage SET units=GREATEST(0,units-?) WHERE engine=? AND day=?')->execute([$units, $engine, gmdate('Y-m-d')]);
}

// ---------------------------------------------------------------- queue

/**
 * Queue an image operation for a brand. Idempotent: the same request returns the same job.
 * $req: operation, prompt, source (resource id), references (ids), width, height, seed,
 *       mask (PNG bytes, inpaint), target (outpaint: [w,h]), scale (upscale), proposal, slot.
 */
function image_job_enqueue(PDO $db, array $config, int $tenant, int $brand, int $user, array $req, ?int $avatarId = null): int {
    $op = (string)($req['operation'] ?? '');
    if (!isset(IMAGE_OPERATIONS[$op])) throw new InvalidArgumentException('Operación de imagen no válida');
    $prompt = trim((string)($req['prompt'] ?? ''));
    $needsPrompt = in_array($op, ['generate', 'reference', 'edit', 'inpaint'], true);
    if ($needsPrompt && (mb_strlen($prompt) < 3 || mb_strlen($prompt) > 2000)) throw new InvalidArgumentException('Describe la imagen o el cambio (3–2000 caracteres)');
    if (!$needsPrompt && mb_strlen($prompt) > 2000) throw new InvalidArgumentException('Instrucción demasiado larga');
    $refs = array_values(array_unique(array_map('intval', (array)($req['references'] ?? []))));
    if (count($refs) > 4) throw new InvalidArgumentException('Máximo 4 imágenes de referencia');
    $source = (int)($req['source'] ?? 0) ?: null;
    if (in_array($op, ['edit', 'inpaint', 'outpaint', 'remove_bg', 'upscale', 'retouch'], true) && !$source) throw new InvalidArgumentException('Selecciona la imagen que quieres procesar');
    $avatar = null;
    if ($avatarId !== null) {
        require_once __DIR__.'/AvatarIdentity.php';
        if ($op !== 'reference' || $refs || $source || !empty($req['proposal'])) throw new InvalidArgumentException('Operación de avatar no válida');
        avatar_owned($db,$tenant,$brand,$avatarId,$user);
        $avatar=avatar_job_references($db,$tenant,$brand,$avatarId);
    }
    if ($op === 'reference' && !$refs && !$avatar) throw new InvalidArgumentException('Elige al menos una fotografía de referencia');
    foreach (array_filter(array_merge([$source], $refs)) as $rid) image_resource_path($db, $tenant, $brand, $rid);
    $w = (int)($req['width'] ?? 1024); $h = (int)($req['height'] ?? 1024);
    if ($w < 256 || $h < 256 || $w > 2048 || $h > 2048) throw new InvalidArgumentException('Tamaño de 256 a 2048 px por lado');
    $profile = $req['profile'] ?? 'quality';
    if (!is_string($profile) || !in_array($profile, ['quality', 'balanced', 'economy'], true)) throw new InvalidArgumentException('Perfil de imagen no válido');
    $seed = $req['seed'] ?? null;
    if ($seed !== null && (filter_var($seed, FILTER_VALIDATE_INT) === false || (int)$seed < 0 || (int)$seed > 2147483646)) throw new InvalidArgumentException('Semilla de imagen no válida');
    $params = ['width' => intdiv($w, 16) * 16, 'height' => intdiv($h, 16) * 16, 'seed' => (int)($seed ?? random_int(1, 2147483646)), 'references' => $refs, 'profile' => $profile];
    if ($avatar) {$params['avatar_id']=$avatarId;$params['avatar_hashes']=$avatar['hashes'];}
    $refCount=count($refs)+count($avatar['hashes']??[]);
    if ($op === 'upscale') $params['scale'] = in_array((int)($req['scale'] ?? 2), [2, 4], true) ? (int)$req['scale'] : 2;
    if ($op === 'outpaint') {
        $t = $req['target'] ?? null;
        if (!is_array($t) || count($t) !== 2 || $t[0] < 256 || $t[1] < 256 || $t[0] > 2048 || $t[1] > 2048) throw new InvalidArgumentException('Indica el formato de destino');
        $params['target'] = [(int)$t[0], (int)$t[1]];
    }
    if ($op === 'inpaint') {
        $mask = (string)($req['mask'] ?? '');
        $info = $mask !== '' ? @getimagesizefromstring($mask) : false;
        if (!$info || $info['mime'] !== 'image/png' || strlen($mask) > 4 * 1024 * 1024) throw new InvalidArgumentException('Pinta la zona que quieres cambiar');
        $name = 'mask-'.bin2hex(random_bytes(16));
        asset_require_space(strlen($mask));
        if (!is_dir(asset_root())) mkdir(asset_root(), 0700, true);
        file_put_contents(asset_root().'/'.$name, $mask);
        $params['mask'] = $name;
    }
    $proposal = (int)($req['proposal'] ?? 0) ?: null;
    $slot = (string)($req['slot'] ?? '');
    if ($slot !== '' && !preg_match('/^[a-z0-9:_-]{1,40}$/D', $slot)) throw new InvalidArgumentException('Hueco de imagen no válido');
    $idem = sha1(json_encode([$brand, $op, $prompt, $source, $refs, $params['width'], $params['height'], $params['scale'] ?? 0, $params['target'] ?? 0, $proposal, $slot, $avatarId, $avatar['hashes']??null, $req['idem'] ?? null, $op === 'inpaint' ? sha1((string)$req['mask']) : '']));
    // An explicit new seed/profile must actually request a new variant; implicit retries remain idempotent.
    if ($seed !== null || $profile !== 'quality') $idem = sha1($idem.'|'.($seed === null ? 'auto' : (string)(int)$seed).'|'.$profile);
    $s = $db->prepare('SELECT id FROM image_jobs WHERE tenant_id=? AND idem_key=?');
    $s->execute([$tenant, $idem]);
    if ($existing = $s->fetchColumn()) { if (isset($params['mask'])) @unlink(asset_root().'/'.$params['mask']); return (int)$existing; }
    try {
        $route = image_engine_route($db, $config, $op, $refCount + (in_array($op, ['edit', 'inpaint', 'outpaint'], true) ? 1 : 0), $profile);
    } catch (Throwable $e) {
        if (isset($params['mask'])) @unlink(asset_root().'/'.$params['mask']);
        throw $e;
    }
    $outW = $op === 'outpaint' ? $params['target'][0] : $params['width'];
    $outH = $op === 'outpaint' ? $params['target'][1] : $params['height'];
    $units = image_engine_units($route['engine'], $route['model'], $outW, $outH, $refCount + ($source && $route['engine'] === 'cloudflare' ? 1 : 0));
    $db->beginTransaction();
    try {
        // The daily allowance belongs to the tenant, not to an individual brand.
        $q = $db->prepare('SELECT id FROM tenants WHERE id=? AND active=1 FOR UPDATE');
        $q->execute([$tenant]);
        if (!$q->fetchColumn()) throw new InvalidArgumentException('Cliente no disponible');
        $q = $db->prepare('SELECT id FROM brands WHERE id=? AND tenant_id=? FOR UPDATE');
        $q->execute([$brand, $tenant]);
        if (!$q->fetchColumn()) throw new InvalidArgumentException('Marca no disponible');
        $s->execute([$tenant, $idem]);
        if ($existing = $s->fetchColumn()) {
            $db->commit();
            if (isset($params['mask'])) @unlink(asset_root().'/'.$params['mask']);
            return (int)$existing;
        }
        $limit = (int)($config['image_jobs_per_tenant_day'] ?? 80);
        $q = $db->prepare("SELECT COUNT(*) FROM image_jobs WHERE tenant_id=? AND created_at>UTC_TIMESTAMP()-INTERVAL 1 DAY");
        $q->execute([$tenant]);
        if ((int)$q->fetchColumn() >= $limit) throw new RuntimeException('Límite diario de '.$limit.' operaciones de imagen para este cliente');
        $db->prepare('INSERT INTO image_jobs(tenant_id,brand_id,user_id,idem_key,operation,engine,model,prompt,params,source_resource_id,next_at,units_est,proposal_id,slot) VALUES(?,?,?,?,?,?,?,?,?,?,UTC_TIMESTAMP(),?,?,?)')
            ->execute([$tenant, $brand, $user, $idem, $op, $route['engine'], $route['model'], $prompt, json_encode($params), $source, $units, $proposal, $slot]);
        $id = (int)$db->lastInsertId();
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        if (isset($params['mask'])) @unlink(asset_root().'/'.$params['mask']);
        throw $e;
    }
    return $id;
}

function image_resource_path(PDO $db, int $tenant, int $brand, int $id): string {
    $s = $db->prepare("SELECT filename FROM brand_resources WHERE id=? AND tenant_id=? AND brand_id=? AND mime IN ('image/jpeg','image/png')");
    $s->execute([$id, $tenant, $brand]);
    $f = $s->fetchColumn();
    if (!is_string($f) || !preg_match('/^[a-f0-9]{48}$/D', $f) || !is_file(asset_root().'/'.$f)) throw new InvalidArgumentException('Imagen no disponible para esta marca');
    return asset_root().'/'.$f;
}

/** Public view of a job for the interface (no internal paths). */
function image_job_view(PDO $db, int $tenant, int $id): ?array {
    $s = $db->prepare('SELECT id,operation,engine,model,status,attempts,error,result_resource_id,next_at,proposal_id,slot,units_est FROM image_jobs WHERE id=? AND tenant_id=?');
    $s->execute([$id, $tenant]);
    $j = $s->fetch();
    if (!$j) return null;
    $cat = image_engine_catalog()[$j['engine']] ?? ['label' => $j['engine']];
    return ['id' => (int)$j['id'], 'operation' => $j['operation'], 'label' => IMAGE_OPERATIONS[$j['operation']] ?? $j['operation'], 'engine' => $cat['label'], 'model' => $j['model'],
        'status' => $j['status'], 'attempts' => (int)$j['attempts'], 'error' => $j['error'], 'resource' => $j['result_resource_id'] ? (int)$j['result_resource_id'] : null, 'waiting_until' => $j['status'] === 'queued' ? $j['next_at'] : null];
}

/**
 * Process due jobs. Several workers may run: a job is claimed with a conditional
 * update and a 5-minute lease; a crashed worker's job is picked up again.
 */
function image_jobs_work(PDO $db, array $config, int $max = 3, ?int $tenant = null, ?callable $http = null, bool $campaignOnly = false, bool $proposalOnly=false): int {
    $done = 0;
    for ($n = 0; $n < $max; $n++) {
        $sql = "SELECT id FROM image_jobs WHERE ((status='queued' AND next_at<=UTC_TIMESTAMP()) OR (status='running' AND lease_until<UTC_TIMESTAMP()))".($tenant ? ' AND tenant_id='.(int)$tenant : '').($campaignOnly?' AND (EXISTS (SELECT 1 FROM campaign_image_links l WHERE l.image_job_id=image_jobs.id AND l.tenant_id=image_jobs.tenant_id) OR EXISTS (SELECT 1 FROM campaign_art_edits a JOIN jobs j ON j.id=a.job_id AND j.tenant_id=a.tenant_id AND j.brand_id=image_jobs.brand_id WHERE a.tenant_id=image_jobs.tenant_id AND JSON_CONTAINS(JSON_EXTRACT(a.document,\'$.reel_scenes\'),JSON_OBJECT(\'image_job_id\',image_jobs.id))))':'').($proposalOnly?" AND EXISTS (SELECT 1 FROM production_items i JOIN auto_proposal_batches a ON a.order_id=i.order_id AND a.tenant_id=i.tenant_id AND a.brand_id=i.brand_id AND a.status='dispatched' WHERE i.tenant_id=image_jobs.tenant_id AND i.brand_id=image_jobs.brand_id AND i.image_job_id=image_jobs.id)":'').' ORDER BY next_at,id LIMIT 5';
        $claimed = null;
        foreach ($db->query($sql)->fetchAll(PDO::FETCH_COLUMN) as $id) {
            $u = $db->prepare("UPDATE image_jobs SET status='running', attempts=attempts+1, lease_until=UTC_TIMESTAMP()+INTERVAL 5 MINUTE WHERE id=? AND ((status='queued' AND next_at<=UTC_TIMESTAMP()) OR (status='running' AND lease_until<UTC_TIMESTAMP()))");
            $u->execute([$id]);
            if ($u->rowCount() === 1) { $claimed = (int)$id; break; }
        }
        if ($claimed === null) break;
        image_job_run($db, $config, $claimed, $http);
        $done++;
    }
    return $done;
}

final class ImageEngineQuota extends RuntimeException {}
final class ImageEngineTransient extends RuntimeException {}

function image_job_run(PDO $db, array $config, int $id, ?callable $http = null): void {
    $s = $db->prepare('SELECT j.*, t.active FROM image_jobs j JOIN tenants t ON t.id=j.tenant_id WHERE j.id=?');
    $s->execute([$id]);
    $j = $s->fetch();
    if (!$j) return;
    $params = json_decode($j['params'], true) ?: [];
    $fail = function (string $msg, string $status = 'failed', ?string $next = null) use ($db, $id, $params) {
        $db->prepare('UPDATE image_jobs SET status=?, error=?, lease_until=NULL, next_at=COALESCE(?,next_at) WHERE id=?')->execute([$status, mb_substr($msg, 0, 400), $next, $id]);
        if ($status === 'failed' && !empty($params['mask'])) @unlink(asset_root().'/'.$params['mask']);
    };
    if (!$j['active']) { $fail('Cliente inactivo'); return; }
    $reserved = 0;
    $providerReturned = false;
    try {
        $avatarRefs=[];
        if(isset($params['avatar_id'])){
            require_once __DIR__.'/AvatarIdentity.php';
            if($j['engine']!=='cloudflare'||$j['model']!==CF_KLEIN||$j['operation']!=='reference')throw new InvalidArgumentException('Motor no autorizado para esta identidad.');
            $avatarRefs=avatar_job_references($db,(int)$j['tenant_id'],(int)$j['brand_id'],(int)$params['avatar_id'],$params['avatar_hashes']??[])['paths'];
        }
        $blocker = image_engine_blocker($db, $config, $j['engine']);
        if ($blocker !== null) {
            if(isset($params['avatar_id']))throw new InvalidArgumentException('Motor autorizado no disponible: '.$blocker);
            // Engine became unavailable after queueing: try another eligible route once, never a lesser substitute silently.
            $route = image_engine_route($db, $config, $j['operation'], count($params['references'] ?? []) + ($j['source_resource_id'] && in_array($j['operation'], ['edit', 'inpaint', 'outpaint'], true) ? 1 : 0), $params['profile'] ?? 'quality');
            $w = $params['target'][0] ?? $params['width'];
            $h = $params['target'][1] ?? $params['height'];
            $units = image_engine_units($route['engine'], $route['model'], $w, $h, count($params['references'] ?? []) + ($j['source_resource_id'] && $route['engine'] === 'cloudflare' ? 1 : 0));
            $db->prepare('UPDATE image_jobs SET engine=?, model=?, units_est=? WHERE id=?')->execute([$route['engine'], $route['model'], $units, $id]);
            $j['engine'] = $route['engine']; $j['model'] = $route['model']; $j['units_est'] = $units;
        }
        $st = image_engine_state($db, $j['engine']);
        $cap = (int)($st['settings']['daily_cap'] ?? 0);
        if ($j['engine'] !== 'local') {
            if (!image_engine_reserve($db, $j['engine'], (int)$j['units_est'], $cap)) throw new ImageEngineQuota('Tope diario gratuito alcanzado ('.$cap.' '.image_engine_catalog()[$j['engine']]['unit'].')');
            $reserved = (int)$j['units_est'];
        }
        $src = $j['source_resource_id'] ? image_resource_path($db, (int)$j['tenant_id'], (int)$j['brand_id'], (int)$j['source_resource_id']) : null;
        $refs = array_map(fn($r) => image_resource_path($db, (int)$j['tenant_id'], (int)$j['brand_id'], (int)$r), $params['references'] ?? []);
        if($avatarRefs)$refs=$avatarRefs;
        $secret = image_engine_secret($db, $config, $j['engine']);
        $bytes = match ($j['engine']) {
            'cloudflare' => image_cf_execute($st['settings'] + ['base_url' => $config['cloudflare_api_base'] ?? null], $secret, $j['model'], $j['operation'], $j['prompt'], $params, $src, $refs, $http),
            'worker' => image_worker_execute($st['settings'], $secret, $j['operation'], $params, (string)$src, $http),
            'local' => image_local_execute($j['operation'], $params, (string)$src),
        };
        $providerReturned = true;
        $info = @getimagesizefromstring($bytes);
        if (!$info || !in_array($info['mime'], ['image/png', 'image/jpeg'], true) || $info[0] < 64 || $info[1] < 64 || $info[0] * $info[1] > 40000000) throw new RuntimeException('El motor devolvió una imagen no válida');
        if ($j['operation'] === 'inpaint') $bytes = image_composite_inpaint((string)$src, $bytes, asset_root().'/'.$params['mask']);
        if ($j['operation'] === 'outpaint') $bytes = image_composite_outpaint((string)$src, $bytes, $params['target']);
        $cat = image_engine_catalog()[$j['engine']];
        $provenance = ['job' => $id, 'operation' => $j['operation'], 'engine' => $cat['label'], 'model' => $j['model'], 'license' => $cat['models'][$j['model']]['license'] ?? '',
            'prompt' => $j['prompt'], 'seed' => $j['model'] === CF_SCHNELL ? null : ($params['seed'] ?? null), 'source' => $j['source_resource_id'] ? (int)$j['source_resource_id'] : null, 'references' => $params['references'] ?? [], 'created' => gmdate('c')];
        if(in_array($j['operation'],['generate','reference'],true))$provenance['technical_image_review']=image_ops_generated_review($bytes,(int)($params['width']??0),(int)($params['height']??0));
        $identityNote = '';
        if(isset($params['avatar_id'])){
            $current=avatar_job_references($db,(int)$j['tenant_id'],(int)$j['brand_id'],(int)$params['avatar_id'],$params['avatar_hashes']??[]);
            $provenance['avatar_id']=(int)$params['avatar_id'];
            $provenance['synthetic_identity']=true;
            // Frontal views only: SFace aligns frontal faces; pure profiles lower the score without saying anything about identity.
            $frontal=array_values(array_filter($current['paths'],fn($path,$i)=>in_array($current['poses'][$i]??'',['front','three_quarter'],true),ARRAY_FILTER_USE_BOTH));
            $provenance['identity_check']=image_identity_check($db,$config,$frontal,$bytes,$http);
            $identityNote=image_identity_note($provenance['identity_check']);
        }
        $resource = image_store_resource($db, (int)$j['tenant_id'], (int)$j['brand_id'], $bytes, IMAGE_OPERATIONS[$j['operation']].' #'.$id, $provenance);
        // A generated person who does not look like the authorised identity is kept for review, never placed automatically.
        if ($j['proposal_id'] && !str_starts_with($identityNote, 'Revisión')) design_proposal_fill_slot($db, (int)$j['tenant_id'], (int)$j['proposal_id'], (string)$j['slot'], $resource);
        $db->prepare("UPDATE image_jobs SET status='completed', error=?, result_resource_id=?, lease_until=NULL WHERE id=?")->execute([$identityNote, $resource, $id]);
        if (!empty($params['mask'])) @unlink(asset_root().'/'.$params['mask']);
    } catch (ImageEngineQuota $e) {
        if ($reserved) image_engine_release($db, $j['engine'], $reserved);
        $midnight = gmdate('Y-m-d H:i:s', strtotime('tomorrow 00:05 UTC'));
        if (str_contains($e->getMessage(), 'proveedor')) $db->prepare('UPDATE image_engines SET exhausted_until=? WHERE id=?')->execute([$midnight, $j['engine']]);
        $fail($e->getMessage().'. Se reanudará automáticamente a las 00:05 UTC.', 'queued', $midnight);
    } catch (ImageEngineTransient $e) {
        // Unknown outcome (timeout, 5xx): units stay reserved; retry with backoff, at most 3 attempts.
        if(isset($params['avatar_id'])){$fail('Resultado incierto del proveedor; no se reenvía automáticamente la identidad.');return;}
        if ((int)$j['attempts'] >= 3) { $fail('Motor no disponible tras 3 intentos: '.$e->getMessage()); return; }
        $fail('Reintento programado: '.$e->getMessage(), 'queued', gmdate('Y-m-d H:i:s', time() + 30 * 2 ** (int)$j['attempts']));
    } catch (Throwable $e) {
        if ($reserved && !$providerReturned && !($e instanceof RuntimeException && str_contains($e->getMessage(), 'imagen no válida'))) image_engine_release($db, $j['engine'], $reserved);
        $fail($e instanceof InvalidArgumentException || $e instanceof RuntimeException ? $e->getMessage() : 'Error interno');
        if (!($e instanceof InvalidArgumentException || $e instanceof RuntimeException)) error_log('image_job '.$id.': '.$e->getMessage());
    }
}

function image_store_resource(PDO $db, int $tenant, int $brand, string $bytes, string $label, array $provenance): int {
    asset_require_space(strlen($bytes));
    $root = asset_root();
    if (!is_dir($root) && !mkdir($root, 0700, true)) throw new RuntimeException('Almacenamiento no disponible');
    $name = bin2hex(random_bytes(24));
    if (file_put_contents($root.'/'.$name, $bytes) !== strlen($bytes)) { @unlink($root.'/'.$name); throw new RuntimeException('Escritura incompleta'); }
    try {
        $mime = asset_type($root.'/'.$name);
        if (!str_starts_with($mime, 'image/')) throw new RuntimeException('Formato incorrecto');
        $ext = $mime === 'image/png' ? '.png' : '.jpg';
        $db->prepare('INSERT INTO brand_resources(tenant_id,brand_id,filename,original_name,mime,bytes,provenance) VALUES(?,?,?,?,?,?,?)')
            ->execute([$tenant, $brand, $name, $label.$ext, $mime, strlen($bytes), json_encode($provenance, JSON_UNESCAPED_UNICODE)]);
        return (int)$db->lastInsertId();
    } catch (Throwable $e) { @unlink($root.'/'.$name); throw $e; }
}

// ---------------------------------------------------------------- adapters

/** Default HTTP transport (curl). Returns [status, body]. Tests inject a fake. */
function image_http(string $method, string $url, array $headers, mixed $body, int $timeout = 90): array {
    $ch = curl_init($url);
    $data = '';
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $headers, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_TIMEOUT => $timeout,
        CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP, CURLOPT_NOPROXY => 'localhost,127.0.0.1',
        CURLOPT_WRITEFUNCTION => static function ($ch, $chunk) use (&$data) { if (strlen($data) + strlen($chunk) > 60 * 1024 * 1024) return 0; $data .= $chunk; return strlen($chunk); }]);
    if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    $ok = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($ok === false) throw new ImageEngineTransient('Sin respuesta del motor ('.$err.')');
    return [$status, $data];
}

/** Image bytes resized to fit within $max px per side (Cloudflare: reference images ≤ 512). */
function image_fit_bytes(string $path, int $max): string {
    $im = @imagecreatefromstring((string)file_get_contents($path));
    if (!$im) throw new InvalidArgumentException('Imagen de origen ilegible');
    $w = imagesx($im); $h = imagesy($im); $s = min(1, $max / max($w, $h));
    $out = imagecreatetruecolor(max(1, (int)round($w * $s)), max(1, (int)round($h * $s)));
    imagecopyresampled($out, $im, 0, 0, 0, 0, imagesx($out), imagesy($out), $w, $h);
    ob_start(); imagepng($out); return (string)ob_get_clean();
}

function image_cf_execute(array $settings, string $token, string $model, string $op, string $prompt, array $p, ?string $src, array $refs, ?callable $http): string {
    $http ??= 'image_http';
    $base = rtrim((string)($settings['base_url'] ?? '') ?: 'https://api.cloudflare.com/client/v4', '/');
    $url = $base.'/accounts/'.$settings['account_id'].'/ai/run/'.$model;
    $auth = ['Authorization: Bearer '.$token];
    $w = $op === 'outpaint' ? $p['target'][0] : $p['width'];
    $h = $op === 'outpaint' ? $p['target'][1] : $p['height'];
    if ($op === 'edit' || $op === 'inpaint') { $im = getimagesize((string)$src); [$w, $h] = image_fit_dims($im[0], $im[1], 1024); }
    if ($model === CF_SCHNELL) {
        // The REST schema only accepts prompt and steps; seed and dimensions are not controllable.
        [$status, $body] = $http('POST', $url, array_merge($auth, ['Content-Type: application/json']), json_encode(['prompt' => mb_substr($prompt, 0, 2048), 'steps' => 4]));
    } else {
        $instruction = match ($op) {
            'edit' => 'Edit the input image: '.$prompt.'. Keep everything else identical: framing, identity, products, colours and lighting.',
            'inpaint' => 'Edit the input image only where needed: '.$prompt.'. Keep composition, perspective and lighting consistent.',
            'outpaint' => 'Extend this photograph seamlessly beyond its current borders to fill the whole frame. Continue the scene, perspective and lighting naturally. '.($prompt !== '' ? $prompt.'. ' : '').'No text, no frames, no borders.',
            'reference' => $prompt.' Use the subjects and products from the reference images exactly as they look (same identity, shape, materials and colours).',
            default => $prompt,
        };
        $form = ['prompt' => mb_substr($instruction, 0, 2048), 'width' => (string)$w, 'height' => (string)$h, 'seed' => (string)($p['seed'] ?? random_int(1, 2147483647))];
        $inputs = [];
        if ($op === 'outpaint') $inputs[] = image_outpaint_canvas((string)$src, $p['target']);
        elseif ($src) $inputs[] = image_fit_bytes($src, 512);
        foreach ($refs as $r) $inputs[] = image_fit_bytes($r, 512);
        foreach (array_slice($inputs, 0, 4) as $i => $bytes) $form['input_image_'.$i] = new CURLStringFile($bytes, 'input'.$i.'.png', 'image/png');
        [$status, $body] = $http('POST', $url, $auth, $form);
    }
    $json = json_decode((string)$body, true);
    $msg = is_array($json) ? implode(' ', array_map(fn($e) => (string)($e['message'] ?? ''), (array)($json['errors'] ?? []))) : '';
    if ($status === 429 || ($status >= 400 && preg_match('/neuron|daily|quota|limit/i', $msg))) throw new ImageEngineQuota('Cuota gratuita del proveedor agotada: '.mb_substr($msg, 0, 160));
    if ($status >= 500 || $status === 0) throw new ImageEngineTransient('Cloudflare respondió '.$status);
    if ($status !== 200 || !is_array($json)) throw new RuntimeException('Cloudflare rechazó la petición ('.$status.') '.mb_substr($msg, 0, 200));
    $b64 = $json['result']['image'] ?? $json['image'] ?? null;
    $bytes = is_string($b64) ? base64_decode($b64, true) : false;
    if (!is_string($bytes) || $bytes === '') throw new RuntimeException('Cloudflare no devolvió ninguna imagen');
    return $bytes;
}

function image_fit_dims(int $w, int $h, int $max): array {
    $s = min(1, $max / max($w, $h));
    return [max(256, intdiv((int)round($w * $s), 16) * 16), max(256, intdiv((int)round($h * $s), 16) * 16)];
}

const IMAGE_IDENTITY_HOSTING = ['owned_hardware', 'fixed_hosting'];

/**
 * Does the generated image show the authorised person? Sends the frontal reference portraits and
 * the result to the platform's own image worker (YuNet + SFace, CPU). Biometric references only
 * travel to a worker declared as own hardware or own fixed hosting, never to third-party hosting.
 * Never throws: an unavailable check is recorded as such, not as a pass.
 */
function image_identity_check(PDO $db, array $config, array $refPaths, string $bytes, ?callable $http = null): array {
    $base = ['model' => 'YuNet 2023mar + SFace 2021dec', 'at' => gmdate('c')];
    if (!$refPaths) return $base + ['status' => 'skipped', 'reason' => 'Sin referencias frontales'];
    $blocker = image_engine_blocker($db, $config, 'worker');
    if ($blocker !== null) return $base + ['status' => 'unavailable', 'reason' => 'Worker de imagen: '.$blocker];
    $st = image_engine_state($db, 'worker');
    if (!in_array($st['attestation'], IMAGE_IDENTITY_HOSTING, true)) return $base + ['status' => 'skipped', 'reason' => 'El worker no está declarado en infraestructura propia: no se envían referencias biométricas'];
    $boundary = 'studio'.bin2hex(random_bytes(12));
    $part = fn(string $field, string $name, string $data) => "--$boundary\r\nContent-Disposition: form-data; name=\"$field\"; filename=\"$name\"\r\nContent-Type: application/octet-stream\r\n\r\n$data\r\n";
    $body = $part('candidate', 'candidate', $bytes);
    foreach (array_slice($refPaths, 0, 4) as $i => $p) $body .= $part('references', 'ref'.$i, (string)file_get_contents($p));
    $body .= "--$boundary--\r\n";
    try {
        [$status, $raw] = ($http ?? 'image_http')('POST', rtrim((string)$st['settings']['url'], '/').'/v1/face-identity',
            ['Authorization: Bearer '.image_engine_secret($db, $config, 'worker'), 'Content-Type: multipart/form-data; boundary='.$boundary], $body, 120);
    } catch (Throwable $e) { return $base + ['status' => 'unavailable', 'reason' => 'Worker no disponible']; }
    $d = json_decode((string)$raw, true);
    if ($status === 422) return $base + ['status' => 'error', 'reason' => mb_substr((string)($d['detail'] ?? 'Referencias sin cara detectable'), 0, 200)];
    if ($status !== 200 || !is_array($d) || !isset($d['threshold'], $d['candidate_faces'])) return $base + ['status' => 'unavailable', 'reason' => 'Worker respondió '.$status];
    $cos = isset($d['best']['cosine_mean']) && is_numeric($d['best']['cosine_mean']) ? round((float)$d['best']['cosine_mean'], 4) : null;
    return $base + ['status' => 'checked', 'match' => $cos !== null && $cos >= (float)$d['threshold'], 'cosine' => $cos, 'threshold' => (float)$d['threshold'],
        'faces' => (int)$d['candidate_faces'], 'references' => (int)($d['references_used'] ?? count($refPaths))];
}

/** Pure: message stored on the job. Starts with «Revisión» when the image must not be placed automatically. */
function image_identity_note(array $c): string {
    return match ($c['status']) {
        'checked' => $c['match'] ? '' : ($c['faces'] === 0 ? 'Revisión: no se detecta ninguna cara para verificar la identidad' :
            'Revisión: la persona generada no coincide con la identidad autorizada (similitud '.number_format((float)$c['cosine'], 2, ',', '').' < '.number_format((float)$c['threshold'], 3, ',', '').')'),
        'error' => 'Revisión: '.$c['reason'],
        default => 'Identidad sin verificar: '.$c['reason'],
    };
}

function image_worker_execute(array $settings, string $token, string $op, array $p, string $src, ?callable $http): string {
    $http ??= 'image_http';
    $path = match ($op) {
        'remove_bg' => '/v1/remove-background',
        'upscale' => '/v1/upscale?scale='.(int)($p['scale'] ?? 2),
        'retouch' => '/v1/retouch',
        default => throw new InvalidArgumentException('Operación no disponible en el worker propio'),
    };
    [$status, $body] = $http('POST', rtrim($settings['url'], '/').$path, ['Authorization: Bearer '.$token],
        ['image' => new CURLStringFile((string)file_get_contents($src), 'image', (new finfo(FILEINFO_MIME_TYPE))->file($src))], 180);
    if ($status === 429 || $status === 503) throw new ImageEngineTransient('Worker ocupado o arrancando ('.$status.')');
    if ($status >= 500 || $status === 0) throw new ImageEngineTransient('Worker respondió '.$status);
    if ($status !== 200) throw new RuntimeException('El worker rechazó la imagen ('.$status.'): '.mb_substr((string)$body, 0, 160));
    return (string)$body;
}

function image_local_execute(string $op, array $p, string $src): string {
    return match ($op) {
        'retouch' => image_auto_retouch($src),
        'upscale' => image_classic_upscale($src),
        'remove_bg' => image_remove_flat_background($src),
        default => throw new RuntimeException('Operación no disponible en el procesado local'),
    };
}

require_once __DIR__."/DesignProposals.php";
