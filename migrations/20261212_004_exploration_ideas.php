<?php
declare(strict_types=1);
return static function(PDO $db):void {
 db_add_column($db,'auto_proposal_batches','requested_kind',"VARCHAR(20) NOT NULL DEFAULT 'all'");
 $db->exec("CREATE TABLE IF NOT EXISTS exploration_ideas (
  id BIGINT AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT NOT NULL, brand_id BIGINT NOT NULL, batch_id BIGINT NOT NULL,
  kind VARCHAR(20) NOT NULL, platform VARCHAR(20) NOT NULL, title VARCHAR(240) NOT NULL, caption TEXT NOT NULL,
  visual TEXT NOT NULL, script TEXT NOT NULL, fingerprint CHAR(64) NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY exploration_fingerprint(tenant_id,brand_id,fingerprint), KEY exploration_batch(batch_id), KEY exploration_brand(tenant_id,brand_id,id)
 )");
};
