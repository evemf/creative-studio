<?php
declare(strict_types=1);
return static function(PDO $db):void {
 db_add_column($db,'exploration_ideas','source_evidence','TEXT NULL');
};
