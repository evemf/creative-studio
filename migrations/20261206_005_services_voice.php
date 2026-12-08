<?php
declare(strict_types=1);
// Services panel (encrypted credentials), GPU endpoints in the same catalog as
// AI models, and Voice Studio (consented voice profiles + synthesis jobs).
return function (PDO $db): void {
    db_add_column($db, 'ai_models', 'kind', "VARCHAR(10) NOT NULL DEFAULT 'llm'");
    db_add_column($db, 'ai_models', 'capability', "VARCHAR(30) NOT NULL DEFAULT 'text'");
    db_add_column($db, 'ai_models', 'endpoint_ref', 'VARCHAR(120) NULL');
    db_add_column($db, 'ai_models', 'price_micros_per_second', 'BIGINT NULL');
    db_add_column($db, 'ai_models', 'region', "VARCHAR(40) NOT NULL DEFAULT ''");
    $db->exec("CREATE TABLE IF NOT EXISTS service_credentials (
        service VARCHAR(40) PRIMARY KEY,
        sealed TEXT NOT NULL,
        hint VARCHAR(12) NOT NULL DEFAULT '',
        updated_by BIGINT NULL,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP)");
    $db->exec("CREATE TABLE IF NOT EXISTS voice_profiles (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        tenant_id BIGINT NOT NULL,
        brand_id BIGINT NOT NULL,
        name VARCHAR(100) NOT NULL,
        language VARCHAR(5) NOT NULL DEFAULT 'es',
        sample_id BIGINT NOT NULL,
        consent_holder VARCHAR(150) NOT NULL,
        consent_text TEXT NOT NULL,
        consent_user_id BIGINT NOT NULL,
        consent_ip VARCHAR(45) NULL,
        consent_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        status VARCHAR(12) NOT NULL DEFAULT 'active',
        revoked_at DATETIME NULL,
        INDEX(tenant_id, brand_id, status),
        FOREIGN KEY(tenant_id) REFERENCES tenants(id), FOREIGN KEY(brand_id) REFERENCES brands(id))");
    $db->exec("CREATE TABLE IF NOT EXISTS voice_jobs (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        tenant_id BIGINT NOT NULL,
        brand_id BIGINT NOT NULL,
        profile_id BIGINT NULL,
        model_id BIGINT NULL,
        engine VARCHAR(20) NOT NULL,
        voice VARCHAR(40) NOT NULL DEFAULT '',
        language VARCHAR(5) NOT NULL DEFAULT 'es',
        text TEXT NOT NULL,
        speed DECIMAL(3,2) NOT NULL DEFAULT 1.00,
        status VARCHAR(20) NOT NULL DEFAULT 'queued',
        reservation_id BIGINT NULL,
        remote_id VARCHAR(120) NULL,
        estimated_micros BIGINT NULL,
        cost_micros BIGINT NULL,
        output_file CHAR(48) NULL,
        output_mime VARCHAR(30) NULL,
        output_bytes INT NULL,
        error VARCHAR(300) NULL,
        attempts INT NOT NULL DEFAULT 0,
        created_by BIGINT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX(status, id), INDEX(tenant_id, id),
        FOREIGN KEY(tenant_id) REFERENCES tenants(id), FOREIGN KEY(brand_id) REFERENCES brands(id))");
};
