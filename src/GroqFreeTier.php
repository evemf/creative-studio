<?php
declare(strict_types=1);
require_once __DIR__.'/Services.php';
require_once __DIR__.'/GroqSafety.php';

/**
 * Groq as the free text engine, never as a billable one.
 *
 * A free_quota route is blocked until its billing protection is attested (SpendGuard). Instead of a manual
 * claim, the quota evidence is derived from rate-limit headers, but only after explicit operator confirmation
 * of the exact key/account. A minimal request may otherwise be billable. Free-plan keys carry small limits (e.g. 8K tokens/min, 100–1K requests/day for
 * GPT-OSS 120B); Developer (billable) keys carry limits one or two orders of magnitude higher. The probe runs
 * at most once a day; when the limits stop looking like the free plan, the attestation is revoked and the
 * route is blocked again (fail closed). The daily request ceiling follows the provider's own figure.
 */
const GROQ_PRIMARY_MODEL = 'openai/gpt-oss-120b';
const GROQ_FREE_MAX_TPM = 30000;
const GROQ_FREE_MAX_RPD = 14400;

/** @return array{requests:?int,tokens:?int,retry_after:?float} */
function groq_rate_limits(array $headers): array {
    $h = array_change_key_case($headers, CASE_LOWER);
    $int = static fn(string $k): ?int => isset($h[$k]) && preg_match('/^\d+$/D', trim((string)$h[$k])) ? (int)trim((string)$h[$k]) : null;
    $retry = isset($h['retry-after']) && is_numeric(trim((string)$h['retry-after'])) ? (float)trim((string)$h['retry-after']) : null;
    return ['requests' => $int('x-ratelimit-limit-requests'), 'tokens' => $int('x-ratelimit-limit-tokens'), 'retry_after' => $retry];
}

/** Free-plan evidence only when both ceilings are present and small. Missing headers are not evidence. */
function groq_limits_are_free(array $limits): bool {
    return $limits['requests'] !== null && $limits['tokens'] !== null && $limits['requests'] > 0 && $limits['tokens'] > 0
        && $limits['requests'] <= GROQ_FREE_MAX_RPD && $limits['tokens'] <= GROQ_FREE_MAX_TPM;
}

/** Minimal JSON request: a few tokens of the free daily allowance once a day. */
function groq_probe_http(string $key): array {
    $headers = [];
    $ch = curl_init('https://api.groq.com/openai/v1/chat/completions');
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 20,
        CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer '.$key],
        CURLOPT_POSTFIELDS => json_encode(['model' => GROQ_PRIMARY_MODEL, 'messages' => [['role' => 'user', 'content' => 'Return the JSON object {"ok":true}']],
            'max_tokens' => 32, 'response_format' => ['type' => 'json_object'], 'reasoning_effort' => 'low'], JSON_THROW_ON_ERROR),
        CURLOPT_HEADERFUNCTION => static function ($c, string $line) use (&$headers): int { if (str_contains($line, ':')) { [$k, $v] = explode(':', $line, 2); $headers[strtolower(trim($k))] = trim($v); } return strlen($line); }]);
    $raw = curl_exec($ch);
    $status = $raw === false ? 0 : (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    return ['status' => $status, 'headers' => $headers];
}

/**
 * Probe and record. Returns state: free | not_free | no_key | unconfirmed | unavailable | skipped.
 * Only rows of provider groq with cost_class free_quota are touched; nothing else is enabled here.
 */
