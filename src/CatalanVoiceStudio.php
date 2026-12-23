<?php
declare(strict_types=1);
require_once __DIR__.'/Voice.php';
require_once __DIR__.'/MediaTools.php';

/**
 * Personal Catalan voice corpus: measured takes, owner approval, replacement,
 * deletion with dependency handling, registers and phonetic coverage.
 * Nothing leaves the server: analysis and normalisation run locally with FFmpeg.
 */
const CATALAN_REGISTERS = [
    'conversa' => 'Conversa', 'narracio' => 'Narració', 'formacio' => 'Formació',
    'publicitat' => 'Publicitat', 'entusiasme' => 'Entusiasme', 'serenitat' => 'Serenitat',
];
const CATALAN_TARGET_MINUTES = 30;
const CATALAN_SPEECH_TARGET_DB = -20.0;   // speech level after normalisation
const CATALAN_PEAK_CEILING_DB = -1.0;     // never push peaks above this
/** Phonetic features worth covering in central/Barcelona Catalan. */
const CATALAN_PHONETIC_FEATURES = [
    'ny' => '/ny/u', 'll' => '/(?<!l·)ll/u', 'l·l' => '/l·l/u', 'ix' => '/ix/u', 'tx' => '/tx/u', 'tj/tg' => '/t[jg]/u', 'ig final' => '/ig\b/u',
    'x inicial' => '/\bx/u', 'ç' => '/ç/u', 'qu/gu' => '/[qg]u[eiéèí]/u', 'qü/gü' => '/[qg]ü/u', 'ss' => '/ss/u', 's sonora' => '/[aeiouàèéíòóú]s[aeiouàèéíòóú]/u',
    'z' => '/z/u', 'j/g suau' => '/(j|g[eiéèí])/u', 'r forta' => '/(rr|\br)/u', 'r final' => '/r\b/u', 'v' => '/v/u', 'à' => '/à/u', 'è' => '/è/u', 'é' => '/é/u',
    'ò' => '/ò/u', 'ó' => '/ó/u', 'í/ú' => '/[íú]/u', 'ï/ü' => '/[ïü]/u', 'apòstrof' => "/[ldsmnt]['’]/u", 'guionet' => '/\w-\w/u', 'nombres' => '/\d|\b(u|dos|tres|quatre|cinc|sis|set|vuit|nou|deu|vint|trenta|cent|mil)\b/u',
    'pregunta' => '/\?/u', 'exclamació' => '/!/u',
];

/** Decode any take to 24 kHz mono 16-bit PCM samples. */
function catalan_audio_pcm(string $path): array {
    $cmd = ['/usr/bin/ffmpeg', '-nostdin', '-v', 'error', '-i', $path, '-ac', '1', '-ar', '24000', '-f', 's16le', '-t', '60', '-'];
    $p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($p)) throw new RuntimeException('FFmpeg no disponible');
    $raw = stream_get_contents($pipes[1]); $err = stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]);
    if (proc_close($p) !== 0 || !is_string($raw) || strlen($raw) < 4800) throw new InvalidArgumentException('No es pot llegir l’àudio'.($err ? ': '.mb_substr(trim((string)$err), 0, 120) : ''));
    return array_values(unpack('s*', $raw));
}

/**
 * Pure: objective metrics on real samples. Frames of 20 ms; noise floor is the
 * quietest 0.24 s, speech level the 95th percentile of frame RMS; silences are frames more
 * than 30 dB under speech level.
 */
