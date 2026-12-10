<?php
declare(strict_types=1);
// Contract of bin/ollama-check.php against a SIMULATED Ollama: models, metadata, embedding sizes
// per variant (native vs truncated), JSON chat with thinking off. Certifies the tool, not the engine.
$port = 19000 + random_int(0, 900);
$srv = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", __DIR__.'/fixtures/fake_ollama.php'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $p);
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) usleep(100000);
exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__DIR__.'/../bin/ollama-check.php').' --url '.escapeshellarg("http://127.0.0.1:$port").' 2>&1', $out, $code);
proc_terminate($srv); proc_close($srv);
$text = implode("\n", $out);
$need = ['OK    version', 'OK    model qwen3.5:9b', 'OK    embed qwen3-embedding:0.6b@1024', 'OK    embed qwen3-embedding:4b@2560', 'OK    embed qwen3-embedding:4b@1024', 'OK    chat qwen3.5:4b', 'idioma detectado ca'];
foreach ($need as $n) if (!str_contains($text, $n)) { echo "FAIL: falta «{$n}» en:\n$text\n"; exit(1); }
if ($code !== 0) { echo "FAIL: código $code\n$text\n"; exit(1); }
exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__DIR__.'/../bin/ollama-check.php').' --url http://203.0.113.5:11434 2>&1', $o2, $c2);
if ($c2 !== 2) { echo "FAIL: dirección pública aceptada\n"; exit(1); }
echo "Ollama check contract OK (".count($need)." comprobaciones; Ollama simulado)\n";
