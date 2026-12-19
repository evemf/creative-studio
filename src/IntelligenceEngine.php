<?php
declare(strict_types=1);
require_once __DIR__.'/SpendGuard.php';
require_once __DIR__.'/ComputeSafety.php';
require_once __DIR__.'/OllamaRuntime.php';
require_once __DIR__.'/GroqSafety.php';

/**
 * Intelligence Engine: picks the best authorized model for each task, falls
 * back across providers, caches results per tenant, opens a circuit breaker on
 * failing models and traces every attempt. Spending always goes through
 * CostEngine::reserve() before the HTTP request is sent.
 *
 * API keys live only in config.php: provider_keys[provider] (or legacy ai_routes).
 */
final class IntelligenceEngine {
    public const CLASS_RANK = ['self_hosted' => 0, 'free_quota' => 1, 'infra' => 2, 'paid' => 3, 'unknown' => 4];
    private const BREAKER_THRESHOLD = 3;
    private const BREAKER_SECONDS = 300;
    private const MAX_FREE_ATTEMPTS = 12;
    private const MAX_PAID_ATTEMPTS = 4;
    private const CACHE_TTL_DAYS = 30;

    /** @var callable */
    private $transport;
    /** @var callable|null legacy monthly call quota */
    private $callQuota;
    private ?float $rateLimitedFor = null;

    public function __construct(private PDO $db, private CostEngine $cost, private array $config, ?callable $transport = null, ?callable $callQuota = null) {
        $this->transport = $transport ?? [self::class, 'httpTransport'];
        $this->callQuota = $callQuota;
    }

    public function keyFor(string $provider, string $model): string {
        $keys = $this->config['provider_keys'] ?? [];
        if (!empty($keys[$provider]) && is_string($keys[$provider])) return $keys[$provider];
        foreach ($this->config['ai_routes'] ?? [] as $r) {
            if (($r['ai_provider'] ?? '') === $provider && ($r['model'] ?? '') === $model && !empty($r['api_key'])) return (string)$r['api_key'];
        }
        if (($this->config['ai_provider'] ?? '') === $provider && ($this->config['model'] ?? '') === $model) return (string)($this->config['api_key'] ?? '');
        if ($provider === 'ollama') return 'local';
        return '';
    }

