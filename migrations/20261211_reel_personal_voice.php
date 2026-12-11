<?php
declare(strict_types=1);
return static function(PDO $db):void {
 $db->exec("CREATE TABLE IF NOT EXISTS reel_voice_requests (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, brand_id BIGINT UNSIGNED NOT NULL,
 job_id BIGINT UNSIGNED NOT NULL, requester_id BIGINT UNSIGNED NOT NULL, model_id BIGINT UNSIGNED NOT NULL,
 script TEXT NOT NULL, speed DECIMAL(4,2) NOT NULL DEFAULT 1.00, status VARCHAR(20) NOT NULL DEFAULT 'queued',
 resource_id BIGINT UNSIGNED NULL, error VARCHAR(300) NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 started_at DATETIME NULL, finished_at DATETIME NULL, INDEX(status,id), INDEX(tenant_id,created_at), INDEX(tenant_id,job_id,id)
 ) ENGINE=InnoDB");
};
