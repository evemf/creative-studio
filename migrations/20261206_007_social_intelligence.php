<?php
return static function(PDO $db):void {
$db->exec("CREATE TABLE IF NOT EXISTS social_watch (id BIGINT AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT NOT NULL, brand_id BIGINT NOT NULL, username VARCHAR(30) NOT NULL, checked_at DATETIME NULL, status VARCHAR(20) NOT NULL DEFAULT 'pending', UNIQUE KEY(tenant_id,brand_id,username), INDEX(status,checked_at), FOREIGN KEY(brand_id) REFERENCES brands(id) ON DELETE CASCADE)");
$db->exec("CREATE TABLE IF NOT EXISTS social_watch_daily (watch_id BIGINT NOT NULL, day DATE NOT NULL, followers BIGINT NULL, media_count BIGINT NULL, likes BIGINT NULL, comments BIGINT NULL, sample_count INT NOT NULL, PRIMARY KEY(watch_id,day), FOREIGN KEY(watch_id) REFERENCES social_watch(id) ON DELETE CASCADE)");
};
