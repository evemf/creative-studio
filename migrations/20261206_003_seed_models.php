<?php
declare(strict_types=1);
// Imports the routes already declared in config.php into the catalog, keeping
// their current authorization. Only routes the operator attested as free
// (free=true) become 'free_quota'; everything else is 'unknown' and therefore
// blocked until the super-admin classifies it. Keys stay in config.php.
return function (PDO $db): void {
    $file = function_exists('studio_config_path') ? studio_config_path() : dirname(__DIR__).'/config.php';
    $c = is_file($file) ? require $file : [];
    $routes = $c['ai_routes'] ?? [];
    if (!$routes && !empty($c['model'])) {
        $routes = [['ai_provider' => $c['ai_provider'] ?? 'groq', 'model' => $c['model'], 'free' => (bool)($c['legacy_free_confirmed'] ?? false), 'enabled' => (bool)($c['legacy_free_confirmed'] ?? false)]];
    }
    $s = $db->prepare('INSERT IGNORE INTO ai_models(provider,model,label,cost_class,enabled,priority,stages,notes) VALUES(?,?,?,?,?,?,?,?)');
    foreach ($routes as $r) {
        if (!is_array($r) || trim((string)($r['model'] ?? '')) === '') continue;
        $free = (bool)($r['free'] ?? false);
        $s->execute([
            (string)($r['ai_provider'] ?? 'groq'), (string)$r['model'], (string)$r['model'],
            $free ? 'free_quota' : 'unknown', $free && ($r['enabled'] ?? false) ? 1 : 0, (int)($r['priority'] ?? 0),
            !empty($r['stages']) ? json_encode(array_values($r['stages'])) : null,
            $free ? 'Importado de config.php: gratuidad declarada por la operadora, no garantizada por el proveedor.' : 'Importado de config.php: coste sin clasificar.',
        ]);
    }
};
