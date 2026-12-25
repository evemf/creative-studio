<?php
declare(strict_types=1);
return static function(PDO $db):void{
 db_add_column($db,'social_curation','share_mode',"VARCHAR(20) NOT NULL DEFAULT 'native'");
 db_add_column($db,'social_curation','share_comment',"VARCHAR(500) NOT NULL DEFAULT ''");
};
