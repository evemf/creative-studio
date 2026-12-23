<?php
declare(strict_types=1);
// Private studio of the voice owner: record, review, approve, replace, delete and
// test the personal Catalan voice. Only the owner (CatalanVoiceAccess) gets here.
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/AdminNavigation.php';
require_once __DIR__.'/../src/CatalanVoiceAccess.php';
require_once __DIR__.'/../src/CatalanVoiceStudio.php';
require_once __DIR__.'/../src/PersonalVoice.php';
require_once __DIR__.'/../src/VoiceFinetune.php';
require_once __DIR__.'/../src/Assets.php';
require_once __DIR__.'/../src/SpeechService.php';
require_once __DIR__.'/../src/VoicePreview.php';
session_boot();
$db = db(); $ctx = auth_context($db);
if (!$ctx) { header('Location: index.php'); exit; }
$tenant = (int)$ctx['tenant']; $actor = (int)$ctx['user']['id'];
if (!catalan_voice_can_manage($db, $ctx)) { http_response_code(403); exit('Estudi privat de la titular de la veu.'); }
$csrf = $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$q = $db->prepare('SELECT id,name FROM brands WHERE tenant_id=?'.brand_access_sql().' ORDER BY name'); $q->execute([$tenant]); $brands = $q->fetchAll();
$brand = (int)($_POST['brand'] ?? $_GET['brand'] ?? ($brands[0]['id'] ?? 0));
if (!in_array($brand, array_map('intval', array_column($brands, 'id')), true)) $brand = 0;
$flash = ''; $ok = '';
if(isset($_GET['preview_status'])){header('Content-Type: application/json; charset=utf-8');header('X-Content-Type-Options: nosniff');header('Cache-Control: no-store');studio_json_response(['requests'=>voice_preview_list($db,$tenant,$brand,$actor)],JSON_THROW_ON_ERROR|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);exit;}
$svc = catalan_voice_service(); $configured = $svc !== null;
header("Content-Security-Policy: default-src 'self'; media-src 'self' blob:; frame-ancestors 'none'; form-action 'self'");
header('Cache-Control: no-store');
$back = fn(string $msg) => header('Location: catalan-voice.php?brand='.$brand.'&ok='.rawurlencode($msg));

