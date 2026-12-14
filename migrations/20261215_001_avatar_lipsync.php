<?php
declare(strict_types=1);
return static function(PDO $db):void {
 db_add_column($db,'neural_jobs','avatar_clip_id','BIGINT NULL');
 db_add_column($db,'neural_jobs','avatar_audio_id','BIGINT NULL');
 db_add_column($db,'neural_jobs','avatar_clip_sha','CHAR(64) NULL');
 db_add_column($db,'neural_jobs','avatar_audio_sha','CHAR(64) NULL');
};
