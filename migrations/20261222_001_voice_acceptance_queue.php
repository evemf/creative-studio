<?php
declare(strict_types=1);
return static function(PDO $db):void {
    $db->exec("CREATE TABLE IF NOT EXISTS voice_acceptance_runs (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        target VARCHAR(40) NOT NULL, requested_by BIGINT UNSIGNED NOT NULL,
        status VARCHAR(16) NOT NULL DEFAULT 'queued',
        stage VARCHAR(24) NULL, samples_done SMALLINT UNSIGNED NOT NULL DEFAULT 0,
        samples_total SMALLINT UNSIGNED NOT NULL, wer DOUBLE NULL, error VARCHAR(300) NULL,
        created_at DATETIME NOT NULL, started_at DATETIME NULL, finished_at DATETIME NULL,
        INDEX(status,id), INDEX(target,id)
    ) ENGINE=InnoDB");
};