// Draft transcription of the exact reviewed/trimmed audio, never automatically saved.
if(($_SERVER['REQUEST_METHOD']??'')==='POST'&&($_POST['action']??'')==='transcribe_take'){
 header('Content-Type: application/json; charset=utf-8');header('X-Content-Type-Options: nosniff');
 try{
  if(!$brand||!is_string($_POST['csrf']??null)||!hash_equals($csrf,$_POST['csrf'])){http_response_code(403);throw new InvalidArgumentException('Sessió o marca no vàlida.');}
  if(($_POST['consent']??'')!=='1')throw new InvalidArgumentException('Confirma que és la teva veu abans de transcriure-la.');
  session_write_close();
  studio_json_response(['text'=>catalan_take_transcription($_FILES['sample']??[])],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);
 }catch(InvalidArgumentException $e){if(http_response_code()!==403)http_response_code(422);studio_json_response(['error'=>$e->getMessage()],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);}
 catch(Throwable $e){error_log('Catalan draft transcription: '.get_class($e));http_response_code(503);studio_json_response(['error'=>'No s’ha pogut transcriure la presa. Escriu el text manualment.']);}
 exit;
}
// Continuous recording sends each human-reviewed fragment through the same admission
// checks as a single take. Session receipts prevent duplicate retries after a lost response.
if(($_SERVER['REQUEST_METHOD']??'')==='POST'&&($_POST['action']??'')==='continuous_save'){
 header('Content-Type: application/json; charset=utf-8');header('X-Content-Type-Options: nosniff');
 try{
  if(!$brand||!is_string($_POST['csrf']??null)||!hash_equals($csrf,$_POST['csrf'])){http_response_code(403);throw new InvalidArgumentException('Sessió o marca no vàlida.');}
  if(($_POST['consent']??'')!=='1')throw new InvalidArgumentException('Cal confirmar que és la teva veu i revisar el fragment.');
  $token=$_POST['token']??'';if(!is_string($token)||!preg_match('/^[a-f0-9]{32}$/D',$token))throw new InvalidArgumentException('Identificador no vàlid.');
  $key=$tenant.':'.$brand.':'.$actor.':'.$token;
  $prior=$_SESSION['ca_continuous_receipts'][$key]??null;
  if($prior){$q=$db->prepare("SELECT id FROM voice_samples WHERE id=? AND tenant_id=? AND brand_id=? AND language='ca'");$q->execute([$prior['id'],$tenant,$brand]);if(!$q->fetchColumn())throw new InvalidArgumentException('Aquesta presa ja no existeix.');studio_json_response($prior,JSON_THROW_ON_ERROR|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);exit;}
  $r=catalan_sample_save($db,$tenant,$brand,$_FILES['sample']??[],(string)($_POST['transcript']??''),(string)($_POST['register']??'conversa'),null,null,$actor);
  $receipt=['id'=>$r['id'],'duration'=>$r['metrics']['normalized']['duration'],'warnings'=>$r['metrics']['warnings']];
  $_SESSION['ca_continuous_receipts'][$key]=$receipt;
  $_SESSION['ca_continuous_receipts']=array_slice($_SESSION['ca_continuous_receipts'],-200,null,true);
  studio_json_response($receipt,JSON_THROW_ON_ERROR|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);
 }catch(InvalidArgumentException $e){if(http_response_code()!==403)http_response_code(422);studio_json_response(['error'=>$e->getMessage()],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);}
 catch(Throwable $e){error_log('Continuous Catalan voice: '.get_class($e));http_response_code(500);studio_json_response(['error'=>'No s’ha pogut desar el fragment.'],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);}
 exit;
}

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
            if (empty($_POST['consent'])) throw new InvalidArgumentException('Cal autoritzar la síntesi.');
            $id=voice_preview_enqueue($db,$tenant,$brand,$actor,(string)($_POST['text']??''),(int)($_POST['sample_id']??0),(string)($_POST['reference_register']??''));
            header('Location: catalan-voice.php?brand='.$brand.'&preview='.$id.'#prova');exit;
        }
        if ($action === 'make_reference') { $id = voice_model_create_reference($db, $tenant, $brand, (int)($_POST['id'] ?? 0), $actor, (string)($_POST['label'] ?? '')); $back('Versió #'.$id.' creada (referència, sense reentrenament).'); exit; }
        if ($action === 'activate') { voice_model_activate($db, $tenant, $brand, (int)($_POST['id'] ?? 0), $actor); $back('Versió #'.(int)$_POST['id'].' activa per a tota la plataforma.'); exit; }
        if ($action === 'deactivate') { $current=(int)voice_owner_get($db,'active_model','0'); if($current){voice_model_get($db,$tenant,$brand,$current);voice_owner_set($db,'active_model','0');audit($db,$actor,$tenant,'voice.model_deactivated','voice_model:'.$current,[]);} $back('Veu desactivada. Es conserven les gravacions i les versions.'); exit; }
        if ($action === 'retire') { voice_model_retire($db, $tenant, $brand, (int)($_POST['id'] ?? 0), $actor, 'Retirada per la titular'); $back('Versió retirada.'); exit; }
        if ($action === 'rate') { voice_model_rate($db, $tenant, $brand, (int)($_POST['id'] ?? 0), $_POST); $back('Valoració desada.'); exit; }
        if ($action === 'evaluate') {
            if (!$configured) throw new InvalidArgumentException('El servei privat ZipVoice-CA no està desplegat: no es pot avaluar.');
            session_write_close();
            $e = voice_model_evaluate($db, $tenant, $brand, $actor, (int)($_POST['id'] ?? 0), trim((string)($_POST['text'] ?? '')) ?: VOICE_EVAL_TEXT);
            $back('Avaluació feta: '.$e['duration'].' s d’àudio en '.$e['seconds'].' s'.($e['wer'] !== null ? ' · WER '.$e['wer'] : ' · sense transcriptor configurat').'.'); exit;
        }
        if ($action === 'benchmark') {
            if (!$configured) throw new InvalidArgumentException('El servei privat ZipVoice-CA no està desplegat: no es pot fer la prova.');
            session_write_close();
            $b = voice_model_benchmark($db, $tenant, $brand, $actor, (int)($_POST['id'] ?? 0));
            $back('Prova de referència feta: '.count($b['items']).' frases'.($b['wer_mean'] !== null ? ' · WER mitjà '.$b['wer_mean'].' (pitjor: '.(CATALAN_REGISTERS[$b['worst']] ?? $b['worst']).')' : ' · sense transcriptor configurat').($b['pace_ratio'] !== null ? ' · ritme ×'.$b['pace_ratio'] : '').'.'); exit;
        }
        if ($action === 'identity_select') { voice_identity_select($db, $tenant, $brand, (int)($_POST['identity'] ?? 0)); $back('Veu seleccionada.'); exit; }
        if ($action === 'identity_create') { voice_identity_create($db, $tenant, $brand, $actor, (string)($_POST['name'] ?? ''), (string)($_POST['description'] ?? '')); $back('Veu nova creada: comença a gravar el seu corpus.'); exit; }
        if ($action === 'identity_reset') { if (empty($_POST['confirm'])) throw new InvalidArgumentException('Confirma el reinici del corpus.'); voice_identity_reset($db, $tenant, $brand, $actor, (int)($_POST['identity'] ?? 0)); $back('Corpus reiniciat. L’anterior queda arxivat amb totes les preses i versions, i es pot restaurar.'); exit; }
        if ($action === 'identity_archive' || $action === 'identity_restore') { voice_identity_archive($db, $tenant, $brand, $actor, (int)($_POST['identity'] ?? 0), $action === 'identity_restore'); $back($action === 'identity_restore' ? 'Veu restaurada.' : 'Veu arxivada sense esborrar res.'); exit; }
        if ($action === 'finetune_request') { $r = voice_finetune_request($db, $tenant, $brand, $actor, ['mode' => ($_POST['mode'] ?? '') === 'full' ? 'full' : 'holdout']); $back('Sol·licitud d’ajust fi #'.$r['id'].' creada en esborrany ('.$r['gpu_seconds'].' s de GPU pressupostats'.($r['quote'] ? ', màxim '.money((int)$r['quote']['max_total'], 'USD') : ', sense endpoint ni tarifa').'). No s’ha executat res.'); exit; }
        if ($action === 'finetune_launch') { $r = voice_finetune_launch($db, studio_config(), $tenant, $brand, (int)($_POST['id'] ?? 0), $actor, !empty($_POST['consent_transfer'])); $back($r['remote'] ? 'Entrenament enviat a la GPU.' : 'Resultat incert en enviar: no es reenvia.'); exit; }
        if ($action === 'lexicon') { voice_lexicon_save($db, $tenant, $brand, (string)($_POST['term'] ?? ''), (string)($_POST['spoken'] ?? ''), (string)($_POST['kind'] ?? 'word')); $back('Pronunciació desada.'); exit; }
        if ($action === 'lexicon_delete') { voice_lexicon_delete($db, $tenant, $brand, (int)($_POST['id'] ?? 0)); $back('Pronunciació eliminada.'); exit; }
        if ($action === 'allowed') {
            $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['tenants'] ?? [])), fn($v) => $v > 0)));
            voice_owner_set($db, 'allowed_tenants', implode(',', $ids));
            voice_owner_set($db,'allow_all_clients',($_POST['all_clients']??'')==='1'?'1':'0');
            audit($db, $actor, $tenant, 'voice.ca_allowed_tenants', null, ['tenants' => $ids,'all_clients'=>($_POST['all_clients']??'')==='1']);
            $back('Espais autoritzats actualitzats.'); exit;
        }
        throw new InvalidArgumentException('Acció no vàlida.');
    } catch (InvalidArgumentException $e) { $flash = $e->getMessage(); }
    catch (Throwable $e) { error_log('Catalan voice: '.$e->getMessage()); $flash = 'No s’ha pogut completar la tasca. Comprova el servei privat i els registres.'; }
}
$identities = $brand ? voice_identities($db, $tenant, $brand) : []; $identity = $brand ? voice_identity_current($db, $tenant, $brand) : 0;
$identityName = ''; foreach ($identities as $vi) if ((int)$vi['id'] === $identity) $identityName = $vi['name'];
$samples = $brand ? catalan_samples($db, $tenant, $brand) : [];
$progress = catalan_corpus_progress($samples);
$previews=$brand?voice_preview_list($db,$tenant,$brand,$actor):[];
$latest=$previews[0]??null;$previewBusy=$latest&&in_array($latest['status'],['queued','running'],true);
$models = $brand ? voice_models_list($db, $tenant, $brand, $identity) : [];
$activeId = (int)voice_owner_get($db, 'active_model', '0');
$lexicon = $brand ? voice_lexicon_list($db, $tenant, $brand) : [];
$ready = $brand ? voice_finetune_readiness($db, $tenant, $brand) : null; $readyFull = $brand ? voice_finetune_readiness($db, $tenant, $brand, null, true) : null;
$allowedIds = array_map('intval', array_filter(explode(',', voice_owner_get($db, 'allowed_tenants', (string)getenv('STUDIO_CATALAN_SHARED_TENANT_IDS')))));
$allTenants = $db->query('SELECT id,name FROM tenants WHERE active=1 ORDER BY name')->fetchAll();
$deps = []; foreach ($samples as $s) $deps[$s['id']] = catalan_sample_dependencies($db, $tenant, $brand, (int)$s['id']);
$doneIdx = array_flip(array_filter(array_map(fn($s) => $s['prompt_index'], $samples), fn($v) => $v !== null));
$nextPrompt = 0; foreach (CATALAN_PROMPTS as $i => $_) if (!isset($doneIdx[$i])) { $nextPrompt = $i; break; }
$resource = null;
if (isset($_GET['resource'])) { $q = $db->prepare("SELECT id,original_name FROM brand_resources WHERE tenant_id=? AND brand_id=? AND id=? AND mime='audio/wav' AND original_name LIKE 'Locució ca ZipVoice %'"); $q->execute([$tenant, $brand, (int)$_GET['resource']]); $resource = $q->fetch(); }
$ok = (string)($_GET['ok'] ?? '');
$t = fn() => '<input type="hidden" name="csrf" value="'.h($csrf).'"><input type="hidden" name="brand" value="'.$brand.'">';
$fmt = fn($v) => $v === null ? '—' : str_replace('.', ',', (string)$v);
?><!doctype html><html lang="ca"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>La meva veu · Creative Studio</title>
<link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css"><link rel="stylesheet" href="workspace.css"><link rel="stylesheet" href="voice-workspace.css"><link rel="stylesheet" href="catalan-voice.css?v=4">
<script src="studio.js" defer></script><script src="catalan-voice.js?v=4" defer></script><script src="catalan-continuous.js?v=1" defer></script><link rel="stylesheet" href="platform-nav.css?v=2"><link rel="stylesheet" href="studio-steps.css"></head>
<body class="voice-page"><main class="voice-studio campaign-workspace"><?=auth_banner($db)?><?=platform_navigation($db,'catalan-voice.php')?>
<header class="voice-heading"><div><h1>La meva veu en català</h1><p>Enregistrament privat, revisió de cada presa, corpus i veu neuronal personal.</p></div><a href="voice.php?brand=<?=$brand?>">← Veus</a></header>
<form method="get" class="plain-form"><label>Marca pròpia (una sola persona per marca)<select name="brand"><?php foreach ($brands as $b): ?><option value="<?=(int)$b['id']?>" <?=$brand === (int)$b['id'] ? 'selected' : ''?>><?=h($b['name'])?></option><?php endforeach ?></select></label><button>Obre</button></form>
<?php if ($flash): ?><p role="alert" class="ca-alert"><?=h($flash)?></p><?php endif ?>
<?php if ($ok !== ''): ?><p role="status" class="ca-ok"><?=h($ok)?></p><?php endif ?>
<?php if ($brand): ?>
<nav class="studio-steps" aria-label="Passos per crear la veu"><a href="#estudi"><strong>1. Enregistra</strong><small>Gravació guiada o lectura contínua</small></a><a href="#corpus"><strong>2. Revisa</strong><small>Escolta i valida les preses</small></a><a href="#prova"><strong>3. Prova la veu</strong><small>Escolta una síntesi real</small></a><a href="#versions"><strong>4. Versions</strong><small>Activa o gestiona el model</small></a></nav><section class="panel ca-voice-readiness" aria-label="Estat de la veu personal"><h2>Estat del teu model de veu</h2><p><strong>Servei ZipVoice-CA:</strong> <?=$configured?'Configurat (cal una prova de síntesi per verificar-lo).':'No configurat.'?> · <strong>Versió activa:</strong> <?=$activeId?'#'.$activeId:'Cap'?> · <strong>Preses:</strong> <?=count($samples)?>.</p><?php if($ready):?><p><strong>Corpus d’entrenament vàlid:</strong> <?=$fmt($ready['train_minutes'])?> / <?=VOICE_FINETUNE_MIN_MINUTES?> minuts mínims. <?=$ready['ready']?'Corpus preparat per sol·licitar ajust fi.':'Encara no està preparat per entrenar.'?></p><?php endif;?><p class="ca-hint">Primer grava i aprova les preses, després prova una referència i activa una versió. L’ajust fi és opcional i només es llança amb autorització expressa. <a href="#lexic">Correccions de pronúncia →</a></p></section><div class="ca-studio-grid">
<section class="panel ca-identities" id="veus" aria-labelledby="ca-identities-title"><h2 id="ca-identities-title">Veus</h2>
<p class="ca-hint">Cada veu té el seu corpus i les seves versions, independents de les altres (per exemple, narració i publicitat). Reiniciar un corpus l’arxiva amb totes les preses i en comença un de buit; no s’esborra res.</p>
<div class="ca-identity-list"><?php foreach ($identities as $vi): $current = (int)$vi['id'] === $identity; ?>
<article class="ca-identity<?= $current ? ' is-current' : '' ?><?= $vi['status'] !== 'active' ? ' is-archived' : '' ?>"><h3><?=h($vi['name'])?><?= $current ? ' <small>· en ús</small>' : '' ?><?= $vi['status'] !== 'active' ? ' <small>· arxivada '.h(substr((string)$vi['archived_at'], 0, 10)).'</small>' : '' ?></h3>
<p><?=(int)$vi['takes']?> preses · <?=$fmt(round((int)$vi['ms'] / 60000, 1))?> min · <?=(int)$vi['versions']?> versions<?= $vi['description'] !== '' ? '<br>'.h($vi['description']) : '' ?></p>
<div class="ca-identity-actions">
<?php if ($vi['status'] === 'active' && !$current): ?><form method="post"><?=$t()?><input type="hidden" name="action" value="identity_select"><input type="hidden" name="identity" value="<?=(int)$vi['id']?>"><button class="secondary">Fes-la servir</button></form><?php endif ?>
<?php if ($vi['status'] === 'active'): ?><form method="post"><?=$t()?><input type="hidden" name="action" value="identity_reset"><input type="hidden" name="identity" value="<?=(int)$vi['id']?>"><label class="check"><input type="checkbox" name="confirm" value="1" required> Arxiva aquest corpus i comença’n un de nou</label><button class="secondary">Reinicia el corpus</button></form>
<form method="post"><?=$t()?><input type="hidden" name="action" value="identity_archive"><input type="hidden" name="identity" value="<?=(int)$vi['id']?>"><button class="secondary">Arxiva</button></form>
<?php else: ?><form method="post"><?=$t()?><input type="hidden" name="action" value="identity_restore"><input type="hidden" name="identity" value="<?=(int)$vi['id']?>"><button class="secondary">Restaura</button></form><?php endif ?>
</div></article><?php endforeach ?></div>
<details class="ca-identity-new"><summary>Crea una veu nova</summary><form method="post"><?=$t()?><input type="hidden" name="action" value="identity_create"><label>Nom<input name="name" maxlength="80" required placeholder="Per exemple: Narració pausada"></label><label>Ús previst (opcional)<input name="description" maxlength="240"></label><button>Crea la veu</button></form></details>
</section>
<section class="panel" id="estudi">
<h2>1. Enregistrament · <?=h($identityName)?></h2>
<section id="ca-continuous" class="ca-continuous" data-brand="<?=$brand?>" data-csrf="<?=h($csrf)?>">
<h3>Lectura contínua · fins a 5 minuts</h3>
<p>Enregistra un text complet d'una sola vegada. Fes una pausa d'un segon entre paràgrafs. Et proposarem els punts de tall segons els silencis; comprova que cada fragment coincideixi amb el text abans de desar-lo.</p>
<label>Registre de lectura<select id="ca-long-register"><?php foreach(CATALAN_REGISTERS as $k=>$l):?><option value="<?=h($k)?>"><?=h($l)?></option><?php endforeach;?></select></label>
<label>Text per llegir<textarea id="ca-long-text" rows="9" maxlength="6000">Aquest matí he sortit de casa una mica més d'hora del que és habitual. El carrer encara era tranquil, i el forn de la cantonada començava a fer olor de pa acabat de coure. M'he aturat un moment per observar la ciutat.

