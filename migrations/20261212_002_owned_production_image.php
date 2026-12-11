<?php
declare(strict_types=1);
return static function(PDO $db):void {
 if(!db_column_exists($db,'production_items','owned_image_job_id'))$db->exec('ALTER TABLE production_items ADD COLUMN owned_image_job_id BIGINT NULL AFTER image_job_id');
};