function groq_free_tier_refresh(PDO $db, array $config, bool $force = false, ?callable $http = null): array {
    $rows = $db->query("SELECT id,verified_at,billing_attestation,billing_evidence FROM ai_models WHERE provider='groq' AND cost_class='free_quota' AND enabled=1 AND kind='llm' AND model='openai/gpt-oss-120b' AND owner_tenant_id IS NULL")->fetchAll(PDO::FETCH_ASSOC);
    if (!$rows) return ['state' => 'skipped'];
    $key = (string)(config_with_service_keys($db, $config)['provider_keys']['groq'] ?? ($config['provider_keys']['groq'] ?? ''));
    if ($key === '' || preg_match('/[\r\n]/', $key)) return ['state' => 'no_key'];
    if (!groq_free_key_confirmed($config, $key)) {
        $ids = implode(',', array_map(static fn($r) => (int)$r['id'], $rows));
        $note = 'Groq: clave pendiente de confirmación del plan gratuito';
        $db->prepare("UPDATE ai_models SET billing_attestation=NULL,billing_attested_at=NULL,billing_evidence=? WHERE id IN ($ids) AND (billing_attestation IS NOT NULL OR COALESCE(billing_evidence,'')<>?)")->execute([$note,$note]);
        return ['state' => 'unconfirmed'];
    }
    // verified_at is a DATE: a judged route is re-probed once per UTC day. A route never judged by this probe
    // (e.g. verified_at set by hand) is probed now; one left pending by an unreachable provider, after an hour.
    if (!$force) {
        $due = false;
        foreach ($rows as $r) {
            $ev = (string)($r['billing_evidence'] ?? '');
            if (str_starts_with($ev, 'Groq aplica límites del plan gratuito') && !str_contains($ev, groq_free_key_marker($key))) {
                // A failed probe after rotation must not preserve old evidence or retry every tick.
                $db->prepare('UPDATE ai_models SET billing_attestation=NULL,billing_attested_at=NULL,billing_evidence=NULL WHERE id=?')->execute([(int)$r['id']]);
                $due = true; continue;
            }
            if ($ev === 'Groq: clave pendiente de confirmación del plan gratuito') { $due = true; continue; }
            if (preg_match('/^Groq: comprobación del plan pendiente \((\d{4}-\d\d-\d\d \d\d:\d\d) UTC\)/u', $ev, $m)) $due = $due || strtotime($m[1].' UTC') < time() - 3600;
            elseif (empty($r['billing_attestation']) && !str_starts_with($ev, 'Groq:')) $due = true;
            else $due = $due || (string)($r['verified_at'] ?? '') < gmdate('Y-m-d');
        }
        if (!$due) return ['state' => 'skipped'];
    }
    try { $r = ($http ?? 'groq_probe_http')($key); } catch (Throwable) { $r = ['status' => 0, 'headers' => []]; }
    $limits = groq_rate_limits((array)($r['headers'] ?? []));
    $ids = implode(',', array_map(static fn($r) => (int)$r['id'], $rows));
    // Only an answered request (200, or 429 which carries the same limit headers) is evidence about the plan.
    if (!in_array((int)$r['status'], [200, 429], true)) {
        // No evidence either way: keep a previous attestation until it expires (SpendGuard caps its age).
        $db->prepare("UPDATE ai_models SET billing_evidence=IF(billing_attestation IS NULL,?,billing_evidence) WHERE id IN ($ids)")
            ->execute(['Groq: comprobación del plan pendiente ('.gmdate('Y-m-d H:i').' UTC)']);
        return ['state' => 'unavailable', 'status' => (int)$r['status']];
    }
    if (!groq_limits_are_free($limits)) {
        $db->exec("UPDATE ai_models SET billing_attestation=NULL,billing_attested_at=NULL,billing_evidence='Groq: límites que no corresponden al plan gratuito; ruta bloqueada',verified_at=UTC_DATE() WHERE id IN ($ids)");
        error_log('Groq free tier not confirmed: route blocked');
        return ['state' => 'not_free', 'limits' => $limits];
    }
    $evidence = sprintf('Groq aplica límites del plan gratuito a esta clave (%d peticiones/día, %d tokens/min), comprobado %s UTC', $limits['requests'], $limits['tokens'], gmdate('Y-m-d H:i')).' · '.groq_free_key_marker($key);
    $db->prepare("UPDATE ai_models SET billing_attestation='provider_hard_limit',billing_attested_at=UTC_DATE(),billing_evidence=?,daily_request_limit=?,verified_at=UTC_DATE() WHERE id IN ($ids)")
        ->execute([$evidence, $limits['requests']]);
    return ['state' => 'free', 'limits' => $limits];
}
