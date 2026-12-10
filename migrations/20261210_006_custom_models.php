<?php
declare(strict_types=1);
// Custom models on the private Ollama service: an editable definition, immutable
// versions (each one an Ollama model built from a Modelfile) and ownership of
// the resulting ai_models rows, so a tenant's model is never offered to another tenant.
return static function (PDO $db): void {
    $db->exec("CREATE TABLE IF NOT EXISTS custom_models (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        tenant_id BIGINT NOT NULL DEFAULT 0,
        slug VARCHAR(40) NOT NULL,
        name VARCHAR(120) NOT NULL,
        specialization VARCHAR(300) NOT NULL DEFAULT '',
        method VARCHAR(16) NOT NULL DEFAULT 'instructions',
        base_model VARCHAR(120) NOT NULL,
        system_prompt TEXT NOT NULL,
        parameters JSON NOT NULL,
        think VARCHAR(8) NOT NULL DEFAULT 'off',
        adapter_ref VARCHAR(200) NULL,
        eval_cases JSON NULL,
        status VARCHAR(12) NOT NULL DEFAULT 'draft',
        active_version_id BIGINT NULL,
        created_by BIGINT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_custom_slug (tenant_id, slug),
        INDEX idx_custom_status (tenant_id, status))");
    $db->exec("CREATE TABLE IF NOT EXISTS custom_model_versions (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        custom_model_id BIGINT NOT NULL,
        tenant_id BIGINT NOT NULL DEFAULT 0,
        version INT NOT NULL,
        ollama_name VARCHAR(160) NOT NULL,
        modelfile TEXT NOT NULL,
        config_sha256 CHAR(64) NOT NULL,
        base_digest VARCHAR(80) NULL,
        status VARCHAR(12) NOT NULL DEFAULT 'building',
        error VARCHAR(300) NULL,
        ai_model_id BIGINT NULL,
        built_by BIGINT NOT NULL,
        built_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        retired_at DATETIME NULL,
        UNIQUE KEY uq_custom_version (custom_model_id, version),
        UNIQUE KEY uq_custom_ollama (ollama_name),
        INDEX idx_custom_version_tenant (tenant_id, custom_model_id))");
    // NULL owner = platform-wide model. Request-time options (thinking) that a Modelfile cannot hold.
    if (!db_column_exists($db, 'ai_models', 'owner_tenant_id')) $db->exec('ALTER TABLE ai_models ADD COLUMN owner_tenant_id BIGINT NULL');
    if (!db_column_exists($db, 'ai_models', 'inference')) $db->exec('ALTER TABLE ai_models ADD COLUMN inference JSON NULL');
    if (!db_column_exists($db, 'ai_models', 'custom_version_id')) $db->exec('ALTER TABLE ai_models ADD COLUMN custom_version_id BIGINT NULL');
    if (!db_column_exists($db, 'ai_models', 'kind')) $db->exec("ALTER TABLE ai_models ADD COLUMN kind VARCHAR(10) NOT NULL DEFAULT 'llm'");
};