function catalan_audio_metrics(array $pcm, int $rate = 24000): array {
    $n = count($pcm); $frame = intdiv($rate, 50);
    $peak = 0; $clip = 0; $sum = 0.0; $rms = [];
    for ($i = 0; $i < $n; $i++) { $a = abs($pcm[$i]); if ($a > $peak) $peak = $a; if ($a >= 32700) $clip++; $sum += $pcm[$i] * $pcm[$i]; }
    for ($o = 0; $o + $frame <= $n; $o += $frame) { $s = 0.0; for ($i = $o; $i < $o + $frame; $i++) $s += $pcm[$i] * $pcm[$i]; $rms[] = sqrt($s / $frame); }
    $db = static fn(float $v): float => 20 * log10(max($v, 1e-3) / 32768);
    $sorted = $rms; sort($sorted); $pct = static fn(float $p) => $sorted ? $sorted[(int)min(count($sorted) - 1, floor($p * count($sorted)))] : 0.0;
    // Noise floor: mean of the quietest 0.24 s (12 frames). Needs a short pause in the take;
    // without any pause it reads as noise, which is the safe verdict.
    $k = max(1, min(12, intdiv(count($sorted), 10))); $q = 0.0; for ($i = 0; $i < $k; $i++) $q += $sorted[$i] ** 2;
    $noise = $db(sqrt($q / $k)); $speech = $db($pct(0.95));
    $silentThreshold = $speech - 30; $voiced = 0; $lead = 0; $trail = 0; $longest = 0; $run = 0; $seen = false;
    foreach ($rms as $v) {
        $silent = $db($v) < $silentThreshold;
        if (!$silent) { $voiced++; $seen = true; $run = 0; } else { $run++; if (!$seen) $lead++; elseif ($run > $longest) $longest = $run; }
    }
    for ($k = count($rms) - 1; $k >= 0 && $db($rms[$k]) < $silentThreshold; $k--) $trail++;
    if ($longest === $trail) $longest = 0; // a trailing run is not an internal pause
    return [
        'duration' => round($n / $rate, 2), 'rms_db' => round($db(sqrt($sum / max(1, $n))), 1), 'peak_db' => round($db((float)$peak), 1),
        'clipped_ratio' => round($clip / max(1, $n), 5), 'noise_db' => round($noise, 1), 'speech_db' => round($speech, 1), 'snr_db' => round($speech - $noise, 1),
        'lead_silence' => round($lead * 0.02, 2), 'trail_silence' => round($trail * 0.02, 2), 'longest_pause' => round($longest * 0.02, 2),
        'speech_ratio' => round($voiced / max(1, count($rms)), 2),
    ];
}

/** Pure: blocking problems and warnings for a take. */
function catalan_quality_verdict(array $m): array {
    $block = []; $warn = [];
    if ($m['duration'] < 1.5) $block[] = 'Massa curta (mínim 1,5 s)';
    if ($m['duration'] > 30) $block[] = 'Massa llarga (màxim 30 s per presa)';
    if ($m['clipped_ratio'] > 0.0005) $block[] = 'Saturació: baixa el guany del micròfon';
    if ($m['speech_db'] < -45) $block[] = 'Nivell de veu massa baix';
    if ($m['snr_db'] < 20) $block[] = 'Massa soroll de fons o cap pausa (senyal/soroll '.$m['snr_db'].' dB): grava en silenci i deixa mig segon sense parlar abans de començar';
    elseif ($m['snr_db'] < 30) $warn[] = 'Soroll de fons perceptible ('.$m['snr_db'].' dB)';
    if ($m['speech_ratio'] < 0.35) $block[] = 'Hi ha massa silenci respecte a la veu';
    if ($m['longest_pause'] > 2.0) $warn[] = 'Pausa interna llarga ('.$m['longest_pause'].' s)';
    if ($m['peak_db'] > -0.5 && $m['clipped_ratio'] <= 0.0005) $warn[] = 'Pics molt a prop del màxim';
    return ['ok' => !$block, 'blocking' => $block, 'warnings' => $warn];
}

/**
 * Loudness normalisation without changing the voice: one linear gain (speech level
 * to −20 dBFS, peaks capped at −1 dBFS) and silence trim keeping 150 ms margins.
 * No compression, EQ, denoising or resampling beyond 24 kHz mono.
 */
function catalan_normalize(string $in, string $out, array $m): array {
    $gain = min(CATALAN_SPEECH_TARGET_DB - $m['speech_db'], CATALAN_PEAK_CEILING_DB - $m['peak_db']);
    $gain = max(-20.0, min(20.0, $gain));
    $start = max(0.0, $m['lead_silence'] - 0.15); $end = max($start + 1.0, $m['duration'] - max(0.0, $m['trail_silence'] - 0.15));
    media_ffmpeg('/usr/bin/ffmpeg', ['-i', $in, '-ss', sprintf('%.2f', $start), '-to', sprintf('%.2f', $end), '-af', sprintf('volume=%.2fdB', $gain), '-ac', '1', '-ar', '24000', '-c:a', 'pcm_s16le', $out], 60);
    return ['gain_db' => round($gain, 1), 'trim_start' => round($start, 2), 'trim_end' => round($end, 2)];
}

/** Analyse a take without storing it (preview for the owner). */
function catalan_take_analyze(string $path): array {
    $m = catalan_audio_metrics(catalan_audio_pcm($path));
    return ['metrics' => $m, 'verdict' => catalan_quality_verdict($m)];
}

/** Local recognition of an unsaved take, with no reference-text prompt or storage.
 * Access/consent checks belong to the authenticated caller. */
