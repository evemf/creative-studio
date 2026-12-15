<?php
declare(strict_types=1);
return static function(PDO $db):void {
 $db->exec("CREATE TABLE IF NOT EXISTS resource_rights_reviews (tenant_id BIGINT NOT NULL,resource_id BIGINT NOT NULL,fingerprint CHAR(64) NOT NULL,actor_id BIGINT NOT NULL,evidence VARCHAR(1000) NOT NULL,reviewed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,PRIMARY KEY(tenant_id,resource_id))");
};
