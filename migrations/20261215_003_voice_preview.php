<?php
declare(strict_types=1);
return static function(PDO $db):void {
 $db->exec("CREATE TABLE IF NOT EXISTS voice_preview_requests (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, brand_id BIGINT UNSIGNED NOT NULL,
 requester_id BIGINT UNSIGNED NOT NULL, sample_id BIGINT UNSIGNED NOT NULL, sample_revision CHAR(64) NOT NULL,
 script TEXT NOT NULL, status VARCHAR(16) NOT NULL DEFAULT 'queued', error VARCHAR(300) NULL,
 resource_id BIGINT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 started_at DATETIME NULL, finished_at DATETIME NULL, INDEX(status,id), INDEX(tenant_id,brand_id,id)
 ) ENGINE=InnoDB");
};
