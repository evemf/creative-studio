<?php
declare(strict_types=1);
return static function(PDO $db):void {
 $db->exec("CREATE TABLE IF NOT EXISTS viral_editor_links (tenant_id BIGINT NOT NULL,order_id BIGINT NOT NULL,job_id BIGINT NOT NULL,PRIMARY KEY(tenant_id,order_id),UNIQUE KEY(job_id))");
};
