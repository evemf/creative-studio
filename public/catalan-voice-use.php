<?php
declare(strict_types=1);
// Authorised spaces generate narrations with the owner's personal voice. They never
// see or download the owner's takes or model files; only their own outputs.
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/PersonalVoice.php';
require_once __DIR__.'/../src/Assets.php';
session_boot();
$db = db(); $ctx = auth_context($db);
if (!catalan_voice_can_use($db, $ctx)) { http_response_code(403); exit('Veu no autoritzada per a aquest espai.'); }
$tenant = (int)$ctx['tenant']; $user = (int)$ctx['user']['id'];
$csrf = $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$q = $db->prepare('SELECT id,name FROM brands WHERE tenant_id=?'.brand_access_sql().' ORDER BY name'); $q->execute([$tenant]); $brands = $q->fetchAll();
$brand = (int)($_POST['brand'] ?? $_GET['brand'] ?? ($brands[0]['id'] ?? 0));
if (!in_array($brand, array_map('intval', array_column($brands, 'id')), true)) $brand = 0;
$status = personal_voice_status($db, $tenant, $user);
$flash = '';
header("Content-Security-Policy: default-src 'self'; media-src 'self'; form-action 'self'; frame-ancestors 'none'");
header('Cache-Control: no-store');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!$brand || !hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) throw new InvalidArgumentException('Sessió o marca no vàlida.');
        if (!$status['ok']) throw new InvalidArgumentException($status['reason'].'. No es genera cap locució amb una altra veu.');
        session_write_close();
        $r = personal_voice_synthesize($db, $tenant, $user, (string)($_POST['text'] ?? ''), ['speed' => (float)str_replace(',', '.', (string)($_POST['speed'] ?? '1')), 'mp3' => true]);
        $ids = personal_voice_store($db, $tenant, $brand, $r, 'Locució veu personal');
        header('Location: catalan-voice-use.php?brand='.$brand.'&resource='.$ids['wav'].'&mp3='.$ids['mp3']); exit;
    } catch (InvalidArgumentException $e) { $flash = $e->getMessage(); }
    catch (Throwable $e) { error_log('Personal voice use: '.$e->getMessage()); $flash = 'No s’ha pogut generar la locució. Comprova la disponibilitat del motor privat.'; }
}
$resource = null; $srt = '';
if (isset($_GET['resource'])) {
    $q = $db->prepare("SELECT id,original_name,provenance FROM brand_resources WHERE tenant_id=? AND brand_id=? AND id=? AND mime='audio/wav'");
    $q->execute([$tenant, $brand, (int)$_GET['resource']]); $resource = $q->fetch();
    if ($resource) $srt = (string)(json_decode((string)$resource['provenance'], true)['srt'] ?? '');
}
?><!doctype html><html lang="ca"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Locució amb veu personal</title>
<link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css"><link rel="stylesheet" href="workspace.css"><link rel="stylesheet" href="voice-workspace.css"><script src="studio.js" defer></script></head>
<body class="voice-page"><main class="voice-studio campaign-workspace"><?=auth_banner($db)?>
<header class="voice-heading"><div><h1>Locució amb veu personal en català</h1><p>Veu neuronal autoritzada per la seva titular. Les mostres i els models no es poden descarregar.</p></div><a href="voice.php">← Veus</a></header>
<?php if ($flash): ?><p role="alert"><?=h($flash)?></p><?php endif ?>
<section class="panel"><h2>Genera una narració</h2>
<?php if (!$status['ok']): ?><p><?=h($status['reason'])?>. No se substitueix per cap altra veu.</p><?php endif ?>
<form method="post" class="voice-form"><input type="hidden" name="csrf" value="<?=h($csrf)?>">
<label>Marca<select name="brand" required><?php foreach ($brands as $b): ?><option value="<?=(int)$b['id']?>" <?=$brand === (int)$b['id'] ? 'selected' : ''?>><?=h($b['name'])?></option><?php endforeach ?></select></label>
<label>Velocitat<select name="speed"><option value="0.9">Pausada (0,9×)</option><option value="1" selected>Natural</option><option value="1.1">Àgil (1,1×)</option></select></label>
<label class="wide">Text en català (els paràgrafs separats per una línia en blanc fan una pausa més llarga)<textarea name="text" maxlength="20000" required rows="10"></textarea></label>
<button <?=$status['ok'] && $brand ? '' : 'disabled'?>>Genera i desa (WAV, MP3 i subtítols)</button></form>
<?php if ($resource): ?><audio controls src="resources.php?file=<?=(int)$resource['id']?>"></audio>
<p><a href="resources.php?file=<?=(int)$resource['id']?>&amp;download=1">Descarrega WAV</a><?php if (isset($_GET['mp3'])): ?> · <a href="resources.php?file=<?=(int)$_GET['mp3']?>&amp;download=1">Descarrega MP3</a><?php endif ?></p>
<?php if ($srt !== ''): ?><details><summary>Subtítols sincronitzats (SRT)</summary><pre><?=h($srt)?></pre></details><?php endif ?><?php endif ?>
</section></main></body></html>
