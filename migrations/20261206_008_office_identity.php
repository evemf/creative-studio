<?php
return static function(PDO $db):void {
 $db->exec("CREATE TABLE IF NOT EXISTS office_identity (tenant_id BIGINT NOT NULL PRIMARY KEY, name VARCHAR(100) NOT NULL, FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE)");
};
