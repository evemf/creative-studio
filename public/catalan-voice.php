<?php
declare(strict_types=1);
// Private studio of the voice owner: record, review, approve, replace, delete and
// test the personal Catalan voice. Only the owner (CatalanVoiceAccess) gets here.
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/CatalanVoiceAccess.php';
require_once __DIR__.'/../src/CatalanVoiceStudio.php';
require_once __DIR__.'/../src/Assets.php';
require_once __DIR__.'/../src/SpeechService.php';
session_boot();
$db = db(); $ctx = auth_context($db);
if (!$ctx) { header('Location: index.php'); exit; }
$tenant = (int)$ctx['tenant']; $actor = (int)$ctx['user']['id'];
if (!catalan_voice_can_manage($db, $ctx)) { http_response_code(403); exit('Estudi privat de la titular de la veu.'); }
$csrf = $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$q = $db->prepare('SELECT id,name FROM brands WHERE tenant_id=? ORDER BY name'); $q->execute([$tenant]); $brands = $q->fetchAll();
$brand = (int)($_POST['brand'] ?? $_GET['brand'] ?? ($brands[0]['id'] ?? 0));
if (!in_array($brand, array_map('intval', array_column($brands, 'id')), true)) $brand = 0;
$flash = ''; $ok = '';
$svc = catalan_voice_service(); $configured = $svc !== null;
header("Content-Security-Policy: default-src 'self'; media-src 'self' blob:; frame-ancestors 'none'; form-action 'self'");
header('Cache-Control: no-store');
$back = fn(string $msg) => header('Location: catalan-voice.php?brand='.$brand.'&ok='.rawurlencode($msg));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!$brand || !hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) throw new InvalidArgumentException('Sessió o marca no vàlida.');
        $action = (string)($_POST['action'] ?? '');
        if ($action === 'save') {
            if (empty($_POST['consent'])) throw new InvalidArgumentException('Cal confirmar que és la teva veu.');
            $pi = ($_POST['prompt'] ?? '') === '' ? null : (int)$_POST['prompt'];
            $replace = ($_POST['replace'] ?? '') === '' ? null : (int)$_POST['replace'];
            $r = catalan_sample_save($db, $tenant, $brand, $_FILES['sample'] ?? [], (string)($_POST['transcript'] ?? ''), (string)($_POST['register'] ?? 'conversa'), $pi, $replace, $actor);
            $msg = 'Presa #'.$r['id'].' aprovada i desada ('.$r['metrics']['normalized']['duration'].' s, guany '.$r['metrics']['normalization']['gain_db'].' dB).';
            if ($replace) $msg .= ' Ha substituït la #'.$replace.'.';
            if ($r['impact'] && ($r['impact']['models'] || $r['impact']['profiles'])) $msg .= ' Versions retirades: '.implode(', ', array_map(fn($i) => '#'.$i, $r['impact']['models'])).'.';
            $back($msg); exit;
        }
        if ($action === 'delete') {
            $i = catalan_sample_delete($db, $tenant, $brand, (int)($_POST['id'] ?? 0), $actor);
            $back('Mostra eliminada (fitxer i registre).'.($i['models'] ? ' Versions retirades: '.implode(', ', array_map(fn($x) => '#'.$x, $i['models'])).'.' : '').($i['profiles'] ? ' Perfils revocats: '.$i['profiles'].'.' : '').($i['active_cleared'] ? ' La veu activa s’ha desactivat fins que en triïs una altra.' : '')); exit;
        }
        if ($action === 'update') {
            catalan_sample_update($db, $tenant, $brand, (int)($_POST['id'] ?? 0), (string)($_POST['transcript'] ?? ''), (string)($_POST['register'] ?? 'conversa'));
            $back('Transcripció actualitzada.'); exit;
        }
        if ($action === 'generate') {
            if (!$configured) throw new InvalidArgumentException('El servei privat ZipVoice-CA no està desplegat: no es genera res (no se substitueix per una altra veu).');
            if (empty($_POST['consent'])) throw new InvalidArgumentException('Cal autoritzar la síntesi.');
            $text = trim((string)($_POST['text'] ?? ''));
            if (!preg_match('//u', $text) || mb_strlen($text) < 3 || mb_strlen($text) > 500) throw new InvalidArgumentException('Escriu entre 3 i 500 caràcters.');
            $s = catalan_sample_get($db, $tenant, $brand, (int)($_POST['sample_id'] ?? 0));
            if (!preg_match('/^[a-f0-9]{48}$/D', (string)$s['filename']) || !is_file($ref = voice_root().'/'.$s['filename'])) throw new InvalidArgumentException('Mostra no disponible.');
            if (!$db->query("SELECT GET_LOCK('studio_zipvoice',0)")->fetchColumn()) throw new InvalidArgumentException('Motor ocupat.');
            $path = null;
            try {
                session_write_close();
                $t0 = hrtime(true);
                $result = speech_call($svc, '/clone', ['text' => $text, 'prompt_text' => $s['transcript'], 'file' => new CURLFile($ref, 'application/octet-stream', 'reference')], false, 300, null);
                $wav = base64_decode((string)($result['audio_b64'] ?? ''), true);
                if (!is_string($wav) || strlen($wav) < 100 || strlen($wav) > 20 * 1024 * 1024 || substr($wav, 0, 4) !== 'RIFF' || substr($wav, 8, 4) !== 'WAVE') throw new RuntimeException('Àudio invàlid.');
                $root = asset_root(); asset_require_space(strlen($wav));
                if (!is_dir($root) && !mkdir($root, 0700, true)) throw new RuntimeException('Emmagatzematge no disponible.');
                $name = bin2hex(random_bytes(24)); $path = $root.'/'.$name;
                if (file_put_contents($path, $wav) !== strlen($wav) || !chmod($path, 0600)) throw new RuntimeException('No s’ha pogut desar.');
                $prov = ['generated' => true, 'model' => 'ebellob/ZipVoice-CA', 'license' => 'Apache-2.0', 'reference_sample' => (int)$s['id'], 'text' => $text, 'seconds' => round((hrtime(true) - $t0) / 1e9, 1)];
                $db->prepare('INSERT INTO brand_resources(tenant_id,brand_id,filename,original_name,mime,bytes,provenance) VALUES(?,?,?,?,?,?,?)')
                    ->execute([$tenant, $brand, $name, 'Locució ca ZipVoice '.gmdate('Y-m-d H-i-s').'.wav', 'audio/wav', strlen($wav), json_encode($prov, JSON_UNESCAPED_UNICODE)]);
                $id = (int)$db->lastInsertId(); $path = null;
                header('Location: catalan-voice.php?brand='.$brand.'&resource='.$id); exit;
            } finally {
                if ($path && is_file($path)) unlink($path);
                $db->query("SELECT RELEASE_LOCK('studio_zipvoice')");
            }
        }
        throw new InvalidArgumentException('Acció no vàlida.');
    } catch (InvalidArgumentException $e) { $flash = $e->getMessage(); }
    catch (Throwable $e) { error_log('Catalan voice: '.$e->getMessage()); $flash = 'No s’ha pogut completar la tasca. Comprova el servei privat i els registres.'; }
}
$samples = $brand ? catalan_samples($db, $tenant, $brand) : [];
$progress = catalan_corpus_progress($samples);
$deps = []; foreach ($samples as $s) $deps[$s['id']] = catalan_sample_dependencies($db, $tenant, $brand, (int)$s['id']);
$doneIdx = array_flip(array_filter(array_map(fn($s) => $s['prompt_index'], $samples), fn($v) => $v !== null));
$nextPrompt = 0; foreach (CATALAN_PROMPTS as $i => $_) if (!isset($doneIdx[$i])) { $nextPrompt = $i; break; }
$resource = null;
if (isset($_GET['resource'])) { $q = $db->prepare("SELECT id,original_name FROM brand_resources WHERE tenant_id=? AND brand_id=? AND id=? AND mime='audio/wav' AND original_name LIKE 'Locució ca ZipVoice %'"); $q->execute([$tenant, $brand, (int)$_GET['resource']]); $resource = $q->fetch(); }
$ok = (string)($_GET['ok'] ?? '');
$t = fn() => '<input type="hidden" name="csrf" value="'.h($csrf).'"><input type="hidden" name="brand" value="'.$brand.'">';
$fmt = fn($v) => $v === null ? '—' : str_replace('.', ',', (string)$v);
?><!doctype html><html lang="ca"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>La meva veu · Creative Studio</title>
<link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css"><link rel="stylesheet" href="workspace.css"><link rel="stylesheet" href="voice-workspace.css"><link rel="stylesheet" href="catalan-voice.css?v=2">
<script src="studio.js" defer></script><script src="catalan-voice.js?v=2" defer></script></head>
<body class="voice-page"><main class="voice-studio campaign-workspace"><?=auth_banner($db)?>
<header class="voice-heading"><div><h1>La meva veu en català</h1><p>Enregistrament privat, revisió de cada presa, corpus i veu neuronal personal.</p></div><a href="voice.php?brand=<?=$brand?>">← Veus</a></header>
<form method="get" class="plain-form"><label>Marca pròpia (una sola persona per marca)<select name="brand"><?php foreach ($brands as $b): ?><option value="<?=(int)$b['id']?>" <?=$brand === (int)$b['id'] ? 'selected' : ''?>><?=h($b['name'])?></option><?php endforeach ?></select></label><button>Obre</button></form>
<?php if ($flash): ?><p role="alert" class="ca-alert"><?=h($flash)?></p><?php endif ?>
<?php if ($ok !== ''): ?><p role="status" class="ca-ok"><?=h($ok)?></p><?php endif ?>
<?php if ($brand): ?>
<div class="ca-studio-grid">
<section class="panel" id="estudi">
<h2>1. Enregistrament</h2>
<form method="post" enctype="multipart/form-data" id="ca-record"><?=$t()?><input type="hidden" name="action" value="save"><input type="hidden" name="replace" id="ca-replace" value="">
<p class="ca-replacing" id="ca-replacing" hidden>Repetint la presa <strong id="ca-replacing-id"></strong>. L’anterior només s’elimina si la nova supera la validació. <button type="button" class="secondary" id="ca-cancel-replace">Cancel·la</button></p>
<div class="ca-mode" role="radiogroup" aria-label="Tipus de text"><label><input type="radio" name="mode" value="guided" checked> Frase guiada</label><label><input type="radio" name="mode" value="custom"> Text propi</label></div>
<label id="ca-prompt-label">Frase guiada (fonèticament diversa)<select name="prompt" id="ca-prompt"><?php foreach (CATALAN_PROMPTS as $i => $p): ?><option value="<?=$i?>" <?=$i === $nextPrompt ? 'selected' : ''?>><?=isset($doneIdx[$i]) ? '✓ ' : ''?><?=h($p)?></option><?php endforeach ?></select></label>
<label>Registre<select name="register" id="ca-register"><?php foreach (CATALAN_REGISTERS as $k => $l): ?><option value="<?=h($k)?>"><?=h($l)?></option><?php endforeach ?></select></label>
<label>Transcripció exacta del que dius<textarea name="transcript" id="ca-transcript" rows="3" maxlength="400" required></textarea></label>
<p class="ca-hint">Si et desvies del text, corregeix la transcripció perquè coincideixi exactament amb el que has pronunciat.</p>
<label>Micròfon<select id="ca-mic"><option value="">Predeterminat</option></select></label>
<div class="ca-actions"><button type="button" id="ca-start">● Enregistra</button><button type="button" id="ca-stop" disabled>■ Atura</button><span id="ca-clock">0:00</span><button type="button" class="secondary" id="ca-discard" disabled>Descarta la presa</button></div>
<canvas id="ca-wave" width="800" height="100" aria-label="Forma d’ona"></canvas><meter id="ca-level" min="0" max="1" value="0"></meter>
<label>O importa una presa d’àudio<input type="file" id="ca-file" accept="audio/*,video/webm"></label>
<audio id="ca-preview" controls></audio>
<dl class="ca-metrics" id="ca-metrics" hidden></dl>
<p id="ca-info" role="status">Llegeix amb naturalitat, en un lloc silenciós, a un pam del micròfon.</p>
<details><summary>Retall i guany manual</summary><div class="ca-trim"><label>Inici (s)<input type="number" id="ca-in" min="0" step=".01" value="0"></label><label>Final (s)<input type="number" id="ca-out" min="0" step=".01" value="0"></label><label>Guany (dB)<input type="number" id="ca-gain" min="-12" max="12" step="1" value="0"></label></div>
<button type="button" id="ca-edit" disabled>Aplica retall i guany</button> <button type="button" id="ca-reset" disabled>Recupera original</button></details>
<label class="check"><input type="checkbox" name="consent" required> És la meva veu. Aprovo desar aquesta presa per a la meva veu neuronal privada.</label>
<input type="file" name="sample" id="ca-upload" hidden>
<button id="ca-save" disabled>Aprova i desa la presa</button>
<p class="ca-hint">En desar, el servidor torna a mesurar la presa i la rebutja si hi ha saturació, massa soroll o massa silenci. Normalitza el volum amb un sol guany lineal (veu a −20 dBFS, pics ≤ −1 dBFS) i retalla els silencis dels extrems: no aplica compressió, equalització ni reducció de soroll, de manera que no altera el timbre.</p>
</form>
</section>