Al mercat hi havia préssecs, raïm, maduixes i un munt de verdures de temporada. Una veïna m'ha explicat com prepara l'escalivada. Hem rigut perquè, tot i tenir els mateixos ingredients, cadascú té els seus petits trucs.

A la biblioteca he trobat un llibre que feia temps que volia llegir. M'agrada descobrir paraules noves i tornar a rellegir els passatges que em sorprenen. De vegades una història et fa veure les coses des d'una perspectiva diferent.

Però què passa quan tenim pressa i no ens fixem en els detalls? Ens perdem converses, preguntes i oportunitats de descobrir alguna cosa nova. No sempre cal córrer: també podem gaudir del camí.

Demà començaré un projecte nou. Em fa il·lusió, però també em genera alguns dubtes. Hauré d'organitzar la feina, parlar amb l'equip i decidir quins són els primers passos. Ho farem plegats, amb calma.

I si ens equivoquem? Cap problema! Podem corregir els errors, compartir allò que hem après i tornar-ho a provar. La col·laboració, la paciència i una mica de sentit de l'humor ens ajuden a avançar.</textarea></label>
<p class="ca-hint">Pots substituir el text per qualsevol relat, article propi o lectura autoritzada. Mantén paràgrafs curts (màxim 400 caràcters, uns 10–25 segons cadascun). No cal gravar-los per separat.</p>
<div class="ca-actions"><button type="button" id="ca-long-start">● Enregistra tot el text</button><button type="button" id="ca-long-stop" disabled>■ Atura</button><span id="ca-long-clock">0:00</span><button type="button" id="ca-long-mark" disabled class="secondary">Marca final de paràgraf (opcional)</button></div>
<label>O importa una gravació completa<input id="ca-long-file" type="file" accept="audio/*,video/webm"></label>
<audio id="ca-long-audio" controls preload="metadata"></audio>
<p id="ca-long-status" role="status" aria-live="polite"></p>
<div id="ca-long-review" hidden><h4>Revisa els fragments</h4><p>Els talls són orientatius, no una transcripció automàtica. Ajusta l'inici i el final si cal, escolta cada fragment i confirma només els que coincideixen amb el text.</p><div id="ca-long-segments"></div>
<label class="check"><input id="ca-long-consent" type="checkbox"> És la meva veu i he comprovat els fragments seleccionats. Autoritzo desar-los al meu corpus privat.</label>
<div class="ca-actions"><button type="button" id="ca-long-save" disabled>Desa els fragments seleccionats</button><a href="catalan-voice.php?brand=<?=$brand?>#corpus">Veure corpus actualitzat</a></div>
</div></section>
<details class="ca-short-heading" open><summary>Gravació de frases curtes i repeticions</summary>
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
<div class="ca-actions"><button type="button" class="secondary" id="ca-transcribe">Transcriu la presa en català</button><span id="ca-transcribe-status" role="status" aria-live="polite"></span></div>
<p class="ca-hint">La transcripció és un esborrany fet al servei privat. Compara-la amb l’àudio abans d’aprovar la presa; no es desa automàticament.</p>
<button id="ca-save" disabled>Aprova i desa la presa</button>
<p class="ca-hint">En desar, el servidor torna a mesurar la presa i la rebutja si hi ha saturació, massa soroll o massa silenci. Normalitza el volum amb un sol guany lineal (veu a −20 dBFS, pics ≤ −1 dBFS) i retalla els silencis dels extrems: no aplica compressió, equalització ni reducció de soroll, de manera que no altera el timbre.</p>
</form></details>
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
<form method="post"><?=$t()?><input type="hidden" name="action" value="make_reference"><input type="hidden" name="id" value="<?=(int)$s['id']?>"><button class="secondary" title="Crea una versió de la veu que clona a partir d’aquesta presa">Fes-la referència</button></form>
<form method="post" data-confirm="<?=h($warnDel)?>"><?=$t()?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=(int)$s['id']?>"><button class="danger">Elimina</button></form>
</div>
<?php if ($d['models'] || $d['profiles']): ?><p class="ca-hint">Depenen d’aquesta presa: <?=h(implode(', ', array_merge(array_map(fn($x) => 'versió #'.$x['id'], $d['models']), array_map(fn($x) => 'perfil «'.$x['name'].'»', $d['profiles']))))?></p><?php endif ?>
</li>
<?php endforeach ?>
</ol>
<?php if($activeId&&in_array($activeId,array_map('intval',array_column($models,'id')),true)):?><form method="post" data-confirm="Desactivar la veu compartida? No s’elimina cap gravació ni versió."><?=$t()?><input type="hidden" name="action" value="deactivate"><button class="secondary">Desactiva la veu actual (conserva el corpus)</button></form><?php endif;?>
<form method="post" action="voice-corpus.php"><?=$t()?><label class="check"><input type="checkbox" name="consent" required> Autoritzo l’exportació privada del corpus.</label><button class="secondary" <?=$samples ? '' : 'disabled'?>>Exporta corpus</button></form>
</section>

