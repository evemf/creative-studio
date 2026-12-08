<?php
declare(strict_types=1);
require_once __DIR__.'/ComputeSafety.php';
require_once __DIR__.'/ProviderAccounts.php';
require_once __DIR__.'/Assets.php';
function runway_payload(string $prompt):array {
 if(strlen(trim($prompt))<3 || strlen($prompt)>1000)throw new InvalidArgumentException('Prompt: 3–1000 bytes');
 return ['model'=>RUNWAY_MODEL,'promptText'=>$prompt,'ratio'=>'720:1280','duration'=>RUNWAY_DURATION];
}
const RUNWAY_MODEL = 'gen4.5';
const RUNWAY_OPERATION = 'text_to_video';
const RUNWAY_DURATION = 5;

/** @return callable(string $method, string $url, string $key, ?array $body): array{status:int,body:string} */
function runway_http(): callable {
    return static function (string $method, string $url, string $key, ?array $body): array {
        $ch = curl_init($url);
        $data = '';
        curl_setopt_array($ch, [
            CURLOPT_HTTPHEADER => ['Authorization: Bearer '.$key, 'X-Runway-Version: 2024-11-06', 'Content-Type: application/json'],
            CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_TIMEOUT => 25, CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_WRITEFUNCTION => static function ($ch, $s) use (&$data) { if (strlen($data) + strlen($s) > 2097152) return 0; $data .= $s; return strlen($s); },
        ]);
        if ($method === 'POST') curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($body, JSON_THROW_ON_ERROR)]);
        $ok = curl_exec($ch);
        $status = $ok === false ? 0 : (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        return ['status' => $status, 'body' => $data];
    };
}

/**
 * POST requests (billable) require a live SpendGuard ticket. Timeouts and 5xx after
 * a POST are uncertain: the task may exist and be charged.
 */
