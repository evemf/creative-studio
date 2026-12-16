<?php
declare(strict_types=1);
// Activity of the library agent (analysis, segmentation, proposal generation), shown in the office.
// tenant_id 0 = shared library work, otherwise the private resources of that tenant.
return static function(PDO $db):void {
 $db->exec("CREATE TABLE IF NOT EXISTS library_agent_activity(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,tenant_id BIGINT UNSIGNED NOT NULL DEFAULT 0,action VARCHAR(40) NOT NULL,target VARCHAR(190) NOT NULL,status VARCHAR(20) NOT NULL,detail VARCHAR(500) NOT NULL DEFAULT '',engine VARCHAR(120) NOT NULL DEFAULT '',created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,KEY tenant_recent(tenant_id,id)) ENGINE=InnoDB");
};
