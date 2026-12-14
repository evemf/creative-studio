<?php
return static function(PDO $db):void {
$db->exec("CREATE TABLE IF NOT EXISTS social_curation (id BIGINT AUTO_INCREMENT PRIMARY KEY,tenant_id BIGINT NOT NULL,brand_id BIGINT NOT NULL,platform VARCHAR(20) NOT NULL,url VARCHAR(500) NOT NULL,url_hash CHAR(64) NOT NULL,author VARCHAR(120) NOT NULL,notes VARCHAR(600) NOT NULL,status VARCHAR(20) NOT NULL DEFAULT 'pending',created_by BIGINT NOT NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,UNIQUE KEY(tenant_id,brand_id,url_hash),INDEX(tenant_id,brand_id,status,id),FOREIGN KEY(brand_id) REFERENCES brands(id) ON DELETE CASCADE)");
};
