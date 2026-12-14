<?php
declare(strict_types=1);
return static function(PDO $db):void {
 $db->exec("CREATE TABLE IF NOT EXISTS private_voice_profiles (
 id BIGINT AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT NOT NULL, brand_id BIGINT NOT NULL, owner_user_id BIGINT NOT NULL,
 label VARCHAR(100) NOT NULL, language CHAR(2) NOT NULL DEFAULT 'ca', filename CHAR(48) NOT NULL,
 transcript VARCHAR(400) NOT NULL, sha256 CHAR(64) NOT NULL, metrics JSON NOT NULL,
 consent_at DATETIME NOT NULL, revoked_at DATETIME NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 KEY owner_scope (tenant_id,brand_id,owner_user_id,revoked_at)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
};
