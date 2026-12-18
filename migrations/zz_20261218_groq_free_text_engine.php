<?php
declare(strict_types=1);
// Owner decision 2026-12-18: Groq GPT-OSS 120B is the primary text engine, on the Free plan only.
// Enabling the row does not make it usable: SpendGuard still blocks it until the worker verifies, from
// the provider's own rate-limit headers, that the key is on the free plan (src/GroqFreeTier.php), and
// revokes it if those limits ever stop matching the free plan. Ollama stays enabled as the fallback.
return static function(PDO $db): void {
    $db->exec("INSERT IGNORE INTO ai_models(provider,model,label,cost_class,daily_request_limit,commercial_use,license,data_policy,languages,quality,priority,enabled,notes)
        VALUES('groq','openai/gpt-oss-120b','GPT-OSS 120B (Groq, gratuito)','free_quota',100,'yes','Apache-2.0 (modelo)',
        'Groq: el plan Free no factura sin método de pago; revisar acuerdo de servicio.','[\"es\",\"en\",\"ca\"]',4,20,0,
        'Plan Free de Groq. No añadir tarjeta a la cuenta usada para el modo gratuito.')");
    $db->exec("UPDATE ai_models SET enabled=1,inference=COALESCE(inference,'{\"reasoning_effort\":\"low\"}')
        WHERE provider='groq' AND model='openai/gpt-oss-120b' AND cost_class='free_quota' AND kind='llm' AND owner_tenant_id IS NULL");
};
