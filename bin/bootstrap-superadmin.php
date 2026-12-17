<?php
declare(strict_types=1);
/*
 * Idempotent superadministrator bootstrap for a fresh or existing installation.
 *
 *   php bin/bootstrap-superadmin.php owner@example.com            create or repair; first run issues an activation link
 *   php bin/bootstrap-superadmin.php owner@example.com --new-link  issue a fresh one-use link (e.g. the first one expired)
 *
 * No password ever passes through arguments, environment, files or logs: the account is created with an
 * unusable random hash and the owner sets the password through a one-use, 48-hour link (only its SHA-256
 * is stored). The link is mailed through the configured SMTP transport; when mail is not configured it is
 * printed only to an interactive terminal (docker exec -it), never to a pipe or a log.
 * Running it again never changes an existing password, tenant or data.
 */
if (PHP_SAPI !== 'cli') exit(1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/Migrations.php';
require_once __DIR__.'/../src/ClientOnboarding.php';

$email = strtolower(trim((string)($argv[1] ?? '')));
$newLink = in_array('--new-link', $argv, true);
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { fwrite(STDERR, "Uso: php bin/bootstrap-superadmin.php correo@dominio [--new-link]\n"); exit(2); }

$cfg = studio_config();
$db = db();
if (!$db->query("SHOW TABLES LIKE 'users'")->fetch()) {
    schema_apply_base($db, __DIR__.'/../schema.sql');
    echo "Esquema base creado.\n";
}
migrations_run($db);

$db->beginTransaction();
try {
    $q = $db->prepare('SELECT id,tenant_id,platform_admin,active,role FROM users WHERE email=? FOR UPDATE');
    $q->execute([$email]);
    $user = $q->fetch();
    $created = false;
    if (!$user) {
        // Reuse the platform's own workspace if another superadmin already has one; never a client's.
        $tenant = (int)$db->query('SELECT u.tenant_id FROM users u WHERE u.platform_admin=1 ORDER BY u.id LIMIT 1')->fetchColumn();
        if ($tenant === 0) {
            $db->prepare('INSERT INTO tenants(name,active) VALUES (?,1)')->execute(['Eveliax Studio']);
            $tenant = (int)$db->lastInsertId();
        }
        $db->prepare('INSERT INTO users(tenant_id,email,password,role,platform_admin,active,must_change_password) VALUES (?,?,?,?,1,1,0)')
            ->execute([$tenant, $email, password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT), 'owner']);
        $id = (int)$db->lastInsertId();
        $created = true;
    } else {
        $id = (int)$user['id'];
        $tenant = (int)$user['tenant_id'];
        // Repair only the privileges; the password and the data stay as they are.
        $db->prepare("UPDATE users SET platform_admin=1,active=1,role='owner' WHERE id=?")->execute([$id]);
        $db->prepare('UPDATE tenants SET active=1 WHERE id=?')->execute([$tenant]);
    }
    $url = null;
    if ($created || $newLink) $url = client_activation_issue($db, $cfg, $id);
    audit($db, $id, $tenant, $created ? 'superadmin.bootstrap' : 'superadmin.repair', 'user:'.$id, ['new_link' => $url !== null]);
    $db->commit();
} catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    fwrite(STDERR, 'No se pudo inicializar: '.$e->getMessage()."\n");
    exit(1);
}

echo ($created ? 'Superadministración creada' : 'Superadministración verificada')." para $email (usuario $id, espacio $tenant).\n";
if ($url === null) { echo "La contraseña existente no se ha modificado. Usa --new-link si necesitas un enlace nuevo.\n"; exit(0); }
if (client_activation_send($cfg, 'Eveliax Studio', $email, $url)) {
    echo "Enlace de activación enviado a $email (un solo uso, 48 horas).\n";
    exit(0);
}
$why = (string)($GLOBALS['studio_mail_last_error'] ?? 'correo no configurado');
if (function_exists('posix_isatty') && posix_isatty(STDOUT)) {
    echo "No se pudo enviar el correo ($why). Enlace de un solo uso, válido 48 horas (no lo compartas):\n$url\n";
    exit(0);
}
fwrite(STDERR, "No se pudo enviar el correo ($why) y la salida no es un terminal interactivo: el enlace no se muestra para que no quede en registros.\nEjecuta de nuevo con un terminal (docker exec -it ...) y --new-link.\n");
exit(3);
