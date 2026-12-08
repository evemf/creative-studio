<?php
declare(strict_types=1);
require_once __DIR__.'/ComputeSafety.php';
require_once __DIR__.'/ProviderAccounts.php';
require_once __DIR__.'/Assets.php';
function eleven_payload(string $text,string $voice,string $lang,string $model):array {
 if(!preg_match('/^[A-Za-z0-9_-]{10,80}$/D',$voice)||!in_array($model,['eleven_v3','eleven_multilingual_v2'],true)||!preg_match('/^[a-z]{2}$/D',$lang)||!preg_match('//u',$text)||trim($text)===''||strlen($text)>5000)throw new InvalidArgumentException('Texto, voz o modelo inválido');
 if($model==='eleven_multilingual_v2'&&!in_array($lang,explode(' ','en ja zh de hi fr ko pt it es id nl tr fil pl sv bg ro ar cs el fi hr ms sk da ta uk ru'),true))throw new InvalidArgumentException('Idioma no compatible con este modelo');
 $p=['text'=>$text,'model_id'=>$model];if($model==='eleven_v3')$p['language_code']=$lang;return $p;
}
/** @return callable(string $url, array $headers, string $body, resource $out, int $limit): int HTTP status (0 = no response) */
function eleven_http(): callable {
    return static function (string $url, array $headers, string $body, $out, int $limit): int {
        $size = 0;
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => $headers,
            CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 90, CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_WRITEFUNCTION => static function ($ch, $data) use ($out, &$size, $limit) { $size += strlen($data); return $size > $limit ? 0 : fwrite($out, $data); }]);
        $ok = curl_exec($ch);
        $status = $ok === false ? 0 : (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        return $status;
    };
}

/**
 * Synchronous premium narration with the client's own ElevenLabs account (BYOK).
 * Needs an approved client grant: BYOK is not an authorization to spend.
 * $requestKey makes a double submit impossible; an unconfirmed result is never resent.
 */
function eleven_generate(PDO $db, array $config, int $tenant, int $brand, string $voice, string $lang, string $model, string $text, string $requestKey, ?callable $http = null): int {
    studio_require_paid_enabled();
    $payload = eleven_payload($text, $voice, $lang, $model);
    if (!preg_match('/^[a-f0-9]{32,64}$/D', $requestKey)) throw new InvalidArgumentException('Solicitud inválida');
    $q = $db->prepare('SELECT b.id FROM brands b JOIN tenants t ON t.id=b.tenant_id AND t.active=1 WHERE b.id=? AND b.tenant_id=?');
    $q->execute([$brand, $tenant]);
    if (!$q->fetchColumn()) throw new InvalidArgumentException('Marca no disponible');
    $key = provider_account_key($db, $config, $tenant, 'elevenlabs');
    $limit = 20 * 1024 * 1024;
    $root = asset_root();
    asset_require_space($limit);
    if (!is_dir($root) && !mkdir($root, 0700, true)) throw new RuntimeException('Almacenamiento no disponible');
    $guard = new SpendGuard($db);
    $ticket = $guard->begin($tenant, 'client', 'elevenlabs', $model, 'tts', max(1, mb_strlen($text)), 'eleven:'.$requestKey);
    compute_require_external_authorization('ElevenLabs', $db, $ticket);
    $name = bin2hex(random_bytes(24));
    $path = $root.'/'.$name;
    $f = fopen($path, 'xb');
    if (!$f) { $guard->markRejected($ticket, 'Almacenamiento local'); throw new RuntimeException('No se pudo crear archivo'); }
    try {
        $status = ($http ?? eleven_http())('https://api.elevenlabs.io/v1/text-to-speech/'.rawurlencode($voice).'?output_format=mp3_44100_128',
            ['xi-api-key: '.$key, 'Content-Type: application/json', 'Accept: audio/mpeg'], json_encode($payload, JSON_THROW_ON_ERROR), $f, $limit);
        fclose($f);
        $f = null;
        $size = (int)filesize($path);
        $valid = $status === 200 && $size >= 128 && $size <= $limit && (new finfo(FILEINFO_MIME_TYPE))->file($path) === 'audio/mpeg';
        if (!$valid) {
            if ($status >= 400 && $status < 500 && $status !== 408 && $status !== 429) {
                $guard->markRejected($ticket, 'HTTP '.$status);
                throw new RuntimeException('ElevenLabs rechazó la solicitud (HTTP '.$status.')');
            }
            $guard->markUncertain($ticket->id, 'HTTP '.$status.', '.$size.' bytes');
            throw new RemoteOutcomeUncertain('Generación no confirmada. No se repetirá automáticamente: revisa el consumo en ElevenLabs.');
        }
        $guard->markSubmitted($ticket, 'eleven-'.substr($requestKey, 0, 40));
        $guard->settle($ticket->id, null);
        $db->prepare('INSERT INTO brand_resources(tenant_id,brand_id,filename,original_name,mime,bytes) VALUES(?,?,?,?,?,?)')
            ->execute([$tenant, $brand, $name, 'Locución ElevenLabs '.$model.' '.$lang.'.mp3', 'audio/mpeg', $size]);
        return (int)$db->lastInsertId();
    } catch (Throwable $e) {
        if (is_resource($f)) fclose($f);
        @unlink($path);
        $op = $guard->operation($ticket->id);
        if ($op && $op['status'] === 'reserved') $guard->markUncertain($ticket->id, 'Error local tras iniciar: '.mb_substr($e->getMessage(), 0, 100));
        throw $e;
    }
}