function runway_request(string $key, string $path, ?array $body = null, ?PDO $db = null, ?SpendTicket $ticket = null, ?callable $http = null): array {
    if ($body !== null) compute_require_external_authorization('Runway', $db, $ticket);
    $r = ($http ?? runway_http())($body === null ? 'GET' : 'POST', 'https://api.dev.runwayml.com/v1/'.$path, $key, $body);
    if ($r['status'] >= 200 && $r['status'] < 300) {
        $json = json_decode((string)$r['body'], true);
        if (is_array($json)) return $json;
    }
    if ($body !== null && ($r['status'] === 0 || $r['status'] >= 500 || ($r['status'] >= 200 && $r['status'] < 300))) {
        throw new RemoteOutcomeUncertain('Runway no confirmó la tarea (HTTP '.$r['status'].')');
    }
    throw new RuntimeException('Runway HTTP '.$r['status']);
}
function runway_enqueue(PDO $db,array $c,int $tenant,int $brand,string $prompt,string $nonce):void {
 studio_require_paid_enabled();runway_payload($prompt);provider_account_key($db,$c,$tenant,'runway');if(!preg_match('/^[a-f0-9]{64}$/D',$nonce))throw new InvalidArgumentException('Solicitud inválida');
 $db->beginTransaction();try{$s=$db->prepare('SELECT id FROM tenants WHERE id=? AND active=1 FOR UPDATE');$s->execute([$tenant]);if(!$s->fetchColumn())throw new RuntimeException('Cliente inactivo');$s=$db->prepare('SELECT id FROM brands WHERE id=? AND tenant_id=?');$s->execute([$brand,$tenant]);if(!$s->fetchColumn())throw new RuntimeException('Marca inválida');$s=$db->prepare('SELECT id FROM media_generation WHERE tenant_id=? AND request_nonce=?');$s->execute([$tenant,$nonce]);if(!$s->fetchColumn()){$db->prepare("INSERT INTO media_generation(tenant_id,brand_id,kind,prompt,engine_route,request_nonce) VALUES(?,?,'video',?,'runway-gen45',?)")->execute([$tenant,$brand,$prompt,$nonce]);}$db->commit();}catch(Throwable $e){$db->rollBack();throw $e;}
}
function runway_download(string $url,string $path):int {
 $p=parse_url($url);$host=$p['host']??'';if(($p['scheme']??'')!=='https'||isset($p['user'],$p['pass'])||isset($p['user'])||isset($p['port'])||!preg_match('/^[a-z0-9.-]+$/iD',$host))throw new RuntimeException('URL de resultado inválida');
 $ips=gethostbynamel($host);if(!$ips)throw new RuntimeException('DNS no disponible');foreach($ips as $ip)if(!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE))throw new RuntimeException('Destino privado');
 asset_require_space(52428800);$f=fopen($path,'xb');if(!$f)throw new RuntimeException('No se pudo crear archivo');$n=0;$ch=curl_init($url);curl_setopt_array($ch,[CURLOPT_RESOLVE=>[$host.':443:'.$ips[0]],CURLOPT_PROXY=>'',CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>60,CURLOPT_WRITEFUNCTION=>static function($ch,$s)use($f,&$n){if($n+strlen($s)>52428800)return 0;$w=fwrite($f,$s);$n+=$w;return $w;}]);$ok=curl_exec($ch);$status=curl_getinfo($ch,CURLINFO_RESPONSE_CODE);curl_close($ch);fclose($f);if(!$ok||$status!==200||!$n)throw new RuntimeException('Descarga incompleta');return $n;
}
function runway_work(PDO $db, array $c, ?callable $http = null, ?callable $download = null): void {
    if (!$db->query("SELECT GET_LOCK('studio_runway',0)")->fetchColumn()) return;
    try {
        // A submission interrupted mid-flight is uncertain: kept reserved, never resent.
        foreach ($db->query("SELECT id,spend_operation_id FROM media_generation WHERE engine_route='runway-gen45' AND status='submitting' AND updated_at<UTC_TIMESTAMP()-INTERVAL 5 MINUTE")->fetchAll() as $lost) {
            $db->prepare("UPDATE media_generation SET status='uncertain' WHERE id=?")->execute([$lost['id']]);
            if ($lost['spend_operation_id']) (new SpendGuard($db))->markUncertain((int)$lost['spend_operation_id'], 'Envío interrumpido');
        }
        $j = $db->query("SELECT j.* FROM media_generation j JOIN tenants t ON t.id=j.tenant_id AND t.active=1 WHERE engine_route='runway-gen45' AND (status='queued' OR (status='running' AND updated_at<UTC_TIMESTAMP()-INTERVAL 5 SECOND)) ORDER BY updated_at,id LIMIT 1")->fetch();
        if (!$j) return;
        $id = (int)$j['id'];
        $db->prepare('UPDATE media_generation SET updated_at=UTC_TIMESTAMP() WHERE id=?')->execute([$id]);
        $key = provider_account_key($db, $c, (int)$j['tenant_id'], 'runway');
        $guard = new SpendGuard($db);
        if ($j['status'] === 'queued') {
            // BYOK: the client's own Runway account pays, and still needs the client's grant.
            try {
                $ticket = $guard->begin((int)$j['tenant_id'], 'client', 'runway', RUNWAY_MODEL, RUNWAY_OPERATION, RUNWAY_DURATION, 'runway:'.$id);
            } catch (SpendBlocked | SpendQuoteUnavailable | SpendDoNotResubmit $e) {
                $db->prepare("UPDATE media_generation SET status='failed' WHERE id=? AND status='queued'")->execute([$id]);
                (new CostEngine($db))->notify((int)$j['tenant_id'], 'client', 'warning', 'spend_blocked', 'Vídeo Runway no enviado: '.$e->getMessage(), 'runway_blocked:'.$id);
                return;
            }
            $db->prepare("UPDATE media_generation SET status='submitting',spend_operation_id=? WHERE id=?")->execute([$ticket->id, $id]);
            try {
                $r = runway_request($key, 'text_to_video', runway_payload($j['prompt']), $db, $ticket, $http);
                $remote = (string)($r['id'] ?? '');
                if (!preg_match('/^[a-f0-9-]{36}$/iD', $remote)) throw new RemoteOutcomeUncertain('Respuesta sin identificador de tarea');
            } catch (RemoteOutcomeUncertain $e) {
                $guard->markUncertain($ticket->id, $e->getMessage());
                $db->prepare("UPDATE media_generation SET status='uncertain' WHERE id=?")->execute([$id]);
                return;
            } catch (Throwable $e) {
                $guard->markRejected($ticket, mb_substr($e->getMessage(), 0, 200));
                $db->prepare("UPDATE media_generation SET status='failed' WHERE id=?")->execute([$id]);
                return;
            }
            $guard->markSubmitted($ticket, $remote);
            $db->prepare("UPDATE media_generation SET status='running',remote_id=? WHERE id=?")->execute([$remote, $id]);
            return;
        }
        $r = runway_request($key, 'tasks/'.rawurlencode($j['remote_id']), null, null, null, $http);
        $op = $j['spend_operation_id'] ? (int)$j['spend_operation_id'] : null;
        if (in_array($r['status'] ?? '', ['FAILED', 'CANCELED'], true)) {
            // Credits are settled at the quoted maximum until the invoice says otherwise.
            if ($op) $guard->settle($op, null);
            $db->prepare("UPDATE media_generation SET status='failed' WHERE id=?")->execute([$id]);
            return;
        }
        if (($r['status'] ?? '') !== 'SUCCEEDED') return;
        if ($op) $guard->settle($op, null);
        $root = asset_root();
        if (!is_dir($root) && !mkdir($root, 0700, true)) throw new RuntimeException('Almacenamiento no disponible');
        $name = bin2hex(random_bytes(24));
        $path = $root.'/'.$name;
        try {
            $n = ($download ?? 'runway_download')($r['output'][0] ?? '', $path);
            if (asset_type($path) !== 'video/mp4') throw new RuntimeException('Formato inválido');
            $db->beginTransaction();
            $s = $db->prepare('SELECT id FROM brands WHERE id=? AND tenant_id=? FOR UPDATE');
            $s->execute([$j['brand_id'], $j['tenant_id']]);
            if (!$s->fetchColumn()) throw new RuntimeException('Marca no disponible');
            $db->prepare('INSERT INTO brand_resources(tenant_id,brand_id,filename,original_name,mime,bytes) VALUES(?,?,?,?,?,?)')
                ->execute([$j['tenant_id'], $j['brand_id'], $name, 'Runway-'.$id.'.mp4', 'video/mp4', $n]);
            $resource = $db->lastInsertId();
            $db->prepare("UPDATE media_generation SET status='completed',resource_id=? WHERE id=?")->execute([$resource, $id]);
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            @unlink($path);
            throw $e;
        }
    } finally {
        $db->query("SELECT RELEASE_LOCK('studio_runway')");
    }
}
