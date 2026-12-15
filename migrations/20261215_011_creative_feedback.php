<?php
declare(strict_types=1);
return static function(PDO $db):void {
 $db->exec("CREATE TABLE IF NOT EXISTS creative_feedback (tenant_id BIGINT NOT NULL,brand_id BIGINT NOT NULL,item_id BIGINT NOT NULL,actor_id BIGINT NOT NULL,rating ENUM('positive','negative') NOT NULL,updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,PRIMARY KEY(tenant_id,brand_id,item_id,actor_id),INDEX feedback_recent(tenant_id,brand_id,updated_at))");
};
