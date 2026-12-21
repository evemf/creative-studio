<?php
declare(strict_types=1);
// Privacidad (RGPD): descarga de datos personales y del espacio, y supresión de cuentas.
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/Privacy.php';
session_boot();
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'; form-action 'self'; base-uri 'self'");
$db = db();
$ctx = auth_require_role($db, 'viewer');
$u = $ctx['user'];
$uid = (int)$u['id'];
$tenant = (int)$ctx['tenant'];
$isOwner = !empty($u['platform_admin']) || $u['role'] === 'owner';
$csrf = $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!is_string($_POST['csrf'] ?? null) || !hash_equals($csrf, $_POST['csrf'])) { http_response_code(403); exit; }
    $action = (string)($_POST['action'] ?? '');
    try {
        if ($action === 'export_me' || $action === 'export_workspace') {
            if ($action === 'export_workspace' && !$isOwner) throw new InvalidArgumentException('Solo la cuenta propietaria puede descargar los datos del espacio');
            $data = $action === 'export_me' ? privacy_export_user($db, $uid) : privacy_export_tenant($db, $tenant);
            audit($db, $uid, $tenant, 'privacy.'.$action, $action === 'export_me' ? 'user:'.$uid : 'tenant:'.$tenant);
            header('Content-Type: application/json; charset=utf-8');
            header('Content-Disposition: attachment; filename="'.($action === 'export_me' ? 'mis-datos' : 'datos-espacio-'.$tenant).'-'.gmdate('Ymd').'.json"');
            echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
            exit;
        }
        if ($action === 'erase') {
            $target = (int)($_POST['user'] ?? 0);
            if ($target !== $uid && !$isOwner) throw new InvalidArgumentException('Solo la cuenta propietaria puede suprimir otras cuentas');
            $q = $db->prepare('SELECT email FROM users WHERE id=? AND tenant_id=?'); $q->execute([$target, $tenant]);
            $email = (string)$q->fetchColumn();
            if ($email === '' || !hash_equals(mb_strtolower($email), mb_strtolower(trim((string)($_POST['confirm'] ?? ''))))) throw new InvalidArgumentException('Escribe el correo exacto de la cuenta para confirmar la supresión');
            $db->beginTransaction();
            privacy_erase_user($db, $uid, $tenant, $target);
            $db->commit();
            if ($target === $uid) { session_regenerate_id(true); $_SESSION = []; header('Location: index.php'); exit; }
            $msg = 'Cuenta suprimida: se han eliminado su correo, contraseña y accesos. El historial conserva la acción sin datos identificativos.';
        }
    } catch (InvalidArgumentException $e) {
        if ($db->inTransaction()) $db->rollBack();
        $msg = $e->getMessage();
    }
}
$members = [];
if ($isOwner) {
    $q = $db->prepare("SELECT id,email,role,active FROM users WHERE tenant_id=? AND platform_admin=0 AND email NOT LIKE '%@erased.invalid' ORDER BY id");
    $q->execute([$tenant]);
    $members = $q->fetchAll();
}
$token = '<input type="hidden" name="csrf" value="'.h($csrf).'">';
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Privacidad y datos · Eveliax Studio</title><link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css"><link rel="stylesheet" href="identity.css"><link rel="stylesheet" href="publishing-hub.css"><script src="studio.js?v=27" defer></script></head><body><main class="ph-shell"><?=auth_banner($db)?><nav class="ph-nav"><a href="account.php">Mi cuenta</a><a href="licenses.php">Derechos y licencias</a></nav>
<header class="ph-heading"><div><small>MI CUENTA</small><h1>Privacidad y datos</h1><p>Descarga una copia de tus datos o suprime una cuenta. Las contraseñas y autorizaciones de redes nunca se incluyen en las copias.</p></div></header>
<?php if ($msg !== ''): ?><p class="ph-status" role="status"><?=h($msg)?></p><?php endif; ?>
<div class="ph-grid">
<section class="ph-panel"><h2>Mis datos personales</h2><p>Tu perfil, tus accesos por marca, los trabajos que has creado y tu actividad registrada, en formato JSON.</p><form method="post"><?=$token?><button name="action" value="export_me">Descargar mis datos</button></form></section>
<?php if ($isOwner): ?><section class="ph-panel"><h2>Datos del espacio</h2><p>Marcas, campañas, propuestas, calendario, publicaciones, métricas y facturas del espacio, para conservarlos o llevarlos a otro servicio. Los archivos multimedia se descargan desde la biblioteca.</p><form method="post"><?=$token?><button name="action" value="export_workspace">Descargar datos del espacio</button></form></section><?php endif; ?>
<section class="ph-panel"><h2>Suprimir una cuenta</h2><p>Se borran el correo, la contraseña y los accesos de la cuenta. Las campañas y facturas del espacio se conservan sin datos que identifiquen a la persona. No se puede deshacer.</p>
<form method="post"><?=$token?><input type="hidden" name="action" value="erase">
<?php if ($isOwner && $members): ?><label>Cuenta<select name="user"><?php foreach ($members as $m): ?><option value="<?=(int)$m['id']?>"<?=(int)$m['id'] === $uid ? ' selected' : ''?>><?=h($m['email'])?><?=(int)$m['id'] === $uid ? ' (tú)' : ''?></option><?php endforeach; ?></select></label>
<?php else: ?><input type="hidden" name="user" value="<?=$uid?>"><?php endif; ?>
<label>Escribe el correo de la cuenta para confirmar<input name="confirm" type="email" autocomplete="off" required></label><button class="danger">Suprimir cuenta</button></form></section>
</div></main></body></html>
