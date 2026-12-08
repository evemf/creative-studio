<?php
declare(strict_types=1);
return static function(PDO $db): void {
 $db->exec("CREATE TABLE IF NOT EXISTS content_series (id BIGINT AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT NOT NULL, brand_id BIGINT NOT NULL, title VARCHAR(150) NOT NULL, brief TEXT NOT NULL, language VARCHAR(5) NOT NULL, style VARCHAR(20) NOT NULL, platforms JSON NOT NULL, frequency VARCHAR(20) NOT NULL, next_date DATE NOT NULL, active TINYINT NOT NULL DEFAULT 1, last_error VARCHAR(250) NULL, INDEX(active,next_date,id), INDEX(tenant_id,id))");
 $db->exec("CREATE TABLE IF NOT EXISTS content_series_batches (series_id BIGINT NOT NULL, batch_date DATE NOT NULL, job_id BIGINT NOT NULL UNIQUE, PRIMARY KEY(series_id,batch_date))");
};
