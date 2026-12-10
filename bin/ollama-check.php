<?php
declare(strict_types=1);
/**
 * Read-only validation of the private Ollama: version, required models, model metadata, real
 * embedding sizes for every configured variant and a JSON chat with thinking off.
 * Never writes to any database unless --record is given (then it only INSERTs evaluation rows).
 *
 *   php bin/ollama-check.php                         uses ollama_url from the Studio config (inside Contabo)
 *   STUDIO_TEST_OLLAMA_URL=http://127.0.0.1:11434 php bin/ollama-check.php   (through bin/ollama-tunnel.sh)
 *   php bin/ollama-check.php --json | --record
 * Exit code 0 only when every check passes. Calls are local inference on owned hardware (no cost).
 */
if (PHP_SAPI !== 'cli') exit(1);
require __DIR__.'/../src/Embeddings.php';
require __DIR__.'/../src/LanguageDetect.php';
$opt = getopt('', ['json', 'record', 'url:']);
$url = rtrim((string)($opt['url'] ?? getenv('STUDIO_TEST_OLLAMA_URL') ?: ''), '/');
if ($url === '') {
    require_once __DIR__.'/../src/core.php';
    $url = rtrim((string)(studio_config()['ollama_url'] ?? ''), '/');
}
// Only loopback (tunnel) or an internal Docker hostname: never a public address.
if (!preg_match('~^http://(127\.0\.0\.1|localhost|[a-z0-9][a-z0-9_-]{0,62})(:\d{2,5})?$~D', $url)) { fwrite(STDERR, "URL de Ollama no privada o no configurada: $url\n"); exit(2); }
$required = ['qwen3.5:9b' => 'chat', 'qwen3.5:4b' => 'chat', 'qwen3-embedding:0.6b' => 'embed', 'qwen3-embedding:4b' => 'embed'];
$variants = ['qwen3-embedding:0.6b' => [1024], 'qwen3-embedding:4b' => [2560, 1024]];
$call = static function (string $method, string $path, ?array $body = null, int $timeout = 600) use ($url): array {
    $label = $path.(isset($body['model']) ? ' · '.$body['model'] : '').(isset($body['dimensions']) ? ' · '.$body['dimensions'].' dimensiones' : '');
    fwrite(STDERR, '['.date('H:i:s').'] Ejecutando '.$label."\n");
    $ch = curl_init($url.$path);
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => $timeout, CURLOPT_HTTPHEADER => ['Content-Type: application/json']]);
    if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE));
    $t = hrtime(true); $raw = curl_exec($ch); $ms = (int)((hrtime(true) - $t) / 1e6);
    $st = $raw === false ? 0 : (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
    fwrite(STDERR, '['.date('H:i:s').'] HTTP '.$st.' · '.number_format($ms/1000,2,'.','').' s'."\n");
    return [$st, is_string($raw) ? (json_decode($raw, true) ?: []) : [], $ms];
};
$out = []; $failed = 0;
$add = function (string $check, bool $ok, string $detail, array $metric = []) use (&$out, &$failed) { $out[] = compact('check', 'ok', 'detail') + ['metric' => $metric]; if (!$ok) $failed++; };

