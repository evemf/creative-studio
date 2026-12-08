<?php
return static function(PDO $db):void {
 $db->exec('CREATE TABLE IF NOT EXISTS publication_video_projects (publication_id BIGINT PRIMARY KEY, job_id BIGINT NOT NULL UNIQUE, tenant_id BIGINT NOT NULL, FOREIGN KEY(publication_id) REFERENCES publications(id) ON DELETE CASCADE, FOREIGN KEY(job_id) REFERENCES jobs(id) ON DELETE CASCADE)');
};
