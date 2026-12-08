<?php
declare(strict_types=1);
return static function(PDO $db): void {
 $db->exec('CREATE TABLE IF NOT EXISTS content_series_pieces (series_id BIGINT NOT NULL,batch_date DATE NOT NULL,position INT NOT NULL,planned_date DATE NOT NULL,job_id BIGINT NOT NULL UNIQUE,PRIMARY KEY(series_id,batch_date,position),FOREIGN KEY(job_id) REFERENCES jobs(id))');
};
