<?php
declare(strict_types=1);
return static function(PDO $db):void {
 db_add_column($db,'publications','content_language','CHAR(2) NULL');
};
