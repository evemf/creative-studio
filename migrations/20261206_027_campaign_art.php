<?php
return static function(PDO $db):void {$db->exec('CREATE TABLE IF NOT EXISTS campaign_art_edits (tenant_id BIGINT NOT NULL, job_id BIGINT NOT NULL, piece INT NOT NULL, document TEXT NOT NULL, PRIMARY KEY(tenant_id,job_id,piece)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');};