    /**
     * Enabled, permitted, healthy models for the stage, best first.
     * Tenant-owned models (owner_tenant_id) are never offered to another tenant, and custom
     * (Modelfile) models are only used when explicitly requested through $only.
     * @param list<int>|null $only explicit model ids in preference order (agent assignment)
     */
    public function candidates(int $tenant, string $stage, string $language = '', ?array $only = null): array {
        $s = $this->db->prepare('SELECT m.*, h.open_until FROM ai_models m
            LEFT JOIN provider_health h ON h.model_id=m.id
            LEFT JOIN ai_model_access a ON a.model_id=m.id AND a.tenant_id=?
            WHERE m.enabled=1 AND m.kind=\'llm\' AND (a.allowed IS NULL OR a.allowed=1) AND (m.owner_tenant_id IS NULL OR m.owner_tenant_id=?)');
        $s->execute([$tenant, $tenant]);
        $now = gmdate('Y-m-d H:i:s');
        $out = [];
        $rows = $s->fetchAll();
        if ($only !== null) {
            $order = array_flip(array_map('intval', $only));
            $rows = array_values(array_filter($rows, fn($m) => isset($order[(int)$m['id']])));
            usort($rows, fn($a, $b) => $order[(int)$a['id']] <=> $order[(int)$b['id']]);
        } else {
            $rows = array_values(array_filter($rows, fn($m) => empty($m['custom_version_id'])));
        }
        // Real acceptance is mandatory for managed models on deployed instances.
        $strict = !empty($this->config['ollama_require_acceptance']);
        $evidence = $strict || array_filter($rows,static fn($m)=>$m['provider']==='ollama' && in_array($m['model'],['qwen3.5:2b','qwen3.5:0.8b'],true)) ? ollama_latest_evidence($this->db) : [];
        foreach ($rows as $m) {
            if ($m['provider'] === 'ollama' && ($strict || in_array($m['model'],['qwen3.5:2b','qwen3.5:0.8b'],true)) && !ollama_model_allowed($m['model'], $evidence, true)) continue;
            $policy = intelligence_policy($this->config);
            if ($policy === 'self_hosted' && ($m['cost_class'] !== 'self_hosted' || !studio_free_model_allowed($m,$this->config))) continue;
            // 'free': own Ollama plus attested free-quota routes; nothing billable is ever offered.
            if ($policy === 'free' && !in_array($m['cost_class'], ['self_hosted', 'free_quota'], true)) continue;
            $stages = $m['stages'] ? json_decode($m['stages'], true) : [];
            if ($only === null && $stages && !in_array($stage, $stages, true)) continue;
            if ($m['open_until'] !== null && $m['open_until'] > $now) continue;
            if ($m['provider'] === 'openrouter' && $m['cost_class'] === 'free_quota' && !str_ends_with($m['model'], ':free') && $m['model'] !== 'openrouter/free') continue;
            // A "free" route can still bill if the account has a card: the operator must attest the protection.
            if (studio_free_only($this->config) && !studio_free_model_allowed($m, $this->config)) continue;
            if ($m['provider'] === 'ollama' && !studio_free_model_allowed($m, $this->config)) continue;
            // A ChatGPT subscription is not an API free tier. Never route OpenAI through a zero-price label.
            if ($m['provider'] === 'openai' && ($m['cost_class'] !== 'paid' || (int)($m['input_micros_per_mtok'] ?? 0) <= 0 || (int)($m['output_micros_per_mtok'] ?? 0) <= 0)) continue;
            if (!spend_free_quota_allowed($m)) continue;
            $key = $this->keyFor($m['provider'], $m['model']);
            if ($key === '') continue;
            if ($m['provider'] === 'groq' && $m['cost_class'] === 'free_quota' && !groq_free_route_allowed($this->config, $m, $key)) continue;
            $langs = $m['languages'] ? json_decode($m['languages'], true) : [];
            $m['language_match'] = !$language || !$langs || in_array(strtolower(substr($language, 0, 2)), $langs, true);
            // These are account-wide ceilings, not independent allowances for each model.
            if ($m['cost_class'] === 'free_quota') {
                $limits = $this->config['provider_free_daily_limits'] ?? [];
                if (is_array($limits) && array_key_exists($m['provider'], $limits)) {
                    $limit = $limits[$m['provider']];
                    if (!is_int($limit) || $limit < 0) continue; // invalid operator configuration fails closed
                    $m['provider_daily_request_limit'] = $limit;
                }
            }
            $out[] = $m;
        }
        $classRank = self::CLASS_RANK;
        // A CPU-only Ollama is the fallback, not the first choice: a free hosted route answers in seconds.
        if (($this->config['ollama_role'] ?? 'primary') === 'fallback') $classRank = ['free_quota' => 0, 'self_hosted' => 1] + $classRank;
        $rank = fn($m) => [$classRank[$m['cost_class']] ?? 9, $m['language_match'] ? 0 : 1, -(int)$m['quality'], -(int)$m['priority'], (int)$m['id']];
        if ($only === null) usort($out, fn($a, $b) => $rank($a) <=> $rank($b));
        else usort($out, fn($a, $b) => ($classRank[$a['cost_class']] ?? 9) <=> ($classRank[$b['cost_class']] ?? 9)); // stable within each cost class
        // Do not truncate the catalogue: exhausted or unauthorized entries must not hide valid fallbacks.
        return $out;
    }

