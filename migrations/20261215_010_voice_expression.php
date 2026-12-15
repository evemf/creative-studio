<?php
declare(strict_types=1);
return static function(PDO $db):void {
 db_add_column($db,'voice_jobs','expression',"VARCHAR(16) NOT NULL DEFAULT 'natural'");
};
