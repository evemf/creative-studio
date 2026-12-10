<?php
declare(strict_types=1);
// Presentations: grounded outline, brand-styled 16:9 document, PDF and editable PPTX exports.
return static function (PDO $db): void {
    $db->exec("CREATE TABLE IF NOT EXISTS presentations (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        tenant_id BIGINT NOT NULL,
        brand_id BIGINT NOT NULL,
        user_id BIGINT NOT NULL,
        topic VARCHAR(1000) NOT NULL,
        language CHAR(2) NOT NULL,
        slides_requested TINYINT NOT NULL,
        grounded BOOLEAN NOT NULL DEFAULT TRUE,
        status VARCHAR(16) NOT NULL DEFAULT 'queued',
        outline JSON NULL,
        sources JSON NULL,
        document JSON NULL,
        pdf_resource_id BIGINT NULL,
        pptx_resource_id BIGINT NULL,
        error VARCHAR(300) NULL,
        attempts INT NOT NULL DEFAULT 0,
        idempotency_key VARCHAR(120) NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_deck_idem (tenant_id, idempotency_key),
        INDEX idx_deck_status (status, updated_at),
        INDEX idx_deck_scope (tenant_id, brand_id, id)) DEFAULT CHARSET=utf8mb4");
    // The library stores PDF and PPTX too; the PPTX media type is 73 characters.
    $len = (int)$db->query("SELECT CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='brand_resources' AND COLUMN_NAME='mime'")->fetchColumn();
    if ($len && $len < 100) $db->exec('ALTER TABLE brand_resources MODIFY mime VARCHAR(100) NOT NULL');
};
