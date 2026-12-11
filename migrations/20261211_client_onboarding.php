<?php
declare(strict_types=1);
return static function(PDO $db):void {
 db_add_column($db,'users','must_change_password','TINYINT(1) NOT NULL DEFAULT 0');
 db_add_column($db,'users','temporary_password_expires_at','DATETIME NULL');
 db_add_column($db,'users','welcome_sent_at','DATETIME NULL');
};
