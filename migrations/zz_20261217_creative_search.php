<?php
declare(strict_types=1);
return static function(PDO $db):void {
 db_add_column($db,'auto_proposal_batches','search_brief','VARCHAR(240) NULL');
};
