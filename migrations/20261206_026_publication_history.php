<?php
return static function(PDO $db):void {db_add_column($db,'publications','published_at','DATETIME NULL');};
