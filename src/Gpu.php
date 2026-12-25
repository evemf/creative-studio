<?php
declare(strict_types=1);
require_once __DIR__.'/ComputeSafety.php';
require_once __DIR__.'/RunPodTariffs.php';

/**
 * RunPod Serverless client. Endpoints are rows of ai_models with kind='gpu'.
 * Pricing: price_micros_per_second (USD micro-units per GPU second). RunPod
 * bills per second from worker start until stop; we estimate before running
 * and settle with the executionTime + delayTime RunPod reports.
 */
const GPU_COLD_START_SECONDS = 25;

/** Hard execution limit sent to the provider: generous over the expected work, never unbounded. */
function gpu_execution_timeout(string $engine, string $text): int {
    $chars = mb_strlen($text);
    $work = $engine === 'chatterbox' ? $chars / 40 : $chars / 400;
    return (int)max(30, ceil($work * 2) + 15);
}

/** Providers with an operative GpuTransport. gpu_gateway = our own worker images behind
 * gpu-workers/gateway/gateway.py on Modal, Beam or an independent GPU server. */
const GPU_PROVIDERS = ['runpod', 'gpu_gateway'];
const GPU_GATEWAY_CONTRACT = 'eveliax-gpu/1';

function gpu_endpoints(PDO $db, string $capability, bool $enabledOnly = true): array {
    $s = $db->prepare("SELECT * FROM ai_models WHERE provider IN ('".implode("','", GPU_PROVIDERS)."') AND kind='gpu' AND capability=?".($enabledOnly ? ' AND enabled=1' : '').' ORDER BY priority DESC, id');
    $s->execute([$capability]);
    return $s->fetchAll();
}

/** Seconds of GPU time we expect, plus cold start. */
function gpu_estimate_seconds(string $engine, string $text): int {
    $chars = mb_strlen($text);
    // Conservative: Kokoro ~ 400 chars/s on a 4090; Chatterbox ~ 40 chars/s.
    $work = $engine === 'chatterbox' ? $chars / 40 : $chars / 400;
    return (int)ceil($work + 5 + GPU_COLD_START_SECONDS);
}

function gpu_estimate_micros(array $endpoint, int $seconds): ?int {
    if (($endpoint['price_micros_per_second'] ?? null) === null) return null;
    return (int)$endpoint['price_micros_per_second'] * $seconds;
}

