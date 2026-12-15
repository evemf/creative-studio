<?php
declare(strict_types=1);
require_once __DIR__.'/Services.php';
require_once __DIR__.'/Gpu.php';
require_once __DIR__.'/BuildInfo.php';
/**
 * Central credential diagnosis for Superadministración and the CLI.
 * Explains which environment, database and credential source is in use, and tells
 * apart: no credential, decryption failure, a key the provider does not recognise,
 * a valid key without enough permissions, an endpoint from another account and a
 * network failure. Only free, read-only provider calls (RunPod GraphQL `myself { id }`
 * and `/health`); never submits jobs, never shows, stores, rotates or revokes keys,
 * never touches spend grants.
 */

/** Non-reversible short identifier, comparable between environments without revealing the key. */
function credential_fingerprint(string $key): string { return $key === '' ? '' : substr(hash('sha256', $key), 0, 8); }
function credential_hint(string $key): string { return strlen($key) >= 8 ? '…'.substr($key, -4) : ''; }

/** Where this process gets its configuration and data from. No secrets, no credentials in DSNs. */
function credential_environment(PDO $db, array $config): array {
    $path = studio_config_path();
    $dsn = (string)($config['dsn'] ?? '');
    preg_match('/host=([^;]+)/', $dsn, $h); preg_match('/port=(\d+)/', $dsn, $p); preg_match('/dbname=([^;]+)/', $dsn, $n);
    try { $server = (string)$db->query('SELECT @@hostname')->fetchColumn(); } catch (Throwable) { $server = ''; }
    $host = parse_url((string)($config['public_url'] ?? ''), PHP_URL_HOST);
    $build = studio_build_info();
    return [
        'config' => getenv('STUDIO_CONFIG') ? 'STUDIO_CONFIG ('.basename($path).')' : 'config.php del proyecto',
        'deployment' => str_contains($path, 'config.coolify.php') ? 'Coolify' : (getenv('STUDIO_CONFIG') ? 'contenedor o instancia aislada' : 'instalación local'),
        'database' => ($n[1] ?? '?').' · '.($h[1] ?? '?').(isset($p[1]) ? ':'.$p[1] : '').($server !== '' ? ' · servidor '.$server : ''),
        'public_host' => is_string($host) ? $host : '',
        'build' => $build['version'].($build['branch'] !== '' ? ' · '.$build['branch'] : ''),
    ];
}

/** The RunPod key candidates, in the order service_key() applies them. */
function credential_runpod_sources(PDO $db, array $config): array {
    $out = [];
    $row = null;
    try { $s = $db->query("SELECT sealed,hint,updated_at,updated_by FROM service_credentials WHERE service='runpod'"); $row = $s->fetch() ?: null; } catch (PDOException) {}
    if ($row) {
        $src = ['source' => 'panel', 'label' => 'Superadministración (base de datos, cifrada)', 'present' => true, 'stored_hint' => (string)$row['hint'], 'updated_at' => (string)$row['updated_at'], 'key' => null, 'decrypt' => 'ok', 'decrypt_detail' => ''];
        try { $src['key'] = secret_open((string)$row['sealed'], $config); }
        catch (Throwable $e) { $src['decrypt'] = 'error'; $src['decrypt_detail'] = $e instanceof InvalidArgumentException ? 'Falta oauth_encryption_key válida en esta instancia.' : 'No se puede descifrar con la oauth_encryption_key de esta instancia (se guardó con otra o está dañada).'; }
        $out[] = $src;
    }
    $env = (string)($config['runpod_api_key'] ?? '');
    $out[] = ['source' => 'environment', 'label' => getenv('STUDIO_RUNPOD_API_KEY') !== false ? 'Variable STUDIO_RUNPOD_API_KEY' : 'runpod_api_key en la configuración', 'present' => $env !== '', 'stored_hint' => '', 'updated_at' => '', 'key' => $env !== '' ? $env : null, 'decrypt' => 'n/a', 'decrypt_detail' => ''];
    return $out;
}

