<?php
return static function(PDO $db):void {db_add_column($db,'media_generation','request_nonce','CHAR(64) NULL');};
