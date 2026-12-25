<?php
declare(strict_types=1);
require_once __DIR__.'/BrandAccess.php';

/**
 * Central authentication / authorization. Every page resolves the tenant it
 * may act on through auth_context(); a platform admin acts on another tenant
 * only after an explicit, audited switch, and the page shows a banner.
 */
require_once __DIR__.'/WorkspaceScope.php';
require_once __DIR__.'/I18n.php';
const ROLES = ['owner' => 4, 'admin' => 3, 'editor' => 2, 'viewer' => 1];

function audit(PDO $db, ?int $actor, ?int $tenant, string $action, ?string $target = null, array $detail = []): void {
    $db->prepare('INSERT INTO audit_log(actor_user_id,tenant_id,action,target,detail,ip) VALUES(?,?,?,?,?,?)')
        ->execute([$actor, $tenant, substr($action, 0, 60), $target === null ? null : substr($target, 0, 120),
            $detail ? json_encode($detail, JSON_THROW_ON_ERROR) : null, substr((string)($_SERVER['REMOTE_ADDR'] ?? 'cli'), 0, 45)]);
}

/** @return array{user:array,tenant:int,acting:bool}|null */
function auth_context(PDO $db): ?array {
    $cache = &$GLOBALS['__auth_cache'];
    $cache ??= [];
    $uid = (int)($_SESSION['uid'] ?? 0);
    if ($uid < 1) return null;
    $key = $uid.':'.($_SESSION['acting_tenant'] ?? 0);
    if (array_key_exists($key, $cache)) return $cache[$key];
    $s = $db->prepare('SELECT u.id,u.tenant_id,u.email,u.role,u.platform_admin,u.password,u.must_change_password FROM users u JOIN tenants t ON t.id=u.tenant_id WHERE u.id=? AND u.active=1 AND (t.active=1 OR u.platform_admin=1)');
    $s->execute([$uid]);
    $u = $s->fetch();
    if (!$u || !empty($u['must_change_password']) || !hash_equals(hash('sha256',$u['password']), (string)($_SESSION['password_version']??''))) { unset($_SESSION['uid']); return $cache[$key] = null; }
    unset($u['password']);
    $tenant = (int)$u['tenant_id'];
    $acting = false;
    if ($u['platform_admin'] && !empty($_SESSION['acting_tenant'])) {
        $t = $db->prepare('SELECT id FROM tenants WHERE id=? AND active=1');
        $t->execute([(int)$_SESSION['acting_tenant']]);
        if ($t->fetchColumn()) { $tenant = (int)$_SESSION['acting_tenant']; $acting = $tenant !== (int)$u['tenant_id']; }
        else unset($_SESSION['acting_tenant']);
    }
    $ctx = brand_access_apply($db, ['user' => $u, 'tenant' => $tenant, 'acting' => $acting]);
    if ($ctx === null) { http_response_code(403); exit('No tienes acceso a esta marca.'); }
    $GLOBALS['__brand_access'] = $ctx['brands'];
    return $cache[$key] = $ctx;
}

/**
 * Drop-in replacement for the legacy per-page tenant lookup: returns an executed
 * statement whose fetchColumn() yields the effective tenant id (or false).
 */
function auth_tenant_statement(PDO $db): PDOStatement {
    $ctx = auth_context($db);
    $s = $db->prepare('SELECT ? AS tenant_id FROM DUAL WHERE ? > 0');
    $id = $ctx['tenant'] ?? 0;
    $s->execute([$id, $id]);
    return $s;
}

/** Legacy index.php expects a full user row whose tenant_id is the effective tenant. */
function auth_user_statement(PDO $db): PDOStatement {
    $ctx = auth_context($db);
    $s = $db->prepare('SELECT u.id,u.email,u.role,u.platform_admin,? AS tenant_id FROM users u WHERE u.id=? AND ?>0');
    $s->execute([$ctx['tenant'] ?? 0, $ctx['user']['id'] ?? 0, $ctx ? 1 : 0]);
    return $s;
}

function auth_require_role(PDO $db, string $minimum): array {
    $ctx = auth_context($db);
    if (!$ctx) { http_response_code(403); exit('Sesión no válida'); }
    if ($ctx['user']['platform_admin']) return $ctx;
    if ((ROLES[$ctx['user']['role']] ?? 0) < (ROLES[$minimum] ?? 99)) { http_response_code(403); exit('Permiso insuficiente'); }
    return $ctx;
}

/** The global library is an operator-only catalogue, even for client administrators. */
function auth_can_browse_global_library(?array $ctx): bool {
    return !empty($ctx['user']['platform_admin']) && empty($ctx['acting']);
}
/** Client proposal previews are distinct from raw, operator-curated reusable assets. */
function auth_can_view_starter_asset(?array $ctx, array $asset): bool {
    if (!$ctx) return false;
    if (auth_can_browse_global_library($ctx)) return true;
    return !in_array($asset['concept'] ?? '', ['chatgpt-background','library-derived'], true)
        && in_array($asset['role'] ?? '', ['composite','video','hero','shot'], true);
}

