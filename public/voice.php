<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
session_boot();
header("Content-Security-Policy: default-src 'self'; media-src 'self' blob:; frame-ancestors 'none'; form-action 'self'");
$db = db();
$ctx = auth_context($db);
if (!$ctx) { header('Location: index.php'); exit; }
$tenant = $ctx['tenant'];
$uid = (int)$ctx['user']['id'];
$role = $ctx['user']['platform_admin'] ? 4 : (ROLES[$ctx['user']['role']] ?? 0);
$canCreate = $role >= ROLES['editor'];
$canManage = $role >= ROLES['admin'];
$config = studio_config();
$csrf = $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$s = $db->prepare('SELECT id,name FROM brands WHERE tenant_id=? ORDER BY name');
$s->execute([$tenant]);
$brands = $s->fetchAll();
$brand = (int)($_REQUEST['brand'] ?? ($brands[0]['id'] ?? 0));
if (!in_array($brand, array_map('intval', array_column($brands, 'id')), true)) $brand = 0;
$root = voice_root();
$flash = '';

// --- binary downloads (tenant-scoped)
if (isset($_GET['audio']) || isset($_GET['output'])) {
    if (isset($_GET['audio'])) {
        $s = $db->prepare('SELECT filename f, mime FROM voice_samples WHERE tenant_id=? AND id=?');
        $s->execute([$tenant, (int)$_GET['audio']]);
        $dir = $root;
    } else {
        $s = $db->prepare("SELECT output_file f, output_mime mime FROM voice_jobs WHERE tenant_id=? AND id=? AND status='done'");
        $s->execute([$tenant, (int)$_GET['output']]);
        $dir = $root.'/generated';
    }
    $a = $s->fetch();
    if (!$a || !preg_match('/^[a-f0-9]{48}$/D', (string)$a['f']) || !is_file($p = $dir.'/'.$a['f'])) { http_response_code(404); exit; }
    header('Content-Type: '.$a['mime']);
    header('Content-Length: '.filesize($p));
    if (isset($_GET['download'])) header('Content-Disposition: attachment; filename="narracion-'.(int)$_GET['output'].($a['mime'] === 'audio/wav' ? '.wav' : '.mp3').'"');
    readfile($p);
    exit;
}