/** @return callable(string $method, string $url, string $key, ?array $body): array{status:int,body:array} */
function gpu_http(): callable {
    return static function (string $method, string $url, string $key, ?array $body): array {
        $ch = curl_init($url);
        $opts = [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer '.$key],
            CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_TIMEOUT => 30, CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS];
        if ($method === 'POST') { $opts[CURLOPT_POST] = true; $opts[CURLOPT_POSTFIELDS] = json_encode($body ?? new stdClass(), JSON_THROW_ON_ERROR); }
        curl_setopt_array($ch, $opts);
        $raw = curl_exec($ch);
        $status = $raw === false ? 0 : (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        $json = is_string($raw) ? json_decode($raw, true) : null;
        return ['status' => $status, 'body' => is_array($json) ? $json : []];
    };
}

/** Transport contract for paid asynchronous GPU inference. Implementations must
 * enforce the live spend ticket and normalize terminal states and output. */
interface GpuTransport {
    public function provider(): string;
    public function submit(string $endpoint, array $input, PDO $db, SpendTicket $ticket, int $ttlMs = 900000): string;
    public function status(string $endpoint, string $job): array;
    public function cancelConfirmed(string $endpoint, string $job): void;
}

/** Resolve credentials only for the selected provider. Unknown providers fail closed. */
function gpu_transport(PDO $db, array $config, string $provider, ?callable $http = null): GpuTransport {
    return match ($provider) {
        'runpod' => new RunPod(service_key($db, $config, 'runpod'), $http),
        'gpu_gateway' => new GpuGateway(service_key($db, $config, 'gpu_gateway'), $http),
        default => throw new InvalidArgumentException('Proveedor GPU sin adaptador operativo: '.$provider),
    };
}

function gpu_assert_transport(GpuTransport $client, array $endpoint): void {
    if (($endpoint['provider'] ?? null) !== $client->provider()) {
        throw new InvalidArgumentException('El proveedor del trabajo no coincide con el transporte GPU');
    }
}

final class RunPod implements GpuTransport {
    public function provider(): string { return 'runpod'; }
    private const BASE = 'https://api.runpod.ai/v2/';
    /** @var callable */
    private $http;
    public function __construct(private string $key, ?callable $http = null) {
        if ($key === '') throw new InvalidArgumentException('RunPod no está configurado: añade la clave en Superadministración → Servicios');
        $this->http = $http ?? gpu_http();
    }
    private static function endpoint(string $id): string {
        if (!preg_match('/^[a-z0-9]{6,40}$/D', $id)) throw new InvalidArgumentException('Endpoint de RunPod no válido');
        return self::BASE.$id;
    }
    /** Read actual configuration before any paid submission. No provider mutation. */
    public function endpointConfiguration(string $endpoint): array {
        self::endpoint($endpoint);
        $r=($this->http)('POST','https://api.runpod.io/graphql',$this->key,['query'=>'query { myself { endpoints { id name gpuIds gpuCount workersMin workersMax idleTimeout } } }']);
        if($r['status']===401)throw new SpendBlocked('Clave de RunPod rechazada al verificar el endpoint');
        if($r['status']===403)throw new SpendBlocked('RunPod denegó la lectura de la configuración del endpoint; no se ha enviado el trabajo');
        $rows=$r['status']===200?runpod_endpoint_rows($r['body']):[];
        if(!isset($rows[$endpoint]))throw new SpendBlocked('No se pudo verificar la configuración GPU real de RunPod; no se ha enviado el trabajo');
        return $rows[$endpoint];
    }
    public function health(string $endpoint): array { return ($this->http)('GET', self::endpoint($endpoint).'/health', $this->key, null); }
    /**
     * Sends a job only with a live SpendGuard ticket. The execution timeout sent to RunPod
     * is the one the ticket was quoted with, so the provider stops billing at that point.
     * Throws RemoteOutcomeUncertain when the job may have been created (timeout, 5xx).
     */
    public function submit(string $endpoint, array $input, PDO $db, SpendTicket $ticket, int $ttlMs = 900000): string {
        compute_require_external_authorization('RunPod', $db, $ticket);
        // Re-read the current verified profile and compare its quote to the immutable
        // reservation. A changed tariff or expanded GPU pool cannot reuse an old ticket.
        $q=$ticket->quote;
        if(($q['model']??null)!=='gpu:'.$endpoint)throw new SpendBlocked('El endpoint no coincide con la cotización autorizada');
        $guard=new SpendGuard($db);
        $profile=$guard->profile('runpod',$q['model'],$q['operation']);
        $fresh=$guard->quote('runpod',$q['model'],$q['operation'],(int)$q['units']);
        if(!hash_equals(spend_quote_hash($q),spend_quote_hash($fresh)))throw new SpendBlocked('La tarifa cambió después de la reserva; no se ha enviado el trabajo');
        try{runpod_assert_tariff_covers($profile['profile'],$this->endpointConfiguration($endpoint));}
        catch(InvalidArgumentException $e){throw new SpendBlocked($e->getMessage(),0,$e);}
        // Check again after the network round trip, in case the operator stopped spend.
        compute_require_external_authorization('RunPod', $db, $ticket);
        $timeout = $ticket->executionTimeoutSeconds();
        if ($timeout === null || $timeout < 1) throw new SpendBlocked('El ticket de RunPod no fija un tiempo máximo de ejecución');
        // TTL includes queue time. Leave a bounded queue window for actor inference.
        if(($q['operation']??'')==='speech_video')$ttlMs=max($ttlMs,($timeout+300)*1000);
        $r = ($this->http)('POST', self::endpoint($endpoint).'/run', $this->key, ['input' => $input, 'policy' => ['executionTimeout' => $timeout * 1000, 'ttl' => $ttlMs]]);
        $id = $r['body']['id'] ?? '';
        if ($r['status'] === 200 && is_string($id) && preg_match('/^[A-Za-z0-9_-]{6,120}$/D', $id)) return $id;
        if ($r['status'] === 0 || $r['status'] >= 500 || $r['status'] === 200) {
            throw new RemoteOutcomeUncertain('RunPod no confirmó el trabajo (HTTP '.$r['status'].'): puede haberse creado');
        }
        throw new RuntimeException($r['status'] === 401 ? 'Clave de RunPod rechazada' : 'RunPod no aceptó el trabajo (HTTP '.$r['status'].')');
    }
    public function status(string $endpoint, string $job): array {
        if (!preg_match('/^[A-Za-z0-9_-]{6,120}$/D', $job)) throw new InvalidArgumentException('Trabajo no válido');
        return ($this->http)('GET', self::endpoint($endpoint).'/status/'.$job, $this->key, null);
    }
    /**
     * Read-only account snapshot (GraphQL `myself`): costs nothing and starts no worker.
     * Auto-recharge is not exposed by the API: the operator still declares it off.
     * @return array{balance_micros:int,spend_per_hour_micros:int,spend_limit:?float}
     */
    public function accountSnapshot(): array {
        $r = ($this->http)('POST', 'https://api.runpod.io/graphql', $this->key, ['query' => 'query { myself { clientBalance currentSpendPerHr spendLimit } }']);
        $me = $r['body']['data']['myself'] ?? null;
        if ($r['status'] !== 200 || !is_array($me) || !is_numeric($me['clientBalance'] ?? null)) throw new RuntimeException('RunPod no devolvió el saldo de la cuenta (HTTP '.$r['status'].')');
        return ['balance_micros' => (int)floor((float)$me['clientBalance'] * 1_000_000), 'spend_per_hour_micros' => (int)ceil((float)($me['currentSpendPerHr'] ?? 0) * 1_000_000),
            'spend_rate_verified' => is_numeric($me['currentSpendPerHr'] ?? null) && (float)$me['currentSpendPerHr'] >= 0,
            'spend_limit' => is_numeric($me['spendLimit'] ?? null) ? (float)$me['spendLimit'] : null];
    }
    public function cancel(string $endpoint, string $job): void {
        if (preg_match('/^[A-Za-z0-9_-]{6,120}$/D', $job)) ($this->http)('POST', self::endpoint($endpoint).'/cancel/'.$job, $this->key, null);
    }
    public function cancelConfirmed(string $endpoint, string $job): void {
        if (!preg_match('/^[A-Za-z0-9_-]{6,120}$/D', $job)) throw new InvalidArgumentException('Trabajo no válido');
        $r = ($this->http)('POST', self::endpoint($endpoint).'/cancel/'.$job, $this->key, null);
        if ($r['status'] < 200 || $r['status'] >= 300) throw new RemoteOutcomeUncertain('RunPod no confirmó la cancelación (HTTP '.$r['status'].')');
    }
}

/**
 * Our worker images served by gpu-workers/gateway/gateway.py (contract eveliax-gpu/1) on any
 * GPU host. endpoint_ref is the gateway's HTTPS base URL. Same spend rules as RunPod: a live
 * ticket, an unchanged verified tariff and the quoted hard timeout, which the gateway enforces
 * by killing the job's process. The host's own spending limit is the ceiling of the grant.
 */
final class GpuGateway implements GpuTransport {
    /** @var callable */
    private $http;
    public function provider(): string { return 'gpu_gateway'; }
    public function __construct(private string $token, ?callable $http = null) {
        if (strlen($token) < 32) throw new InvalidArgumentException('Pasarela GPU sin token válido: añádelo en Superadministración → Servicios (gpu_gateway)');
        $this->http = $http ?? gpu_http();
    }
    public static function base(string $ref): string {
        $p = parse_url($ref);
        if (!is_array($p) || ($p['scheme'] ?? '') !== 'https' || empty($p['host']) || isset($p['user']) || isset($p['pass']) || isset($p['query']) || isset($p['fragment'])
            || !preg_match('/^[A-Za-z0-9.-]{1,190}$/D', $p['host']) || !preg_match('~^(/[A-Za-z0-9._-]+)*/?$~D', $p['path'] ?? '')) {
            throw new InvalidArgumentException('URL de pasarela GPU no válida (https, sin credenciales ni parámetros)');
        }
        return rtrim($ref, '/');
    }
    /** Read-only: confirms the endpoint is our gateway and reports its GPU. */
    public function health(string $endpoint): array {
        $r = ($this->http)('GET', self::base($endpoint).'/health', $this->token, null);
        if ($r['status'] === 401) throw new SpendBlocked('La pasarela GPU rechazó el token');
        if ($r['status'] !== 200 || ($r['body']['contract'] ?? null) !== GPU_GATEWAY_CONTRACT) throw new SpendBlocked('La pasarela GPU no responde con el contrato '.GPU_GATEWAY_CONTRACT.' (HTTP '.$r['status'].')');
        return $r['body'];
    }
    public function submit(string $endpoint, array $input, PDO $db, SpendTicket $ticket, int $ttlMs = 900000): string {
        compute_require_external_authorization('gpu_gateway', $db, $ticket);
        $q = $ticket->quote;
        $guard = new SpendGuard($db);
        $fresh = $guard->quote('gpu_gateway', $q['model'], $q['operation'], (int)$q['units']);
        if (!hash_equals(spend_quote_hash($q), spend_quote_hash($fresh))) throw new SpendBlocked('La tarifa cambió después de la reserva; no se ha enviado el trabajo');
        $this->health($endpoint);
        compute_require_external_authorization('gpu_gateway', $db, $ticket);
        $timeout = $ticket->executionTimeoutSeconds();
        if ($timeout === null || $timeout < 1) throw new SpendBlocked('El ticket no fija un tiempo máximo de ejecución');
        $r = ($this->http)('POST', self::base($endpoint).'/run', $this->token, ['input' => $input, 'policy' => ['executionTimeout' => $timeout * 1000]]);
        $id = $r['body']['id'] ?? '';
        if ($r['status'] === 200 && is_string($id) && preg_match('/^[A-Za-z0-9_-]{6,120}$/D', $id)) return $id;
        if ($r['status'] === 0 || $r['status'] >= 500 || $r['status'] === 200) throw new RemoteOutcomeUncertain('La pasarela GPU no confirmó el trabajo (HTTP '.$r['status'].'): puede haberse creado');
        throw new RuntimeException(match ($r['status']) { 401 => 'Token de la pasarela GPU rechazado', 429 => 'Pasarela GPU ocupada: cola llena', default => 'La pasarela GPU no aceptó el trabajo (HTTP '.$r['status'].')' });
    }
    public function status(string $endpoint, string $job): array {
        if (!preg_match('/^[A-Za-z0-9_-]{6,120}$/D', $job)) throw new InvalidArgumentException('Trabajo no válido');
        return ($this->http)('GET', self::base($endpoint).'/status/'.$job, $this->token, null);
    }
    public function cancelConfirmed(string $endpoint, string $job): void {
        if (!preg_match('/^[A-Za-z0-9_-]{6,120}$/D', $job)) throw new InvalidArgumentException('Trabajo no válido');
        $r = ($this->http)('POST', self::base($endpoint).'/cancel/'.$job, $this->token, null);
        if ($r['status'] < 200 || $r['status'] >= 300) throw new RemoteOutcomeUncertain('La pasarela GPU no confirmó la cancelación (HTTP '.$r['status'].')');
    }
}

/** Why a GPU endpoint cannot take a paid job now (null = it may, subject to grant and budget).
 * Provider-aware: RunPod additionally needs its verified prepaid balance and account budget.
 * @param ?array $quote receives the maximum quote for $units */
function gpu_endpoint_blocker(PDO $db, array $config, array $ep, string $operation, int $units, ?array &$quote = null): ?string {
    $provider = (string)$ep['provider'];
    $name = $provider === 'runpod' ? 'RunPod' : 'la pasarela GPU';
    if (!in_array($provider, GPU_PROVIDERS, true)) return 'Proveedor GPU sin adaptador: '.$provider;
    try { $key = service_key($db, $config, $provider); } catch (Throwable) { return 'No se pudo descifrar la credencial de '.$name.'.'; }
    if ($key === '') return $provider === 'runpod' ? 'Falta la clave de RunPod.' : 'Falta el token de la pasarela GPU.';
    $guard = new SpendGuard($db);
    if ($guard->stopped($provider)) return ucfirst($name).' está detenido por el control de gasto.';
    try { $quote = $guard->quote($provider, (string)$ep['model'], $operation, $units); }
    catch (SpendQuoteUnavailable $e) { return 'Sin tarifa verificada para '.$operation.': '.$e->getMessage(); }
    $cap = $guard->accountCap($provider, (string)$quote['currency']);
    if ($cap || in_array($provider, SPEND_ACCOUNT_CAP_REQUIRED, true)) {
        $acc = $guard->accountUsage($provider, (string)$quote['currency']);
        if (!$acc['verified']) return 'Saldo de '.$name.' sin verificar en las últimas '.SPEND_ACCOUNT_VERIFY_MAX_HOURS.' h.';
        if ($provider==='runpod'&&!$acc['autoreload_confirmed']) return 'Confirma la recarga automática desactivada en Gasto y presupuestos.';
        if (($acc['remaining'] ?? 0) < (int)$quote['max_total']) return 'El presupuesto mensual de '.$name.' no cubre esta generación.';
        if ($acc['balance_after_verification'] !== null && $acc['balance_after_verification'] < (int)$quote['max_total']) return 'El saldo verificado no cubre esta generación.';
    }
    return null;
}

/** A cancellation response is not a terminal status or a bill. Keep reservations
 * and require reconciliation; never retry the original generation automatically. */
function gpu_cancel_pending(GpuTransport $client,string $endpoint,string $remote):string {
    try {
        $client->cancelConfirmed($endpoint,$remote);
        return 'Tiempo agotado. Solicitud de cancelación aceptada; resultado y coste pendientes de conciliación. No reenviar.';
    } catch(Throwable $e) {
        return 'Tiempo agotado. Cancelación no confirmada; comprobar RunPod y conciliar el coste. No reenviar.';
    }
}

/** Rank only already eligible endpoints. Unknown capacity is not proof of availability.
 * Compare maximum quotes in a single currency; prefer immediately available workers. */
function gpu_pool_rank(array $candidates): array {
    $rank=static function(array $c):array {
        return [($c['capacity']??'unknown')==='ready'?0:(($c['capacity']??'unknown')==='unknown'?1:2),
            max(0,(int)($c['queued']??0)), (int)$c['quote']['max_total'],
            -(int)($c['endpoint']['priority']??0),(int)$c['endpoint']['id']];
    };
    usort($candidates,static fn($a,$b)=>$rank($a)<=>$rank($b));
    return $candidates;
}
function gpu_runpod_capacity(array $response):array {
    if(($response['status']??0)!==200||!is_array($response['body']['workers']??null))return ['capacity'=>'unknown','queued'=>0];
    $w=$response['body']['workers'];$j=$response['body']['jobs']??[];
    $queued=max(0,(int)($j['inQueue']??0));
    // No idle worker can mean a cold start, not a confirmed outage.
    return ['capacity'=>max(0,(int)($w['idle']??0))>0?'ready':'cold','queued'=>$queued];
}
/** Only pre-dispatch routing. Never move a previously submitted job or probe a
 * third-party gateway that could start a billable container. Preserve the
 * default quote ceiling and the endpoint-specific grant. */
function gpu_pool_select(PDO $db,array $cfg,array $job,string $table,string $capability,int $units,callable $transport):?array {
    if(!in_array($table,['neural_jobs','audio_jobs'],true))throw new InvalidArgumentException('Cola GPU no válida');
    $endpoints=gpu_endpoints($db,$capability);
    if(!$endpoints)return null;
    $primary=$endpoints[0];
    // Acceptance jobs, personal identities and reference uploads stay on their original route.
    $q=$db->prepare('SELECT model_id FROM model_acceptance_runs WHERE job_table=? AND job_id=?');$q->execute([$table,$job['id']]);$pinned=$q->fetchColumn();
    if($pinned!==false){foreach($endpoints as $ep)if((int)$ep['id']===(int)$pinned)return $ep;return null;}
    if(!empty($job['avatar_id'])||!empty($job['fictional_reference_id'])||!empty($job['reference_resource_id'])||$capability!=='video')return $primary;
    $guard=new SpendGuard($db);
    try{$ceiling=$guard->quote((string)$primary['provider'],(string)$primary['model'],$capability,$units);}catch(SpendQuoteUnavailable){return $primary;}
    require_once __DIR__.'/ModelOperations.php';
    $candidates=[];
    foreach($endpoints as $ep){
        $quote=null;
        if(gpu_endpoint_blocker($db,$cfg,$ep,$capability,$units,$quote)!==null||!$quote||$quote['currency']!==$ceiling['currency']||(int)$quote['max_total']>(int)$ceiling['max_total'])continue;
        if(!model_operations_grant($db,(int)$job['tenant_id'],(string)$job['payer'],(string)$ep['model'],$capability,$quote))continue;
        $load=['capacity'=>'unknown','queued'=>0];
        if($ep['provider']==='runpod'){try{$client=$transport($ep);if($client instanceof RunPod)$load=gpu_runpod_capacity($client->health((string)$ep['endpoint_ref']));}catch(Throwable){$load=['capacity'=>'unknown','queued'=>0];}}
        // A gateway is only probed when the operator explicitly confirms that health does not allocate billable compute.
        elseif($ep['provider']==='gpu_gateway'&&($cfg['gpu_gateway_health_nonbillable']??false)===true){try{$client=$transport($ep);if($client instanceof GpuGateway)$load=gpu_gateway_capacity($client->health((string)$ep['endpoint_ref']));}catch(Throwable){$load=['capacity'=>'unknown','queued'=>0];}}
        $candidates[]=['endpoint'=>$ep,'quote'=>$quote]+$load;
    }
    // Preserve the established authorization flow when no alternate grant exists.
    return gpu_pool_rank($candidates)[0]['endpoint']??$primary;
}

function gpu_gateway_capacity(array $health):array {
 if(!is_bool($health['busy']??null)||!is_int($health['queued']??null)||$health['queued']<0)return ['capacity'=>'unknown','queued'=>0];
 return ['capacity'=>!$health['busy']&&$health['queued']===0?'ready':'cold','queued'=>$health['queued']];
}
