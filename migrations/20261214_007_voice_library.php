<?php
declare(strict_types=1);
return static function(PDO $db):void {
 db_add_column($db,'voice_jobs','library_resource_id','BIGINT NULL');
};