[$st, $v] = $call('GET', '/api/version', null, 10);
$add('version', $st === 200, $st === 200 ? 'Ollama '.($v['version'] ?? '?') : 'HTTP '.$st);
if ($st !== 200) { echo "Ollama no responde en $url\n"; exit(1); }
[, $tags] = $call('GET', '/api/tags', null, 10);
$installed = array_column((array)($tags['models'] ?? []), null, 'name');
foreach ($required as $m => $kind) {
    $have = isset($installed[$m]);
    $detail = 'no descargado';
    if ($have) {
        [$s2, $show] = $call('POST', '/api/show', ['model' => $m], 30);
        $d = $show['details'] ?? [];
        $ctxLen = null;
        foreach ((array)($show['model_info'] ?? []) as $k => $val) if (str_ends_with($k, '.context_length')) $ctxLen = $val;
        $detail = sprintf('%s · %s · %s · contexto %s · %.1f GB', $d['family'] ?? '?', $d['parameter_size'] ?? '?', $d['quantization_level'] ?? '?', $ctxLen ?? '?', ($installed[$m]['size'] ?? 0) / 1e9);
    }
    $add("model $m", $have, $detail);
}
foreach ($variants as $model => $sizes) {
    if (!isset($installed[$model])) continue;
    foreach ($sizes as $dims) {
        $payload = ['model' => $model, 'input' => ['Bon dia, obrim a les vuit.', 'Abrimos a las ocho.', 'We open at eight.'], 'keep_alive' => '5m'];
        if ($dims !== EMBEDDING_MODELS[$model]['native']) $payload['dimensions'] = $dims;
        [$s3, $e, $ms] = $call('POST', '/api/embed', $payload);
        $vecs = $e['embeddings'] ?? [];
        $ok = $s3 === 200 && count($vecs) === 3 && count(array_filter($vecs, static fn($v) => is_array($v) && count($v) === $dims)) === 3;
        $sim = $ok ? embedding_dot(embedding_normalize($vecs[0]), embedding_normalize($vecs[2])) : 0;
        $add("embed $model@$dims", $ok, $ok ? sprintf('%d dimensiones · %d ms para 3 textos · similitud ca↔en %.3f', count($vecs[0]), $ms, $sim) : 'HTTP '.$s3.' · '.count($vecs[0] ?? []).' dimensiones', ['ms' => $ms, 'cross_lingual' => round($sim, 4)]);
    }
}
foreach (['qwen3.5:4b', 'qwen3.5:9b'] as $chat) {
    if (!isset($installed[$chat])) continue;
    [$s4, $c, $ms] = $call('POST', '/api/chat', ['model' => $chat, 'stream' => false, 'format' => 'json', 'think' => false, 'keep_alive' => '5m', 'options' => ['num_predict' => 120, 'temperature' => 0.2],
        'messages' => [['role' => 'system', 'content' => 'Responde solo JSON {"answer": string}.'], ['role' => 'user', 'content' => 'Escriu en català una frase curta per anunciar que obrim a les vuit.']]]);
    $answer = (string)(json_decode((string)($c['message']['content'] ?? ''), true)['answer'] ?? '');
    $lang = studio_detect_language($answer);
    $ok = $s4 === 200 && $answer !== '' && empty($c['message']['thinking']);
    $add("chat $chat", $ok, sprintf('%d ms · %d tokens · idioma detectado %s · «%s»', $ms, (int)($c['eval_count'] ?? 0), $lang ?? '?', mb_strimwidth($answer, 0, 80, '…')),
        ['ms' => $ms, 'tokens' => (int)($c['eval_count'] ?? 0), 'catalan' => $lang === 'ca']);
}
if (isset($opt['json'])) echo json_encode(['url' => $url, 'checks' => $out], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)."\n";
else foreach ($out as $r) printf("%s %-28s %s\n", $r['ok'] ? 'OK   ' : 'FALLA', $r['check'], $r['detail']);
if (isset($opt['record'])) {
    require_once __DIR__.'/../src/core.php';
    $db = db();
    $ins = $db->prepare('INSERT INTO model_evaluations(model_key,task,metric,value,unit,passed,detail,evaluated_by) VALUES(?,?,?,?,?,?,?,0)');
    foreach ($out as $r) if (isset($r['metric']['ms'])) $ins->execute(['ollama:'.substr($r['check'], strpos($r['check'], ' ') + 1), 'ollama_check', 'latency', $r['metric']['ms'], 'ms', $r['ok'] ? 1 : 0, json_encode($r, JSON_UNESCAPED_UNICODE)]);
    echo "Resultados registrados en model_evaluations.\n";
}
exit($failed ? 1 : 0);
