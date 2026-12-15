<?php
declare(strict_types=1);
return static function(PDO $db):void {
 $db->exec("CREATE TABLE IF NOT EXISTS actor_caption_cache (tenant_id BIGINT NOT NULL,neural_job_id BIGINT NOT NULL,audio_sha CHAR(64) NOT NULL,segments MEDIUMTEXT NOT NULL,updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,PRIMARY KEY(tenant_id,neural_job_id),FOREIGN KEY(neural_job_id) REFERENCES neural_jobs(id) ON DELETE CASCADE)");
};
