<?php
declare(strict_types=1);
require_once __DIR__.'/SpendGuard.php';

// A local URL is not evidence of free compute: it may be a tunnel.
function compute_zero_charge_route(array $route): bool {
    return ($route['billing_mode'] ?? null) === 'owned_hardware'
        && ($route['no_external_billing_confirmed'] ?? false) === true
        && (
            (preg_match('~^http://(?:localhost|127\.0\.0\.1)(?::[0-9]{1,5})?$~D', $route['url'] ?? '') === 1 && empty($route['gateway_token']))
            || (($route['remote_authorized'] ?? false) === true
                && ($route['remote_owned_confirmed'] ?? false) === true
                && preg_match('~^https://[a-zA-Z0-9.-]+(?::[0-9]{1,5})?$~D', $route['url'] ?? '') === 1
                && is_string($route['gateway_token'] ?? null)
                && preg_match('/^[A-Za-z0-9._~-]{32,256}$/D', $route['gateway_token']) === 1)
        );
}

function compute_require_zero_charge(array $route): void {
    if (!compute_zero_charge_route($route)) {
        throw new RuntimeException('Generación bloqueada: coste externo no verificable. Se requiere hardware propio sin facturación externa o una autorización de gasto.');
    }
}

/**
 * Gate in front of every billable HTTP request. Without a live SpendGuard ticket
 * for this provider the request does not leave: the preventive block stays in
 * force for any code path that was not migrated to SpendGuard.
 */
function compute_require_external_authorization(string $provider, ?PDO $db = null, ?SpendTicket $ticket = null): void {
    if ($db === null || $ticket === null) {
        throw new RuntimeException($provider.' bloqueado: falta autorización económica y límite verificable.');
    }
    (new SpendGuard($db))->assertLive($ticket, strtolower($provider));
}

// The fixed Coolify deployment reaches its own Ollama via an explicitly
// trusted private Docker service, not a localhost tunnel or arbitrary URL.
// This exception is limited to Ollama; it cannot authorize paid media routes.
function studio_ollama_private_service(array $config): bool {
    return ($config['ollama_private_docker_confirmed'] ?? false) === true
        && ($config['ollama_owned_hardware_confirmed'] ?? false) === true
        && ($config['ollama_url'] ?? '') === 'http://eveliax-ollama:11434'
        && empty($config['ollama_gateway_token']);
}

/** A zero price label alone is insufficient for an arbitrary remote endpoint. */
function studio_free_model_allowed(array $model, array $config): bool {
    $class = $model['cost_class'] ?? '';
    if ($class === 'free_quota') {
        if (in_array(($model['provider'] ?? ''), ['ollama','openai'], true)) return false;
        if (($model['provider'] ?? '') === 'openrouter' && !str_ends_with((string)($model['model'] ?? ''), ':free') && ($model['model'] ?? '') !== 'openrouter/free') return false;
        return spend_free_quota_allowed($model);
    }
    return $class === 'self_hosted' && ($model['provider'] ?? '') === 'ollama' && (studio_ollama_private_service($config) || compute_zero_charge_route([
        'url'=>$config['ollama_url'] ?? '', 'billing_mode'=>'owned_hardware',
        'no_external_billing_confirmed'=>$config['ollama_owned_hardware_confirmed'] ?? false,
        'remote_authorized'=>$config['ollama_remote_authorized'] ?? false,
        'remote_owned_confirmed'=>$config['ollama_remote_owned_confirmed'] ?? false,
        'gateway_token'=>$config['ollama_gateway_token'] ?? '',
    ]));
}