<section class="panel" id="prova">
<h2>3. Prova la meva veu (clonació per referència)</h2>
<p>ZipVoice-CA · Apache 2.0 · sense reentrenar pesos. <?= $configured ? 'Servei privat configurat.' : 'Servei privat pendent de desplegar: no es generarà cap àudio ni se substituirà per una altra veu.' ?></p>
<?php if(($_POST['action']??'')==='generate'&&$flash):?><p role="alert" class="ca-alert"><?=h($flash)?></p><?php endif;?>
<form method="post" id="ca-generate"><?=$t()?><input type="hidden" name="action" value="generate">
<label>Registre de veu<select name="reference_register"><option value="">Automàtic · millor presa de tot el corpus</option><?php foreach(CATALAN_REGISTERS as $k=>$label):?><option value="<?=h($k)?>"><?=h($label)?> · <?=count(voice_preview_candidates($samples,$k))?> preses compatibles</option><?php endforeach;?></select></label>
<p class="ca-hint">Es valoren totes les preses del registre i se’n tria una de compatible amb ZipVoice-CA. No cal entrenar ni activar cap versió per provar-la.</p>
<details><summary>Tria una presa manualment (opcional)</summary><label>Referència<select name="sample_id"><option value="0">Selecció automàtica</option><?php foreach(voice_preview_candidates($samples,'') as $s):?><option value="<?=(int)$s['id']?>">#<?=(int)$s['id']?> · <?=h(CATALAN_REGISTERS[$s['register']]??'')?> · <?=h(mb_strimwidth((string)$s['transcript'],0,70,'…'))?></option><?php endforeach;?></select></label></details>
<label>Text nou (que no hagis pronunciat)<textarea name="text" maxlength="500" required rows="4" placeholder="Avui us explicaré una història…"><?=h((string)($_POST['text']??$latest['script']??''))?></textarea></label>
<p class="ca-hint">Per a la primera prova, escriu una frase curta. El motor és privat i funciona amb CPU.</p>
<label class="check"><input type="checkbox" name="consent" required> Autoritzo aquesta síntesi amb la meva veu.</label>
<button id="ca-generate-button" <?=$configured&&$samples&&!$previewBusy?'':'disabled'?>>Escolta la meva veu</button></form>
<p id="ca-preview-status" role="status" data-brand="<?=$brand?>" data-pending="<?=$previewBusy?(int)$latest['id']:0?>"><?php if($previewBusy):?><?=$latest['status']==='running'?'Generant la locució…':'Prova a la cua del motor…'?> Pots continuar gravant.<?php endif;?></p>
<?php if($previews):?><h3>Últimes proves</h3><?php foreach($previews as $v):?><article class="ca-preview-result"><strong>Prova #<?=(int)$v['id']?> · presa #<?=(int)$v['sample_id']?></strong><p><?=h($v['script'])?></p><?php if($v['status']==='done'&&$v['original_name']):?><p class="ca-ok">Àudio desat a la biblioteca</p><audio controls preload="metadata" src="resources.php?file=<?=(int)$v['resource_id']?>"></audio><a href="resources.php?file=<?=(int)$v['resource_id']?>&amp;download=1">Descarrega WAV</a> · <a href="resources.php?brand=<?=$brand?>#resource-<?=(int)$v['resource_id']?>">Obre a la biblioteca</a><?php elseif($v['status']==='failed'):?><p class="ca-alert" role="alert"><?=h($v['error'])?></p><?php else:?><p><?=$v['status']==='running'?'Generant…':($v['status']==='done'?'L’àudio ja no és a la biblioteca.':'En cua')?></p><?php endif;?></article><?php endforeach;?><?php endif;?>
<?php if ($resource): ?><audio controls src="resources.php?file=<?=(int)$resource['id']?>"></audio><a href="resources.php?file=<?=(int)$resource['id']?>&amp;download=1">Descarrega WAV</a><?php endif ?>
</section>