    /**
     * @param string $taskRef stable identifier of the work item (idempotency + authorizations)
     * @throws AuthorizationRequired when the only viable routes need a cost decision
     */
    public function run(int $tenant, string $stage, array $context, string $taskRef, string $system, callable $validate, int $maxTokens = 2000, ?array $only = null): array {
        $language = (string)($context['content_language'] ?? $context['language'] ?? '');
        $userContent = json_encode($context, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $cacheKey = hash('sha256', $tenant.'|'.($this->config['ai_execution_policy'] ?? 'auto').'|'.$stage.'|'.$maxTokens.'|'.$system.'|'.$userContent.($only !== null ? '|only:'.implode(',', $only) : ''));
        if (empty($context['no_cache']) && ($hit = $this->cacheGet($cacheKey)) !== null) {
            $this->trace($tenant, $taskRef, $stage, null, 'cache', 0, null, null, 0, true, null);
            return $validate($hit);
        }
        $pendingAuth = null; $rejection = null; $reasons = []; $freeAttempts = 0; $paidAttempts = 0; $ollamaAttempts = 0;
        // A slow local model must not hold a page for minutes: one Ollama attempt in a web request, two in workers.
        $ollamaMax = PHP_SAPI === 'cli' ? 2 : 1;
        foreach ($this->candidates($tenant, $stage, $language, $only) as $m) {
            $free = in_array($m['cost_class'], ['self_hosted','free_quota'], true);
            if ($m['provider'] === 'ollama' && $ollamaAttempts >= $ollamaMax) { $reasons[] = 'attempt_limit'; continue; }
            if (($free && $freeAttempts >= self::MAX_FREE_ATTEMPTS) || (!$free && $paidAttempts >= self::MAX_PAID_ATTEMPTS)) {
                $reasons[] = 'attempt_limit'; continue;
            }
            $estimate = CostEngine::estimate($m, strlen($system) + strlen($userContent), $maxTokens);
            // Never let an incorrectly zero-priced paid model bypass SpendGuard.
            if (!$free && $estimate !== null && $estimate <= 0) $estimate = null;
            $attemptKey = $taskRef.'|'.$m['id'].'|'.substr($cacheKey, 0, 16);
            // Billable routes need the operator's grant first (so a client approval is never
            // consumed by a request the platform cannot pay). Prompt tokens are bounded by bytes
            // (byte-level tokenizers emit at most one token per byte) and output by max_tokens.
            $ticket = null;
            $guard = new SpendGuard($this->db);
            if (($estimate ?? 0) > 0) {
                try {
                    $quote = spend_llm_quote($m, strlen($system) + strlen($userContent) + 64, $maxTokens, (string)($this->config['billing_currency'] ?? studio_setting('billing_currency', 'USD')));
                    $estimate = (int)$quote['max_total']; // reserve the same conservative bound in both ledgers
                    if ($estimate <= 0) throw new SpendQuoteUnavailable('Modelo de pago sin cotización positiva');
                    $ticket = $guard->beginWithQuote($tenant, 'platform', $quote, 'llm:'.$attemptKey.'|'.bin2hex(random_bytes(4)));
                    compute_require_external_authorization((string)$m['provider'], $this->db, $ticket);
                } catch (SpendBlocked | SpendQuoteUnavailable | SpendDoNotResubmit $e) {
                    $reasons[] = 'spend_not_authorized';
                    $this->trace($tenant, $taskRef, $stage, $m, 'blocked', null, null, null, 0, false, 'spend_not_authorized');
                    continue;
                }
            }
            try {
                $reservation = $this->cost->reserve($tenant, $m, $estimate, $taskRef, $attemptKey.'|'.bin2hex(random_bytes(4)));
            } catch (AuthorizationRequired $e) { if ($ticket) $guard->markRejected($ticket, 'Pendiente del cliente'); $pendingAuth ??= $e; $reasons[] = 'authorization'; $this->trace($tenant, $taskRef, $stage, $m, 'needs_auth', null, null, null, 0, false, 'authorization'); continue; }
            catch (CostUnknown | BudgetExceeded | FreeQuotaExhausted $e) { if ($ticket) $guard->markRejected($ticket, 'Presupuesto'); $reasons[] = $e::class; $this->trace($tenant, $taskRef, $stage, $m, 'blocked', null, null, null, 0, false, (new ReflectionClass($e))->getShortName()); continue; }
            try {
                if ($this->callQuota) ($this->callQuota)();
            } catch (Throwable $e) {
                $this->cost->release($reservation['id']);
                if ($ticket) (new SpendGuard($this->db))->markRejected($ticket, 'Cuota local');
                throw $e;
            }

            $payload = ['model' => $m['model'], 'messages' => [
                ['role' => 'system', 'content' => $system],
                // Data minimisation: personal contact data and secrets never leave for a third-party provider.
                ['role' => 'user', 'content' => $m['provider'] === 'ollama' ? $userContent : intelligence_redact($userContent)],
            ], 'max_tokens' => $maxTokens];
            if ($m['provider'] === 'openrouter' && $m['cost_class'] === 'free_quota') $payload['provider'] = ['max_price' => ['prompt' => 0, 'completion' => 0]];
            if ($m['provider'] === 'groq') $payload = groq_chat_payload($m, $payload);
            if ($m['provider'] === 'openai') {
                $payload['max_completion_tokens'] = $maxTokens;
                unset($payload['max_tokens']);
                $payload['store'] = false;
            }

            // Exactly one outbound request per reservation. A failed free request can
            // still consume provider quota, so fail over instead of sending an unmetered retry.
            if ($free) $freeAttempts++; else $paidAttempts++;
            if ($m['provider'] === 'ollama') $ollamaAttempts++;
            $started = hrtime(true);
            try {
                $endpoint = ai_provider(['ai_provider' => $m['provider'], 'api_key' => $this->keyFor($m['provider'], $m['model']), 'model' => $m['model']] + $this->config);
                if ($m['provider'] === 'ollama') {
                    // Native API: explicit thinking control and JSON mode, which the OpenAI-compatible route does not expose.
                    $endpoint['url'] = (string)preg_replace('~/v1/chat/completions$~', '/api/chat', $endpoint['url']);
                    $resp = ($this->transport)($endpoint, ollama_chat_payload($m, $payload));
                    $resp['body'] = ollama_chat_normalize($resp['body'] ?? []);
                } else {
                    $resp = ($this->transport)($endpoint, $payload);
                    // A 429 is refused before inference and is not billed or counted by the provider.
                    // Wait once when the window reopens soon (tokens-per-minute: a worker waits up to a minute, a page 4 s); otherwise fail over.
                    $wait = (int)($resp['status'] ?? 0) === 429 && $free ? rate_limit_wait($resp['headers'] ?? []) : null;
                    if ($wait !== null && $wait <= (PHP_SAPI === 'cli' ? 65.0 : 4.0)) {
                        usleep((int)(max(.2, $wait) * 1e6));
                        $resp = ($this->transport)($endpoint, $payload);
                    }
                    if ((int)($resp['status'] ?? 0) === 429) $this->rateLimitedFor = rate_limit_wait($resp['headers'] ?? []);
                }
                $latency = (int)((hrtime(true) - $started) / 1e6);
                $status = (int)($resp['status'] ?? 0);
                if ($status !== 200) throw new ProviderError($status === 429 ? 'rate_limited' : ($status >= 500 || $status === 0 ? 'unavailable' : 'rejected'), $status);
                $body = $resp['body'] ?? [];
                $raw = trim((string)($body['choices'][0]['message']['content'] ?? ''));
                $raw = (string)preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $raw);
                $out = json_decode($raw, true);
                if (!is_array($out)) throw new ProviderError('invalid_output', 200);
                $out = $validate($out);
                $tin = isset($body['usage']['prompt_tokens']) ? (int)$body['usage']['prompt_tokens'] : null;
                $tout = isset($body['usage']['completion_tokens']) ? (int)$body['usage']['completion_tokens'] : null;
                $actual = ($tin !== null && $tout !== null) ? CostEngine::price($m, $tin, $tout) : null;
                $this->cost->settle($reservation['id'], $actual);
                if ($ticket) { $g = new SpendGuard($this->db); $g->markSubmitted($ticket, 'llm-'.$ticket->id); $g->settle($ticket->id, $actual); }
                $this->health((int)$m['id'], null);
                $this->trace($tenant, $taskRef, $stage, $m, 'ok', $latency, $tin, $tout, $actual ?? $reservation['estimated'], false, null);
                if (empty($context['no_cache'])) $this->cachePut($cacheKey, $tenant, $stage, $out);
                return $out;
            } catch (Throwable $e) {
                $latency = (int)((hrtime(true) - $started) / 1e6);
                $class = $e instanceof ProviderError ? $e->kind : ($e instanceof RuntimeException ? 'invalid_output' : 'error');
                // A request that reached the provider may still be billed: settle at estimate for paid routes, release free ones.
                if ($reservation['estimated'] > 0) $this->cost->settle($reservation['id'], null);
                else $this->cost->release($reservation['id']);
                if ($ticket) {
                    $g = new SpendGuard($this->db);
                    if ($e instanceof ProviderError && in_array($e->kind, ['rejected', 'rate_limited'], true)) $g->markRejected($ticket, 'HTTP '.$e->status);
                    elseif ($e instanceof ProviderError && $e->kind === 'unavailable') $g->markUncertain($ticket->id, 'LLM '.$e->kind.' HTTP '.$e->status);
                    else { $g->markSubmitted($ticket, 'llm-'.$ticket->id); $g->settle($ticket->id, null); }
                }
                if ($class !== 'invalid_output') $this->health((int)$m['id'], $class);
                // The reason (not the generated content) is what an operator needs to tell a model problem from a rule.
                else { if (!$e instanceof ProviderError && !$e instanceof JsonException) $rejection = $e; }
                if ($class === 'invalid_output') error_log('LLM output rejected ('.$m['provider'].'/'.$m['model'].', '.$stage.'): '.mb_substr(preg_replace('/\s+/u', ' ', $e->getMessage()) ?? '', 0, 240));
                $this->trace($tenant, $taskRef, $stage, $m, 'failed', $latency, null, null, 0, false, $class);
                $reasons[] = $class;
            }
        }
        if ($pendingAuth) throw $pendingAuth;
        // Every route answered and the caller's own rule refused the content: return that rule's reason, not a transport error.
        if ($rejection !== null && !array_diff(array_unique($reasons), ['invalid_output', 'attempt_limit'])) {
            // Editorial review carries per-slot reasons its caller repairs; other callers classify by the usual prefix.
            if ($rejection instanceof EditorialRejected) throw $rejection;
            throw new RuntimeException('Ningún proveedor autorizado devolvió un resultado válido (invalid_output: '.mb_substr(preg_replace('/\s+/u', ' ', $rejection->getMessage()) ?? '', 0, 200).')', 0, $rejection);
        }
        throw new RuntimeException('Ningún proveedor autorizado devolvió un resultado válido ('.($reasons ? implode(', ', array_unique($reasons)) : 'sin modelos habilitados para esta tarea').')');
    }