function auth_require_platform_admin(PDO $db): array {
    $ctx = auth_context($db);
    if (!$ctx || !$ctx['user']['platform_admin']) { http_response_code(403); exit('Solo superadministración'); }
    return $ctx;
}

function auth_switch_tenant(PDO $db, int $tenant): void {
    $ctx = auth_require_platform_admin($db);
    if($tenant>0){$q=$db->prepare('SELECT id FROM tenants WHERE id=? AND active=1');$q->execute([$tenant]);if(!$q->fetchColumn())throw new InvalidArgumentException('Cliente no disponible');}
    if(session_status()===PHP_SESSION_ACTIVE)session_regenerate_id(true);$_SESSION['csrf']=bin2hex(random_bytes(32));
    $_SESSION['acting_tenant'] = $tenant > 0 ? $tenant : null;
    auth_forget();
    audit($db, (int)$ctx['user']['id'], $tenant ?: null, $tenant > 0 ? 'admin.enter_tenant' : 'admin.leave_tenant', 'tenant:'.$tenant);
}

/** Real authenticated authority, distinct from the workspace currently selected. */
function auth_workspace_mode(array $ctx): string {
    return !empty($ctx['user']['platform_admin']) ? (!empty($ctx['acting'])?'delegated':'platform') : 'client';
}
function auth_banner(PDO $db): string {
    $ctx = auth_context($db);
    if (!$ctx) return '';
    $s = $db->prepare('SELECT name FROM tenants WHERE id=?');
    $s->execute([$ctx['tenant']]);
    $mode=auth_workspace_mode($ctx);
    $tr=static fn(string $key):string=>h(studio_translate($key));
    $role=$ctx['user']['role'];
    $label=$mode==='client'?$tr('workspace.role.'.(isset(ROLES[$role])?$role:'viewer')):$tr('workspace.mode.'.$mode);
    $links=match($mode){
        'client'=>'<a href="account.php">'.$tr('workspace.account').'</a>',
        'delegated'=>'<a href="workspaces.php">Cambiar cliente o volver a administración</a>',
        default=>'<a href="workspaces.php">Espacios de clientes</a> · <a href="admin.php">'.$tr('workspace.admin').'</a>',
    };
    return '<link rel="stylesheet" href="ui-contrast.css?v=6"><div class="admin-acting studio-workspace-context" data-workspace-mode="'.h($mode).'" role="status"><span><strong>'.$label.'</strong> · '.h((string)$s->fetchColumn()).'</span> <span class="studio-context-actions">'.$links.'</span></div>';
}

// ---------- login throttling (persistent, independent of the browser session)

function login_throttle_key(string $kind, string $value): string { return hash('sha256', $kind.'|'.strtolower(trim($value))); }

function login_is_locked(PDO $db, string $email, string $ip): bool {
    $s = $db->prepare('SELECT 1 FROM login_attempts WHERE throttle_key IN (?,?) AND locked_until > UTC_TIMESTAMP()');
    $s->execute([login_throttle_key('email', $email), login_throttle_key('ip', $ip)]);
    return (bool)$s->fetchColumn();
}

function login_register_failure(PDO $db, string $email, string $ip): void {
    // email: lock after 5 failures, ip: after 20; lock grows with failures (max 1h).
    foreach ([['email', $email, 5], ['ip', $ip, 20]] as [$kind, $value, $threshold]) {
        $db->prepare("INSERT INTO login_attempts(throttle_key,failures) VALUES(?,1)
            ON DUPLICATE KEY UPDATE failures=IF(updated_at < UTC_TIMESTAMP() - INTERVAL 1 DAY, 1, failures+1),
            locked_until=IF(failures >= ?, UTC_TIMESTAMP() + INTERVAL LEAST(3600, 30*POW(2, LEAST(failures-?, 7))) SECOND, locked_until)")
            ->execute([login_throttle_key($kind, $value), $threshold, $threshold]);
    }
}

function login_register_success(PDO $db, string $email): void {
    $db->prepare('DELETE FROM login_attempts WHERE throttle_key=?')->execute([login_throttle_key('email', $email)]);
}

/** Effective tenant id for queries that join on the tenant (0 when not authenticated). */
function auth_effective_tenant(PDO $db): int { return (int)(auth_context($db)['tenant'] ?? 0); }

/** Drop the per-request auth cache (after role/tenant changes or in tests). */
function auth_forget(): void { $GLOBALS['__auth_cache'] = []; }

/** Injects the "acting as tenant" banner into every HTML page while a platform admin acts on a client. */
function auth_banner_buffer(): void {
    if (empty($_SESSION['acting_tenant'])) return;
    ob_start(static function (string $html): string {
        if (str_contains($html, 'class="admin-acting"') || !preg_match('/<(body|main|\/head)[^>]*>/i', $html)) return $html;
        try { $banner = auth_banner(db()); } catch (Throwable) { return $html; }
        if ($banner === '') return $html;
        $banner = '<link rel="stylesheet" href="admin.css">'.$banner;
        foreach (['/(<body[^>]*>)/i', '/(<main[^>]*>)/i', '/(<\/head>)/i'] as $re) if (preg_match($re, $html)) return (string)preg_replace($re, '$1'.$banner, $html, 1);
        return $html;
    });
}
