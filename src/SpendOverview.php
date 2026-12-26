<?php
declare(strict_types=1);
require_once __DIR__.'/SpendGuard.php';
require_once __DIR__.'/Gpu.php';

/**
 * One readable picture of RunPod money for the operator: live balance,
 * confirmed billing (balance drop since the last verification, valid because
 * auto-recharge is attested off), the internal ledger (conservative: it counts
 * queue delay and settles expired jobs at their maximum), reservations, grant
 * budgets, endpoint scaling and the itemised maximum of the next jobs.
 * Read-only: nothing here reserves or spends.
 */
function runpod_endpoint_config(string $key, ?callable $post = null): array {
    $post ??= static function (string $body) use ($key): ?array {
        $ch = curl_init('https://api.runpod.io/graphql');
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_TIMEOUT => 15,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer '.$key, 'Content-Type: application/json']]);
        try{$r=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);}
        finally{curl_close($ch);}
        return $status===200&&is_string($r)?json_decode($r,true):null;
    };
    $r = $post('{"query":"query { myself { endpoints { id name gpuIds gpuCount workersMin workersMax idleTimeout } } }"}');
    return runpod_endpoint_rows(is_array($r)?$r:[]);
}

/** Pure: assemble the overview from ledger rows, snapshot and endpoint config (testable without network). */
function spend_overview_build(array $usage, ?array $snapshot, array $grants, array $profiles, array $endpoints, array $next): array {
    $confirmed = null; $ledgerSince = $usage['ledger_since_verification'] ?? null;
    if ($snapshot && isset($usage['verified_balance'])) $confirmed = max(0, (int)$usage['verified_balance'] - (int)$snapshot['balance_micros']);
    $rows = [];
    foreach ($profiles as $p) {
        $ep = preg_match('/^gpu:([a-z0-9]+)$/', (string)$p['model'], $m) ? $m[1] : null;
        $cfg = $ep ? ($endpoints[$ep] ?? null) : null;
        $warn = [];
        if ($cfg && $cfg['workers_min'] !== 0) $warn[] = 'Tiene '.$cfg['workers_min'].' worker(s) activos permanentes: facturan aunque no haya trabajos';
        if ($cfg && $cfg['workers_max'] > 1) $warn[] = 'Máximo de '.$cfg['workers_max'].' workers: para validar conviene 1';
        if ($cfg && $cfg['excluded']) $warn[] = 'Excluye '.implode(', ', $cfg['excluded']).': menos GPU disponibles y más espera';
        if($cfg)try{runpod_assert_tariff_covers($p['profile'],$cfg);}catch(InvalidArgumentException $e){$warn[]=$e->getMessage();}
        if (!$cfg && $ep) $warn[] = 'Endpoint no encontrado en la cuenta';
        $rows[] = ['operation' => $p['operation'], 'endpoint' => $ep, 'name' => $cfg['name'] ?? '', 'pools' => $cfg['pools'] ?? [], 'excluded' => $cfg['excluded'] ?? [],
            'workers_min' => $cfg['workers_min'] ?? null, 'workers_max' => $cfg['workers_max'] ?? null, 'idle_timeout' => $cfg['idle_timeout'] ?? null,
            'rate_per_second' => (int)round($p['profile']['micros_per_munit'] / 1_000_000), 'rate_per_hour' => (int)round($p['profile']['micros_per_munit'] * 3600 / 1_000_000),
            'startup' => (int)$p['profile']['startup_max_seconds'], 'idle' => (int)$p['profile']['idle_seconds'], 'tax_bp' => (int)$p['profile']['tax_rate_bp'],
            'storage' => (int)$p['profile']['storage_micros_per_request'], 'verified_at' => $p['verified_at'], 'warnings' => $warn];
    }
    $budget = 0; $gl = [];
    foreach ($grants as $g) {
        if ($g['status'] !== 'approved') continue;
        $left = max(0, (int)$g['max_total_micros'] - (int)$g['spent_micros'] - (int)$g['reserved_micros']);
        $budget += $left;
        $gl[] = ['id' => (int)$g['id'], 'scope' => $g['model'].' / '.$g['operation'], 'payer' => $g['payer'], 'max' => (int)$g['max_total_micros'], 'spent' => (int)$g['spent_micros'],
            'reserved' => (int)$g['reserved_micros'], 'left' => $left, 'expires_at' => $g['expires_at']];
    }
    $committed = (int)$usage['committed']; $acc = $committed; $plan = [];
    foreach ($next as $n) { $acc += $n['quote']['max_total']; $plan[] = $n + ['cumulative_max' => $acc, 'covered' => $n['covered'] ?? null]; }
    return [
        'balance' => $snapshot['balance_micros'] ?? null, 'spend_per_hour' => $snapshot['spend_per_hour_micros'] ?? null,
        'verified_balance' => $usage['verified_balance'] ?? null, 'verified_at' => $usage['verified_at'] ?? null,
        'confirmed_since_verification' => $confirmed, 'ledger_since_verification' => $ledgerSince,
        'difference' => $confirmed !== null && $ledgerSince !== null ? $ledgerSince - $confirmed : null,
        'ledger_spent' => (int)$usage['spent'], 'period'=>$usage['period']??null, 'lifetime_spent'=>$usage['lifetime_spent']??(int)$usage['spent'], 'reserved' => (int)$usage['reserved'], 'committed' => $committed,
        'cap' => $usage['cap'], 'cap_left' => $usage['remaining'], 'grant_budget_left' => $budget, 'grants' => $gl,
        'endpoints' => $rows, 'next' => $plan,
    ];
}

