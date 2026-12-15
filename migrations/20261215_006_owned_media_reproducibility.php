<?php
declare(strict_types=1);
return static function(PDO $db):void {
 db_add_column($db,'media_generation','generation_seed','INT UNSIGNED NULL');
 db_add_column($db,'media_generation','workflow_sha256','CHAR(64) NULL');
};