// --- job status for polling (also nudges this tenant's jobs forward)
if (isset($_GET['jobs'])) {
    header('Content-Type: application/json');
    session_write_close();
    $s = $db->prepare('SELECT id,status,error FROM voice_jobs WHERE tenant_id=? AND brand_id=? ORDER BY id DESC LIMIT 30');
    $s->execute([$tenant, $brand]);
    echo json_encode(['jobs' => $s->fetchAll()]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $path = null;
    try {
        if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) throw new InvalidArgumentException('Solicitud no válida');
        if (!$brand) throw new InvalidArgumentException('Crea primero una marca');
        $a = (string)($_POST['action'] ?? '');
        if ($a === 'guided') {
            if (!$canManage) throw new InvalidArgumentException('Tu rol no permite gestionar voces');
            if (empty($_POST['consent'])) throw new InvalidArgumentException('Confirma que la voz es tuya o que tienes autorización');
            voice_guided_save($db, $tenant, $brand, (int)($_POST['prompt'] ?? -1), $_FILES['sample'] ?? []);
            header('Content-Type: application/json'); echo json_encode(['ok' => true, 'done' => voice_guided_done($db, $tenant, $brand)]); exit;
        }
        if (in_array($a, ['sample', 'sample_delete', 'profile', 'revoke', 'character'], true) && !$canManage) throw new InvalidArgumentException('Tu rol no permite gestionar voces');
        if (in_array($a, ['generate', 'cancel', 'retry'], true) && !$canCreate) throw new InvalidArgumentException('Tu rol no permite generar audio');
        switch ($a) {
            case 'character':
                $avatar = filter_var($_POST['avatar'] ?? null, FILTER_VALIDATE_INT);
                $name = trim((string)($_POST['character_name'] ?? ''));
                if ($avatar === false || $avatar < 1 || $avatar > 12 || mb_strlen($name)>100) throw new InvalidArgumentException('Personaje no válido');
                $q=$db->prepare("UPDATE voice_profiles SET avatar=?,character_name=? WHERE tenant_id=? AND brand_id=? AND id=? AND status='active'");
                $q->execute([$avatar,$name,$tenant,$brand,(int)($_POST['id']??0)]);
                $flash='Preferencias de personaje actualizadas.'; break;
            case 'sample':
                $f = $_FILES['sample'] ?? [];
                if (empty($_POST['consent'])) throw new InvalidArgumentException('Confirma que tienes autorización para usar esta voz');
                if (($f['error'] ?? 1) !== 0 || !is_uploaded_file($f['tmp_name'])) throw new InvalidArgumentException('No se recibió el archivo');
                $size = filesize($f['tmp_name']);
                $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
                if (!$size || $size > 10485760 || !in_array($mime, ['audio/wav', 'audio/x-wav', 'audio/mpeg', 'audio/mp4', 'audio/x-m4a', 'audio/webm', 'video/webm', 'audio/ogg', 'application/ogg'], true)) throw new InvalidArgumentException('Formato o tamaño no válido (máx. 10 MB)');
                $db->beginTransaction();
                $db->prepare('SELECT id FROM tenants WHERE id=? FOR UPDATE')->execute([$tenant]);
                $q = $db->prepare('SELECT COALESCE(SUM(bytes),0) FROM voice_samples WHERE tenant_id=?'); $q->execute([$tenant]);
                if ((int)$q->fetchColumn() + $size > 104857600) throw new InvalidArgumentException('Se ha alcanzado el máximo de 100 MB de muestras');
                if (!is_dir($root) && !mkdir($root, 0700, true)) throw new RuntimeException('Almacenamiento no disponible');
                $name = bin2hex(random_bytes(24)); $path = $root.'/'.$name;
                if (!move_uploaded_file($f['tmp_name'], $path)) throw new RuntimeException('No se pudo guardar');
                $db->prepare('INSERT INTO voice_samples(tenant_id,brand_id,filename,mime,bytes) VALUES(?,?,?,?,?)')->execute([$tenant, $brand, $name, $mime, $size]);
                $db->commit();
                $flash = 'Muestra guardada.';
                break;
            case 'sample_delete':
                $q = $db->prepare("SELECT s.filename FROM voice_samples s WHERE s.tenant_id=? AND s.brand_id=? AND s.id=? AND NOT EXISTS (SELECT 1 FROM voice_profiles p WHERE p.sample_id=s.id AND p.status='active')");
                $q->execute([$tenant, $brand, (int)$_POST['id']]);
                $file = $q->fetchColumn();
                if (!$file) throw new InvalidArgumentException('La muestra no existe o la usa un perfil activo (revócalo antes)');
                $db->prepare('DELETE FROM voice_samples WHERE tenant_id=? AND id=?')->execute([$tenant, (int)$_POST['id']]);
                if (preg_match('/^[a-f0-9]{48}$/D', $file)) @unlink($root.'/'.$file);
                $flash = 'Muestra eliminada.';
                break;
            case 'profile':
                voice_profile_create($db, $tenant, $brand, $uid, $_POST);
                $flash = 'Perfil de voz creado con la autorización registrada.';
                break;
            case 'revoke':
                voice_profile_revoke($db, $tenant, (int)$_POST['id'], $uid);
                $flash = 'Autorización revocada. Esa voz ya no se puede usar.';
                break;
            case 'generate':
                $id = voice_job_create($db, $tenant, $brand, $uid, $_POST);
                $flash = 'Narración en cola (#'.$id.'). Puedes cerrar la página: seguirá procesándose.';
                break;
            case 'cancel': voice_job_cancel($db, $tenant, (int)$_POST['id']); $flash = 'Encargo cancelado.'; break;
            case 'retry': voice_job_retry($db, $tenant, (int)$_POST['id']); $flash = 'Encargo reintentado.'; break;
            default: throw new InvalidArgumentException('Acción no válida');
        }
    } catch (InvalidArgumentException $e) {
        if ($db->inTransaction()) $db->rollBack();
        if ($path && is_file($path)) unlink($path);
        if (($_POST['action'] ?? '') === 'guided') { http_response_code(400); header('Content-Type: application/json'); echo json_encode(['error' => $e->getMessage()]); exit; }
        $flash = $e->getMessage();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        if ($path && is_file($path)) unlink($path);
        error_log('voice.php: '.$e->getMessage());
        $flash = 'No se pudo completar la acción.';
    }
}

