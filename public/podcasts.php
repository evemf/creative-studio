<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/Podcast.php';
session_boot();
header("Content-Security-Policy: default-src 'self'; media-src 'self'; frame-ancestors 'none'; form-action 'self'");
$db = db();
$ctx = auth_require_role($db, 'editor');
$tenant = (int)$ctx['tenant']; $uid = (int)$ctx['user']['id'];
$csrf = $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$flash = ''; $error = '';
$s = $db->prepare('SELECT id,name FROM brands WHERE tenant_id=?'.brand_access_sql().' ORDER BY name'); $s->execute([$tenant]); $brands = $s->fetchAll();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) { http_response_code(403); exit; }
    try {
        if (($_POST['action'] ?? '') === 'create') {
            $lang = (string)($_POST['language'] ?? 'ca');
            $voices = [(string)($_POST['voice_a'] ?? ''), (string)($_POST['voice_b'] ?? '')];
            $id = podcast_create($db, $tenant, (int)($_POST['brand'] ?? 0) ?: null, $uid, (string)($_POST['topic'] ?? ''), $lang, (int)($_POST['minutes'] ?? 3),
                $voices[0] !== '' && $voices[1] !== '' ? $voices : null, !empty($_POST['grounded']));
            header('Location: podcasts.php?id='.$id); exit;
        }
        if (($_POST['action'] ?? '') === 'edit') {
            $turns = [];
            foreach ((array)($_POST['text'] ?? []) as $i => $t) if (trim((string)$t) !== '') $turns[] = ['speaker' => ($_POST['speaker'][$i] ?? 'A') === 'B' ? 'B' : 'A', 'text' => (string)$t];
            podcast_edit_script($db, $tenant, (int)$_POST['id'], ['title' => (string)($_POST['title'] ?? ''), 'turns' => $turns],$uid);
            header('Location: podcasts.php?id='.(int)$_POST['id']); exit;
        }
    } catch (InvalidArgumentException | RuntimeException $e) { $error = $e->getMessage(); }
}
$view = null;
if (isset($_GET['id'])) { $s = $db->prepare('SELECT * FROM podcasts WHERE id=? AND tenant_id=?'); $s->execute([(int)$_GET['id'], $tenant]); $view = $s->fetch() ?: null; }
$s = $db->prepare('SELECT id,topic,language,status,duration_seconds,created_at FROM podcasts WHERE tenant_id=? ORDER BY id DESC LIMIT 20'); $s->execute([$tenant]); $list = $s->fetchAll();
$status = ['queued' => 'Escribiendo guion', 'rendering' => 'Grabando voces', 'done' => 'Listo', 'failed' => 'Error'];
$langs = ['ca' => 'Català', 'es' => 'Castellano', 'en' => 'English'];
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Pódcast · Eveliax Studio</title>
<?php if ($view && in_array($view['status'], ['queued', 'rendering'], true)): ?><meta http-equiv="refresh" content="8"><?php endif ?>
<link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css"><link rel="stylesheet" href="workspace.css"><link rel="stylesheet" href="ai-config.css?v=5"><script src="studio.js?v=25" defer></script></head>
<body><main class="campaign-workspace ai-config"><?=auth_banner($db)?>
<header class="workspace-heading"><div><small>CREAR</small><h1>Pódcast a dos voces</h1><p>Una conversación entre dos presentadores basada en el conocimiento de tu empresa, con cada dato citado. Voces propias en català, castellano e inglés.</p></div>
<div class="ai-actions"><a class="button secondary" href="knowledge.php">Conocimiento</a></div></header>
<?php if ($error): ?><p class="notice error" role="alert"><?=h($error)?></p><?php endif ?>
<?php if ($view): $script = json_decode((string)$view['script'], true); $sources = json_decode((string)$view['sources'], true) ?: []; ?>
<section class="card"><h2><?=h($script['title'] ?? $view['topic'])?> <span class="pill status-<?= $view['status'] === 'done' ? 'done' : ($view['status'] === 'failed' ? 'failed' : 'waiting_approval') ?>"><?=h($status[$view['status']] ?? $view['status'])?></span></h2>
<p class="muted"><?=h($view['topic'])?> · <?=h($langs[$view['language']])?> · <?= (int)$view['minutes'] ?> min</p>
<?php if ($view['error']): ?><p class="notice error"><?=h($view['error'])?></p><?php endif ?>
<?php if ($view['resource_id']): ?><audio controls preload="metadata" src="resources.php?file=<?= (int)$view['resource_id'] ?>"></audio> <a class="button secondary" href="resources.php?file=<?= (int)$view['resource_id'] ?>&amp;download">Descargar MP3</a><?php endif ?>
<?php if ($script): ?><form method="post" class="podcast-script"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="edit"><input type="hidden" name="id" value="<?= (int)$view['id'] ?>">
<label>Título<input name="title" maxlength="120" value="<?=h($script['title'])?>"></label>
<?php $tr = json_decode((string)$view['transcript'], true) ?: []; foreach ($script['turns'] as $i => $t): ?><div class="podcast-turn"><select name="speaker[<?=$i?>]" aria-label="Voz"><option value="A" <?= $t['speaker'] === 'A' ? 'selected' : '' ?>><?=h(podcast_voice_label(json_decode($view['voices'],true)[0]))?></option><option value="B" <?= $t['speaker'] === 'B' ? 'selected' : '' ?>><?=h(podcast_voice_label(json_decode($view['voices'],true)[1]))?></option></select>
<textarea name="text[<?=$i?>]" rows="2" maxlength="700"><?=h($t['text'])?></textarea><small><?= isset($tr[$i]) ? gmdate('i:s', (int)$tr[$i]['start']) : '' ?></small></div><?php endforeach ?>
<button <?= in_array($view['status'], ['done', 'failed'], true) ? '' : 'disabled' ?>>Guardar y volver a grabar</button></form><?php endif ?>
<?php if ($sources): ?><details><summary>Fuentes citadas (<?= count($sources) ?>)</summary><ul><?php foreach ($sources as $src): ?><li><code>[<?=h($src['citation'])?>]</code> <?=h($src['title'])?><?= $src['heading'] ? ' › '.h($src['heading']) : '' ?> — <small><?=h($src['excerpt'])?></small></li><?php endforeach ?></ul></details><?php endif ?>
</section>
<?php endif ?>
<section class="card"><h2>Nuevo pódcast</h2><form method="post" class="ai-form"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="create">
<label class="wide">Tema<textarea name="topic" rows="2" required minlength="5" maxlength="600" placeholder="Cómo preparamos nuestro caldo y por qué tarda doce horas"></textarea></label>
<label>Marca<select name="brand"><option value="0">Toda la empresa</option><?php foreach ($brands as $b): ?><option value="<?= (int)$b['id'] ?>"><?=h($b['name'])?></option><?php endforeach ?></select></label>
<label>Idioma<select name="language"><?php foreach ($langs as $k => $l): ?><option value="<?=$k?>"><?=$l?></option><?php endforeach ?></select></label>
<label>Duración<select name="minutes"><?php foreach ([1, 3, 5, 10, 15] as $m): ?><option value="<?=$m?>" <?= $m === 3 ? 'selected' : '' ?>><?=$m?> min</option><?php endforeach ?></select></label>
<label class="check"><input type="checkbox" name="grounded" value="1" checked> Solo con datos de mis documentos (citados)</label>
<?php require_once __DIR__.'/../src/PersonalVoice.php'; $pv = personal_voice_status($db, $tenant, $uid); $voiceOpts = ['' => 'Por defecto del idioma'] + array_map(fn($v) => $langs[$v[0]].' · '.$v[1], SPEECH_VOICES) + ($pv['ok'] ? ['ca-personal' => 'Català · Veu personal de la titular'] : []); foreach(private_voice_profiles($db,$tenant,$uid) as $v)$voiceOpts['ca-private:'.$v['id']]='Català · '.$v['label'].' ('.$v['brand_name'].')'; ?><p><a href="private-voice.php">Crear mi voz privada</a>. Selecciona la misma marca que el perfil.</p>
<label>Voz presentadora A<select name="voice_a"><?php foreach ($voiceOpts as $k => $l): ?><option value="<?=h($k)?>"><?=h($l)?></option><?php endforeach ?></select></label>
<label>Voz B (la misma para un pódcast de una sola persona)<select name="voice_b"><?php foreach ($voiceOpts as $k => $l): ?><option value="<?=h($k)?>"><?=h($l)?></option><?php endforeach ?></select></label>
<p class="wide muted">Voces por defecto: <?php foreach (PODCAST_DEFAULT_VOICES as $l => $vs): ?><?=h($langs[$l])?>: <?=h(SPEECH_VOICES[$vs[0]][1].' y '.SPEECH_VOICES[$vs[1]][1])?>. <?php endforeach ?><?= $pv['ok'] ? '' : ' Veu personal en català: '.h($pv['reason']).'.' ?></p>
<div class="wide ai-row-actions"><button>Crear pódcast</button></div></form></section>
<?php if ($list): ?><section class="card"><h2>Mis pódcast</h2><ul class="ai-runs"><?php foreach ($list as $p): ?><li><a href="podcasts.php?id=<?= (int)$p['id'] ?>"><?=h(mb_strimwidth($p['topic'], 0, 80, '…'))?></a> <small><?=h($langs[$p['language']])?><?= $p['duration_seconds'] ? ' · '.gmdate('i:s', (int)$p['duration_seconds']) : '' ?></small> <span class="pill"><?=h($status[$p['status']] ?? $p['status'])?></span></li><?php endforeach ?></ul></section><?php endif ?>
</main></body></html>
