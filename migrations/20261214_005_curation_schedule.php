<?php
declare(strict_types=1);
return static function(PDO $db):void {
 db_add_column($db,'social_curation','content_format',"VARCHAR(20) NOT NULL DEFAULT 'post'");
 db_add_column($db,'social_curation','scheduled_at','DATETIME NULL');
 db_add_column($db,'social_curation','completed_at','DATETIME NULL');
 db_add_column($db,'social_curation','completed_by','BIGINT NULL');
 db_add_index($db,'social_curation','idx_curation_calendar','INDEX idx_curation_calendar(tenant_id,scheduled_at)');
};