/** Classifies one RunPod HTTP answer. */
function credential_runpod_class(array $r, string $kind): array {
    $status = (int)$r['status'];
    $detail = '';
    foreach ([$r['body']['detail'] ?? null, $r['body']['error'] ?? null, $r['body']['message'] ?? null, $r['body']['errors'][0]['message'] ?? null] as $v) if (is_string($v) && $v !== '') { $detail = strtolower(mb_substr($v, 0, 160)); break; }
    if ($status === 0) return ['state' => 'network', 'text' => 'Sin respuesta de RunPod (red, DNS o cortafuegos).'];
    if ($status === 401) return str_contains($detail, 'invalid') || $detail === ''
        ? ['state' => 'invalid', 'text' => 'RunPod no reconoce la clave (HTTP 401): obsoleta, revocada o de otra cuenta.']
        : ['state' => 'forbidden', 'text' => 'Clave reconocida sin autorización (HTTP 401): '.$detail];
    if ($status === 403) return ['state' => 'forbidden', 'text' => 'Clave válida sin permisos suficientes (HTTP 403).'];
    if ($status === 404) return ['state' => 'not_found', 'text' => $kind === 'endpoint' ? 'El endpoint no existe para esta cuenta (HTTP 404).' : 'Recurso no encontrado (HTTP 404).'];
    if ($status === 429) return ['state' => 'rate_limited', 'text' => 'Límite de peticiones de RunPod (HTTP 429): reintenta en un minuto.'];
    if ($status >= 500) return ['state' => 'provider_error', 'text' => 'Error de RunPod (HTTP '.$status.').'];
    if ($status === 200 && !empty($r['body']['errors'])) return str_contains($detail, 'permission') || str_contains($detail, 'unauthor') || str_contains($detail, 'forbidden')
        ? ['state' => 'forbidden', 'text' => 'La clave no tiene permiso de lectura de la cuenta.']
        : ['state' => 'provider_error', 'text' => 'RunPod devolvió un error de consulta.'];
    if ($status === 200) return ['state' => 'ok', 'text' => 'HTTP 200'];
    return ['state' => 'provider_error', 'text' => 'Respuesta inesperada (HTTP '.$status.').'];
}

/** Verdict for one key from its account and endpoint probes. */
function credential_runpod_verdict(array $account, array $endpoints): array {
    $states = array_column($endpoints, 'state');
    $okEndpoints = count(array_filter($states, fn($s) => $s === 'ok'));
    if ($account['state'] === 'network' && (!$states || !$okEndpoints)) return ['network', 'No se pudo contactar con RunPod desde esta instancia.'];
    if ($account['state'] === 'invalid' && (!$states || !array_diff($states, ['invalid']))) return ['invalid_key', 'Clave no reconocida por RunPod: es una copia obsoleta o revocada, o pertenece a otra cuenta. Compara su huella con la de la instancia que funciona.'];
    if ($account['state'] === 'ok' && $states && !$okEndpoints && array_intersect($states, ['forbidden', 'invalid'])) return ['insufficient_permissions', 'La clave es válida para la cuenta pero no tiene permiso sobre los endpoints (clave restringida).'];
    if ($account['state'] === 'ok' && in_array('not_found', $states, true)) return ['endpoint_mismatch', 'Clave válida, pero algún endpoint registrado no existe en esa cuenta.'];
    if ($account['state'] === 'forbidden' && $okEndpoints) return ['restricted_scope', 'Los endpoints responden, pero la clave no puede leer la cuenta: SpendGuard no podrá verificar saldo ni configuración real.'];
    if ($account['state'] === 'ok' && (!$states || $okEndpoints === count($states))) return ['ok', 'Clave válida: lectura de cuenta y endpoints correcta.'];
    if ($account['state'] === 'ok') return ['partial', 'Clave válida; algún endpoint no respondió correctamente.'];
    return [$account['state'], $account['text']];
}

/**
 * Full RunPod diagnosis. $http is gpu_http()-compatible (tests inject one).
 * The returned array never contains a key, only hints and fingerprints.
 */
