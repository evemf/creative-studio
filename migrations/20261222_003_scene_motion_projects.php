<?php
declare(strict_types=1);
return static function(PDO $db):void {
 $db->exec("CREATE TABLE IF NOT EXISTS scene_motion_projects (
 tenant_id BIGINT NOT NULL,brand_id BIGINT NOT NULL,user_id BIGINT NOT NULL,source_id BIGINT NOT NULL,
 document JSON NOT NULL,updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(tenant_id,brand_id,user_id,source_id),INDEX scene_user(tenant_id,user_id,updated_at))");
};
