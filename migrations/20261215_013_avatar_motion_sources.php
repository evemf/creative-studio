<?php
declare(strict_types=1);
return static function(PDO $db):void {
 $db->exec("CREATE TABLE IF NOT EXISTS avatar_motion_sources (id BIGINT AUTO_INCREMENT PRIMARY KEY,tenant_id BIGINT NOT NULL,brand_id BIGINT NOT NULL,avatar_id BIGINT NOT NULL,owner_user_id BIGINT NOT NULL,label VARCHAR(100) NOT NULL,filename CHAR(48) NOT NULL,sha256 CHAR(64) NOT NULL,bytes INT NOT NULL,duration DECIMAL(6,3) NOT NULL,consent_text TEXT NOT NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,revoked_at DATETIME NULL,INDEX avatar_motion_owner(tenant_id,brand_id,avatar_id,owner_user_id))");
 db_add_column($db,'neural_jobs','avatar_motion_source_id','BIGINT NULL');
};
