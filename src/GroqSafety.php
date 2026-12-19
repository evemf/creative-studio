<?php
declare(strict_types=1);

/** Confirmation is made by the operator after checking the exact account has no billing access.
 * Rate-limit headers describe quota, not the billing plan. Do not send even a probe to an unconfirmed key.
 */
function groq_free_key_confirmed(array $config, string $key): bool {
    $expected = strtolower(trim((string)($config['groq_free_key_sha256'] ?? '')));
    return $key !== '' && preg_match('/^[0-9a-f]{64}$/D', $expected) === 1
        && hash_equals($expected, hash('sha256', $key));
}

function groq_free_key_marker(string $key): string {
    return 'key-id:'.substr(hash('sha256', $key), 0, 16);
}

/** Deployed environments require the verified key even for previously manually attested Groq routes.
 * Automatically generated quota evidence is bound to the exact key in every environment.
 */
function groq_free_route_allowed(array $config, array $model, string $key): bool {
    $evidence = (string)($model['billing_evidence'] ?? '');
    $automatic = str_starts_with($evidence, 'Groq aplica límites del plan gratuito');
    if ((array_key_exists('groq_free_key_sha256', $config) || $automatic) && !groq_free_key_confirmed($config, $key)) return false;
    return !$automatic || str_contains($evidence, groq_free_key_marker($key));
}