<section class="panel" id="corpus">
<h2>2. Corpus</h2>
<p><strong><?=$fmt($progress['minutes'])?></strong> de <?=$progress['target']?> minuts recomanats · <?=$progress['takes']?> preses · <?=$progress['prompts_done']?>/<?=$progress['prompts_total']?> frases guiades</p>
<progress value="<?=min($progress['minutes'], $progress['target'])?>" max="<?=$progress['target']?>"></progress>
<ul class="ca-registers"><?php foreach ($progress['by_register'] as $k => $min): ?><li><span><?=h(CATALAN_REGISTERS[$k])?></span><strong><?=$fmt($min)?> min</strong></li><?php endforeach ?></ul>
<p class="ca-hint">Cobertura fonètica: <?=count($progress['phonetic'])?>/<?=count(CATALAN_PHONETIC_FEATURES)?><?php if ($progress['phonetic_missing']): ?> · falten: <?=h(implode(', ', $progress['phonetic_missing']))?><?php endif ?></p>
<?php if (!$samples): ?><p>Encara no hi ha cap presa aprovada.</p><?php endif ?>
<ol class="ca-samples">
<?php foreach ($samples as $s): $m = $s['metrics']['normalized'] ?? null; $o = $s['metrics']['original'] ?? null; $d = $deps[$s['id']]; ?>
<li id="mostra-<?=(int)$s['id']?>">
<header><strong>#<?=(int)$s['id']?></strong> <span class="pill"><?=h(CATALAN_REGISTERS[$s['register']] ?? $s['register'])?></span> <small><?=h((string)$s['created_at'])?></small></header>
<audio controls preload="none" src="voice.php?audio=<?=(int)$s['id']?>"></audio>
<?php if ($m): ?><p class="ca-m"><?=$fmt($m['duration'])?> s · veu <?=$fmt($m['speech_db'])?> dBFS · pic <?=$fmt($m['peak_db'])?> dBFS · soroll <?=$fmt($o['noise_db'] ?? null)?> dBFS · S/N <?=$fmt($o['snr_db'] ?? null)?> dB · silencis <?=$fmt($o['lead_silence'] ?? null)?>/<?=$fmt($o['trail_silence'] ?? null)?> s<?php if (!empty($s['metrics']['warnings'])): ?><br><span class="ca-warn">⚠ <?=h(implode(' · ', $s['metrics']['warnings']))?></span><?php endif ?></p>
<?php else: ?><p class="ca-m">Presa anterior a l’anàlisi automàtica: repeteix-la per obtenir mesures.</p><?php endif ?>
<form method="post" class="ca-edit-form"><?=$t()?><input type="hidden" name="action" value="update"><input type="hidden" name="id" value="<?=(int)$s['id']?>">
<label>Transcripció<textarea name="transcript" rows="2" maxlength="400" required><?=h((string)$s['transcript'])?></textarea></label>
<label>Registre<select name="register"><?php foreach (CATALAN_REGISTERS as $k => $l): ?><option value="<?=h($k)?>" <?=$s['register'] === $k ? 'selected' : ''?>><?=h($l)?></option><?php endforeach ?></select></label>
<button class="secondary">Desa la correcció</button></form>
<div class="ca-row-actions">
<button type="button" class="secondary" data-repeat="<?=(int)$s['id']?>" data-transcript="<?=h((string)$s['transcript'])?>" data-register="<?=h($s['register'])?>" data-prompt="<?=$s['prompt_index'] === null ? '' : (int)$s['prompt_index']?>">↺ Repeteix</button>
<?php $warnDel = 'S’eliminarà el fitxer i el registre de la mostra #'.$s['id'].'.'.($d['profiles'] ? ' Es revocaran '.count($d['profiles']).' perfil(s) que la fan servir.' : '').($d['models'] ? ' Es retiraran les versions '.implode(', ', array_map(fn($x) => '#'.$x['id'].' '.$x['label'], $d['models'])).' (els pesos entrenats amb aquesta veu s’esborren).' : '').($d['active_model_affected'] ? ' La veu activa quedarà desactivada.' : ''); ?>
<form method="post" data-confirm="<?=h($warnDel)?>"><?=$t()?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=(int)$s['id']?>"><button class="danger">Elimina</button></form>
</div>
<?php if ($d['models'] || $d['profiles']): ?><p class="ca-hint">Depenen d’aquesta presa: <?=h(implode(', ', array_merge(array_map(fn($x) => 'versió #'.$x['id'], $d['models']), array_map(fn($x) => 'perfil «'.$x['name'].'»', $d['profiles']))))?></p><?php endif ?>
</li>
<?php endforeach ?>
</ol>
<form method="post" action="voice-corpus.php"><?=$t()?><label class="check"><input type="checkbox" name="consent" required> Autoritzo l’exportació privada del corpus.</label><button class="secondary" <?=$samples ? '' : 'disabled'?>>Exporta corpus</button></form>
</section>