function credential_runpod_diagnose(PDO $db, array $config, ?callable $http = null): array {
    $http ??= gpu_http();
    $endpoints = [];
    try { $endpoints = $db->query("SELECT capability,endpoint_ref,enabled FROM ai_models WHERE provider='runpod' AND kind='gpu' AND endpoint_ref IS NOT NULL ORDER BY capability,id")->fetchAll(); } catch (PDOException) {}
    $sources = [];
    foreach (credential_runpod_sources($db, $config) as $src) {
        $key = $src['key']; unset($src['key']);
        $src['hint'] = $key !== null ? credential_hint($key) : '';
        $src['fingerprint'] = $key !== null ? credential_fingerprint($key) : '';
        $src['account'] = null; $src['endpoints'] = []; $src['verdict'] = $src['present'] ? '' : 'missing'; $src['verdict_text'] = $src['present'] ? '' : 'Sin credencial en esta fuente.';
        if ($src['decrypt'] === 'error') { $src['verdict'] = 'decrypt_error'; $src['verdict_text'] = $src['decrypt_detail']; }
        if ($key !== null) {
            $r = $http('POST', 'https://api.runpod.io/graphql', $key, ['query' => 'query { myself { id } }']);
            $src['account'] = credential_runpod_class($r, 'account');
            if ($src['account']['state'] === 'ok' && empty($r['body']['data']['myself']['id'])) $src['account'] = ['state' => 'provider_error', 'text' => 'RunPod no devolvió la cuenta.'];
            foreach ($endpoints as $ep) {
                $ref = (string)$ep['endpoint_ref'];
                if (!preg_match('/^[a-z0-9]{6,40}$/D', $ref)) { $src['endpoints'][] = ['capability' => $ep['capability'], 'endpoint' => $ref, 'enabled' => (bool)$ep['enabled'], 'state' => 'not_found', 'text' => 'Identificador de endpoint no válido en el registro.']; continue; }
                $h = $http('GET', 'https://api.runpod.ai/v2/'.$ref.'/health', $key, null);
                $c = credential_runpod_class($h, 'endpoint');
                if ($c['state'] === 'ok') { $w = $h['body']['workers'] ?? []; $c['text'] = sprintf('Responde · workers listos %d, en ejecución %d', (int)($w['ready'] ?? $w['idle'] ?? 0), (int)($w['running'] ?? 0)); }
                $src['endpoints'][] = ['capability' => $ep['capability'], 'endpoint' => $ref, 'enabled' => (bool)$ep['enabled']] + $c;
            }
            [$src['verdict'], $src['verdict_text']] = credential_runpod_verdict($src['account'], $src['endpoints']);
        }
        $sources[] = $src;
    }
    $panel = $sources[0]['source'] === 'panel' ? $sources[0] : null;
    $env = $sources[count($sources) - 1];
    $effective = $panel ? 'panel' : ($env['present'] ? 'environment' : 'none');
    $notes = [];
    if ($panel && $env['present']) $notes[] = $panel['fingerprint'] !== '' && $panel['fingerprint'] === $env['fingerprint']
        ? 'La credencial del panel y la variable de entorno son la misma clave.'
        : 'Hay dos claves distintas. La del panel tiene prioridad sobre STUDIO_RUNPOD_API_KEY: la variable no se usa mientras exista la del panel.';
    if ($panel && $panel['verdict'] !== 'ok' && $env['present'] && $env['verdict'] === 'ok') $notes[] = 'La variable de entorno funciona pero la anula la credencial del panel: actualízala en Superadministración o quítala para usar la variable.';
    if ($panel && $panel['verdict'] === 'decrypt_error') $notes[] = 'Esta instancia no puede descifrar la credencial del panel: cada entorno debe guardar la suya o compartir la misma oauth_encryption_key.';
    $eff = $effective === 'panel' ? $panel : ($effective === 'environment' ? $env : null);
    return ['checked_at' => gmdate('c'), 'environment' => credential_environment($db, $config), 'effective' => $effective,
        'verdict' => $eff['verdict'] ?? 'missing', 'verdict_text' => $eff['verdict_text'] ?? 'No hay clave de RunPod en esta instancia.',
        'sources' => $sources, 'notes' => $notes, 'endpoints_registered' => count($endpoints)];
}

/** Presence and decryptability of every panel credential (no provider calls). */
function credential_panel_inventory(PDO $db, array $config): array {
    $rows = [];
    try { $stored = $db->query('SELECT service,sealed,hint,updated_at FROM service_credentials')->fetchAll(PDO::FETCH_UNIQUE); } catch (PDOException) { $stored = []; }
    foreach (PANEL_SERVICES as $id => [$name]) {
        $fromConfig = $id === 'runpod' ? !empty($config['runpod_api_key']) : !empty($config['provider_keys'][$id]);
        $row = $stored[$id] ?? null; $decrypt = 'n/a';
        if ($row) { try { secret_open((string)$row['sealed'], $config); $decrypt = 'ok'; } catch (Throwable) { $decrypt = 'error'; } }
        if (!$row && !$fromConfig) continue;
        $rows[] = ['service' => $id, 'name' => $name, 'panel' => (bool)$row, 'hint' => (string)($row['hint'] ?? ''), 'updated_at' => (string)($row['updated_at'] ?? ''), 'decrypt' => $decrypt, 'config' => $fromConfig, 'effective' => $row ? 'panel' : 'config'];
    }
    return $rows;
}
