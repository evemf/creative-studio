<?php
declare(strict_types=1);
return static function(PDO $db):void {
 db_add_column($db,'brand_resources','source_provider','VARCHAR(20) NULL');
 db_add_column($db,'brand_resources','source_ref','VARCHAR(64) NULL');
 db_add_column($db,'brand_resources','source_url','TEXT NULL');
 db_add_column($db,'brand_resources','source_author','VARCHAR(150) NULL');
 db_add_column($db,'brand_resources','source_license','VARCHAR(255) NULL');
 db_add_column($db,'brand_resources','source_imported_at','DATETIME NULL');
 db_add_index($db,'brand_resources','idx_stock_resource','UNIQUE INDEX idx_stock_resource(tenant_id,brand_id,source_provider,source_ref)');
 $db->exec("CREATE TABLE IF NOT EXISTS stock_search_cache(cache_key CHAR(64) PRIMARY KEY,provider VARCHAR(20) NOT NULL,document MEDIUMTEXT NOT NULL,expires_at DATETIME NOT NULL,INDEX(expires_at)) ENGINE=InnoDB");
};
