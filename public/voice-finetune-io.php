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
        $file = voice_finetune_dir()."/v$version.tar.gz";
// nosemgrep: php.lang.security.injection.tainted-filename.tainted-filename -- version is the integer from an HMAC-signed, expiring token (voice_finetune_token_check).
        if (!is_file($file)) { http_response_code(404); exit; }
// nosemgrep: php.lang.security.injection.tainted-filename.tainted-filename -- version is the integer from an HMAC-signed, expiring token (voice_finetune_token_check).
        header('Content-Type: application/gzip'); header('Content-Length: '.filesize($file)); header('X-Content-SHA256: '.hash_file('sha256', $file));
// nosemgrep: php.lang.security.injection.tainted-filename.tainted-filename -- version is the integer from an HMAC-signed, expiring token (voice_finetune_token_check).
        readfile($file); exit;
    }
    if ($_SERVER['REQUEST_METHOD'] === 'PUT') {
        $version=voice_finetune_token_check($config,$token,'put');
        $q=$db->prepare("SELECT id FROM voice_models WHERE id=? AND kind='finetune' AND status IN ('training','uncertain') AND spend_operation_id IS NOT NULL");$q->execute([$version]);if(!$q->fetchColumn())throw new InvalidArgumentException('Versió no autoritzada');
        $tmp = tempnam(voice_root(), 'ft-up-');if($tmp===false)throw new RuntimeException('Temporal no disponible'); $in = fopen('php://input', 'rb'); $out = fopen($tmp, 'wb'); $n = 0;
        while (!feof($in)) { $chunk = fread($in, 1 << 20); $n += strlen((string)$chunk); if ($n > 3 * 1024 * 1024 * 1024) { fclose($out); @unlink($tmp); http_response_code(413); exit; } fwrite($out, (string)$chunk); }
        fclose($out);
        try { $r = voice_finetune_receive($db, $config, $token, $tmp, (string)($_SERVER['HTTP_X_CONTENT_SHA256'] ?? '')); }
        finally { if (is_file($tmp)) @unlink($tmp); }
        header('Content-Type: application/json'); studio_json(['ok' => true] + $r); exit;
    }
    http_response_code(405);
} catch (InvalidArgumentException $e) { http_response_code(403); echo 'denied'; }
