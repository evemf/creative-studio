<?php
declare(strict_types=1);
return static function(PDO $db):void {
 db_add_column($db,'neural_jobs','speech_engine','VARCHAR(16) NULL');
 $db->exec("CREATE TABLE IF NOT EXISTS avatar_speech_editors (neural_job_id BIGINT NOT NULL,tenant_id BIGINT NOT NULL,platform VARCHAR(16) NOT NULL,format VARCHAR(10) NOT NULL,job_id BIGINT NOT NULL,PRIMARY KEY(neural_job_id,tenant_id,platform,format),UNIQUE KEY(job_id))");
};
