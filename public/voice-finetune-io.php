<?php
declare(strict_types=1);
// Exchange point for the voice fine-tuning GPU worker, authorised only by an
// expiring HMAC capability for one version: GET the corpus package, PUT the weights.
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/VoiceFinetune.php';
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
header('Referrer-Policy: no-referrer');
$config = studio_config(); $db = db();
try {
    $token = (string)($_GET['t'] ?? '');
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
        $version = voice_finetune_token_check($config, $token, 'get');
        $q=$db->prepare("SELECT id FROM voice_models WHERE id=? AND kind='finetune' AND status IN ('training','uncertain') AND spend_operation_id IS NOT NULL");$q->execute([$version]);if(!$q->fetchColumn())throw new InvalidArgumentException('Versió no autoritzada');
        try{$file=studio_existing_file(voice_finetune_dir(),'v'.(int)$version.'.tar.gz','/^v[1-9][0-9]*\.tar\.gz$/D');}catch(InvalidArgumentException $e){http_response_code(404);exit;}
        header('Content-Type: application/gzip'); header('Content-Length: '.filesize($file)); header('X-Content-SHA256: '.hash_file('sha256', $file));
        readfile($file); exit;
    }
    if ($_SERVER['REQUEST_METHOD'] === 'PUT') {
        $version=voice_finetune_token_check($config,$token,'put');
        $q=$db->prepare("SELECT id FROM voice_models WHERE id=? AND kind='finetune' AND status IN ('training','uncertain') AND spend_operation_id IS NOT NULL");$q->execute([$version]);if(!$q->fetchColumn())throw new InvalidArgumentException('Versió no autoritzada');
        $tmp = tempnam(voice_root(), 'ft-up-');if($tmp===false)throw new RuntimeException('Temporal no disponible'); $in = fopen('php://input', 'rb'); $out = fopen($tmp, 'wb'); $n = 0;
        try{if(!$in||!$out)throw new RuntimeException('Temporal no disponible');while(!feof($in)){$chunk=fread($in,1<<20);if($chunk===false)throw new RuntimeException('Lectura incompleta');$n+=strlen($chunk);if($n>3*1024*1024*1024)throw new LengthException('Archivo demasiado grande');if(fwrite($out,$chunk)!==strlen($chunk))throw new RuntimeException('Escritura incompleta');}}catch(Throwable $e){@unlink($tmp);http_response_code($e instanceof LengthException?413:500);exit;}finally{if(is_resource($in))fclose($in);if(is_resource($out))fclose($out);}
        try { $r = voice_finetune_receive($db, $config, $token, $tmp, (string)($_SERVER['HTTP_X_CONTENT_SHA256'] ?? '')); }
        finally { if (is_file($tmp)) @unlink($tmp); }
        header('Content-Type: application/json; charset=utf-8');header('X-Content-Type-Options: nosniff'); studio_json_response(['ok' => true] + $r,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); exit;
    }
    http_response_code(405);
} catch (InvalidArgumentException $e) { http_response_code(403); echo 'denied'; }
