<?php
return static function(PDO $db):void {$db->exec('CREATE TABLE IF NOT EXISTS brand_profiles (tenant_id BIGINT NOT NULL,brand_id BIGINT NOT NULL,document TEXT NOT NULL,PRIMARY KEY(tenant_id,brand_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');};
