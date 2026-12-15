<?php
declare(strict_types=1);
return static function(PDO $db):void {
 $db->exec("CREATE TABLE IF NOT EXISTS viral_projects (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT NOT NULL, brand_id BIGINT NOT NULL, user_id BIGINT NOT NULL,
 source_url VARCHAR(1000) NOT NULL DEFAULT '', resource_id BIGINT NULL, input JSON NOT NULL, evidence JSON NULL, plan JSON NULL,
 stage VARCHAR(24) NOT NULL DEFAULT 'measure', status VARCHAR(16) NOT NULL DEFAULT 'queued', error VARCHAR(240) NULL,
 lease_until DATETIME NULL, lease_token CHAR(32) NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 INDEX viral_queue(status,lease_until,id), INDEX viral_tenant(tenant_id,brand_id,id))");
};
