<?php
declare(strict_types=1);
return static function(PDO $db):void {
$db->exec("CREATE TABLE IF NOT EXISTS studio_knowledge_documents (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id BIGINT UNSIGNED NOT NULL,
 brand_id BIGINT UNSIGNED NOT NULL,
 title VARCHAR(180) NOT NULL,
 body MEDIUMTEXT NOT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 INDEX knowledge_scope (tenant_id,brand_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
};
