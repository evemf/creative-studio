<?php
declare(strict_types=1);
require_once __DIR__.'/CatalanVoiceStudio.php';
require_once __DIR__.'/SpendGuard.php';
require_once __DIR__.'/Gpu.php';
require_once __DIR__.'/Services.php';

/**
 * Real fine-tuning of ZipVoice-CA on the owner's corpus (recipe: ZipVoice
 * egs/zipvoice/run_finetune.sh, the same one ZipVoice-CA was trained with).
 * This file prepares and validates the corpus, splits train/dev/test, builds the
 * package in the recipe's TSV format, quotes the GPU cost and creates the job.
 * The GPU worker (gpu-workers/zipvoice-finetune) adjusts the weights; a version
 * becomes "ready" only when real weights come back and pass the checks.
 */
const VOICE_FINETUNE_MIN_MINUTES = 10.0;      // below this, speaker adaptation overfits
const VOICE_FINETUNE_RECOMMENDED_MINUTES = 30.0;
const VOICE_FINETUNE_MIN_SNR = 25.0;
const VOICE_FINETUNE_DEFAULTS = ['base_lr' => 0.0001, 'num_iters' => 3000, 'save_every_n' => 500, 'max_duration' => 200, 'avg' => 2, 'num_step' => 16];

/** Pure: choose usable takes and split deterministically by content hash (dev ≈ 8 %, test ≈ 5 %, min 3 each). */
function voice_finetune_split(array $samples): array {
    $ok = []; $excluded = []; $hashes = [];
    foreach ($samples as $s) {
        $m = $s['metrics'] ?? null;
        $why = !$m ? 'sense anàlisi' : (($m['original']['snr_db'] ?? 0) < VOICE_FINETUNE_MIN_SNR ? 'soroll' : (($m['original']['clipped_ratio'] ?? 1) > 0.0005 ? 'saturació' : null));
        if ($why) { $excluded[] = ['id' => (int)$s['id'], 'reason' => $why]; continue; }
        $hash=(string)($s['sha256']??'');
        if($hash!==''&&isset($hashes[$hash])){$excluded[]=['id'=>(int)$s['id'],'reason'=>'gravació duplicada'];continue;}
        if($hash!=='')$hashes[$hash]=true;
        $ok[] = $s + ['bucket' => hexdec(substr((string)($s['sha256'] ?: hash('sha256', (string)$s['id'])), 0, 6)) % 100];
    }
    usort($ok, fn($a, $b) => $a['bucket'] <=> $b['bucket'] ?: $a['id'] <=> $b['id']);
    $n = count($ok); $nTest = max(3, (int)round($n * 0.05)); $nDev = max(3, (int)round($n * 0.08));
    if ($n < $nTest + $nDev + 10) return ['train' => [], 'dev' => [], 'test' => [], 'excluded' => $excluded, 'usable' => $n];
    return ['test' => array_slice($ok, 0, $nTest), 'dev' => array_slice($ok, $nTest, $nDev), 'train' => array_slice($ok, $nTest + $nDev), 'excluded' => $excluded, 'usable' => $n];
}

/** Readiness report shown before anything is requested. */
/** Readiness of one voice. Full mode trains on every usable take (dev/test kept for monitoring, no longer held out). */
function voice_finetune_readiness(PDO $db, int $tenant, int $brand, ?int $identity = null, bool $full = false): array {
    $samples = catalan_samples($db, $tenant, $brand, $identity);
    $split = voice_finetune_split($samples);
    if ($full && $split['train']) $split['train'] = array_merge($split['train'], $split['dev'], $split['test']);
    $minutes = fn(array $set) => round(array_sum(array_map(fn($s) => (int)$s['duration_ms'], $set)) / 60000, 1);
    $progress = catalan_corpus_progress($split['train'] ?: $samples);
    $train = $minutes($split['train']);
    $blocking = [];
    if ($train < VOICE_FINETUNE_MIN_MINUTES) $blocking[] = 'Calen almenys '.VOICE_FINETUNE_MIN_MINUTES.' minuts d’entrenament vàlids (ara '.$train.')';
    if (count($progress['phonetic_missing']) > 6) $blocking[] = 'Cobertura fonètica insuficient: falten '.implode(', ', $progress['phonetic_missing']);
    return ['train_minutes' => $train, 'dev_minutes' => $minutes($split['dev']), 'test_minutes' => $minutes($split['test']), 'train' => count($split['train']), 'dev' => count($split['dev']),
        'test' => count($split['test']), 'excluded' => $split['excluded'], 'phonetic_missing' => $progress['phonetic_missing'], 'ready' => !$blocking, 'blocking' => $blocking,
        'recommended' => VOICE_FINETUNE_RECOMMENDED_MINUTES, 'split' => $split, 'mode' => $full ? 'full' : 'holdout', 'held_out' => !$full];
}

