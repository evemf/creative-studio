<?php
declare(strict_types=1);
return static function(PDO $db):void {
 $db->exec("CREATE TABLE IF NOT EXISTS editorial_quiz_days (
 campaign_id BIGINT NOT NULL, day_number TINYINT UNSIGNED NOT NULL,
 tenant_id BIGINT NOT NULL, brand_id BIGINT NOT NULL, item_id BIGINT NOT NULL,
 snapshot JSON NOT NULL, PRIMARY KEY(campaign_id,day_number),
 UNIQUE KEY(tenant_id,brand_id,item_id))");
};
