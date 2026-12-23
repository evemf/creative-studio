<?php
declare(strict_types=1);
return static function(PDO $db):void {
 $db->exec("CREATE TABLE IF NOT EXISTS meta_ads_connections (tenant_id BIGINT NOT NULL,brand_id BIGINT NOT NULL,credential TEXT NULL,updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,PRIMARY KEY(tenant_id,brand_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
};
