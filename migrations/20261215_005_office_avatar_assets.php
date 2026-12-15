<?php
declare(strict_types=1);
return static function(PDO $db):void {
 $db->exec("CREATE TABLE IF NOT EXISTS office_avatar_assets (avatar_id TINYINT UNSIGNED NOT NULL, slot VARCHAR(32) NOT NULL, draft_hash CHAR(64) NULL, active_hash CHAR(64) NULL, PRIMARY KEY(avatar_id,slot)) ENGINE=InnoDB");
};
