<?php
declare(strict_types=1);
// Links billable jobs to their SpendGuard operation.
return static function (PDO $db): void {
    db_add_column($db, 'voice_jobs', 'spend_operation_id', 'BIGINT NULL');
    db_add_column($db, 'media_generation', 'spend_operation_id', 'BIGINT NULL');
};
