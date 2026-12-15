<?php
declare(strict_types=1);
// Per-client discarded proposals: hidden from the gallery, restorable, and a rejection signal.
return static function(PDO $db):void {
 $db->exec("CREATE TABLE IF NOT EXISTS proposal_dismissals (
  tenant_id BIGINT NOT NULL,
  source VARCHAR(24) NOT NULL,
  source_id VARCHAR(64) NOT NULL,
  brand_id BIGINT NULL,
  user_id BIGINT NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY(tenant_id,source,source_id),
  INDEX(tenant_id,brand_id))");
};
