<?php
declare(strict_types=1);
// Personal Catalan voice: per-take quality, registers, custom texts, versioned
// voice models with the exact corpus they depend on, and a pronunciation lexicon.
return static function(PDO $db): void {
    db_add_column($db, 'voice_samples', 'register', "VARCHAR(16) NOT NULL DEFAULT 'conversa'");
    db_add_column($db, 'voice_samples', 'prompt_index', 'SMALLINT NULL');
    db_add_column($db, 'voice_samples', 'duration_ms', 'INT NOT NULL DEFAULT 0');
    db_add_column($db, 'voice_samples', 'sha256', 'CHAR(64) NULL');
    db_add_column($db, 'voice_samples', 'metrics', 'JSON NULL');
    db_add_column($db, 'voice_samples', 'updated_at', 'TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP');
    // A voice model version: either an approved reference (zero-shot cloning) or
    // weights produced by a real fine-tuning run. corpus = sample ids + sha256 used.
    $db->exec("CREATE TABLE IF NOT EXISTS voice_models(
        id INT AUTO_INCREMENT PRIMARY KEY,
        tenant_id BIGINT NOT NULL,
        brand_id BIGINT NOT NULL,
        kind VARCHAR(12) NOT NULL,
        status VARCHAR(12) NOT NULL,
        label VARCHAR(120) NOT NULL,
        base_model VARCHAR(120) NOT NULL,
        reference_sample_id BIGINT NULL,
        corpus JSON NOT NULL,
        params JSON NULL,
        metrics JSON NULL,
        artifact VARCHAR(200) NULL,
        artifact_sha256 CHAR(64) NULL,
        spend_operation_id BIGINT NULL,
        notes TEXT NULL,
        created_by BIGINT NOT NULL,
        created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
        activated_at DATETIME NULL,
        retired_at DATETIME NULL,
        retired_reason VARCHAR(300) NULL,
        KEY owner (tenant_id, brand_id, status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->exec("CREATE TABLE IF NOT EXISTS voice_lexicon(
        id INT AUTO_INCREMENT PRIMARY KEY,
        tenant_id BIGINT NOT NULL,
        brand_id BIGINT NOT NULL,
        term VARCHAR(120) NOT NULL,
        spoken VARCHAR(300) NOT NULL,
        kind VARCHAR(16) NOT NULL DEFAULT 'word',
        created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY term (tenant_id, brand_id, term)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Owner-selected settings of the personal voice (active model, tenant conditions).
    $db->exec("CREATE TABLE IF NOT EXISTS voice_owner_settings(
        k VARCHAR(60) PRIMARY KEY,
        v TEXT NOT NULL,
        updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
};
