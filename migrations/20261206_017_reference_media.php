<?php
return static function(PDO $db):void {db_add_column($db,'media_generation','reference_resource_id','BIGINT NULL');};