function catalan_take_transcription(array $upload,float $minSeconds=1.5):string {
 require_once __DIR__.'/SpeechService.php';
 $svc=speech_service();
 if(!$svc||$svc['url']!=='http://eveliax-speech:8000')throw new InvalidArgumentException('Transcripció privada local no disponible. Escriu el text manualment.');
 $p=$upload['tmp_name']??'';
 if(($upload['error']??1)!==UPLOAD_ERR_OK||!is_uploaded_file($p)||filesize($p)>20*1024*1024)throw new InvalidArgumentException('Gravació no vàlida (màxim 20 MB).');
 $stream=media_streams('/usr/bin/ffprobe',$p);
 if(empty($stream['audio'])||!is_finite((float)$stream['duration'])||$stream['duration']<$minSeconds||$stream['duration']>30.1)throw new InvalidArgumentException('Durada de la presa no vàlida.');
 $tr=speech_transcribe($svc,$p,'ca');
 if($tr['language']!=='ca'||!$tr['segments'])throw new InvalidArgumentException('No s’ha pogut obtenir una transcripció en català. Revisa-la manualment.');
 return catalan_transcript_clean(implode(' ',array_column($tr['segments'],'text')));
}
function catalan_transcript_clean(string $t): string {
    $t = trim(preg_replace('/\s+/u', ' ', $t) ?? '');
    if (!preg_match('//u', $t) || mb_strlen($t) < 3 || mb_strlen($t) > 400 || preg_match('/[\x00-\x1F\x7F<>]/u', $t)) throw new InvalidArgumentException('Transcripció no vàlida (3–400 caràcters)');
    return $t;
}

/**
 * Store an approved take. Validation runs first; a replacement deletes the
 * previous take only after the new one passed every check and is stored.
 */
