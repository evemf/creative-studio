<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/CatalanVoiceAccess.php';
require_once __DIR__.'/../src/LocalNarration.php';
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
$canManageCatalan = catalan_voice_can_manage($db,$ctx);
$config = studio_config();
$csrf = $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$s = $db->prepare('SELECT id,name FROM brands WHERE tenant_id=?'.brand_access_sql().' ORDER BY name');
$s->execute([$tenant]);
$brands = $s->fetchAll();
$brand = (int)($_REQUEST['brand'] ?? ($brands[0]['id'] ?? 0));
if (!in_array($brand, array_map('intval', array_column($brands, 'id')), true)) $brand = 0;
$root = voice_root();
$flash = '';

// --- binary downloads (tenant-scoped)
if (isset($_GET['audio']) || isset($_GET['output'])) {
    if (isset($_GET['audio'])) {
        $s = $db->prepare('SELECT filename f, mime FROM voice_samples WHERE tenant_id=? AND id=?'.($canManageCatalan?'':" AND language<>'ca'"));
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
    studio_json_response(['jobs' => $s->fetchAll()]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $path = null;
    try {
        if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) throw new InvalidArgumentException('Solicitud no válida');
        if (!$brand) throw new InvalidArgumentException('Crea primero una marca');
        $a = (string)($_POST['action'] ?? '');
        if ($a === 'guided') {
            if (!$canManageCatalan) { http_response_code(403); header('Content-Type: application/json'); studio_json_response(['error'=>'Corpus català privat de la titular.']); exit; }
            http_response_code(409);header('Content-Type: application/json');studio_json_response(['error'=>'Fes servir el nou estudi La meva veu en català per validar i desar les preses.','url'=>'catalan-voice.php?brand='.$brand]);exit;
        }
        if (in_array($a, ['sample', 'sample_delete', 'profile', 'revoke', 'character'], true) && !$canManage) throw new InvalidArgumentException('Tu rol no permite gestionar voces');
        if (in_array($a, ['generate', 'local_generate', 'cancel', 'retry','library'], true) && !$canCreate) throw new InvalidArgumentException('Tu rol no permite generar audio');
        switch ($a) {
            case 'character':
                $avatar = filter_var($_POST['avatar'] ?? null, FILTER_VALIDATE_INT);
                $name = trim((string)($_POST['character_name'] ?? ''));
                if ($avatar === false || $avatar < 1 || $avatar > 13 || mb_strlen($name)>100) throw new InvalidArgumentException('Personaje no válido');
                $q=$db->prepare("UPDATE voice_profiles SET avatar=?,character_name=? WHERE tenant_id=? AND brand_id=? AND id=? AND status='active'");
                $q->execute([$avatar,$name,$tenant,$brand,(int)($_POST['id']??0)]);
                $flash='Preferencias de personaje actualizadas.'; break;
            case 'sample':
                $f = $_FILES['sample'] ?? [];
                $sampleLang=(string)($_POST['sample_language']??'es');if(!in_array($sampleLang,CHATTERBOX_LANGS,true))throw new InvalidArgumentException('Idioma de muestra no válido');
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
                $db->prepare('INSERT INTO voice_samples(tenant_id,brand_id,filename,mime,bytes,language) VALUES(?,?,?,?,?,?)')->execute([$tenant, $brand, $name, $mime, $size,$sampleLang]);
                $db->commit();
                $flash = 'Muestra guardada.';
                break;
            case 'sample_delete':
                $ca=$db->prepare("SELECT id FROM voice_samples WHERE id=? AND tenant_id=? AND brand_id=? AND language='ca'");$ca->execute([(int)$_POST['id'],$tenant,$brand]);
                if($ca->fetchColumn()){if(!$canManageCatalan)throw new InvalidArgumentException('Corpus privat');require_once __DIR__.'/../src/CatalanVoiceStudio.php';catalan_sample_delete($db,$tenant,$brand,(int)$_POST['id'],$uid);$flash='Muestra eliminada.';break;}
                $q = $db->prepare("SELECT s.filename FROM voice_samples s WHERE s.tenant_id=? AND s.brand_id=? AND s.id=? AND ".($canManageCatalan?'1=1':"s.language<>'ca'")." AND NOT EXISTS (SELECT 1 FROM voice_profiles p WHERE p.sample_id=s.id AND p.status='active')");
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
            case 'local_generate':
                if(!is_string($_POST['text']??null)||!is_string($_POST['language']??null)||!is_string($_POST['local_engine']??null))throw new InvalidArgumentException('Datos inválidos');
                $speed=filter_var($_POST['speed']??1,FILTER_VALIDATE_FLOAT);
                if($speed===false)throw new InvalidArgumentException('Velocidad no válida');
                $resource=local_narration_resource($db,$tenant,$brand,$_POST['language'],$_POST['text'],$_POST['local_engine'],(float)$speed,$uid);
                header('Location: voice.php?'.http_build_query(['brand'=>$brand,'section'=>'generate','resource'=>$resource]).'#local-result');exit;
            case 'generate':
                $id = voice_job_create($db, $tenant, $brand, $uid, $_POST);
                $flash = 'Narración en cola (#'.$id.'). Puedes cerrar la página: seguirá procesándose.';
                break;
            case 'library': $resource=voice_job_to_library($db,(int)$tenant,$brand,(int)$_POST['id'],$uid);header('Location: resources.php?brand='.$brand);exit;
            case 'cancel': voice_job_cancel($db, $tenant, (int)$_POST['id']); $flash = 'Encargo cancelado.'; break;
            case 'retry': voice_job_retry($db, $tenant, (int)$_POST['id']); $flash = 'Encargo reintentado.'; break;
            default: throw new InvalidArgumentException('Acción no válida');
        }
    } catch (InvalidArgumentException $e) {
        if ($db->inTransaction()) $db->rollBack();
        if ($path && is_file($path)) unlink($path);
        if (($_POST['action'] ?? '') === 'guided') { http_response_code(400); header('Content-Type: application/json'); studio_json_response(['error' => $e->getMessage()]); exit; }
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
    $s = $db->prepare("SELECT id,created_at,bytes,language FROM voice_samples WHERE tenant_id=? AND brand_id=? AND language<>'ca' ORDER BY id DESC"); $s->execute([$tenant, $brand]); $samples = $s->fetchAll();
    $guidedDone = $canManageCatalan?voice_guided_done($db, $tenant, $brand):[];
    $s = $db->prepare('SELECT * FROM voice_profiles WHERE tenant_id=? AND brand_id=? ORDER BY status, id DESC'); $s->execute([$tenant, $brand]); $profiles = $s->fetchAll();
    $s = $db->prepare('SELECT * FROM voice_jobs WHERE tenant_id=? AND brand_id=? ORDER BY id DESC LIMIT 30'); $s->execute([$tenant, $brand]); $jobs = $s->fetchAll();
}
$endpoint = gpu_endpoints($db, 'tts')[0] ?? null;
$paidBlocked = (new CostEngine($db))->policy($tenant)['paid_policy'] === 'block';
$active = array_filter($profiles, fn($p) => $p['status'] === 'active');
$statusLabel = ['queued' => 'En cola', 'authorization' => 'Pendiente de autorización de coste', 'running' => 'Generando en GPU', 'done' => 'Terminado', 'failed' => 'Error', 'cancelled' => 'Cancelado'];
$tabs=['generate'=>'Crear narración','jobs'=>'Narraciones GPU','profiles'=>'Perfiles de voz'];
if($canManageCatalan)$tabs['guided']='Mi voz en catalán';if($canManage)$tabs['samples']='Grabaciones';
$section=is_string($_GET['section']??null)?$_GET['section']:'generate';
if($_SERVER['REQUEST_METHOD']==='POST'){
 $section=match($_POST['action']??''){'sample','sample_delete'=>'samples','profile','revoke','character'=>'profiles','generate','cancel','retry'=>'jobs','local_generate'=>'generate',default=>$section};
 if($flash&&!str_starts_with($flash,'Narración en cola')&&($_POST['action']??'')==='generate')$section='generate';
}
if(!isset($tabs[$section]))$section='generate';
$mode=($_GET['mode']??'')==='gpu'||($_POST['action']??'')==='generate'?'gpu':'local';
$localEngines=[];
try{if(speech_service($config)!==null)$localEngines['piper']='Voz neuronal propia (Matxa en catalán, Piper en castellano e inglés)';}catch(RuntimeException $e){}
try{local_narration_binary(studio_setting('local_narration_binary'),false);$localEngines['espeak']='eSpeak · voz básica sin API';}catch(RuntimeException $e){}
require_once __DIR__.'/../src/PersonalVoice.php';$personalVoice=personal_voice_status($db,$tenant,$uid);if($personalVoice['ok'])$localEngines['personal']='Veu personal en català (ZipVoice-CA)';
$localResult=null;$localHistory=[];
if($brand){
 $q=$db->prepare("SELECT id,original_name FROM brand_resources WHERE tenant_id=? AND brand_id=? AND mime IN ('audio/wav','audio/x-wav') AND (original_name LIKE 'Locución %' OR original_name LIKE 'Locució %') ORDER BY id DESC LIMIT 12");$q->execute([$tenant,$brand]);$localHistory=$q->fetchAll();
 if(isset($_GET['resource'])){$q=$db->prepare("SELECT id,original_name FROM brand_resources WHERE tenant_id=? AND brand_id=? AND id=? AND mime IN ('audio/wav','audio/x-wav')");$q->execute([$tenant,$brand,(int)$_GET['resource']]);$localResult=$q->fetch();}
}
$t = fn() => '<input type="hidden" name="csrf" value="'.h($csrf).'"><input type="hidden" name="brand" value="'.$brand.'">';
?>
<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Voice Studio · Creative Studio</title>
<link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css?v=5"><link rel="stylesheet" href="workspace.css?v=1"><link rel="stylesheet" href="admin.css"><link rel="stylesheet" href="voice.css?v=2"><link rel="stylesheet" href="identity.css?v=10">
<script src="studio.js?v=27" defer></script><script src="mic.js" defer></script><script src="voice.js?v=4" defer></script><link rel="stylesheet" href="visual/identity.css"><link rel="stylesheet" href="creative-workbench.css?v=1"><link rel="stylesheet" href="workspace-compact.css?v=1"><link rel="stylesheet" href="voice-workspace.css?v=1"><link rel="stylesheet" href="studio-steps.css"></head>
<body class="voice-page"><main class="campaign-workspace voice-studio" data-brand="<?= $brand ?>" data-section="<?=h($section)?>"><?=auth_banner($db)?>
<header class="voice-heading"><div><p class="voice-kicker">ESTUDIO DE AUDIO</p><h1>Voces</h1><p>Locuciones, voces autorizadas y grabaciones de tu marca.</p></div><?php if(count($brands)>1):?><form method="get" class="plain-form voice-brand"><input type="hidden" name="section" value="<?=h($section)?>"><input type="hidden" name="mode" value="<?=h($mode)?>"><label>Marca<select name="brand" data-autosubmit><?php foreach($brands as $b):?><option value="<?=(int)$b['id']?>" <?=$brand===(int)$b['id']?'selected':''?>><?=h($b['name'])?></option><?php endforeach;?></select></label><noscript><button>Abrir</button></noscript></form><?php elseif($brands):?><span class="voice-brand-name"><?=h($brands[0]['name'])?></span><?php endif;?></header>
<?php if($flash):?><p class="notice" role="status"><?=h($flash)?></p><?php endif;?>
<?php if(!$brands):?><p class="notice">Crea primero una marca en <a href="index.php?view=brands">Marcas y clientes</a>.</p><?php endif;?>
<?php if($brand&&$canCreate):?><nav class="studio-steps" aria-label="Qué quieres hacer"><a href="voice.php?brand=<?=$brand?>&amp;section=generate"><strong>Crear locución</strong><small>Escribe un texto y elige una voz</small></a><a href="private-voice.php?brand=<?=$brand?>#create-voice"><strong>Crear mi voz privada</strong><small>Graba o importa una muestra en catalán</small></a><?php if($canManageCatalan):?><a href="catalan-voice.php?brand=<?=$brand?>#estudi"><strong>La meva veu en català</strong><small>Enregistra, prova i gestiona versions</small></a><?php endif;?><a href="voice.php?brand=<?=$brand?>&amp;section=jobs"><strong>Mis narraciones</strong><small>Escucha y reutiliza resultados</small></a></nav><?php endif;?><div class="panel voice-personal-entry"><?php if($personalVoice['ok']||$canManageCatalan):?><strong>Veu EveliaX · català</strong> <span><?=h($personalVoice['ok']?'Disponible en el selector de narración local.':$personalVoice['reason'])?></span> <?php if($canManageCatalan):?><a href="catalan-voice.php">Gravar, provar i activar la meva veu →</a><?php endif;?><br><?php endif;?><a href="private-voice.php?brand=<?=$brand?>">Gestionar mi voz privada de marca →</a></div><nav class="voice-tabs" aria-label="Secciones de voces"><?php foreach($tabs as $k=>$label):?><a href="voice.php?<?=h(http_build_query(['brand'=>$brand,'section'=>$k]))?>" <?=$section===$k?'aria-current="page"':''?>><?=h($label)?><?php if($k==='jobs'):?><small><?=count($jobs)?></small><?php endif;?></a><?php endforeach;?></nav>
<?php if($brand&&$section==='generate'):?>
<div class="voice-generation-grid"><section class="panel voice-editor"><header class="voice-panel-heading"><h2>Nueva narración</h2><p>Selecciona cómo producir el audio.</p></header>
<nav class="voice-modes" aria-label="Motor de narración"><a href="voice.php?brand=<?=$brand?>" <?=$mode==='local'?'aria-current="page"':''?>>Sin coste por generación</a><a href="voice.php?brand=<?=$brand?>&amp;mode=gpu" <?=$mode==='gpu'?'aria-current="page"':''?>>Voces GPU y clonación</a></nav>
<?php if($mode==='local'):?>
<?php if($localResult):?><div id="local-result" class="voice-local-result"><strong><?=h($localResult['original_name'])?></strong><audio controls preload="none" src="resources.php?file=<?=(int)$localResult['id']?>"></audio><a href="resources.php?file=<?=(int)$localResult['id']?>&amp;download=1">Descargar WAV</a><a href="resources.php?brand=<?=$brand?>">Biblioteca →</a></div><?php endif;?>
<?php if($canCreate&&$localEngines):?><form method="post" class="voice-form" id="voice-local"><?= $t() ?><input type="hidden" name="action" value="local_generate">
<label class="wide">Guion <small data-local-count>0</small><textarea name="text" required maxlength="5000" rows="5" placeholder="Escribe o pega la narración"><?=h(($_POST['action']??'')==='local_generate'&&is_string($_POST['text']??null)?$_POST['text']:'')?></textarea></label>
<label>Motor<select name="local_engine"><?php foreach($localEngines as $key=>$label):?><option value="<?=h($key)?>"><?=h($label)?></option><?php endforeach;?></select></label>
<label>Voz e idioma<select name="language"><option value="ca" data-piper="Ona · Català">Català</option><option value="es" data-piper="Davefx · Castellano">Castellano</option><option value="en" data-piper="LJSpeech · English">English</option></select></label>
<label>Velocidad<input type="number" name="speed" min="0.7" max="1.3" step="0.05" value="1"></label><p class="voice-local-hint" id="voice-local-hint" role="status"></p><button>Generar y guardar en biblioteca</button></form>
<?php elseif(!$localEngines):?><p class="voice-state">No hay servicio de voz propio configurado ni eSpeak instalado en este entorno. No se realizará ninguna llamada de pago.</p><?php endif;?>
<?php if($localHistory):?><details class="voice-local-history"><summary>Locuciones guardadas (últimas <?=count($localHistory)?>)</summary><?php foreach($localHistory as $r):?><div><a href="voice.php?brand=<?=$brand?>&amp;resource=<?=(int)$r['id']?>#local-result"><?=h($r['original_name'])?></a><a href="resources.php?file=<?=(int)$r['id']?>&amp;download=1">WAV ↓</a></div><?php endforeach;?></details><?php endif;?>
<?php else:?>
<?php if($canCreate):?>
<form method="post" class="voice-form" id="voice-generate"><?= $t() ?><input type="hidden" name="action" value="generate">
<label class="wide">Texto <small data-count>0 / <?= VOICE_MAX_CHARS ?></small><textarea name="text" required maxlength="<?= VOICE_MAX_CHARS ?>" rows="5" placeholder="Escribe o pega el guion de la narración"></textarea></label>
<label>Idioma<select name="language"><?php foreach (VOICE_LANGS as $k => $l): ?><option value="<?= $k ?>"><?= h($l) ?></option><?php endforeach; ?></select></label>
<label>Tipo de voz<select name="engine"><?php foreach (VOICE_ENGINES as $k => $l): ?><option value="<?= $k ?>" <?= $k === 'chatterbox' && !$active ? 'disabled' : '' ?>><?= h($l) ?></option><?php endforeach; ?></select></label>
<label data-engine="kokoro">Voz<select name="voice"><?php foreach (KOKORO_VOICES as $lang => $voices) foreach ($voices as $k => $l): ?><option value="<?= h($k) ?>" data-lang="<?= $lang ?>"><?= h($l) ?></option><?php endforeach; ?></select></label>
<label data-engine="chatterbox" hidden>Perfil autorizado<select name="profile"><?php foreach ($active as $p): ?><option value="<?= (int)$p['id'] ?>"><?= h($p['name']) ?> · <?= h($p['consent_holder']) ?></option><?php endforeach; ?></select></label>
<label>Velocidad<input type="number" name="speed" min="0.7" max="1.3" step="0.05" value="1"></label>
<label data-engine="chatterbox" hidden>Interpretación<select name="expression"><?php foreach(VOICE_EXPRESSIONS as $k=>$label):?><option value="<?=h($k)?>" <?=$k!=='natural'&&empty(studio_config()['voice_expression_worker_confirmed'])?'disabled':''?>><?=h($label)?></option><?php endforeach;?></select><small>Control de expresividad, no garantiza una emoción exacta. Requiere el worker actualizado.</small></label><p class="wide" id="voice-availability" role="status"></p>
<button data-generate <?= $endpoint && !$paidBlocked ? '' : 'disabled' ?>>Generar narración</button></form>
<?php endif;?><?php endif;?></section><aside class="voice-options"><section class="panel"><h3>Disponibilidad</h3><p><?=isset($localEngines['piper'])?'Servicio de voz propio configurado (síntesis CA/ES/EN; funcionamiento por verificar).':'Piper no configurado en este entorno.'?></p><p><?=isset($localEngines['espeak'])?'eSpeak disponible como alternativa básica.':'eSpeak no disponible.'?></p><p><?=!$endpoint?'GPU deshabilitada.':($paidBlocked?'Pagos GPU bloqueados.':'GPU configurada; requiere autorización económica.')?></p><a href="consumo.php">Consumo y autorizaciones →</a></section><section class="panel"><h3>Tu propia voz</h3><p>Chatterbox permite clonar voces autorizadas en idiomas compatibles. Per al català, obre el nou estudi ZipVoice-CA: enregistrament, corpus i clonació per referència. L’ajust fi requereix corpus validat, un endpoint d’entrenament i autorització expressa de cost i transferència.</p><?php if($canManageCatalan):?><a href="catalan-voice.php?brand=<?=$brand?>">La meva veu en català →</a><?php endif;?><?php if(catalan_voice_can_use($db,$ctx)):?><a href="catalan-voice-use.php?brand=<?=$brand?>">Utilitzar la veu catalana autoritzada →</a><?php endif;?></section><section class="panel"><h3>Producción de audio</h3><a href="sound.php?brand=<?=$brand?>#mixing">Mesa de mezclas →</a><a href="engine-options.php">Motores y alternativas →</a></section></aside></div>
<?php endif; ?>
<?php if($brand):?>
<?php if($section==='jobs'):?>
<section class="panel" id="jobs"><h2>Narraciones</h2>
<?php if (!$jobs): ?><p>Aún no hay narraciones.</p><?php endif; ?>
<?php foreach ($jobs as $j): ?><article class="voice-job" data-job="<?= (int)$j['id'] ?>" data-status="<?= h($j['status']) ?>">
<div><strong>#<?= (int)$j['id'] ?> · <?= h($statusLabel[$j['status']] ?? $j['status']) ?></strong> <small><?= h($j['created_at']) ?> · <?= h(VOICE_LANGS[$j['language']] ?? $j['language']) ?> · <?= $j['engine'] === 'kokoro' ? h(KOKORO_VOICES[$j['language']][$j['voice']] ?? $j['voice']) : 'voz clonada' ?></small>
<p><?= h(mb_strimwidth($j['text'], 0, 180, '…')) ?></p>
<?php if ($j['error']): ?><p class="note-warning"><?= h($j['error']) ?></p><?php endif; ?>
<small>Coste <?= $j['cost_micros'] !== null ? h(money((int)$j['cost_micros'])) : ($j['estimated_micros'] !== null ? 'estimado '.h(money((int)$j['estimated_micros'])) : 'pendiente de calcular') ?></small></div>
<?php if ($j['status'] === 'done'): ?><audio controls preload="none" src="voice.php?output=<?= (int)$j['id'] ?>"></audio><a class="button secondary" href="voice.php?output=<?= (int)$j['id'] ?>&amp;download=1">Descargar</a><?php if($canCreate):?><form method="post" class="plain-form inline"><?= $t() ?><input type="hidden" name="id" value="<?=(int)$j['id']?>"><button class="secondary" name="action" value="library">Guardar en biblioteca</button></form><?php endif;?><?php endif; ?>
<?php if ($j['status'] === 'authorization'): ?><a class="button" href="consumo.php">Autorizar coste</a><?php endif; ?>
<?php if ($canCreate && in_array($j['status'], ['queued', 'authorization', 'failed'], true)): ?><form method="post" class="plain-form inline"><?= $t() ?><input type="hidden" name="id" value="<?= (int)$j['id'] ?>"><?php if ($j['status'] === 'failed'): ?><button name="action" value="retry">Reintentar</button><?php endif; ?><button class="secondary" name="action" value="cancel">Cancelar</button></form><?php endif; ?>
</article><?php endforeach; ?>
</section>

<?php elseif($section==='profiles'):?><section class="panel"><h2>Perfiles de voz clonada</h2>
<p><small>Cada perfil guarda quién autorizó la voz, cuándo y desde dónde. Revocarlo impide usarla de inmediato. Los audios generados con Chatterbox llevan una marca de agua imperceptible.</small></p>
<?php foreach ($profiles as $p): ?><div class="ops-line voice-character"><img class="voice-portrait" alt="" src="visual/avatars/<?= (int)$p['avatar'] ?: ((int)$p['id']%12+1) ?>/portrait.webp?v=cast3"><span><?= h($p['character_name'] ?? '') ?> <br><strong><?= h($p['name']) ?></strong> · titular: <?= h($p['consent_holder']) ?><br><small><?= h(VOICE_LANGS[$p['language']] ?? $p['language']) ?> · autorizado <?= h($p['consent_at']) ?><?= $p['status'] === 'revoked' ? ' · <strong>revocado '.h((string)$p['revoked_at']).'</strong>' : '' ?></small></span>
<?php if ($p['status'] === 'active' && $canManage): ?><details><summary>Asignar personaje</summary><form method="post" class="plain-form"><?= $t() ?><input type="hidden" name="action" value="character"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><label>Nombre del personaje<input name="character_name" maxlength="100" value="<?= h($p['character_name'] ?? '') ?>"></label><div class="portrait-picker"><?php for($i=1;$i<=13;$i++): ?><label><input type="radio" name="avatar" value="<?= $i ?>" <?= $i===((int)$p['avatar'] ?: ((int)$p['id']%12+1))?'checked':'' ?> required><img src="visual/avatars/<?= $i ?>/portrait.webp?v=cast3" alt="<?= h([1=>'Eve','Gina','Miriam','Laura','Laia','Eloy','Aleix','Toni','Sergi','Gerard',13=>'Tyshae'][$i] ?? ('Personaje '.$i)) ?>"></label><?php endfor; ?></div><button>Guardar personaje</button></form></details><form method="post" class="plain-form"><?= $t() ?><input type="hidden" name="action" value="revoke"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><button class="secondary">Revocar</button></form><?php endif; ?></div><?php endforeach; ?>
<?php if ($canManage): ?><details><summary>Nuevo perfil autorizado +</summary>
<?php if (!$samples): ?><p>Sube o graba primero una muestra limpia de 10 a 30 segundos.</p><?php else: ?>
<form method="post" class="voice-form"><?= $t() ?><input type="hidden" name="action" value="profile">
<label>Nombre del perfil<input name="name" required maxlength="100" placeholder="Voz corporativa"></label>
<label>Persona titular de la voz<input name="holder" required maxlength="150" placeholder="Nombre y apellidos"></label>
<label>Idioma principal<select name="language"><?php foreach (CHATTERBOX_LANGS as $k): ?><option value="<?= $k ?>"><?= h(VOICE_LANGS[$k]) ?></option><?php endforeach; ?></select></label>
<label>Muestra<select name="sample"><?php foreach ($samples as $sm): ?><option value="<?= (int)$sm['id'] ?>">Muestra #<?= (int)$sm['id'] ?> · <?= h($sm['created_at']) ?> · <?=h(VOICE_LANGS[$sm['language']]??$sm['language'])?></option><?php endforeach; ?></select></label>
<label class="check wide"><input type="checkbox" name="consent" value="1" required> <?= h(VOICE_CONSENT_TEXT) ?></label>
<button>Crear perfil</button></form><?php endif; ?></details><?php endif; ?>
</section>

<?php elseif($canManageCatalan && $section==='guided'):?><section class="panel" id="guided"><h2>Tu voz en catalán · grabación guiada</h2>
<p class="voice-state"><strong>Preparación del corpus, no entrenamiento activo.</strong> Graba frases en catalán y revisa cada toma. Se guardarán junto a su transcripción. La clonación por referencia está disponible en el nuevo estudio cuando el servicio privado se haya desplegado; no equivale a entrenamiento de pesos.</p>
<p><a href="catalan-voice.php?brand=<?=$brand?>">Obrir l’estudi d’enregistrament i clonació catalana →</a></p><p class="hint">Consejos: habitación silenciosa, el móvil o el micrófono a un palmo, ritmo natural. Puedes repetir cualquier frase.</p>
<p class="hint">La grabación, revisión y exportación del corpus se gestionan ahora en el estudio dedicado.</p>
</section>
<?php elseif($canManage && $section==='samples'):?><section class="panel"><h2>Muestras de voz</h2>
<form method="post" enctype="multipart/form-data" class="voice-form"><?= $t() ?><input type="hidden" name="action" value="sample">
<label>Archivo WAV, MP3, M4A o WebM (máx. 10 MB)<input type="file" name="sample" accept="audio/*" required></label>
<label>Idioma de la muestra<select name="sample_language"><?php foreach(CHATTERBOX_LANGS as $k):?><option value="<?=h($k)?>"><?=h(VOICE_LANGS[$k])?></option><?php endforeach;?></select></label><div id="mic" class="mic-controls"><button type="button" data-record>Grabar con el micrófono</button><button type="button" data-stop disabled>Detener</button><audio controls hidden></audio><span role="status"></span></div>
<label class="check wide"><input type="checkbox" name="consent" value="1" required> Tengo autorización de la persona titular para usar esta voz.</label>
<button>Añadir muestra</button></form>
<?php foreach ($samples as $sm): ?><div class="ops-line"><span>Muestra #<?= (int)$sm['id'] ?> · <?= h($sm['created_at']) ?> · <?=h(VOICE_LANGS[$sm['language']]??$sm['language'])?></span><audio controls preload="none" src="voice.php?audio=<?= (int)$sm['id'] ?>"></audio>
<form method="post" class="plain-form"><?= $t() ?><input type="hidden" name="action" value="sample_delete"><input type="hidden" name="id" value="<?= (int)$sm['id'] ?>"><button class="secondary">Eliminar</button></form></div><?php endforeach; ?>
<p><a href="learning.php?brand=<?= $brand ?>&amp;agent=voice">Diccionario y correcciones de pronunciación</a></p>
</section><?php endif; ?>
<?php endif; ?>
</main></body></html>
