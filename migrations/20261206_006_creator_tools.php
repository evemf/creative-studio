<?php
declare(strict_types=1);
// Creator tools: brand kits used by the editors, persistent audio for video
// projects, and transcripts for guided voice recordings (future voice training).
return function (PDO $db): void {
    $db->exec("CREATE TABLE IF NOT EXISTS brand_kits (
        brand_id BIGINT PRIMARY KEY,
        tenant_id BIGINT NOT NULL,
        colors JSON NOT NULL,
        heading_font VARCHAR(20) NOT NULL DEFAULT 'modern',
        body_font VARCHAR(20) NOT NULL DEFAULT 'modern',
        logo_resource_id BIGINT NULL,
        handle VARCHAR(60) NOT NULL DEFAULT '',
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX(tenant_id), FOREIGN KEY(brand_id) REFERENCES brands(id))");
    $db->exec("CREATE TABLE IF NOT EXISTS project_audio (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        tenant_id BIGINT NOT NULL,
        job_id BIGINT NOT NULL,
        kind VARCHAR(12) NOT NULL,
        filename CHAR(48) NOT NULL,
        mime VARCHAR(40) NOT NULL,
        bytes INT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY(job_id, kind), INDEX(tenant_id),
        FOREIGN KEY(job_id) REFERENCES jobs(id))");
    db_add_column($db, 'voice_samples', 'transcript', 'TEXT NULL');
    db_add_column($db, 'voice_samples', 'language', "VARCHAR(5) NOT NULL DEFAULT ''");
};