<section class="panel" id="prova">
<h2>3. Prova la meva veu (clonació per referència)</h2>
<p>ZipVoice-CA · Apache 2.0 · sense reentrenar pesos. <?= $configured ? 'Servei privat configurat.' : 'Servei privat pendent de desplegar: no es generarà cap àudio ni se substituirà per una altra veu.' ?></p>
<form method="post"><?=$t()?><input type="hidden" name="action" value="generate">
<label>Presa de referència aprovada<select name="sample_id" required><?php foreach ($samples as $s): ?><option value="<?=(int)$s['id']?>">#<?=(int)$s['id']?> · <?=h(CATALAN_REGISTERS[$s['register']] ?? '')?> · <?=h(mb_strimwidth((string)$s['transcript'], 0, 70, '…'))?></option><?php endforeach ?></select></label>
<label>Text nou (que no hagis pronunciat)<textarea name="text" maxlength="500" required rows="4" placeholder="Avui us explicaré una història…"></textarea></label>
<label class="check"><input type="checkbox" name="consent" required> Autoritzo aquesta síntesi amb la presa seleccionada.</label>
<button <?=$configured && $samples ? '' : 'disabled'?>>Genera i desa a la biblioteca</button></form>
<?php if ($resource): ?><audio controls src="resources.php?file=<?=(int)$resource['id']?>"></audio><a href="resources.php?file=<?=(int)$resource['id']?>&amp;download=1">Descarrega WAV</a><?php endif ?>
</section>
</div>
<?php endif ?>
</main></body></html>
