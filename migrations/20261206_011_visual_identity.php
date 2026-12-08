<?php
return function(PDO $db):void {
 db_add_column($db,'office_workers','avatar', 'TINYINT UNSIGNED NOT NULL DEFAULT 0');
 db_add_column($db,'voice_profiles','avatar', 'TINYINT UNSIGNED NOT NULL DEFAULT 0');
 db_add_column($db,'voice_profiles','character_name', "VARCHAR(100) NOT NULL DEFAULT ''");
};