<section class="panel" id="versions">
<h2>4. Versions de la meva veu</h2>
<p class="ca-hint"><strong>Referència</strong>: clonació immediata a partir d’una presa aprovada, sense canviar pesos. <strong>Ajust fi</strong>: entrenament real dels pesos de ZipVoice-CA amb el teu corpus (requereix GPU, autorització de cost i que autoritzis enviar el corpus al proveïdor de GPU). Activar una versió antiga és la manera de tornar-hi.</p>
<?php if (!$models): ?><p>Encara no hi ha cap versió. Crea’n una amb «Fes-la referència» en una presa del corpus.</p><?php endif ?>
<table class="ca-versions"><thead><tr><th>#</th><th>Versió</th><th>Tipus</th><th>Estat</th><th>Corpus</th><th>Avaluació</th><th></th></tr></thead><tbody>
<?php $activeMetrics = null; foreach ($models as $m) if ((int)$m['id'] === $activeId) $activeMetrics = $m['metrics'];
foreach ($models as $m): $ev = $m['metrics']['evaluation'] ?? null; $rt = $m['metrics']['owner_rating'] ?? null; $bm = $m['metrics']['benchmark'] ?? null; $warn = (int)$m['id'] !== $activeId && $m['status'] === 'ready' ? voice_benchmark_compare($m['metrics'], $activeMetrics) : []; ?>
<tr class="<?= (int)$m['id'] === $activeId ? 'is-active' : '' ?>"><td><?=(int)$m['id']?></td><td><?=h($m['label'])?><?= (int)$m['id'] === $activeId ? ' <span class="pill">Activa</span>' : '' ?><br><small><?=h($m['base_model'])?> · <?=h((string)$m['created_at'])?></small></td>
<td><?= $m['kind'] === 'finetune' ? 'Ajust fi' : 'Referència' ?></td><td><?=h($m['status'])?><?= $m['retired_reason'] ? '<br><small>'.h($m['retired_reason']).'</small>' : '' ?></td><td><?=count($m['corpus']['samples'] ?? [])?> preses</td>
<td><?php if ($ev): ?><audio controls preload="none" src="resources.php?file=<?=(int)$ev['resource']?>"></audio><small>RTF <?=$fmt($ev['rtf'])?><?= $ev['wer'] !== null ? ' · WER '.$fmt($ev['wer']) : '' ?></small><?php endif ?>
<?php if ($bm): ?><details class="ca-bench"><summary>Prova de referència<?= $bm['wer_mean'] !== null ? ' · WER '.$fmt($bm['wer_mean']) : '' ?><?= $bm['pace_ratio'] !== null ? ' · ritme ×'.$fmt($bm['pace_ratio']) : '' ?> · RTF <?=$fmt($bm['rtf'])?></summary>
<audio controls preload="none" src="resources.php?file=<?=(int)$bm['resource']?>"></audio><ul><?php foreach ($bm['items'] as $it): ?><li><strong><?=h(CATALAN_REGISTERS[$it['register']] ?? $it['register'])?></strong><?= $it['wer'] !== null ? ' · WER '.$fmt($it['wer']) : '' ?><br><small><?=h($it['text'])?></small><?php if ($it['asr'] !== null && $it['wer'] > 0): ?><br><small class="muted">Entès: <?=h($it['asr'])?></small><?php endif ?></li><?php endforeach ?></ul>
<?php if (count($m['metrics']['benchmark_history'] ?? []) > 0): ?><small>Proves anteriors: <?=h(implode(' · ', array_map(fn($x) => substr((string)$x['at'], 0, 10).($x['wer_mean'] !== null ? ' WER '.$x['wer_mean'] : ''), $m['metrics']['benchmark_history'])))?></small><?php endif ?></details><?php endif ?>
<?php if ($rt): ?><br><small>Semblança <?=$rt['similarity']?>/5 · pronúncia <?=$rt['pronunciation']?>/5 · naturalitat <?=$rt['naturalness']?>/5</small><?php endif ?></td>
<td class="ca-version-actions"><?php if ($m['status'] === 'ready'): ?>
<?php if ((int)$m['id'] !== $activeId): ?><?php if ($warn): ?><p class="ca-warn"><small><?=h(implode(' · ', $warn))?></small></p><?php endif ?><form method="post"<?= $warn ? ' data-confirm="'.h('Abans d’activar-la: '.implode('; ', $warn).'.').'"' : '' ?>><?=$t()?><input type="hidden" name="action" value="activate"><input type="hidden" name="id" value="<?=(int)$m['id']?>"><button>Activa</button></form><?php endif ?>
<form method="post"><?=$t()?><input type="hidden" name="action" value="benchmark"><input type="hidden" name="id" value="<?=(int)$m['id']?>"><button class="secondary" <?=$configured ? '' : 'disabled title="Servei privat no desplegat"'?>>Prova de referència</button></form>
<form method="post"><?=$t()?><input type="hidden" name="action" value="evaluate"><input type="hidden" name="id" value="<?=(int)$m['id']?>"><button class="secondary" <?=$configured ? '' : 'disabled title="Servei privat no desplegat"'?>>Avalua</button></form>
<?php if ($ev): ?><form method="post" class="ca-rate"><?=$t()?><input type="hidden" name="action" value="rate"><input type="hidden" name="id" value="<?=(int)$m['id']?>"><?php foreach (['similarity' => 'Semblança', 'pronunciation' => 'Pronúncia', 'naturalness' => 'Naturalitat'] as $k => $l): ?><label><?=$l?><select name="<?=$k?>"><?php for ($i = 1; $i <= 5; $i++): ?><option <?=($rt[$k] ?? 3) === $i ? 'selected' : ''?>><?=$i?></option><?php endfor ?></select></label><?php endforeach ?><button class="secondary">Valora</button></form><?php endif ?>
<form method="post" data-confirm="Es retirarà la versió #<?=(int)$m['id']?><?= $m['kind'] === 'finetune' ? ' i se n’esborraran els pesos' : '' ?>."><?=$t()?><input type="hidden" name="action" value="retire"><input type="hidden" name="id" value="<?=(int)$m['id']?>"><button class="danger">Retira</button></form>
<?php endif ?></td></tr>
<?php endforeach ?></tbody></table>
<h3>Ajust fi dels pesos</h3>
<?php if ($ready): ?><p>Corpus vàlid per entrenar: <strong><?=$fmt($ready['train_minutes'])?> min</strong> d’entrenament (<?=$ready['train']?> preses), <?=$fmt($ready['dev_minutes'])?> min de validació i <?=$fmt($ready['test_minutes'])?> min de prova reservats. Mínim <?=VOICE_FINETUNE_MIN_MINUTES?> min, recomanat <?=$ready['recommended']?>.<?= $ready['excluded'] ? ' Excloses: '.count($ready['excluded']).' preses per qualitat.' : '' ?></p>
<?php if ($ready['blocking']): ?><p class="ca-warn"><?=h(implode(' · ', $ready['blocking']))?></p><?php endif ?>
<form method="post" class="ca-finetune-mode"><?=$t()?><input type="hidden" name="action" value="finetune_request">
<fieldset><legend>Preses per entrenar</legend>
<label><input type="radio" name="mode" value="holdout" checked> Reserva validació i prova (<?=$fmt($ready['train_minutes'])?> min d’entrenament): permet una avaluació honesta amb frases que el model no ha sentit.</label>
<label><input type="radio" name="mode" value="full" <?=$readyFull && $readyFull['ready'] ? '' : 'disabled'?>> Corpus complet (<?=$fmt($readyFull['train_minutes'] ?? 0)?> min): entrena amb totes les preses vàlides; la prova ja no és independent.</label></fieldset>
<button class="secondary" <?=$ready['ready'] || ($readyFull['ready'] ?? false) ? '' : 'disabled'?>>Prepara una sol·licitud d’ajust fi (no s’executa)</button></form>
<?php foreach ($models as $m): if ($m['kind'] !== 'finetune' || $m['status'] !== 'draft') continue; $qt = $m['metrics']['quote'] ?? null; ?>
<form method="post" class="ca-launch" data-confirm="S’enviarà el corpus de la versió #<?=(int)$m['id']?> al proveïdor de GPU i es reservarà el cost màxim."><?=$t()?><input type="hidden" name="action" value="finetune_launch"><input type="hidden" name="id" value="<?=(int)$m['id']?>">
<p>Sol·licitud #<?=(int)$m['id']?> · <?=(int)($m['params']['gpu_seconds'] ?? 0)?> s de GPU · <?= $qt ? 'cost màxim '.h(money((int)$qt['max_total'], 'USD')) : 'sense endpoint ni tarifa verificada: no es pot executar' ?></p>
<label class="check"><input type="checkbox" name="consent_transfer" required> Autoritzo enviar aquest corpus de la meva veu al proveïdor de GPU només per a aquest entrenament; s’esborra en acabar.</label>
<button <?=$qt ? '' : 'disabled'?>>Llança l’entrenament</button></form>
<?php endforeach ?><?php endif ?>
<p class="ca-hint">La <strong>prova de referència</strong> fa llegir a cada versió les mateixes sis frases que no has gravat mai (una per registre, amb l·l, ny, ix, ç, apòstrofs, xifres, preguntes i exclamacions). Mesura la intel·ligibilitat de cada frase amb el teu Whisper i compara el ritme amb el de les teves preses, de manera que les versions es poden comparar entre elles i al llarg del temps. Abans d’activar una versió que surt pitjor que l’activa, se t’avisa.</p>
<p class="ca-hint">L’avaluació genera un text que no has pronunciat (<?=h(VOICE_EVAL_TEXT)?>), mesura el temps real i, si el transcriptor propi (Whisper) està configurat, la taxa d’error de paraules (intel·ligibilitat). La semblança, la pronúncia i la naturalitat les valores tu escoltant.</p>
</section>