/**
 * Build the private package: wavs/ (24 kHz mono 16-bit, already normalised),
 * custom_train.tsv and custom_dev.tsv as "{uniq_id}\t{text}\t{wav_path}" (recipe
 * format, no header), test.tsv for held-out evaluation, manifest.json with hashes.
 */
function voice_finetune_package(array $split, string $out, array $params): array {
    $dir = sys_get_temp_dir().'/studio-ft-'.bin2hex(random_bytes(6));
    if (!mkdir($dir.'/wavs', 0700, true)) throw new RuntimeException('Temporal no disponible');
    try {
        $manifest = ['format' => 'zipvoice-finetune-v1', 'language' => 'ca', 'tokenizer' => 'espeak', 'base' => 'ebellob/ZipVoice-CA', 'params' => $params, 'files' => []];
        foreach (['train', 'dev', 'test'] as $set) {
            $rows = [];
            foreach ($split[$set] as $s) {
                $src = voice_root().'/'.$s['filename'];
                if (!preg_match('/^[a-f0-9]{48}$/D', (string)$s['filename']) || !is_file($src) || ($s['sha256'] && hash_file('sha256', $src) !== $s['sha256'])) throw new RuntimeException('La presa #'.$s['id'].' no és íntegra');
                $id = sprintf('eve_%06d', $s['id']);
                copy($src, "$dir/wavs/$id.wav");
                $text = str_replace(["\t", "\n", "\r"], ' ', (string)$s['transcript']);
                $rows[] = $set === 'test' ? "$id\t$text\twavs/$id.wav" : "$id\t$text\twavs/$id.wav";
                $manifest['files'][] = ['id' => $id, 'set' => $set, 'sample' => (int)$s['id'], 'sha256' => hash_file('sha256', "$dir/wavs/$id.wav"), 'register' => $s['register']];
            }
            file_put_contents("$dir/".($set === 'test' ? 'test.tsv' : "custom_$set.tsv"), implode("\n", $rows)."\n");
        }
        file_put_contents("$dir/manifest.json", json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        exec('tar -C '.escapeshellarg($dir).' -czf '.escapeshellarg($out).' .', $o, $rc);
        if ($rc !== 0) throw new RuntimeException('No s’ha pogut empaquetar el corpus');
        chmod($out, 0600);
        return ['bytes' => filesize($out), 'sha256' => hash_file('sha256', $out), 'files' => count($manifest['files'])];
    } finally { exec('rm -rf '.escapeshellarg($dir)); }
}

/** GPU seconds to budget: data prep + fbank + iterations (measured rate unknown until the first run: conservative 4 it/s on 24 GB). */
function voice_finetune_gpu_seconds(array $params, float $trainMinutes): int {
    return (int)ceil(600 + $params['num_iters'] / 4 + $trainMinutes * 20);
}

/**
 * Create a fine-tuning request (status draft). It does not run: running needs a
 * GPU endpoint for "voice_finetune", an approved spending grant and the owner's
 * explicit consent to send the corpus to that GPU provider.
 */
function voice_finetune_request(PDO $db, int $tenant, int $brand, int $actor, array $params = []): array {
    $full = ($params['mode'] ?? 'holdout') === 'full';
    $identity = voice_identity_current($db, $tenant, $brand);
    $r = voice_finetune_readiness($db, $tenant, $brand, $identity, $full);
    if (!$r['ready']) throw new InvalidArgumentException('Corpus no preparat: '.implode('; ', $r['blocking']));
    $params = array_intersect_key($params, VOICE_FINETUNE_DEFAULTS) + VOICE_FINETUNE_DEFAULTS + ['corpus_mode' => $full ? 'full' : 'holdout'];
    $ref = $r['split']['dev'][0] ?? throw new InvalidArgumentException('Sense presa de referència');
    // Each take appears once; in full mode dev/test takes are also trained on (also_train) and evaluation is not held out.
    $devIds = array_map(fn($s) => (int)$s['id'], $r['split']['dev']); $testIds = array_map(fn($s) => (int)$s['id'], $r['split']['test']); $seen = [];
    $corpus = ['samples' => []];
    foreach (array_merge($r['split']['dev'], $r['split']['test'], $r['split']['train']) as $s) {
        $sid = (int)$s['id']; if (isset($seen[$sid])) continue; $seen[$sid] = true;
        $set = in_array($sid, $devIds, true) ? 'dev' : (in_array($sid, $testIds, true) ? 'test' : 'train');
        $corpus['samples'][] = ['id' => $sid, 'sha256' => $s['sha256'], 'set' => $set] + ($full && $set !== 'train' ? ['also_train' => true] : []);
    }
    $seconds = voice_finetune_gpu_seconds($params, $r['train_minutes']);
    $quote = null;
    try {
        $ep = gpu_endpoints($db, 'voice_finetune')[0] ?? null;
        if ($ep) $quote = (new SpendGuard($db))->quote('runpod', (string)$ep['model'], 'voice_finetune', $seconds);
    } catch (Throwable) { $quote = null; }
    $db->prepare("INSERT INTO voice_models(tenant_id,brand_id,kind,status,label,base_model,reference_sample_id,corpus,params,metrics,created_by,identity_id) VALUES(?,?,'finetune','draft',?,?,?,?,?,?,?,?)")
        ->execute([$tenant, $brand, 'Ajust fi '.gmdate('Y-m-d').' · '.$r['train_minutes'].' min'.($full ? ' · corpus complet' : ''), 'ebellob/ZipVoice-CA', (int)$ref['id'], json_encode($corpus),
            json_encode($params + ['gpu_seconds' => $seconds]), json_encode(['readiness' => array_diff_key($r, ['split' => 1]), 'quote' => $quote], JSON_UNESCAPED_UNICODE), $actor, $identity]);
    $id = (int)$db->lastInsertId();
    audit($db, $actor, $tenant, 'voice.finetune_requested', 'voice_model:'.$id, ['mode' => $params['corpus_mode'], 'identity' => $identity, 'train_minutes' => $r['train_minutes'], 'gpu_seconds' => $seconds, 'max_micros' => $quote['max_total'] ?? null]);
    return ['id' => $id, 'gpu_seconds' => $seconds, 'quote' => $quote, 'endpoint' => $quote !== null];
}

// ---------------------------------------------------------------- execution

/** Signed, expiring capability for the GPU worker: download the corpus or upload the weights of one version. */
function voice_finetune_token(array $config, int $version, string $op, int $ttl = 7200): string {
    $key = (string)($config['media_signing_key'] ?? '');
    if (strlen($key) < 32) throw new InvalidArgumentException('Falta media_signing_key');
    $exp = time() + $ttl;
    return "$version.$op.$exp.".hash_hmac('sha256', "voice-ft:$version:$op:$exp", $key);
}
function voice_finetune_token_check(array $config, string $token, string $op): int {
    $key = (string)($config['media_signing_key'] ?? '');
    if (strlen($key) < 32 || !preg_match('/^(\d+)\.(get|put)\.(\d+)\.([a-f0-9]{64})$/D', $token, $m) || $m[2] !== $op || (int)$m[3] < time() || (int)$m[3] > time() + 86400
        || !hash_equals(hash_hmac('sha256', "voice-ft:{$m[1]}:{$m[2]}:{$m[3]}", $key), $m[4])) throw new InvalidArgumentException('Token no vàlid');
    return (int)$m[1];
}
function voice_finetune_dir(): string { $d = voice_root().'/finetune'; if (!is_dir($d) && !mkdir($d, 0700, true)) throw new RuntimeException('Emmagatzematge no disponible'); return $d; }

/**
 * Launch a draft request. Requires: owner consent to send this corpus to the GPU
 * provider (recorded), a GPU endpoint for voice_finetune, a verified tariff and an
 * approved platform grant (SpendGuard). Uncertain outcomes are never resent.
 */
function voice_finetune_launch(PDO $db, array $config, int $tenant, int $brand, int $version, int $actor, bool $consentTransfer, ?RunPod $client = null): array {
    if (!$consentTransfer) throw new InvalidArgumentException('Cal el teu consentiment explícit per enviar el corpus al proveïdor de GPU');
    if($actor!==catalan_voice_owner_id($db))throw new InvalidArgumentException('Només la titular pot iniciar l’ajust fi');
    $m = voice_model_get($db, $tenant, $brand, $version);
    if ($m['kind'] !== 'finetune' || $m['status'] !== 'draft') throw new InvalidArgumentException('Només es pot llançar una sol·licitud en esborrany');
    $ep = gpu_endpoints($db, 'voice_finetune')[0] ?? throw new InvalidArgumentException('No hi ha cap endpoint de GPU per a l’ajust fi de veu');
    if(($config['voice_finetune_runtime_confirmed']??false)!==true)throw new InvalidArgumentException('L’ajust fi està pendent de verificar el worker i el límit real de consum');
    if(!preg_match('~^https://[a-zA-Z0-9.-]+(?::443)?(?:/[^?#]*)?$~D',(string)($config['public_url']??'')))throw new InvalidArgumentException('Cal una adreça HTTPS privada i autoritzada per intercanviar el corpus');
    $params = json_decode((string)$m['params'], true);
    $corpus = json_decode((string)$m['corpus'], true)['samples'];
    $byId = []; foreach (catalan_samples($db, $tenant, $brand, (int)($m['identity_id'] ?? 0) ?: null) as $s) $byId[(int)$s['id']] = $s;
    $split = ['train' => [], 'dev' => [], 'test' => []];
    foreach ($corpus as $c) { $s = $byId[$c['id']] ?? throw new InvalidArgumentException('La presa #'.$c['id'].' ja no existeix: crea una sol·licitud nova'); if ($s['sha256'] !== $c['sha256']) throw new InvalidArgumentException('La presa #'.$c['id'].' ha canviat'); $s['filename'] = $db->query('SELECT filename FROM voice_samples WHERE id='.(int)$c['id'])->fetchColumn(); $split[$c['set']][] = $s; if (!empty($c['also_train'])) $split['train'][] = $s; }
    $pkg = voice_finetune_dir()."/v$version.tar.gz";
    $p = voice_finetune_package($split, $pkg, $params);
    $guard = new SpendGuard($db);
    try{$ticket = $guard->begin($tenant, 'platform', 'runpod', (string)$ep['model'], 'voice_finetune', (int)$params['gpu_seconds'], 'voice-ft:'.$version);}catch(Throwable $e){@unlink($pkg);throw $e;}
    $base = rtrim((string)($config['public_url'] ?? ''), '/');
    $input = ['version' => $version, 'corpus_url' => $base.'/voice-finetune-io.php?t='.voice_finetune_token($config, $version, 'get'), 'corpus_sha256' => $p['sha256'],
        'upload_url' => $base.'/voice-finetune-io.php?t='.voice_finetune_token($config, $version, 'put', 6 * 3600), 'params' => $params];
    try { $client ??= new RunPod(service_key($db, $config, 'runpod')); $remote = $client->submit((string)$ep['endpoint_ref'], $input, $db, $ticket, 6 * 3600 * 1000); }
    catch (RemoteOutcomeUncertain $e) { $guard->markUncertain($ticket->id, $e->getMessage()); $remote = null; }
    catch (Throwable $e) { $guard->markRejected($ticket, mb_substr($e->getMessage(), 0, 200)); @unlink($pkg); throw $e; }
    if ($remote) $guard->markSubmitted($ticket, $remote);
    $db->prepare("UPDATE voice_models SET status=?,spend_operation_id=?,notes=? WHERE id=?")
        ->execute([$remote ? 'training' : 'uncertain', $ticket->id, json_encode(['remote' => $remote, 'endpoint' => $ep['endpoint_ref'], 'package' => $p, 'consent_transfer_at' => gmdate('c'), 'consent_by' => $actor]), $version]);
    audit($db, $actor, $tenant, 'voice.finetune_launched', 'voice_model:'.$version, ['remote' => $remote, 'package_sha256' => $p['sha256'], 'max_micros' => $ticket->maxMicros]);
    return ['remote' => $remote, 'package' => $p];
}

/**
 * Accept weights uploaded by the worker (PUT with the signed token). The version
 * becomes "ready" only for a real PyTorch checkpoint (zip container) of plausible
 * size whose hash matches the worker's declaration.
 */
function voice_finetune_receive(PDO $db, array $config, string $token, string $tmpFile, string $declaredSha): array {
    $version = voice_finetune_token_check($config, $token, 'put');
    $q = $db->prepare("SELECT * FROM voice_models WHERE id=? AND kind='finetune' AND status IN ('training','uncertain')"); $q->execute([$version]);
    $m = $q->fetch() ?: throw new InvalidArgumentException('Versió no pendent d’entrenament');
    $size = (int)filesize($tmpFile);
    $head = (string)file_get_contents($tmpFile, false, null, 0, 4);
    if ($size < 50 * 1024 * 1024 || $size > 3 * 1024 * 1024 * 1024 || $head !== "PK\x03\x04" || !hash_equals(hash_file('sha256', $tmpFile), strtolower($declaredSha))) throw new InvalidArgumentException('Pesos invàlids');
    // A PK magic header is not a valid checkpoint. Require a readable ZIP structure.
    $zip=new ZipArchive();if($zip->open($tmpFile,ZipArchive::CHECKCONS)!==true)throw new InvalidArgumentException('Contenidor de pesos invàlid');
    try{ $data=false;$tensor=false;for($i=0;$i<$zip->numFiles;$i++){ $n=$zip->getNameIndex($i);if(is_string($n)){if(str_ends_with($n,'/data.pkl'))$data=true;if(preg_match('~/data/[0-9]+$~D',$n))$tensor=true;}}if(!$data||!$tensor)throw new InvalidArgumentException('No hi ha tensors PyTorch verificables'); }finally{$zip->close();}
    if (!is_dir($dir = voice_root().'/models') && !mkdir($dir, 0700, true)) throw new RuntimeException('Emmagatzematge no disponible');
    $name = 'v'.$version.'-'.substr($declaredSha, 0, 12).'.pt';
    if (!rename($tmpFile, "$dir/$name")) throw new RuntimeException('No s’han pogut desar els pesos');
    chmod("$dir/$name", 0600);
    $u=$db->prepare("UPDATE voice_models SET status='received',artifact=?,artifact_sha256=? WHERE id=? AND status IN ('training','uncertain')");$u->execute([$name,strtolower($declaredSha),$version]);if($u->rowCount()!==1){@unlink("$dir/$name");throw new InvalidArgumentException('Versió retirada durant la recepció');}
    @unlink(voice_finetune_dir()."/v$version.tar.gz");   // the corpus copy is no longer needed
    audit($db, null, (int)$m['tenant_id'], 'voice.finetune_received', 'voice_model:'.$version, ['bytes' => $size, 'sha256' => $declaredSha]);
    return ['version' => $version, 'artifact' => $name, 'bytes' => $size];
}

/** Worker: follow running fine-tunes, settle the real GPU time, fail honestly when no weights arrived. */
function voice_finetune_work(PDO $db, array $config, ?RunPod $client = null): void {
    $rows = $db->query("SELECT * FROM voice_models WHERE kind='finetune' AND status IN ('training','received','ready','retired') AND spend_operation_id IS NOT NULL AND JSON_EXTRACT(COALESCE(metrics,'{}'),'$.settled') IS NULL LIMIT 3")->fetchAll();
    if (!$rows) return;
    $client ??= new RunPod(service_key($db, $config, 'runpod'));
    $guard = new SpendGuard($db);
    foreach ($rows as $m) {
        $n = json_decode((string)$m['notes'], true) ?: [];
        if (empty($n['remote'])) continue;
        $r = $client->status((string)$n['endpoint'], (string)$n['remote']);
        $state = (string)($r['body']['status'] ?? '');
        if (!in_array($state, ['COMPLETED', 'FAILED', 'CANCELLED', 'TIMED_OUT'], true)) continue;
        $ep = gpu_endpoints($db, 'voice_finetune')[0] ?? null;
        $seconds = (int)ceil(((int)($r['body']['executionTime'] ?? 0) + (int)($r['body']['delayTime'] ?? 0)) / 1000);
        $actual = null; // Only the invoice establishes actual cost; retain the maximum.
        $guard->settle((int)$m['spend_operation_id'], $actual);
        $metrics = json_decode((string)$m['metrics'], true) ?: [];
        $metrics['settled'] = ['state' => $state, 'gpu_seconds' => $seconds, 'cost_micros' => $actual, 'worker' => $r['body']['output'] ?? null];
        $status = in_array($m['status'],['ready','received','retired'],true)?$m['status']:'failed';   // weights must have been uploaded before completion
        $db->prepare('UPDATE voice_models SET status=?,metrics=? WHERE id=?')->execute([$status, json_encode($metrics, JSON_UNESCAPED_UNICODE), $m['id']]);
        if ($status === 'failed') @unlink(voice_finetune_dir().'/v'.$m['id'].'.tar.gz');
    }
}