function spend_overview_runpod(PDO $db, SpendGuard $guard, array $config): array {
    $usage = $guard->accountUsage('runpod', 'USD');
    $cap = $guard->accountCap('runpod', 'USD');
    $usage['verified_balance'] = $cap && $cap['verified_balance_micros'] !== null ? (int)$cap['verified_balance_micros'] : null;
    if ($cap && $cap['verified_at']) {
        $s = $db->prepare("SELECT COALESCE(SUM(actual_micros),0) FROM spend_operations WHERE provider='runpod' AND status='settled' AND created_at>=?");
        $s->execute([$cap['verified_at']]); $usage['ledger_since_verification'] = (int)$s->fetchColumn();
    }
    $snapshot = null; $endpoints = []; $error = null;
    try {
        $key = service_key($db, $config, 'runpod');
        $snapshot = (new RunPod($key))->accountSnapshot();
        $endpoints = runpod_endpoint_config($key);
    } catch (Throwable $e) { $error = $e->getMessage(); }
    $profiles = [];
    foreach ($db->query("SELECT * FROM spend_price_profiles WHERE provider='runpod' ORDER BY operation")->fetchAll() as $p) { $p['profile'] = json_decode((string)$p['profile'], true); $profiles[] = $p; }
    $grants = $db->query("SELECT * FROM spend_grants WHERE provider='runpod' ORDER BY id")->fetchAll();
    // Illustrative quotes only: neither a reservation nor evidence of dispatch.
    $next = [];
    require_once __DIR__.'/NeuralJobs.php';
    foreach ([1, 2] as $i) if ($q = neural_video_quote($db, 'draft')) $next[] = ['label' => "Simulación de clip Wan 2.2 ($i de 2)", 'operation' => 'video', 'quote' => $q];
    $tts = gpu_endpoints($db, 'tts')[0] ?? null;
    if ($tts) foreach ($db->query("SELECT id,engine,text FROM voice_jobs WHERE status='queued' ORDER BY id LIMIT 2")->fetchAll() as $j) {
        try { $next[] = ['label' => 'Estimación de locución en cola '.$j['engine'].' #'.$j['id'], 'operation' => 'tts', 'quote' => $guard->quote('runpod', (string)$tts['model'], 'tts', gpu_execution_timeout((string)$j['engine'], (string)$j['text']))]; } catch (Throwable) {}
    }
    $o = spend_overview_build($usage, $snapshot, $grants, $profiles, $endpoints, $next);
    $o['error'] = $error;
    $o['endpoint_config'] = $endpoints; // live scaling data, also for endpoints without a verified tariff
    // Registered endpoints must remain visible even if the provider or tariff API is unavailable.
    $o['registered']=$db->query("SELECT label,model,capability,enabled,endpoint_ref,price_micros_per_second FROM ai_models WHERE provider='runpod' AND kind='gpu' ORDER BY capability,id")->fetchAll(PDO::FETCH_ASSOC);
    $activity=$db->query("SELECT model,operation,COUNT(*) operations,SUM(status='reserved') reservations,SUM(status='submitted') submitted,SUM(status='uncertain') uncertain,SUM(status='settled') settled,SUM(status='released') released,COALESCE(SUM(CASE WHEN status='settled' THEN actual_micros ELSE 0 END),0) ledger FROM spend_operations WHERE provider='runpod' GROUP BY model,operation")->fetchAll(PDO::FETCH_ASSOC);
    $o['activity']=[];foreach($activity as $a)$o['activity'][$a['model'].'|'.$a['operation']]=$a;
    $o['free_only']=studio_free_only($config);
    return $o;
}

/** Small read-only snapshot for the operator. Unknown provider data stays null;
 * internal reserves are not provider invoices. No attestation is changed. */
function spend_live_runpod(PDO $db,SpendGuard $guard,array $config):array {
    $usage=$guard->accountUsage('runpod','USD');
    $cap=$guard->accountCap('runpod','USD');
    $snap=null;
    try{$snap=(new RunPod(service_key($db,$config,'runpod')))->accountSnapshot();}catch(Throwable $e){}
    $verified=$cap['verified_balance_micros']??null;
    $fmt=static fn(?int $v):string=>$v===null?'—':number_format($v/1000000,4,',','.').' USD';
    return ['at'=>gmdate('Y-m-d H:i:s').' UTC','provider_available'=>$snap!==null,
        'balance'=>$fmt($snap['balance_micros']??null),'rate'=>$fmt($snap['spend_per_hour_micros']??null),
        'balance_delta'=>$fmt($snap!==null&&$verified!==null?(int)$verified-(int)$snap['balance_micros']:null),
        'ledger'=>$fmt((int)$usage['spent']),'reserved'=>$fmt((int)$usage['reserved']),
        'cap_left'=>$fmt($usage['remaining']),'stopped'=>$guard->stopped('runpod')];
}
