<?php
declare(strict_types=1);
return static function(PDO $db):void{
 $db->exec("CREATE TABLE IF NOT EXISTS publication_variants (
 tenant_id BIGINT UNSIGNED NOT NULL, source_id BIGINT UNSIGNED NOT NULL,
 network VARCHAR(20) NOT NULL, source_hash CHAR(64) NOT NULL,
 publication_id BIGINT UNSIGNED NOT NULL, requires_export TINYINT(1) NOT NULL DEFAULT 0,
 export_revision BIGINT UNSIGNED NULL,
 PRIMARY KEY(tenant_id,source_id,network,source_hash), UNIQUE KEY variant_publication(tenant_id,publication_id)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
};
