<?php
declare(strict_types=1);
return static function(PDO $db):void {
 db_add_column($db,'auto_proposal_batches','content_language','CHAR(2) NULL');
};
