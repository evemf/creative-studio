<?php
// SIMULATED Ollama API for contract tests of bin/ollama-check.php (router for `php -S`). No inference.
declare(strict_types=1);
header('Content-Type: application/json');
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$req = json_decode((string)file_get_contents('php://input'), true) ?: [];
$native = ['qwen3-embedding:0.6b' => 1024, 'qwen3-embedding:4b' => 2560];
switch ($path) {
    case '/api/version': echo '{"version":"0.13.0-fake"}'; break;
    case '/api/tags': echo json_encode(['models' => array_map(fn($n) => ['name' => $n, 'size' => 5e9], ['qwen3.5:9b', 'qwen3.5:4b', 'qwen3-embedding:0.6b', 'qwen3-embedding:4b'])]); break;
    case '/api/show': echo json_encode(['details' => ['family' => 'qwen3', 'parameter_size' => '9B', 'quantization_level' => 'Q4_K_M'], 'model_info' => ['qwen3.context_length' => 262144]]); break;
    case '/api/embed':
        $d = (int)($req['dimensions'] ?? $native[$req['model']] ?? 0);
        echo json_encode(['embeddings' => array_map(fn($i) => array_fill(0, $d, 0.03), $req['input'])]); break;
    case '/api/chat':
        if (($req['think'] ?? null) !== false || ($req['format'] ?? '') !== 'json') { http_response_code(400); echo '{"error":"contract"}'; break; }
        echo json_encode(['message' => ['role' => 'assistant', 'content' => '{"answer":"Obrim a les vuit, us hi esperem!"}'], 'eval_count' => 14]); break;
    default: http_response_code(404); echo '{}';
}
