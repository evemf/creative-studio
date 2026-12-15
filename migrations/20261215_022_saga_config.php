<?php
declare(strict_types=1);
return static function(PDO $db):void {
 $db->exec("CREATE TABLE IF NOT EXISTS editorial_saga_config(campaign_id BIGINT UNSIGNED PRIMARY KEY,configuration JSON NOT NULL) ENGINE=InnoDB");
 $db->exec("CREATE TABLE IF NOT EXISTS editorial_saga_slots(campaign_id BIGINT UNSIGNED NOT NULL,position INT UNSIGNED NOT NULL,group_number INT UNSIGNED NOT NULL,phase VARCHAR(20) NOT NULL,PRIMARY KEY(campaign_id,position)) ENGINE=InnoDB");
 $db->exec("ALTER TABLE editorial_quiz_days MODIFY day_number SMALLINT UNSIGNED NOT NULL");
};