$samples = $profiles = $jobs = [];
if ($brand) {
    $s = $db->prepare("SELECT id,created_at,bytes FROM voice_samples WHERE tenant_id=? AND brand_id=? AND (transcript IS NULL OR language<>'ca') ORDER BY id DESC"); $s->execute([$tenant, $brand]); $samples = $s->fetchAll();
    $guidedDone = voice_guided_done($db, $tenant, $brand);
    $s = $db->prepare('SELECT * FROM voice_profiles WHERE tenant_id=? AND brand_id=? ORDER BY status, id DESC'); $s->execute([$tenant, $brand]); $profiles = $s->fetchAll();
    $s = $db->prepare('SELECT * FROM voice_jobs WHERE tenant_id=? AND brand_id=? ORDER BY id DESC LIMIT 30'); $s->execute([$tenant, $brand]); $jobs = $s->fetchAll();
}
$endpoint = gpu_endpoints($db, 'tts')[0] ?? null;
$paidBlocked = (new CostEngine($db))->policy($tenant)['paid_policy'] === 'block';
$active = array_filter($profiles, fn($p) => $p['status'] === 'active');
$statusLabel = ['queued' => 'En cola', 'authorization' => 'Pendiente de autorización de coste', 'running' => 'Generando en GPU', 'done' => 'Terminado', 'failed' => 'Error', 'cancelled' => 'Cancelado'];
$t = fn() => '<input type="hidden" name="csrf" value="'.h($csrf).'"><input type="hidden" name="brand" value="'.$brand.'">';
?>
<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Voice Studio · Creative Studio</title>
<link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css?v=5"><link rel="stylesheet" href="workspace.css?v=1"><link rel="stylesheet" href="admin.css"><link rel="stylesheet" href="voice.css?v=2"><link rel="stylesheet" href="identity.css?v=10">
<script src="studio.js?v=24" defer></script><script src="mic.js" defer></script><script src="voice.js?v=2" defer></script><link rel="stylesheet" href="visual/identity.css"><link rel="stylesheet" href="creative-workbench.css?v=1"><link rel="stylesheet" href="workspace-compact.css?v=1"></head>
<body><main class="campaign-workspace voice-studio" data-brand="<?= $brand ?>"><?= auth_banner($db) ?>
<header class="workspace-heading"><div><h1>Voces</h1><nav class="creative-tabs"><a href="sound.php#speech">Generar voz gratuita</a><a href="sound.php#mixing">Mesa de mezclas</a><a href="engine-options.php">Motores y alternativas</a></nav></div>
<form method="get" class="plain-form"><label>Marca <select name="brand" data-autosubmit><?php foreach ($brands as $b): ?><option value="<?= (int)$b['id'] ?>" <?= $brand === (int)$b['id'] ? 'selected' : '' ?>><?= h($b['name']) ?></option><?php endforeach; ?></select></label><noscript><button>Abrir</button></noscript></form></header>
<?php if ($flash): ?><p class="notice" role="status"><?= h($flash) ?></p><?php endif; ?>
<?php if (!$brands): ?><p class="notice">Crea primero una marca en <a href="index.php?view=brands">Marcas y clientes</a>.</p><?php endif; ?>
<?php if (!$endpoint): ?><p class="notice">La generación de voz necesita un servicio de GPU. Mientras la plataforma no lo configure puedes grabar muestras y preparar perfiles, pero no generar audio.</p>
<?php else: ?><p class="voice-billing"><span class="badge pay_per_use">Pago por uso</span> Se genera en <?= h($endpoint['label'] ?: 'GPU') ?><?= $endpoint['region'] ? ' ('.h($endpoint['region']).')' : '' ?>. Verás el coste estimado antes de que se ejecute y se descontará de tu presupuesto. <a href="consumo.php">Ver consumo</a></p>
<?php if ($paidBlocked): ?><p class="notice">Tu espacio tiene los recursos de pago bloqueados. Pide a la plataforma que te asigne un presupuesto para poder generar narraciones.</p><?php endif; ?><?php endif; ?>

