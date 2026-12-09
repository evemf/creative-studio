<?php
declare(strict_types=1);
// Direct production from the conversational assistant: orders, deliverables and
// the neural sound-design queue (RunPod, SpendGuard-gated).
return static function (PDO $db): void {
    $db->exec("CREATE TABLE IF NOT EXISTS audio_jobs (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        tenant_id BIGINT NOT NULL,
        brand_id BIGINT NOT NULL,
        user_id BIGINT NOT NULL,
        idem_key CHAR(40) NOT NULL,
        engine VARCHAR(12) NOT NULL,
        prompt VARCHAR(600) NOT NULL,
        lyrics TEXT NULL,
        seconds DECIMAL(6,2) NOT NULL,
        seed INT NOT NULL,
        model_id BIGINT NULL,
        payer VARCHAR(10) NOT NULL DEFAULT 'client',
        status VARCHAR(16) NOT NULL DEFAULT 'queued',
        attempts INT NOT NULL DEFAULT 0,
        remote_id VARCHAR(120) NULL,
        reservation_id BIGINT NULL,
        spend_operation_id BIGINT NULL,
        estimated_micros BIGINT NULL,
        cost_micros BIGINT NULL,
        result_resource_id BIGINT NULL,
        error VARCHAR(300) NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_audio_idem (tenant_id, idem_key),
        INDEX idx_audio_status (status, id),
        INDEX idx_audio_scope (tenant_id, brand_id))");

    $db->exec("CREATE TABLE IF NOT EXISTS production_orders (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        tenant_id BIGINT NOT NULL,
        brand_id BIGINT NOT NULL,
        user_id BIGINT NOT NULL,
        request TEXT NOT NULL,
        language CHAR(2) NOT NULL,
        plan JSON NOT NULL,
        status VARCHAR(16) NOT NULL DEFAULT 'planned',
        error VARCHAR(300) NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_order_status (status, updated_at),
        INDEX idx_order_scope (tenant_id, brand_id, id))");

    $db->exec("CREATE TABLE IF NOT EXISTS production_items (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        order_id BIGINT NOT NULL,
        tenant_id BIGINT NOT NULL,
        brand_id BIGINT NOT NULL,
        position INT NOT NULL,
        kind VARCHAR(20) NOT NULL,
        spec JSON NOT NULL,
        status VARCHAR(16) NOT NULL DEFAULT 'pending',
        image_job_id BIGINT NULL,
        audio_job_id BIGINT NULL,
        video_job_id BIGINT NULL,
        source_resource_id BIGINT NULL,
        result_resource_id BIGINT NULL,
        result_sha256 CHAR(64) NULL,
        qa JSON NULL,
        publication_id BIGINT NULL,
        error VARCHAR(300) NULL,
        attempts INT NOT NULL DEFAULT 0,
        lease_until DATETIME NULL,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_item_position (order_id, position),
        INDEX idx_item_status (status, updated_at),
        INDEX idx_item_scope (tenant_id, order_id))");
};