<section class="panel" id="lexic">
<h2>5. Diccionari de pronunciació</h2>
<p class="ca-hint">Noms propis, sigles, marques i paraules estrangeres. Els números, els percentatges, els euros i les hores ja es llegeixen en català; les sigles que no hi siguin es lletregen.</p>
<form method="post" class="ca-lex-form"><?=$t()?><input type="hidden" name="action" value="lexicon"><label>Escrit<input name="term" required maxlength="120" placeholder="PDF"></label><label>Com s’ha de dir<input name="spoken" required maxlength="300" placeholder="pe de efa"></label>
<label>Tipus<select name="kind"><option value="name">Nom propi</option><option value="acronym" selected>Sigla</option><option value="foreign">Paraula estrangera</option><option value="word">Altres</option></select></label><button class="secondary">Desa</button></form>
<ul class="ca-lexicon"><?php foreach ($lexicon as $l): ?><li><strong><?=h($l['term'])?></strong> → <?=h($l['spoken'])?> <form method="post"><?=$t()?><input type="hidden" name="action" value="lexicon_delete"><input type="hidden" name="id" value="<?=(int)$l['id']?>"><button class="secondary" aria-label="Elimina <?=h($l['term'])?>">×</button></form></li><?php endforeach ?></ul>
</section>