<?php if ($brand && $canCreate): ?>
<section class="panel"><h2>Nueva narración</h2>
<form method="post" class="voice-form" id="voice-generate"><?= $t() ?><input type="hidden" name="action" value="generate">
<label class="wide">Texto <small data-count>0 / <?= VOICE_MAX_CHARS ?></small><textarea name="text" required maxlength="<?= VOICE_MAX_CHARS ?>" rows="6" placeholder="Escribe o pega el guion de la narración"></textarea></label>
<label>Idioma<select name="language"><?php foreach (VOICE_LANGS as $k => $l): ?><option value="<?= $k ?>"><?= h($l) ?></option><?php endforeach; ?></select></label>
<label>Tipo de voz<select name="engine"><?php foreach (VOICE_ENGINES as $k => $l): ?><option value="<?= $k ?>" <?= $k === 'chatterbox' && !$active ? 'disabled' : '' ?>><?= h($l) ?></option><?php endforeach; ?></select></label>
<label data-engine="kokoro">Voz<select name="voice"><?php foreach (KOKORO_VOICES as $lang => $voices) foreach ($voices as $k => $l): ?><option value="<?= h($k) ?>" data-lang="<?= $lang ?>"><?= h($l) ?></option><?php endforeach; ?></select></label>
<label data-engine="chatterbox" hidden>Perfil autorizado<select name="profile"><?php foreach ($active as $p): ?><option value="<?= (int)$p['id'] ?>"><?= h($p['name']) ?> · <?= h($p['consent_holder']) ?></option><?php endforeach; ?></select></label>
<label>Velocidad<input type="number" name="speed" min="0.7" max="1.3" step="0.05" value="1"></label>
<p class="wide" id="voice-availability" role="status"></p><p class="wide"><small>Selecciona el idioma de la narración independientemente del idioma de la muestra. Las voces disponibles dependen del motor. El catalán sigue disponible para grabación, no para síntesis neuronal con estos motores.</small></p>
<button data-generate <?= $endpoint && !$paidBlocked ? '' : 'disabled' ?>>Generar narración</button></form>
</section>
<?php endif; ?>

