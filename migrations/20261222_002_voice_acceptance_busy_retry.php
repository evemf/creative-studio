<?php
declare(strict_types=1);
return static function(PDO $db):void {
    db_add_column($db,'voice_acceptance_runs','busy_retries','SMALLINT UNSIGNED NOT NULL DEFAULT 0');
    db_add_column($db,'voice_acceptance_runs','available_at','DATETIME NULL');
};
