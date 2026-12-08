<?php
return static function(PDO $db):void {
 db_add_column($db,'media_generation','engine_route',"VARCHAR(48) NOT NULL DEFAULT 'legacy'");
};