    private function cacheGet(string $key): ?array {
        $s = $this->db->prepare('SELECT response FROM ai_cache WHERE cache_key=? AND expires_at > UTC_TIMESTAMP()');
        $s->execute([$key]);
        $r = $s->fetchColumn();
        if ($r === false) return null;
        $this->db->prepare('UPDATE ai_cache SET hits=hits+1 WHERE cache_key=?')->execute([$key]);
        return json_decode((string)$r, true);
    }

    private function cachePut(string $key, int $tenant, string $stage, array $out): void {
        $this->db->prepare('INSERT INTO ai_cache(cache_key,tenant_id,stage,response,expires_at) VALUES(?,?,?,?,UTC_TIMESTAMP() + INTERVAL '.self::CACHE_TTL_DAYS.' DAY)
            ON DUPLICATE KEY UPDATE response=VALUES(response),expires_at=VALUES(expires_at)')->execute([$key, $tenant, $stage, json_encode($out, JSON_THROW_ON_ERROR)]);
    }

    private function health(int $modelId, ?string $error): void {
        if ($error === null) { $this->db->prepare('INSERT INTO provider_health(model_id,consecutive_failures) VALUES(?,0) ON DUPLICATE KEY UPDATE consecutive_failures=0,open_until=NULL')->execute([$modelId]); return; }
        if ($error === 'rate_limited') {
            // HTTP 429 means this route is unavailable now; do not make every job rediscover it.
            // Keep it closed until the provider says the window reopens (daily ceilings), at least 60 s.
            $seconds = (int)max(60, min(86400, ceil($this->rateLimitedFor ?? 60)));
            $this->rateLimitedFor = null;
            $this->db->prepare('INSERT INTO provider_health(model_id,consecutive_failures,last_error,open_until) VALUES(?,1,?,UTC_TIMESTAMP() + INTERVAL '.$seconds.' SECOND)
                ON DUPLICATE KEY UPDATE consecutive_failures=consecutive_failures+1,last_error=VALUES(last_error),open_until=GREATEST(COALESCE(open_until,UTC_TIMESTAMP()),VALUES(open_until))')->execute([$modelId,$error]);
            return;
        }
        $this->db->prepare('INSERT INTO provider_health(model_id,consecutive_failures,last_error) VALUES(?,1,?)
            ON DUPLICATE KEY UPDATE consecutive_failures=consecutive_failures+1,last_error=VALUES(last_error),
            open_until=IF(consecutive_failures >= ?, UTC_TIMESTAMP() + INTERVAL ? SECOND, open_until)')
            ->execute([$modelId, $error, self::BREAKER_THRESHOLD, self::BREAKER_SECONDS]);
    }

    private function trace(int $tenant, string $ref, string $stage, ?array $m, string $status, ?int $latency, ?int $tin, ?int $tout, int $cost, bool $cache, ?string $error): void {
        $this->db->prepare('INSERT INTO ai_calls(tenant_id,task_ref,stage,model_id,provider,model,cost_class,status,latency_ms,tokens_in,tokens_out,cost_micros,cache_hit,error_class) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([$tenant, substr($ref, 0, 120), $stage, $m['id'] ?? null, $m['provider'] ?? '', $m['model'] ?? '', $m['cost_class'] ?? '', $status, $latency, $tin, $tout, $cost, $cache ? 1 : 0, $error]);
    }

    /** @return array{status:int,body:array} */
    public static function httpTransport(array $p, array $payload): array {
        if (str_ends_with($p['url'], '/api/chat')) return ollama_native_request($p['url'], $p['key'], $payload);
        $ch = curl_init($p['url']);
        $headers = [];
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADERFUNCTION => static function ($c, string $line) use (&$headers): int {
                if (preg_match('/^(retry-after|x-ratelimit-[a-z-]+):\s*(\S{1,40})/i', trim($line), $h)) $headers[strtolower($h[1])] = $h[2];
                return strlen($line);
            },
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer '.$p['key']],
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_THROW_ON_ERROR), CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => str_starts_with($p['url'], 'http://eveliax-ollama:11434/') ? 180 : 45,
            CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP]);
        $raw = curl_exec($ch);
        $status = $raw === false ? 0 : (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        $body = is_string($raw) ? json_decode($raw, true) : null;
        return ['status' => $status, 'body' => is_array($body) ? $body : [], 'headers' => $headers];
    }
}

/**
 * Removes what a creative task never needs from text sent to an external model: e-mail addresses, phone
 * numbers, IBANs and credential-looking tokens (API keys, bearer tokens). Public handles (@name) and URLs stay.
 */
function intelligence_redact(string $text): string {
    $rules = [
        '/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/u' => '[correo]',
        '/\b[A-Z]{2}\d{2}(?:[ ]?[A-Z0-9]{4}){3,7}(?:[ ]?[A-Z0-9]{1,4})?\b/u' => '[IBAN]',
        '/\b(?:sk|gsk|pk|rk|xox[abp]|ghp|gho|glpat|AKIA)[-_A-Za-z0-9]{16,}\b/u' => '[secreto]',
        '/\bBearer\s+[A-Za-z0-9._\-]{16,}/u' => 'Bearer [secreto]',
        '/(?<![\w\/.])(?:\+|00)?\d{1,3}?[ .\-]?(?:\(?\d{2,4}\)?[ .\-]?){2,4}\d{2,4}(?![\w\/])/u' => static fn(array $m) => preg_match_all('/\d/', $m[0]) >= 9 ? '[teléfono]' : $m[0],
    ];
    foreach ($rules as $re => $to) $text = is_callable($to) ? (preg_replace_callback($re, $to, $text) ?? $text) : (preg_replace($re, $to, $text) ?? $text);
    return $text;
}

/** auto | free | self_hosted. Unknown values fail closed to self_hosted. */
function intelligence_policy(array $config): string {
    $p = $config['ai_execution_policy'] ?? 'auto';
    return in_array($p, ['auto', 'free', 'self_hosted'], true) ? $p : 'self_hosted';
}

/**
 * Groq OpenAI-compatible request: JSON mode when the task asks for JSON, and low reasoning effort on
 * GPT-OSS so hidden reasoning does not consume the free tokens-per-minute window.
 */
function groq_chat_payload(array $m, array $payload): array {
    $text = implode("\n", array_map(static fn($x) => (string)($x['content'] ?? ''), $payload['messages']));
    if (stripos($text, 'json') !== false) $payload['response_format'] = ['type' => 'json_object'];
    if (str_starts_with((string)$m['model'], 'openai/gpt-oss')) {
        $inf = is_string($m['inference'] ?? null) ? (json_decode($m['inference'], true) ?: []) : [];
        $payload['reasoning_effort'] = in_array($inf['reasoning_effort'] ?? null, ['low', 'medium', 'high'], true) ? $inf['reasoning_effort'] : 'low';
    }
    return $payload;
}

/** Seconds until a rate-limited route reopens, from Retry-After or Groq/OpenAI-style reset headers ("1m2.5s", "850ms"). */
function rate_limit_wait(array $headers): ?float {
    $h = array_change_key_case($headers, CASE_LOWER);
    if (isset($h['retry-after']) && is_numeric($h['retry-after'])) return max(0.0, (float)$h['retry-after']);
    $dur = static function (string $v): ?float {
        if (!preg_match('/^(?:(\d+)h)?(?:(\d+)m(?!s))?(?:(\d+(?:\.\d+)?)s)?(?:(\d+)ms)?$/D', $v, $x) || $v === '') return null;
        return (float)($x[1] ?? 0) * 3600 + (float)($x[2] ?? 0) * 60 + (float)($x[3] ?? 0) + (float)($x[4] ?? 0) / 1000;
    };
    $exhausted = static fn(string $k) => isset($h['x-ratelimit-remaining-'.$k]) && (int)$h['x-ratelimit-remaining-'.$k] <= 0;
    $waits = [];
    foreach (['requests', 'tokens'] as $k) if ($exhausted($k) && isset($h['x-ratelimit-reset-'.$k]) && ($d = $dur($h['x-ratelimit-reset-'.$k])) !== null) $waits[] = $d;
    return $waits ? max($waits) : null;
}

final class ProviderError extends RuntimeException {
    public function __construct(public readonly string $kind, public readonly int $status) { parent::__construct('Provider error: '.$kind); }
}

/**
 * Native Ollama /api/chat request. Request-time inference options live in ai_models.inference
 * (think: false|true|low|medium|high; keep_alive); sampling parameters of custom models are
 * already baked into their Modelfile and are not overridden here.
 */
function ollama_chat_payload(array $m, array $payload): array {
    $inf = is_string($m['inference'] ?? null) ? (json_decode($m['inference'], true) ?: []) : [];
    $think = $inf['think'] ?? false;
    if (!in_array($think, [false, true, 'low', 'medium', 'high'], true)) $think = false;
    $messages = $payload['messages'];
    // A system message in the request replaces the Modelfile SYSTEM in Ollama: keep the custom
    // model's own instructions first and append the task instructions after them.
    if (is_string($inf['system'] ?? null) && $inf['system'] !== '' && ($messages[0]['role'] ?? '') === 'system') {
        $messages[0]['content'] = $inf['system']."\n\n---\nInstrucciones de esta tarea:\n".$messages[0]['content'];
    }
    return ['model' => $payload['model'], 'messages' => $messages, 'stream' => false, 'format' => 'json', 'think' => $think,
        'options' => ['num_predict' => (int)$payload['max_tokens']] + (empty($m['custom_version_id']) ? ['num_ctx' => max(2048,min(8192,(int)($inf['num_ctx']??4096)))] : []), 'keep_alive' => is_string($inf['keep_alive'] ?? null) && preg_match('/^\d{1,4}[smh]$/D', $inf['keep_alive']) ? $inf['keep_alive'] : OLLAMA_DEFAULT_KEEP_ALIVE];
}

/** Maps a native Ollama chat response to the OpenAI-like shape the engine parses. */
function ollama_chat_normalize(array $b): array {
    if (isset($b['choices'])) return $b;
    return ['choices' => [['message' => ['content' => (string)($b['message']['content'] ?? '')]]],
        'usage' => isset($b['prompt_eval_count'], $b['eval_count']) ? ['prompt_tokens' => (int)$b['prompt_eval_count'], 'completion_tokens' => (int)$b['eval_count']] : [],
        'thinking' => isset($b['message']['thinking']) ? mb_substr((string)$b['message']['thinking'], 0, 4000) : null];
}

/** Builds the engine for a tenant from config, wiring the legacy monthly call quota. */
function intelligence_engine(PDO $db, int $tenant, array $config): IntelligenceEngine {
    $config = config_with_service_keys($db, $config);
    return new IntelligenceEngine($db, new CostEngine($db), $config, null,
        ($config['monthly_api_calls'] ?? 0) > 0 ? fn() => reserve_call($db, $tenant, $config) : null);
}
