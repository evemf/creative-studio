<?php
declare(strict_types=1);
return static function(PDO $db):void {
 $db->exec("CREATE TABLE IF NOT EXISTS seasonal_campaigns (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, brand_id BIGINT UNSIGNED NULL,
 template_key VARCHAR(40) NOT NULL, campaign_year SMALLINT UNSIGNED NOT NULL, title VARCHAR(150) NOT NULL,
 language CHAR(2) NOT NULL DEFAULT 'es', platforms TEXT NOT NULL, active TINYINT NOT NULL DEFAULT 0,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX(tenant_id,id), INDEX(active,id)
 ) ENGINE=InnoDB");
 $db->exec("CREATE TABLE IF NOT EXISTS seasonal_campaign_slots (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, campaign_id BIGINT UNSIGNED NOT NULL, position INT UNSIGNED NOT NULL,
 planned_at DATETIME NOT NULL, title VARCHAR(180) NOT NULL, brief TEXT NOT NULL, format VARCHAR(20) NOT NULL,
 job_id BIGINT UNSIGNED NULL, last_error VARCHAR(250) NULL, retry_after DATETIME NULL,
 UNIQUE KEY campaign_position(campaign_id,position), UNIQUE KEY seasonal_job(job_id), INDEX(planned_at,job_id)
 ) ENGINE=InnoDB");
};
