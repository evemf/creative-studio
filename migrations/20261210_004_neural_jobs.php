<?php
declare(strict_types=1);
// Paid neural generation on RunPod Serverless (gpu-workers/comfyui), gated like audio_jobs.
return static function (PDO $db): void {
    $db->exec("CREATE TABLE IF NOT EXISTS neural_jobs (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        tenant_id BIGINT NOT NULL,
        brand_id BIGINT NOT NULL,
        user_id BIGINT NOT NULL,
        idem_key CHAR(40) NOT NULL,
        kind VARCHAR(10) NOT NULL,
        workflow VARCHAR(30) NOT NULL,
        preset VARCHAR(12) NOT NULL,
        prompt VARCHAR(2000) NOT NULL,
        reference_resource_id BIGINT NULL,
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
        UNIQUE KEY uq_neural_idem (tenant_id, idem_key),
        INDEX idx_neural_status (status, id),
        INDEX idx_neural_scope (tenant_id, brand_id))");
    if (!db_column_exists($db, 'production_items', 'neural_job_id')) $db->exec('ALTER TABLE production_items ADD COLUMN neural_job_id BIGINT NULL');
};
