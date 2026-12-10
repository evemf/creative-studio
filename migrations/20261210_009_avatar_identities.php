<?php
declare(strict_types=1);
return static function(PDO $db):void {
 $db->exec("CREATE TABLE IF NOT EXISTS avatar_identities (
 id BIGINT AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT NOT NULL, brand_id BIGINT NOT NULL, owner_user_id BIGINT NOT NULL,
 name VARCHAR(120) NOT NULL, holder_name VARCHAR(150) NOT NULL, consent_text TEXT NOT NULL, consent_version VARCHAR(30) NOT NULL,
 consent_at DATETIME NOT NULL, revoked_at DATETIME NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 INDEX(tenant_id,brand_id), FOREIGN KEY(tenant_id) REFERENCES tenants(id), FOREIGN KEY(brand_id) REFERENCES brands(id),
 FOREIGN KEY(owner_user_id) REFERENCES users(id)) ENGINE=InnoDB");
 $db->exec("CREATE TABLE IF NOT EXISTS avatar_references (
 id BIGINT AUTO_INCREMENT PRIMARY KEY, avatar_id BIGINT NOT NULL, pose VARCHAR(30) NOT NULL,
 filename CHAR(48) NOT NULL, bytes BIGINT NOT NULL, width INT NOT NULL,height INT NOT NULL, sha256 CHAR(64) NOT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY(avatar_id,pose),
 FOREIGN KEY(avatar_id) REFERENCES avatar_identities(id)) ENGINE=InnoDB");
};
