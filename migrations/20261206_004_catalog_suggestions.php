<?php
declare(strict_types=1);
// Suggested starting catalog, ALL DISABLED. The super-admin must verify current
// limits, licence and data terms in the provider console, set verified_at and
// only then enable. Facts checked 2026-12-06 from provider documentation.
return function (PDO $db): void {
    $s = $db->prepare('INSERT IGNORE INTO ai_models(provider,model,label,cost_class,daily_request_limit,commercial_use,license,data_policy,languages,quality,priority,enabled,notes) VALUES(?,?,?,?,?,?,?,?,?,?,?,0,?)');
    $rows = [
        ['groq', 'openai/gpt-oss-120b', 'GPT-OSS 120B (Groq, gratuito)', 'free_quota', 1000, 'yes', 'Apache-2.0 (modelo)', 'Groq: el plan Free no factura sin método de pago; revisar acuerdo de servicio.', '["es","en","ca"]', 4, 20,
            'Plan Free de Groq: límites por organización y por modelo (referencia publicada: 30 RPM, 1.000 RPD, 200K tokens/día). No añadir tarjeta a la cuenta usada para el modo gratuito.'],
        ['groq', 'openai/gpt-oss-20b', 'GPT-OSS 20B (Groq, gratuito)', 'free_quota', 1000, 'yes', 'Apache-2.0 (modelo)', 'Igual que GPT-OSS 120B en Groq.', '["es","en"]', 3, 15,
            'Comprobar el límite diario real en console.groq.com/settings/limits.'],
        ['openrouter', 'openrouter/free', 'Router de modelos gratuitos (OpenRouter)', 'free_quota', 50, 'unknown', 'Varía según el modelo servido', 'Los proveedores de modelos :free pueden registrar prompts: no usar con datos sensibles.', null, 2, 5,
            'Límite de cuenta (no por modelo): 20/min y 50/día; 1.000/día tras comprar al menos 10 créditos. Los intentos fallidos cuentan. Saldo negativo bloquea los gratuitos.'],
    ];
    foreach ($rows as $r) $s->execute($r);
};
