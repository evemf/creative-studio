<?php
declare(strict_types=1);
return static function(PDO $db):void{
 db_add_column($db,'video_director_projects','continuity_state',"VARCHAR(20) NOT NULL DEFAULT 'paused'");
 db_add_column($db,'video_director_projects','continuity_error',"VARCHAR(300) NULL");
 db_add_column($db,'video_director_projects','continuity_next_at',"DATETIME NULL");
};
