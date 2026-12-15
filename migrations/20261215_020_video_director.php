<?php
declare(strict_types=1);
return static function(PDO $db):void {
 $db->exec("CREATE TABLE IF NOT EXISTS video_director_projects (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT NOT NULL, brand_id BIGINT NOT NULL, user_id BIGINT NOT NULL,
 nonce CHAR(32) NOT NULL, document JSON NOT NULL, editor_job_id BIGINT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY director_nonce(tenant_id,user_id,nonce), INDEX director_scope(tenant_id,brand_id,id))");
};