<section class="panel" id="autoritzacions">
<h2>6. Qui pot fer servir la meva veu</h2>
<p class="ca-hint">Els espais autoritzats poden generar locucions amb la versió activa. No poden descarregar les teves preses ni els models, ni gestionar, entrenar o revocar la veu. Pots retirar l’autorització en qualsevol moment; les generacions en curs s’aturen.</p>
<form method="post"><?=$t()?><input type="hidden" name="action" value="allowed">
<label class="check"><input type="checkbox" name="all_clients" value="1" <?=voice_owner_get($db,'allow_all_clients','0')==='1'?'checked':''?>> Autoritzo tots els espais de clients actuals i futurs a generar locucions amb la meva veu activa.</label><p class="ca-hint">Les autoritzacions individuals s’apliquen quan aquesta opció està desactivada. Retirar l’accés impedeix noves síntesis, però no elimina els àudios ja exportats.</p><div class="ca-tenants"><?php foreach ($allTenants as $tn): if ((int)$tn['id'] === $tenant) continue; ?><label class="check"><input type="checkbox" name="tenants[]" value="<?=(int)$tn['id']?>" <?=in_array((int)$tn['id'], $allowedIds, true) ? 'checked' : ''?>> <?=h($tn['name'])?></label><?php endforeach ?></div>
<button class="secondary">Desa les autoritzacions</button></form>
</section>
</div>
<?php endif ?>
</main></body></html>