<?php if ($brand): ?>
<section class="panel" id="jobs"><h2>Narraciones</h2>
<?php if (!$jobs): ?><p>Aún no hay narraciones.</p><?php endif; ?>
<?php foreach ($jobs as $j): ?><article class="voice-job" data-job="<?= (int)$j['id'] ?>" data-status="<?= h($j['status']) ?>">
<div><strong>#<?= (int)$j['id'] ?> · <?= h($statusLabel[$j['status']] ?? $j['status']) ?></strong> <small><?= h($j['created_at']) ?> · <?= h(VOICE_LANGS[$j['language']] ?? $j['language']) ?> · <?= $j['engine'] === 'kokoro' ? h(KOKORO_VOICES[$j['language']][$j['voice']] ?? $j['voice']) : 'voz clonada' ?></small>
<p><?= h(mb_strimwidth($j['text'], 0, 180, '…')) ?></p>
<?php if ($j['error']): ?><p class="note-warning"><?= h($j['error']) ?></p><?php endif; ?>
<small>Coste <?= $j['cost_micros'] !== null ? h(money((int)$j['cost_micros'])) : ($j['estimated_micros'] !== null ? 'estimado '.h(money((int)$j['estimated_micros'])) : 'pendiente de calcular') ?></small></div>
<?php if ($j['status'] === 'done'): ?><audio controls preload="none" src="voice.php?output=<?= (int)$j['id'] ?>"></audio><a class="button secondary" href="voice.php?output=<?= (int)$j['id'] ?>&amp;download=1">Descargar</a><?php endif; ?>
<?php if ($j['status'] === 'authorization'): ?><a class="button" href="consumo.php">Autorizar coste</a><?php endif; ?>
<?php if ($canCreate && in_array($j['status'], ['queued', 'authorization', 'failed'], true)): ?><form method="post" class="plain-form inline"><?= $t() ?><input type="hidden" name="id" value="<?= (int)$j['id'] ?>"><?php if ($j['status'] === 'failed'): ?><button name="action" value="retry">Reintentar</button><?php endif; ?><button class="secondary" name="action" value="cancel">Cancelar</button></form><?php endif; ?>
</article><?php endforeach; ?>
</section>

<section class="panel"><h2>Perfiles de voz clonada</h2>
<p><small>Cada perfil guarda quién autorizó la voz, cuándo y desde dónde. Revocarlo impide usarla de inmediato. Los audios generados con Chatterbox llevan una marca de agua imperceptible.</small></p>
<?php foreach ($profiles as $p): ?><div class="ops-line voice-character"><img class="voice-portrait" alt="" src="visual/avatar-<?= (int)$p['avatar'] ?: ((int)$p['id']%12+1) ?>.webp?v=cast2"><span><?= h($p['character_name'] ?? '') ?> <br><strong><?= h($p['name']) ?></strong> · titular: <?= h($p['consent_holder']) ?><br><small><?= h(VOICE_LANGS[$p['language']] ?? $p['language']) ?> · autorizado <?= h($p['consent_at']) ?><?= $p['status'] === 'revoked' ? ' · <strong>revocado '.h((string)$p['revoked_at']).'</strong>' : '' ?></small></span>
<?php if ($p['status'] === 'active' && $canManage): ?><details><summary>Asignar personaje</summary><form method="post" class="plain-form"><?= $t() ?><input type="hidden" name="action" value="character"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><label>Nombre del personaje<input name="character_name" maxlength="100" value="<?= h($p['character_name'] ?? '') ?>"></label><div class="portrait-picker"><?php for($i=1;$i<=12;$i++): ?><label><input type="radio" name="avatar" value="<?= $i ?>" <?= $i===((int)$p['avatar'] ?: ((int)$p['id']%12+1))?'checked':'' ?> required><img src="visual/avatar-<?= $i ?>.webp?v=cast2" alt="<?= h([1=>'Eve','Gina','Miriam','Laura','Laia','Eloy','Aleix','Toni','Sergi','Gerard'][$i] ?? ('Personaje '.$i)) ?>"></label><?php endfor; ?></div><button>Guardar personaje</button></form></details><form method="post" class="plain-form"><?= $t() ?><input type="hidden" name="action" value="revoke"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><button class="secondary">Revocar</button></form><?php endif; ?></div><?php endforeach; ?>
<?php if ($canManage): ?><details><summary>Nuevo perfil autorizado +</summary>
<?php if (!$samples): ?><p>Sube o graba primero una muestra limpia de 10 a 30 segundos.</p><?php else: ?>
<form method="post" class="voice-form"><?= $t() ?><input type="hidden" name="action" value="profile">
<label>Nombre del perfil<input name="name" required maxlength="100" placeholder="Voz corporativa"></label>
<label>Persona titular de la voz<input name="holder" required maxlength="150" placeholder="Nombre y apellidos"></label>
<label>Idioma principal<select name="language"><?php foreach (CHATTERBOX_LANGS as $k): ?><option value="<?= $k ?>"><?= h(VOICE_LANGS[$k]) ?></option><?php endforeach; ?></select></label>
<label>Muestra<select name="sample"><?php foreach ($samples as $sm): ?><option value="<?= (int)$sm['id'] ?>">Muestra #<?= (int)$sm['id'] ?> · <?= h($sm['created_at']) ?></option><?php endforeach; ?></select></label>
<label class="check wide"><input type="checkbox" name="consent" value="1" required> <?= h(VOICE_CONSENT_TEXT) ?></label>
<button>Crear perfil</button></form><?php endif; ?></details><?php endif; ?>
</section>

