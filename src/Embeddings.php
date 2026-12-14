<?php
declare(strict_types=1);
require_once __DIR__.'/ComputeSafety.php';

/**
 * Text embeddings on the platform's own Ollama (Qwen3-Embedding, Apache-2.0).
 * Default qwen3-embedding:0.6b at its native 1024 dimensions (fast on CPU); qwen3-embedding:4b
 * (native 2560) can run at 2560 or truncated to 1024. Vectors are only comparable within the same
 * model and size: every vector stores both, and search filters on them.
 * Queries get the task instruction recommended by Qwen; documents are embedded as is.
 */
/** native = full output size; allowed = sizes we accept (Matryoshka truncation keeps the leading dimensions). */
const EMBEDDING_MODELS = [
    'qwen3-embedding:0.6b' => ['native' => 1024, 'allowed' => [512, 768, 1024], 'licence' => 'Apache-2.0', 'repo' => 'Qwen/Qwen3-Embedding-0.6B'],
    'qwen3-embedding:4b' => ['native' => 2560, 'allowed' => [1024, 2560], 'licence' => 'Apache-2.0', 'repo' => 'Qwen/Qwen3-Embedding-4B'],
];
const EMBEDDING_QUERY_INSTRUCTION = 'Instruct: Given a question or a creative brief, retrieve the passages of company documents that answer it or constrain it'."\n".'Query: ';

final class EmbeddingsUnavailable extends RuntimeException {}

final class Embedder {
    /** @var callable(array $payload): array{status:int,body:array} */
    private $http;

    public function __construct(public readonly string $model, public readonly int $dims, ?callable $http = null, string $base = '', string $gatewayToken = '') {
        if (!isset(EMBEDDING_MODELS[$model])) throw new InvalidArgumentException('Modelo de embeddings no admitido');
        if (!in_array($dims, EMBEDDING_MODELS[$model]['allowed'], true)) throw new InvalidArgumentException("Dimensión $dims no admitida para $model");
        $this->http = $http ?? static function (array $payload) use ($base,$gatewayToken): array {
            $ch = curl_init($base.'/api/embed');
            curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => array_merge(['Content-Type: application/json'],$gatewayToken!==''?['Authorization: Bearer '.$gatewayToken]:[]),
                CURLOPT_POSTFIELDS => json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 180,
                CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS]);
            $raw = curl_exec($ch);
            $status = $raw === false ? 0 : (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);
            $body = is_string($raw) ? json_decode($raw, true) : null;
            return ['status' => $status, 'body' => is_array($body) ? $body : []];
        };
    }

    /** Only the private, owned Ollama service may compute embeddings (never a paid API). */
    public static function fromConfig(array $config, ?callable $http = null): self {
        $model = (string)($config['embedding_model'] ?? 'qwen3-embedding:0.6b');
        $base = rtrim((string)($config['ollama_url'] ?? ''), '/');
        if ($http === null && ($base === '' || !studio_free_model_allowed(['provider' => 'ollama', 'cost_class' => 'self_hosted'], $config))) {
            throw new EmbeddingsUnavailable('Embeddings no disponibles: Ollama propio no confirmado');
        }
        if (!isset(EMBEDDING_MODELS[$model])) throw new EmbeddingsUnavailable('Modelo de embeddings no admitido: '.$model);
        $dims = (int)($config['embedding_dimensions'] ?? EMBEDDING_MODELS[$model]['native']);
        return new self($model, $dims, $http, $base, (string)($config['ollama_gateway_token']??''));
    }

    /** @param list<string> $texts @return list<list<float>> L2-normalised vectors */
    public function embed(array $texts, bool $query = false): array {
        $out = [];
        foreach (array_chunk(array_values($texts), 16) as $batch) {
            $input = array_map(fn($t) => ($query ? EMBEDDING_QUERY_INSTRUCTION : '').mb_substr((string)$t, 0, 8000), $batch);
            $payload = ['model' => $this->model, 'input' => $input, 'truncate' => true, 'keep_alive' => '10m'];
            if ($this->dims !== EMBEDDING_MODELS[$this->model]['native']) $payload['dimensions'] = $this->dims;
            $r = ($this->http)($payload);
            $vecs = $r['body']['embeddings'] ?? null;
            if ($r['status'] !== 200 || !is_array($vecs) || count($vecs) !== count($batch)) throw new EmbeddingsUnavailable('Ollama no devolvió embeddings (HTTP '.$r['status'].')');
            foreach ($vecs as $v) {
                if (!is_array($v) || count($v) !== $this->dims) throw new EmbeddingsUnavailable('Dimensión de embedding inesperada');
                $out[] = embedding_normalize(array_map('floatval', $v));
            }
        }
        return $out;
    }
}

function embedding_normalize(array $v): array {
    $n = sqrt(array_sum(array_map(fn($x) => $x * $x, $v)));
    return $n > 0 ? array_map(fn($x) => $x / $n, $v) : $v;
}
function embedding_pack(array $v): string { return pack('g*', ...$v); }
function embedding_unpack(string $b): array { return array_values(unpack('g*', $b)); }
/** Cosine similarity of two normalised vectors. */
function embedding_dot(array $a, array $b): float {
    $s = 0.0; $n = min(count($a), count($b));
    for ($i = 0; $i < $n; $i++) $s += $a[$i] * $b[$i];
    return $s;
}
