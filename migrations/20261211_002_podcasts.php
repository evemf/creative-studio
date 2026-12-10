<?php
declare(strict_types=1);
// Grounded two-voice podcasts: script from the tenant's knowledge (cited), synthesis with own Piper voices.
return static function (PDO $db): void {
    $db->exec("CREATE TABLE IF NOT EXISTS podcasts (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        tenant_id BIGINT NOT NULL,
        brand_id BIGINT NULL,
        user_id BIGINT NOT NULL,
        topic VARCHAR(600) NOT NULL,
        language CHAR(2) NOT NULL,
        minutes TINYINT NOT NULL,
        voices JSON NOT NULL,
        grounded BOOLEAN NOT NULL DEFAULT TRUE,
        status VARCHAR(16) NOT NULL DEFAULT 'queued',
        script JSON NULL,
        sources JSON NULL,
        transcript JSON NULL,
        resource_id BIGINT NULL,
        duration_seconds DECIMAL(8,2) NULL,
        error VARCHAR(300) NULL,
        attempts INT NOT NULL DEFAULT 0,
        idempotency_key VARCHAR(120) NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_podcast_idem (tenant_id, idempotency_key),
        INDEX idx_podcast_status (status, updated_at),
        INDEX idx_podcast_scope (tenant_id, brand_id, id)) DEFAULT CHARSET=utf8mb4");
};
