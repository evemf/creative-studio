<?php
declare(strict_types=1);
// Links each planned piece of a campaign calendar to the publication prepared from it,
// so preparing the same idea twice reopens the existing draft instead of duplicating it.
return static function (PDO $db): void {
    $db->exec('CREATE TABLE IF NOT EXISTS campaign_piece_publications (
        job_id BIGINT NOT NULL, piece INT NOT NULL, tenant_id BIGINT NOT NULL, publication_id BIGINT NOT NULL UNIQUE,
        PRIMARY KEY(job_id, piece), INDEX(tenant_id),
        FOREIGN KEY(job_id) REFERENCES jobs(id) ON DELETE CASCADE, FOREIGN KEY(publication_id) REFERENCES publications(id) ON DELETE CASCADE)');
};
