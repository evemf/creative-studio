<?php
declare(strict_types=1);
// Graphic department: image engine registry and queue, creative briefs and proposals.
return static function (PDO $db): void {
    $db->exec("CREATE TABLE IF NOT EXISTS image_engines (
        id VARCHAR(24) PRIMARY KEY,
        enabled BOOLEAN NOT NULL DEFAULT FALSE,
        settings JSON NOT NULL,
        attestation VARCHAR(40) NOT NULL DEFAULT '',
        attested_at DATE NULL,
        evidence VARCHAR(255) NOT NULL DEFAULT '',
        exhausted_until DATETIME NULL,
        last_test JSON NULL,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP)");
    $db->exec("CREATE TABLE IF NOT EXISTS image_engine_usage (
        engine VARCHAR(24) NOT NULL,
        day DATE NOT NULL,
        units INT NOT NULL DEFAULT 0,
        requests INT NOT NULL DEFAULT 0,
        PRIMARY KEY(engine, day))");
    $db->exec("CREATE TABLE IF NOT EXISTS design_briefs (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        tenant_id BIGINT NOT NULL,
        brand_id BIGINT NOT NULL,
        user_id BIGINT NOT NULL,
        brief JSON NOT NULL,
        variation INT NOT NULL DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX(tenant_id, brand_id, id),
        FOREIGN KEY(tenant_id) REFERENCES tenants(id),
        FOREIGN KEY(brand_id) REFERENCES brands(id))");
    $db->exec("CREATE TABLE IF NOT EXISTS design_proposals (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        brief_id BIGINT NOT NULL,
        tenant_id BIGINT NOT NULL,
        position INT NOT NULL,
        concept VARCHAR(40) NOT NULL,
        document JSON NOT NULL,
        meta JSON NOT NULL,
        publication_id BIGINT NULL,
        revision INT NOT NULL DEFAULT 1,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY(brief_id, position),
        INDEX(tenant_id),
        FOREIGN KEY(brief_id) REFERENCES design_briefs(id))");
    $db->exec("CREATE TABLE IF NOT EXISTS image_jobs (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        tenant_id BIGINT NOT NULL,
        brand_id BIGINT NOT NULL,
        user_id BIGINT NOT NULL,
        idem_key CHAR(40) NOT NULL,
        operation VARCHAR(20) NOT NULL,
        engine VARCHAR(24) NOT NULL,
        model VARCHAR(80) NOT NULL DEFAULT '',
        prompt TEXT NOT NULL,
        params JSON NOT NULL,
        source_resource_id BIGINT NULL,
        status VARCHAR(16) NOT NULL DEFAULT 'queued',
        attempts INT NOT NULL DEFAULT 0,
        next_at DATETIME NOT NULL,
        lease_until DATETIME NULL,
        units_est INT NOT NULL DEFAULT 0,
        error VARCHAR(400) NOT NULL DEFAULT '',
        result_resource_id BIGINT NULL,
        proposal_id BIGINT NULL,
        slot VARCHAR(40) NOT NULL DEFAULT '',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY(tenant_id, idem_key),
        INDEX(status, next_at),
        INDEX(tenant_id, brand_id, id),
        INDEX(proposal_id),
        FOREIGN KEY(tenant_id) REFERENCES tenants(id),
        FOREIGN KEY(brand_id) REFERENCES brands(id))");
    // Provenance of every generated or processed image (model, licence, prompt, source).
    db_add_column($db, 'brand_resources', 'provenance', 'JSON NULL');
};
