<?php
declare(strict_types=1);
/*
 * Per-brand permissions inside a client workspace.
 * A user without rows in user_brand_access works with every brand of the workspace (tenant role).
 * A user with rows is restricted: only those brands are visible or usable, each with its own role, and
 * pages that do not target a brand run with at most "editor" (never workspace administration).
 * Superadministrators are never restricted.
 */

/** @return array<int,string>|null brand id => role, or null when unrestricted. */
function brand_access_grants(PDO $db, int $userId, int $tenant): ?array {
    $s = $db->prepare('SELECT a.brand_id,a.role FROM user_brand_access a JOIN brands b ON b.id=a.brand_id AND b.tenant_id=? WHERE a.user_id=?');
    $s->execute([$tenant, $userId]);
    $rows = [];
    foreach ($s->fetchAll() as $r) if (isset(ROLES[$r['role']])) $rows[(int)$r['brand_id']] = $r['role'];
    $any = $db->prepare('SELECT 1 FROM user_brand_access WHERE user_id=? LIMIT 1');
    $any->execute([$userId]);
    // Restricted as soon as any grant exists, even if every granted brand was deleted (then: no brands).
    return $any->fetchColumn() ? $rows : null;
}

/** Brand ids named by the request (query, form or JSON body). Non-numeric values count as invalid (-1). */
function brand_access_requested(): array {
    $ids = [];
    $collect = static function ($v) use (&$ids): void {
        foreach (is_array($v) ? $v : [$v] as $x) {
            if ($x === '' || $x === null || $x === '0' || $x === 0) continue;
            $ids[] = is_scalar($x) && preg_match('/^[1-9][0-9]{0,18}$/D', (string)$x) ? (int)$x : -1;
        }
    };
    foreach (['brand', 'brand_id', 'brands', 'confirm_brand', 'target_brand'] as $k) {
        if (array_key_exists($k, $_GET)) $collect($_GET[$k]);
        if (array_key_exists($k, $_POST)) $collect($_POST[$k]);
    }
    if (str_contains(strtolower((string)($_SERVER['CONTENT_TYPE'] ?? '')), 'json')) {
        $j = json_decode((string)file_get_contents('php://input'), true);
        if (is_array($j)) foreach (['brand', 'brand_id', 'brands'] as $k) if (array_key_exists($k, $j)) $collect($j[$k]);
    }
    return array_values(array_unique($ids));
}

/**
 * Applies the grants to an authenticated context: effective role and the request guard.
 * Returns the context, or null when the request names a brand the user may not use.
 */
function brand_access_apply(PDO $db, array $ctx): ?array {
    $ctx['brands'] = null;
    if (!empty($ctx['user']['platform_admin'])) return $ctx;
    $grants = brand_access_grants($db, (int)$ctx['user']['id'], (int)$ctx['tenant']);
    if ($grants === null) return $ctx;
    $ctx['brands'] = $grants;
    $requested = PHP_SAPI === 'cli' && !isset($_SERVER['REQUEST_METHOD']) ? [] : brand_access_requested();
    foreach ($requested as $id) if (!isset($grants[$id])) return null;
    $tenantRank = ROLES[$ctx['user']['role']] ?? 0;
    if (count($requested) > 0) {
        // Acting on specific brands: the weakest grant among them, never above the workspace role.
        $rank = min(array_map(static fn($id) => ROLES[$grants[$id]], $requested));
    } else {
        $rank = $grants ? max(array_map(static fn($r) => ROLES[$r], $grants)) : ROLES['viewer'];
        $rank = min($rank, ROLES['editor']);
    }
    $rank = min($rank, $tenantRank ?: ROLES['viewer']);
    $ctx['user']['role'] = array_search($rank, ROLES, true) ?: 'viewer';
    $ctx['user']['workspace_role'] = array_search($tenantRank, ROLES, true) ?: 'viewer';
    return $ctx;
}

/** SQL fragment restricting a brands query to the current user's brands ('' when unrestricted). */
function brand_access_sql(string $alias = ''): string {
    $brands = $GLOBALS['__brand_access'] ?? null;
    if ($brands === null) return '';
    $col = ($alias !== '' ? preg_replace('/[^a-z0-9_]/i', '', $alias).'.' : '').'id';
    $ids = array_map('intval', array_keys($brands));
    return $ids ? " AND $col IN (".implode(',', $ids).')' : ' AND 1=0';
}

/** True when the current user may use the brand (with at least $minimum on it). */
function brand_access_allows(int $brand, string $minimum = 'viewer'): bool {
    $brands = $GLOBALS['__brand_access'] ?? null;
    if ($brands === null) return true;
    return isset($brands[$brand]) && ROLES[$brands[$brand]] >= (ROLES[$minimum] ?? 99);
}

/** Replace a user's grants (workspace administrators and the platform only). $grants: brand id => role. */
function brand_access_set(PDO $db, int $tenant, int $userId, array $grants, int $actor): void {
    $u = $db->prepare('SELECT id FROM users WHERE id=? AND tenant_id=? AND platform_admin=0');
    $u->execute([$userId, $tenant]);
    if (!$u->fetchColumn()) throw new InvalidArgumentException('Usuario no disponible en este espacio.');
    $clean = [];
    foreach ($grants as $brand => $role) {
        $role = (string)$role;
        if ($role === '' || $role === 'none') continue;
        if (!isset(ROLES[$role]) || $role === 'owner') throw new InvalidArgumentException('Rol de marca no válido.');
        $b = $db->prepare('SELECT id FROM brands WHERE id=? AND tenant_id=?');
        $b->execute([(int)$brand, $tenant]);
        if (!$b->fetchColumn()) throw new InvalidArgumentException('Marca no disponible en este espacio.');
        $clean[(int)$brand] = $role;
    }
    $own = !$db->inTransaction();
    if ($own) $db->beginTransaction();
    try {
        $db->prepare('DELETE FROM user_brand_access WHERE user_id=?')->execute([$userId]);
        $ins = $db->prepare('INSERT INTO user_brand_access(user_id,brand_id,role,granted_by) VALUES(?,?,?,?)');
        foreach ($clean as $brand => $role) $ins->execute([$userId, $brand, $role, $actor]);
        audit($db, $actor, $tenant, 'user.brand_access', 'user:'.$userId, ['grants' => $clean]);
        if ($own) $db->commit();
    } catch (Throwable $e) { if ($own && $db->inTransaction()) $db->rollBack(); throw $e; }
}

/** @return array<int,string> current grants of a user (empty = whole workspace). */
function brand_access_list(PDO $db, int $userId): array {
    $s = $db->prepare('SELECT brand_id,role FROM user_brand_access WHERE user_id=?');
    $s->execute([$userId]);
    return array_map('strval', array_column($s->fetchAll(), 'role', 'brand_id'));
}

/** Restricts a content query by its brand column; rows without brand (workspace-wide) stay visible. */
function brand_access_column_sql(string $column): string {
    $brands = $GLOBALS['__brand_access'] ?? null;
    if ($brands === null) return '';
    if (!preg_match('/^([a-z][a-z0-9_]*\.)?[a-z][a-z0-9_]*$/D', $column)) throw new InvalidArgumentException('Invalid SQL column');
    $ids = array_map('intval', array_keys($brands));
    return " AND ($column IS NULL OR $column=0".($ids ? " OR $column IN (".implode(',', $ids).')' : '').')';
}