function catalan_sample_save(PDO $db, int $tenant, int $brand, array $file, string $transcript, string $register, ?int $promptIndex, ?int $replaceId, int $actor): array {
    $transcript = catalan_transcript_clean($transcript);
    if (!isset(CATALAN_REGISTERS[$register])) throw new InvalidArgumentException('Registre no vàlid');
    if ($promptIndex !== null && !isset(CATALAN_PROMPTS[$promptIndex])) throw new InvalidArgumentException('Frase guiada no vàlida');
    if (($file['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file((string)$file['tmp_name'])) throw new InvalidArgumentException('No s’ha rebut la gravació');
    if (filesize($file['tmp_name']) > 20 * 1024 * 1024) throw new InvalidArgumentException('Fitxer massa gran');
    $a = catalan_take_analyze($file['tmp_name']);
    if (!$a['verdict']['ok']) throw new InvalidArgumentException('Presa no desada: '.implode('; ', $a['verdict']['blocking']));
    if ($replaceId !== null) catalan_sample_get($db, $tenant, $brand, $replaceId); // must exist and belong to the owner
    $root = voice_root();
    if (!is_dir($root) && !mkdir($root, 0700, true)) throw new RuntimeException('Emmagatzematge no disponible');
    $name = bin2hex(random_bytes(24)); $path = $root.'/'.$name; $tmp = $path.'.wav';
    try {
        $norm = catalan_normalize($file['tmp_name'], $tmp, $a['metrics']);
        $after = catalan_audio_metrics(catalan_audio_pcm($tmp));
        if (!rename($tmp, $path) || !chmod($path, 0600)) throw new RuntimeException('No s’ha pogut desar');
        $bytes = (int)filesize($path); $sha = hash_file('sha256', $path);
        $metrics = ['original' => $a['metrics'], 'normalized' => $after, 'normalization' => $norm, 'warnings' => $a['verdict']['warnings']];
        $db->beginTransaction();
        $identity = voice_identity_current($db, $tenant, $brand);
        $db->prepare("INSERT INTO voice_samples(tenant_id,brand_id,filename,mime,bytes,transcript,language,register,prompt_index,duration_ms,sha256,metrics,identity_id) VALUES(?,?,?,?,?,?,'ca',?,?,?,?,?,?)")
            ->execute([$tenant, $brand, $name, 'audio/wav', $bytes, $transcript, $register, $promptIndex, (int)round($after['duration'] * 1000), $sha, json_encode($metrics, JSON_THROW_ON_ERROR), $identity]);
        $id = (int)$db->lastInsertId();
        $impact = null;
        if ($replaceId !== null) $impact = catalan_sample_delete_tx($db, $tenant, $brand, $replaceId, $actor, 'Substituïda per la presa #'.$id);
        $db->commit();
        if ($impact) catalan_sample_delete_files($impact);
        audit($db, $actor, $tenant, 'voice.ca_sample_saved', 'voice_sample:'.$id, ['replaced' => $replaceId, 'register' => $register, 'duration' => $after['duration']]);
        return ['id' => $id, 'metrics' => $metrics, 'replaced' => $replaceId, 'impact' => $impact];
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        foreach ([$tmp, $path] as $f) if (is_file($f)) @unlink($f);
        throw $e;
    }
}

function catalan_sample_get(PDO $db, int $tenant, int $brand, int $id): array {
    $q = $db->prepare("SELECT * FROM voice_samples WHERE id=? AND tenant_id=? AND brand_id=? AND language='ca'");
    $q->execute([$id, $tenant, $brand]);
    return $q->fetch() ?: throw new InvalidArgumentException('Mostra no trobada');
}

/** Everything that depends on a take: profiles, reference/fine-tuned versions, active selection. */
function catalan_sample_dependencies(PDO $db, int $tenant, int $brand, int $id): array {
    $q = $db->prepare("SELECT id,name,status FROM voice_profiles WHERE tenant_id=? AND brand_id=? AND sample_id=? AND status='active'");
    $q->execute([$tenant, $brand, $id]); $profiles = $q->fetchAll();
    $q = $db->prepare("SELECT id,kind,status,label,reference_sample_id,corpus,artifact FROM voice_models WHERE tenant_id=? AND brand_id=? AND status<>'retired'");
    $q->execute([$tenant, $brand]); $models = [];
    foreach ($q->fetchAll() as $m) {
        $ids = array_map(fn($s) => (int)$s['id'], json_decode((string)$m['corpus'], true)['samples'] ?? []);
        if ((int)$m['reference_sample_id'] === $id || in_array($id, $ids, true)) { unset($m['corpus']); $models[] = $m; }
    }
    $active = (int)voice_owner_get($db, 'active_model', '0');
    return ['profiles' => $profiles, 'models' => $models, 'active_model_affected' => (bool)array_filter($models, fn($m) => (int)$m['id'] === $active)];
}

/**
 * Inside a transaction: delete the row, revoke profiles that point to it, retire
 * dependent versions (fine-tuned weights were trained on this voice: their
 * artifacts are deleted too) and clear the active selection when affected.
 * Returns the files to unlink after commit.
 */
function catalan_sample_delete_tx(PDO $db, int $tenant, int $brand, int $id, int $actor, string $reason): array {
    $s = catalan_sample_get($db, $tenant, $brand, $id);
    $deps = catalan_sample_dependencies($db, $tenant, $brand, $id);
    $files = [];
    if (preg_match('/^[a-f0-9]{48}$/D', (string)$s['filename'])) $files[] = voice_root().'/'.$s['filename'];
    $db->prepare("UPDATE voice_profiles SET status='revoked',revoked_at=UTC_TIMESTAMP() WHERE tenant_id=? AND brand_id=? AND sample_id=? AND status='active'")->execute([$tenant, $brand, $id]);
    foreach ($deps['models'] as $m) {
        $files[]=voice_root().'/finetune/v'.(int)$m['id'].'.tar.gz';
        $db->prepare("UPDATE voice_models SET status='retired',retired_at=UTC_TIMESTAMP(),retired_reason=? WHERE id=?")->execute([mb_substr('Depenia de la mostra #'.$id.' ('.$reason.')', 0, 300), $m['id']]);
        if ($m['artifact'] && preg_match('/^[a-z0-9_\/.-]+$/D', (string)$m['artifact'])) $files[] = voice_root().'/models/'.basename((string)$m['artifact']);
    }
    if ($deps['active_model_affected']) voice_owner_set($db, 'active_model', '0');
    $db->prepare('DELETE FROM voice_samples WHERE id=? AND tenant_id=? AND brand_id=?')->execute([$id, $tenant, $brand]);
    audit($db, $actor, $tenant, 'voice.ca_sample_deleted', 'voice_sample:'.$id, ['reason' => $reason, 'profiles' => array_column($deps['profiles'], 'id'), 'models' => array_column($deps['models'], 'id')]);
    return ['files' => $files, 'profiles' => count($deps['profiles']), 'models' => array_column($deps['models'], 'id'), 'active_cleared' => $deps['active_model_affected']];
}

function catalan_sample_delete_files(array $impact): void { foreach ($impact['files'] as $f) if (is_file($f)) @unlink($f); }

function catalan_sample_delete(PDO $db, int $tenant, int $brand, int $id, int $actor): array {
    $db->beginTransaction();
    try { $impact = catalan_sample_delete_tx($db, $tenant, $brand, $id, $actor, 'Eliminada per la titular'); $db->commit(); }
    catch (Throwable $e) { $db->rollBack(); throw $e; }
    catalan_sample_delete_files($impact);
    return $impact;
}

/** Correct the transcript so it matches exactly what was said. Dependent fine-tunes become outdated. */
function catalan_sample_update(PDO $db, int $tenant, int $brand, int $id, string $transcript, string $register): void {
    $transcript = catalan_transcript_clean($transcript);
    if (!isset(CATALAN_REGISTERS[$register])) throw new InvalidArgumentException('Registre no vàlid');
    $s = catalan_sample_get($db, $tenant, $brand, $id);
    $promptIndex = $s['prompt_index'] !== null && CATALAN_PROMPTS[(int)$s['prompt_index']] === $transcript ? (int)$s['prompt_index'] : null;
    $db->prepare('UPDATE voice_samples SET transcript=?,register=?,prompt_index=? WHERE id=?')->execute([$transcript, $register, $promptIndex, $id]);
}

/** Takes of one voice (default: the brand's current voice). Other voices and archived corpora are never mixed in. */
function catalan_samples(PDO $db, int $tenant, int $brand, ?int $identity = null): array {
    $identity ??= voice_identity_current($db, $tenant, $brand);
    $q = $db->prepare("SELECT id,filename,sha256,transcript,register,prompt_index,duration_ms,bytes,metrics,created_at FROM voice_samples WHERE tenant_id=? AND brand_id=? AND language='ca' AND transcript IS NOT NULL AND identity_id=? ORDER BY id DESC");
    $q->execute([$tenant, $brand, $identity]);
    return array_map(function ($r) { $r['metrics'] = json_decode((string)$r['metrics'], true) ?: null; return $r; }, $q->fetchAll());
}

/** Corpus progress: minutes per register, guided prompts done, phonetic coverage. */
function catalan_corpus_progress(array $samples): array {
    $byReg = array_fill_keys(array_keys(CATALAN_REGISTERS), 0.0); $total = 0.0; $prompts = []; $text = '';
    foreach ($samples as $s) {
        $sec = (int)$s['duration_ms'] / 1000; if (!$sec && isset($s['metrics']['normalized']['duration'])) $sec = (float)$s['metrics']['normalized']['duration'];
        $byReg[$s['register']] = ($byReg[$s['register']] ?? 0) + $sec; $total += $sec; $text .= ' '.mb_strtolower((string)$s['transcript']);
        if ($s['prompt_index'] !== null) $prompts[(int)$s['prompt_index']] = true;
    }
    $covered = []; foreach (CATALAN_PHONETIC_FEATURES as $k => $re) if (preg_match($re, $text)) $covered[] = $k;
    return ['minutes' => round($total / 60, 1), 'target' => CATALAN_TARGET_MINUTES, 'by_register' => array_map(fn($v) => round($v / 60, 1), $byReg), 'takes' => count($samples),
        'prompts_done' => count($prompts), 'prompts_total' => count(CATALAN_PROMPTS), 'phonetic' => $covered, 'phonetic_missing' => array_values(array_diff(array_keys(CATALAN_PHONETIC_FEATURES), $covered))];
}

function voice_owner_get(PDO $db, string $k, string $default = ''): string {
    try { $q = $db->prepare('SELECT v FROM voice_owner_settings WHERE k=?'); $q->execute([$k]); $v = $q->fetchColumn(); return $v === false ? $default : (string)$v; }
    catch (PDOException) { return $default; }
}
function voice_owner_set(PDO $db, string $k, string $v): void {
    $db->prepare('INSERT INTO voice_owner_settings(k,v) VALUES(?,?) ON DUPLICATE KEY UPDATE v=VALUES(v)')->execute([$k, $v]);
}

// ---------------------------------------------------------------- versions of the voice

const VOICE_EVAL_TEXT = 'Bon dia! Avui us presento un nou projecte, que arrenca el 3 de març amb vint-i-cinc persones voluntàries. Quina il·lusió compartir-ho amb vosaltres.';

/** A reference version = zero-shot cloning from one approved take. No weights change. */
function voice_model_create_reference(PDO $db, int $tenant, int $brand, int $sampleId, int $actor, string $label = ''): int {
    $s = catalan_sample_get($db, $tenant, $brand, $sampleId);
    $m = json_decode((string)$s['metrics'], true) ?: [];
    if (($m['original']['snr_db'] ?? 0) < 25 || ($m['normalized']['duration'] ?? 0) < 3 || ($m['normalized']['duration'] ?? 99) > 20)
        throw new InvalidArgumentException('Per a referència cal una presa analitzada de 3 a 20 s i senyal/soroll ≥ 25 dB');
    $label = trim($label) !== '' ? mb_substr(trim($label), 0, 120) : 'Referència #'.$sampleId.' · '.(CATALAN_REGISTERS[$s['register']] ?? $s['register']);
    $db->prepare("INSERT INTO voice_models(tenant_id,brand_id,kind,status,label,base_model,reference_sample_id,corpus,params,created_by,identity_id) VALUES(?,?,'reference','ready',?,?,?,?,?,?,?)")
        ->execute([$tenant, $brand, $label, 'ebellob/ZipVoice-CA', $sampleId, json_encode(['samples' => [['id' => $sampleId, 'sha256' => $s['sha256']]]]), json_encode(['num_step' => 25, 'guidance_scale' => 1.0]), $actor, $s['identity_id'] ?? voice_identity_current($db, $tenant, $brand)]);
    $id = (int)$db->lastInsertId();
    audit($db, $actor, $tenant, 'voice.model_created', 'voice_model:'.$id, ['kind' => 'reference', 'sample' => $sampleId]);
    return $id;
}

function voice_models_list(PDO $db, int $tenant, int $brand, ?int $identity = null): array {
    $q = $db->prepare('SELECT * FROM voice_models WHERE tenant_id=? AND brand_id=?'.($identity ? ' AND identity_id=?' : '').' ORDER BY id DESC'); $q->execute($identity ? [$tenant, $brand, $identity] : [$tenant, $brand]);
    return array_map(function ($m) { foreach (['corpus', 'params', 'metrics'] as $k) $m[$k] = json_decode((string)$m[$k], true) ?: []; return $m; }, $q->fetchAll());
}

function voice_model_get(PDO $db, int $tenant, int $brand, int $id): array {
    $q = $db->prepare('SELECT * FROM voice_models WHERE id=? AND tenant_id=? AND brand_id=?'); $q->execute([$id, $tenant, $brand]);
    return $q->fetch() ?: throw new InvalidArgumentException('Versió no trobada');
}

/** Activating an older version is the rollback: versions are immutable, only the pointer moves. */
function voice_model_activate(PDO $db, int $tenant, int $brand, int $id, int $actor): void {
    $m = voice_model_get($db, $tenant, $brand, $id);
    if ($m['status'] !== 'ready') throw new InvalidArgumentException('Només es pot activar una versió preparada');
    $prev = voice_owner_get($db, 'active_model', '0');
    voice_owner_set($db, 'active_model', (string)$id);
    $db->prepare('UPDATE voice_models SET activated_at=UTC_TIMESTAMP() WHERE id=?')->execute([$id]);
    audit($db, $actor, $tenant, 'voice.model_activated', 'voice_model:'.$id, ['previous' => (int)$prev]);
}

function voice_model_retire(PDO $db, int $tenant, int $brand, int $id, int $actor, string $reason): void {
    $m = voice_model_get($db, $tenant, $brand, $id);
    $db->prepare("UPDATE voice_models SET status='retired',retired_at=UTC_TIMESTAMP(),retired_reason=? WHERE id=?")->execute([mb_substr($reason, 0, 300), $id]);
    if ((int)voice_owner_get($db, 'active_model', '0') === $id) voice_owner_set($db, 'active_model', '0');
    if($m['kind']==='finetune')@unlink(voice_root().'/finetune/v'.$id.'.tar.gz');
    if ($m['kind'] === 'finetune' && $m['artifact'] && is_file($f = voice_root().'/models/'.basename((string)$m['artifact']))) @unlink($f);
    audit($db, $actor, $tenant, 'voice.model_retired', 'voice_model:'.$id, ['reason' => $reason]);
}

/** Owner listening scores (1–5): similarity to her voice, pronunciation, naturalness. */
function voice_model_rate(PDO $db, int $tenant, int $brand, int $id, array $scores): void {
    $m = voice_model_get($db, $tenant, $brand, $id);
    $clean = [];
    foreach (['similarity', 'pronunciation', 'naturalness'] as $k) { $v = (int)($scores[$k] ?? 0); if ($v < 1 || $v > 5) throw new InvalidArgumentException('Puntuacions de 1 a 5'); $clean[$k] = $v; }
    $metrics = json_decode((string)$m['metrics'], true) ?: [];
    $metrics['owner_rating'] = $clean + ['at' => gmdate('c')];
    $db->prepare('UPDATE voice_models SET metrics=? WHERE id=?')->execute([json_encode($metrics, JSON_UNESCAPED_UNICODE), $id]);
}

/** Pure: word error rate between reference text and ASR transcript (intelligibility). */
function voice_wer(string $ref, string $hyp): float {
    $norm = fn(string $s) => array_values(array_filter(preg_split('/\s+/u', trim(preg_replace('/[^\p{L}\p{N}\s·\'’-]/u', ' ', mb_strtolower($s)) ?? '')) ?: [], fn($w) => $w !== ''));
    $r = $norm($ref); $h = $norm($hyp);
    if (!$r) return $h ? 1.0 : 0.0;
    $prev = range(0, count($h));
    foreach ($r as $i => $rw) { $cur = [$i + 1]; foreach ($h as $j => $hw) $cur[] = min($prev[$j + 1] + 1, $cur[$j] + 1, $prev[$j] + ($rw === $hw ? 0 : 1)); $prev = $cur; }
    return round($prev[count($h)] / count($r), 3);
}

// ---------------------------------------------------------------- pronunciation lexicon

function voice_lexicon_list(PDO $db, int $tenant, int $brand): array {
    $q = $db->prepare('SELECT id,term,spoken,kind FROM voice_lexicon WHERE tenant_id=? AND brand_id=? ORDER BY term'); $q->execute([$tenant, $brand]); return $q->fetchAll();
}
function voice_lexicon_save(PDO $db, int $tenant, int $brand, string $term, string $spoken, string $kind): void {
    $term = trim($term); $spoken = trim($spoken);
    if (!preg_match('/^[\p{L}\p{N} .·\'’&-]{1,120}$/u', $term) || !preg_match('/^[\p{L}\p{N} .,·\'’-]{1,300}$/u', $spoken)) throw new InvalidArgumentException('Terme o pronunciació no vàlids');
    if (!in_array($kind, ['word', 'name', 'acronym', 'foreign'], true)) throw new InvalidArgumentException('Tipus no vàlid');
    $db->prepare('INSERT INTO voice_lexicon(tenant_id,brand_id,term,spoken,kind) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE spoken=VALUES(spoken),kind=VALUES(kind)')->execute([$tenant, $brand, $term, $spoken, $kind]);
}
function voice_lexicon_delete(PDO $db, int $tenant, int $brand, int $id): void {
    $db->prepare('DELETE FROM voice_lexicon WHERE id=? AND tenant_id=? AND brand_id=?')->execute([$id, $tenant, $brand]);
}

// ---------------------------------------------------------------- independent voices

/** Voices of a brand with their corpus size; archived corpora stay listed and restorable. */
function voice_identities(PDO $db, int $tenant, int $brand): array {
    voice_identity_current($db, $tenant, $brand);
    $q = $db->prepare("SELECT i.*,(SELECT COUNT(*) FROM voice_samples s WHERE s.identity_id=i.id AND s.tenant_id=i.tenant_id) takes,(SELECT COALESCE(SUM(duration_ms),0) FROM voice_samples s WHERE s.identity_id=i.id AND s.tenant_id=i.tenant_id) ms,(SELECT COUNT(*) FROM voice_models m WHERE m.identity_id=i.id AND m.tenant_id=i.tenant_id AND m.status<>'retired') versions FROM voice_identities i WHERE i.tenant_id=? AND i.brand_id=? ORDER BY i.status='active' DESC,i.id");
    $q->execute([$tenant, $brand]);
    return $q->fetchAll();
}
function voice_identity_get(PDO $db, int $tenant, int $brand, int $id): array {
    $q = $db->prepare('SELECT * FROM voice_identities WHERE id=? AND tenant_id=? AND brand_id=?'); $q->execute([$id, $tenant, $brand]);
    return $q->fetch() ?: throw new InvalidArgumentException('Veu no trobada');
}
/** The voice being recorded and trained now; the first one is created on demand and adopts takes without a voice. */
function voice_identity_current(PDO $db, int $tenant, int $brand): int {
    $key = 'identity:'.$tenant.':'.$brand; $id = (int)voice_owner_get($db, $key, '0');
    $valid = false;
    if ($id) { $q = $db->prepare("SELECT id FROM voice_identities WHERE id=? AND tenant_id=? AND brand_id=? AND status='active'"); $q->execute([$id, $tenant, $brand]); $valid = (bool)$q->fetchColumn(); }
    if (!$valid) {
        $q = $db->prepare("SELECT id FROM voice_identities WHERE tenant_id=? AND brand_id=? AND status='active' ORDER BY id LIMIT 1"); $q->execute([$tenant, $brand]); $id = (int)$q->fetchColumn();
        if (!$id) { $db->prepare("INSERT INTO voice_identities(tenant_id,brand_id,name) VALUES(?,?,'Veu principal')")->execute([$tenant, $brand]); $id = (int)$db->lastInsertId(); }
        voice_owner_set($db, $key, (string)$id);
    }
    // Takes or versions stored without a voice (before voices existed) belong to the voice in use.
    $db->prepare("UPDATE voice_samples SET identity_id=? WHERE tenant_id=? AND brand_id=? AND language='ca' AND identity_id IS NULL")->execute([$id, $tenant, $brand]);
    $db->prepare('UPDATE voice_models SET identity_id=? WHERE tenant_id=? AND brand_id=? AND identity_id IS NULL')->execute([$id, $tenant, $brand]);
    return $id;
}
function voice_identity_name(string $name): string {
    $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');
    if (mb_strlen($name) < 2 || mb_strlen($name) > 80 || preg_match('/[\x00-\x1F\x7F<>]/u', $name)) throw new InvalidArgumentException('Nom de veu de 2 a 80 caràcters');
    return $name;
}
function voice_identity_select(PDO $db, int $tenant, int $brand, int $id): void {
    $i = voice_identity_get($db, $tenant, $brand, $id);
    if ($i['status'] !== 'active') throw new InvalidArgumentException('Restaura aquesta veu abans de fer-la servir');
    voice_owner_set($db, 'identity:'.$tenant.':'.$brand, (string)$id);
}
/** A separate voice: its own takes, its own versions; nothing is shared with the others. */
function voice_identity_create(PDO $db, int $tenant, int $brand, int $actor, string $name, string $description = ''): int {
    $name = voice_identity_name($name); $description = mb_substr(trim($description), 0, 240);
    $q = $db->prepare("SELECT COUNT(*) FROM voice_identities WHERE tenant_id=? AND brand_id=? AND status='active'"); $q->execute([$tenant, $brand]);
    if ((int)$q->fetchColumn() >= 8) throw new InvalidArgumentException('Màxim 8 veus actives per marca: arxiva’n una abans');
    $db->prepare('INSERT INTO voice_identities(tenant_id,brand_id,name,description,created_by) VALUES(?,?,?,?,?)')->execute([$tenant, $brand, $name, $description, $actor]); $id = (int)$db->lastInsertId();
    voice_owner_set($db, 'identity:'.$tenant.':'.$brand, (string)$id);
    audit($db, $actor, $tenant, 'voice.identity_created', 'voice_identity:'.$id, ['name' => $name]);
    return $id;
}
/** Restart a corpus: the current takes and versions are archived (not deleted) and an empty corpus with the same name starts. */
function voice_identity_reset(PDO $db, int $tenant, int $brand, int $actor, int $id): int {
    $i = voice_identity_get($db, $tenant, $brand, $id);
    if ($i['status'] !== 'active') throw new InvalidArgumentException('Aquesta veu ja està arxivada');
    $active = (int)voice_owner_get($db, 'active_model', '0');
    if ($active) { $q = $db->prepare('SELECT identity_id FROM voice_models WHERE id=?'); $q->execute([$active]); if ((int)$q->fetchColumn() === $id) throw new InvalidArgumentException('La versió activa pertany a aquest corpus: desactiva-la o activa’n una altra abans de reiniciar'); }
    $db->beginTransaction();
    try {
        $db->prepare("UPDATE voice_identities SET status='archived',archived_at=UTC_TIMESTAMP() WHERE id=?")->execute([$id]);
        $db->prepare("INSERT INTO voice_identities(tenant_id,brand_id,name,description,created_by) VALUES(?,?,?,?,?)")->execute([$tenant, $brand, $i['name'], $i['description'], $actor]); $new = (int)$db->lastInsertId();
        $db->commit();
    } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
    voice_owner_set($db, 'identity:'.$tenant.':'.$brand, (string)$new);
    audit($db, $actor, $tenant, 'voice.corpus_reset', 'voice_identity:'.$id, ['new' => $new]);
    return $new;
}
function voice_identity_archive(PDO $db, int $tenant, int $brand, int $actor, int $id, bool $restore): void {
    $i = voice_identity_get($db, $tenant, $brand, $id);
    if (!$restore) {
        $active = (int)voice_owner_get($db, 'active_model', '0');
        if ($active) { $q = $db->prepare('SELECT identity_id FROM voice_models WHERE id=?'); $q->execute([$active]); if ((int)$q->fetchColumn() === $id) throw new InvalidArgumentException('La versió activa pertany a aquesta veu: desactiva-la abans d’arxivar'); }
    } else {
        $q = $db->prepare("SELECT COUNT(*) FROM voice_identities WHERE tenant_id=? AND brand_id=? AND status='active'"); $q->execute([$tenant, $brand]);
        if ((int)$q->fetchColumn() >= 8) throw new InvalidArgumentException('Màxim 8 veus actives per marca');
    }
    $db->prepare('UPDATE voice_identities SET status=?,archived_at='.($restore ? 'NULL' : 'UTC_TIMESTAMP()').' WHERE id=?')->execute([$restore ? 'active' : 'archived', $id]);
    audit($db, $actor, $tenant, $restore ? 'voice.identity_restored' : 'voice.identity_archived', 'voice_identity:'.$id, ['name' => $i['name']]);
}
