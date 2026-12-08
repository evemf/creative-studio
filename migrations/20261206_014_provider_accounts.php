<?php
return static function(PDO $db):void {
$db->exec('CREATE TABLE IF NOT EXISTS tenant_ai_credentials (tenant_id BIGINT NOT NULL, provider VARCHAR(32) NOT NULL, credential TEXT NOT NULL, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, PRIMARY KEY(tenant_id,provider), FOREIGN KEY(tenant_id) REFERENCES tenants(id))');
};
