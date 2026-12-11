<?php
declare(strict_types=1);
return static function(PDO $db):void {
 $db->exec("CREATE TABLE IF NOT EXISTS auto_proposal_batches (
 id BIGINT AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT NOT NULL, brand_id BIGINT NOT NULL, user_id BIGINT NOT NULL,
 day_key DATE NOT NULL, platform VARCHAR(20) NOT NULL, topic VARCHAR(32) NOT NULL, mode VARCHAR(12) NOT NULL,
 shared TINYINT NOT NULL DEFAULT 0, status VARCHAR(20) NOT NULL DEFAULT 'queued', order_id BIGINT NULL,
 error VARCHAR(300) NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY auto_proposal_daily(tenant_id,brand_id,day_key,platform,shared), KEY auto_proposal_queue(status,id)
 )");
 $db->exec("CREATE TABLE IF NOT EXISTS shared_proposal_media (
 item_id BIGINT PRIMARY KEY, batch_id BIGINT NOT NULL, approved_by BIGINT NOT NULL, sha256 CHAR(64) NOT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, KEY shared_proposal_batch(batch_id)
 )");
};