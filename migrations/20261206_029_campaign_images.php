<?php
return static function(PDO $db):void {$db->exec('CREATE TABLE IF NOT EXISTS campaign_image_links (tenant_id BIGINT NOT NULL,job_id BIGINT NOT NULL,piece INT NOT NULL,image_job_id BIGINT NOT NULL,PRIMARY KEY(tenant_id,job_id,piece)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');};
