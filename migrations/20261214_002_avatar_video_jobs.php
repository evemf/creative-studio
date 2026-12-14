<?php
declare(strict_types=1);
return static function(PDO $db):void {
 db_add_column($db,'neural_jobs','avatar_id','BIGINT NULL');
 db_add_column($db,'neural_jobs','avatar_reference_sha','CHAR(64) NULL');
 db_add_column($db,'neural_jobs','avatar_video_consent_at','DATETIME NULL');
};
