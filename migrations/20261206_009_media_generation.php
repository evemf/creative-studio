<?php
return static function(PDO $db):void {
 $db->exec("CREATE TABLE IF NOT EXISTS media_generation (id BIGINT AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT NOT NULL, brand_id BIGINT NOT NULL, kind VARCHAR(16) NOT NULL, prompt TEXT NOT NULL, status VARCHAR(20) NOT NULL DEFAULT 'queued', remote_id VARCHAR(80) NULL, resource_id BIGINT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, INDEX(status,id), INDEX(tenant_id,brand_id), FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE)");
};
