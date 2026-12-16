<?php
declare(strict_types=1);
// Add lightweight alternatives without modifying the existing catalogue entries.
// Existing operator choices are never overwritten. The runtime still checks
// the private Ollama confirmation before allowing any inference.
return static function (PDO $db): void {
    require_once __DIR__.'/../src/ComputeSafety.php';
    $c = studio_config();
    $enabled = studio_ollama_private_service($c) ? 1 : 0;
    $s = $db->prepare("INSERT IGNORE INTO ai_models(provider, model, label, cost_class, input_micros_per_mtok, output_micros_per_mtok, commercial_use, license, data_policy, languages, quality, priority, enabled, verified_at, notes) VALUES('ollama',?,?, 'self_hosted',0,0,'yes','Apache-2.0','Inferencia en servidor propio, sin API externa',?, ?, ?, ?, '2026-12-16', ?)");
    $s->execute(['qwen3.5:2b','Qwen 3.5 2B · alternativa local','["es","ca","en"]',3,75,$enabled,'Fallback local; aceptación técnica obligatoria en despliegues. https://huggingface.co/Qwen/Qwen3.5-2B']);
    $s->execute(['qwen3.5:0.8b','Qwen 3.5 0.8B · alternativa mínima','["es","ca","en"]',2,65,$enabled,'Fallback de baja capacidad; validar cada salida. https://huggingface.co/Qwen/Qwen3.5-0.8B']);
};
