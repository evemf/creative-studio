<?php
declare(strict_types=1);

/**
 * GDPR technical mechanisms: access/portability export (art. 15 and 20) and erasure
 * by anonymization (art. 17). Exports never include secrets (password hashes, OAuth
 * credentials, nonces, lease tokens) nor binary columns or embeddings. Erasure keeps
 * the rows other clients' records depend on (jobs, invoices, audit trail) but removes
 * the person's identifiers from them; invoices must be kept by law.
 */

const PRIVACY_EXPORT_ROW_LIMIT = 2000;
const PRIVACY_EXPORT_VALUE_LIMIT = 20000;
/** Column names never exported. */
const PRIVACY_SECRET_COLUMN = '/password|secret|credential|cipher|nonce|lease_token|^embedding|^token$|access_token|refresh_token/i';

function privacy_safe_row(array $row, array $binary = []): array {
    $out = [];
    foreach ($row as $k => $v) {
        if (preg_match(PRIVACY_SECRET_COLUMN, (string)$k) || in_array($k, $binary, true)) continue;
        if (is_string($v) && strlen($v) > PRIVACY_EXPORT_VALUE_LIMIT) $v = mb_strcut($v, 0, PRIVACY_EXPORT_VALUE_LIMIT).'…[truncado]';
        if (is_string($v) && !mb_check_encoding($v, 'UTF-8')) continue;
        $out[$k] = $v;
    }
    return $out;
}

/** @return array<string,array{binary:list<string>}> tables of the current schema that have the given column */
function privacy_tables_with(PDO $db, string $column): array {
    $s = $db->prepare("SELECT c.TABLE_NAME t FROM information_schema.COLUMNS c JOIN information_schema.TABLES tb ON tb.TABLE_SCHEMA=c.TABLE_SCHEMA AND tb.TABLE_NAME=c.TABLE_NAME
        WHERE c.TABLE_SCHEMA=DATABASE() AND c.COLUMN_NAME=? AND tb.TABLE_TYPE='BASE TABLE' ORDER BY c.TABLE_NAME");
    $s->execute([$column]);
    $tables = [];
    foreach ($s->fetchAll(PDO::FETCH_COLUMN) as $t) {
        if (!preg_match('/^[a-z0-9_]{1,64}$/D', (string)$t)) continue;
        $b = $db->prepare("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND DATA_TYPE IN ('blob','tinyblob','mediumblob','longblob','binary','varbinary')");
        $b->execute([$t]);
        $tables[(string)$t] = ['binary' => array_map('strval', $b->fetchAll(PDO::FETCH_COLUMN))];
    }
    return $tables;
}

function privacy_rows(PDO $db, string $table, string $column, int $id, array $binary): array {
    $q = $db->prepare('SELECT * FROM `'.$table.'` WHERE `'.$column.'`=? LIMIT '.(PRIVACY_EXPORT_ROW_LIMIT + 1));
    $q->execute([$id]);
    $rows = array_map(fn(array $r) => privacy_safe_row($r, $binary), $q->fetchAll(PDO::FETCH_ASSOC));
    $truncated = count($rows) > PRIVACY_EXPORT_ROW_LIMIT;
    return ['rows' => array_slice($rows, 0, PRIVACY_EXPORT_ROW_LIMIT), 'truncated' => $truncated];
}

/** Personal data held about one user (access and portability). */
function privacy_export_user(PDO $db, int $user): array {
    $q = $db->prepare('SELECT u.*, t.name tenant_name FROM users u JOIN tenants t ON t.id=u.tenant_id WHERE u.id=?');
    $q->execute([$user]);
    $row = $q->fetch(PDO::FETCH_ASSOC) ?: throw new InvalidArgumentException('Usuario inexistente');
    $data = ['format' => 'eveliax-studio.personal-data.v1', 'generated_at' => gmdate('c'), 'user' => privacy_safe_row($row), 'records' => []];
    foreach (privacy_tables_with($db, 'user_id') as $t => $meta) {
        if ($t === 'password_resets') continue;
        $r = privacy_rows($db, $t, 'user_id', $user, $meta['binary']);
        if ($r['rows']) $data['records'][$t] = $r;
    }
    $r = privacy_rows($db, 'audit_log', 'actor_user_id', $user, []);
    if ($r['rows']) $data['records']['audit_log'] = $r;
    return $data;
}

/** Everything stored for one client workspace (portability for the account owner). */
function privacy_export_tenant(PDO $db, int $tenant): array {
    $q = $db->prepare('SELECT * FROM tenants WHERE id=?');
    $q->execute([$tenant]);
    $row = $q->fetch(PDO::FETCH_ASSOC) ?: throw new InvalidArgumentException('Espacio inexistente');
    $data = ['format' => 'eveliax-studio.workspace-data.v1', 'generated_at' => gmdate('c'), 'workspace' => privacy_safe_row($row), 'records' => [],
        'note' => 'Los archivos multimedia se descargan desde la biblioteca; las credenciales y secretos no se exportan.'];
    foreach (privacy_tables_with($db, 'tenant_id') as $t => $meta) {
        $r = privacy_rows($db, $t, 'tenant_id', $tenant, $meta['binary']);
        if ($r['rows']) $data['records'][$t] = $r;
    }
    return $data;
}

/**
 * Erasure by anonymization. Refuses platform admins and the last active owner of a
 * workspace (the owner must transfer ownership or close the workspace first).
 * Must run inside the caller's transaction.
 */
function privacy_erase_user(PDO $db, int $actor, int $tenant, int $target): void {
    if (!$db->inTransaction()) throw new LogicException('privacy_erase_user needs a transaction');
    $q = $db->prepare('SELECT id,tenant_id,role,active,platform_admin,email FROM users WHERE id=? AND tenant_id=? FOR UPDATE');
    $q->execute([$target, $tenant]);
    $u = $q->fetch() ?: throw new InvalidArgumentException('Usuario no encontrado en este espacio');
    if ((int)$u['platform_admin']) throw new InvalidArgumentException('Una cuenta de superadministración no se suprime desde aquí');
    if (str_ends_with((string)$u['email'], '@erased.invalid')) throw new InvalidArgumentException('Esta cuenta ya está suprimida');
    if ($u['role'] === 'owner') {
        $o = $db->prepare("SELECT COUNT(*) FROM users WHERE tenant_id=? AND role='owner' AND active=1 AND platform_admin=0 AND id<>? FOR UPDATE");
        $o->execute([$tenant, $target]);
        if ((int)$o->fetchColumn() < 1) throw new InvalidArgumentException('Es la única cuenta propietaria: asigna otra propietaria antes de suprimirla');
    }
    $db->prepare("UPDATE users SET email=?, password=?, active=0, role='viewer', must_change_password=1, welcome_sent_at=NULL, temporary_password_expires_at=NULL WHERE id=?")
        ->execute(['erased-'.$target.'@erased.invalid', password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT), $target]);
    $db->prepare('DELETE FROM password_resets WHERE user_id=?')->execute([$target]);
    $db->prepare('DELETE FROM user_brand_access WHERE user_id=?')->execute([$target]);
    $db->prepare('UPDATE audit_log SET ip=NULL WHERE actor_user_id=?')->execute([$target]);
    $email = trim((string)json_encode((string)$u['email'], JSON_UNESCAPED_UNICODE), '"');
    $db->prepare("UPDATE audit_log SET detail=REPLACE(detail,?,'[suprimido]') WHERE detail LIKE CONCAT('%',?,'%')")->execute([$email, $email]);
    audit($db, $actor, $tenant, 'privacy.erase_user', 'user:'.$target);
}
