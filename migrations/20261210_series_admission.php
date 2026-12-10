<?php
declare(strict_types=1);
// Persistent admission backoff; compatible with existing series and batches.
return static function(PDO $db): void {
 db_add_column($db,'content_series','retry_after','DATETIME NULL');
 db_add_column($db,'content_series','retry_count','INT NOT NULL DEFAULT 0');
 db_add_column($db,'content_series','schedule_revision','BIGINT NOT NULL DEFAULT 0');
 db_add_index($db,'content_series','idx_series_due','INDEX idx_series_due(active,next_date,retry_after,id)');
};
