<?php
declare(strict_types=1);
// Seed the two local chat models already provisioned on the fixed-price server.
// Existing operator choices are never overwritten. The runtime still checks
// the private Ollama confirmation before allowing any inference.
return static function (PDO $db): void {
    require_once __DIR__.'/../src/ComputeSafety.php';
    $c = studio_config();
    $enabled = studio_ollama_private_service($c) ? 1 : 0;
    $s = $db->prepare("INSERT IGNORE INTO ai_models(provider, model, label, cost_class, input_micros_per_mtok, output_micros_per_mtok, commercial_use, license, data_policy, languages, quality, priority, enabled, verified_at, notes) VALUES('ollama',?,?, 'self_hosted',0,0,'yes','Apache-2.0','Inferencia en servidor propio, sin API externa',?, ?, ?, ?, '2026-12-10', ?)");
    $s->execute(['qwen3.5:9b','Qwen 3.5 9B · servidor propio','["es","ca","en"]',4,90,$enabled,'Modelo principal local. https://huggingface.co/Qwen/Qwen3.5-9B']);
    $s->execute(['qwen3.5:4b','Qwen 3.5 4B · servidor propio','["es","ca","en"]',3,80,$enabled,'Alternativa local más ligera. https://huggingface.co/Qwen/Qwen3.5-4B']);
};
