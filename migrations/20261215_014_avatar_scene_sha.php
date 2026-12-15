<?php
declare(strict_types=1);
return static function(PDO $db):void {db_add_column($db,'neural_jobs','avatar_scene_sha','CHAR(64) NULL');};