<?php if ($canManage): ?><section class="panel" id="guided"><h2>Tu voz en catalán · grabación guiada</h2>
<p>Los motores de clonación configurados en esta instalación no admiten catalán. Mientras tanto puedes <strong>grabar tus narraciones directamente</strong> en Video Studio, con tu voz y tu acento, sin coste. Y si lees estas frases, se guardan con su transcripción: es el material necesario para entrenar más adelante un modelo con tu voz en catalán; estas frases son una primera fase, no garantizan la calidad del modelo.</p>
<p class="hint">Consejos: habitación silenciosa, el móvil o el micrófono a un palmo, ritmo natural. Puedes repetir cualquier frase.</p>
<label class="check"><input type="checkbox" id="guided-consent"> Esta voz es mía o tengo autorización de la persona titular para grabarla y usarla.</label>
<p><strong id="guided-progress"><?= count($guidedDone) ?> / <?= count(CATALAN_PROMPTS) ?></strong> frases grabadas</p>
<p id="guided-status" role="status" aria-live="polite"></p><ol class="guided-list" data-done="<?= h(json_encode($guidedDone)) ?>"><?php foreach (CATALAN_PROMPTS as $i => $p): ?><li data-prompt="<?= $i ?>" class="<?= in_array($i, $guidedDone, true) ? 'done' : '' ?>"><span lang="ca"><?= h($p) ?></span> <button type="button" class="secondary" data-guided="<?= $i ?>">● Grabar</button></li><?php endforeach; ?></ol>
<form method="post" action="voice-corpus.php"><input type="hidden" name="csrf" value="<?= h($csrf) ?>"><input type="hidden" name="brand" value="<?= (int)$brand ?>"><label><input type="checkbox" name="consent" required> Autoritzo l’exportació privada del corpus per entrenar la meva veu.</label><button>Descarrega el corpus català (.tar)</button></form><input type="hidden" id="guided-csrf" value="<?= h($csrf) ?>">
</section>
<section class="panel"><h2>Muestras de voz</h2>
<form method="post" enctype="multipart/form-data" class="voice-form"><?= $t() ?><input type="hidden" name="action" value="sample">
<label>Archivo WAV, MP3, M4A o WebM (máx. 10 MB)<input type="file" name="sample" accept="audio/*" required></label>
<div id="mic" class="mic-controls"><button type="button" data-record>Grabar con el micrófono</button><button type="button" data-stop disabled>Detener</button><audio controls hidden></audio><span role="status"></span></div>
<label class="check wide"><input type="checkbox" name="consent" value="1" required> Tengo autorización de la persona titular para usar esta voz.</label>
<button>Añadir muestra</button></form>
<?php foreach ($samples as $sm): ?><div class="ops-line"><span>Muestra #<?= (int)$sm['id'] ?> · <?= h($sm['created_at']) ?></span><audio controls preload="none" src="voice.php?audio=<?= (int)$sm['id'] ?>"></audio>
<form method="post" class="plain-form"><?= $t() ?><input type="hidden" name="action" value="sample_delete"><input type="hidden" name="id" value="<?= (int)$sm['id'] ?>"><button class="secondary">Eliminar</button></form></div><?php endforeach; ?>
<p><a href="learning.php?brand=<?= $brand ?>&amp;agent=voice">Diccionario y correcciones de pronunciación</a></p>
</section><?php endif; ?>
<?php endif; ?>
</main></body></html>
