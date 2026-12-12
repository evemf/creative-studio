<?php
declare(strict_types=1);
return static function(PDO $db):void {
 $db->exec("CREATE TABLE IF NOT EXISTS saved_proposals (
  id BIGINT AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT NOT NULL, brand_id BIGINT NOT NULL, saved_by BIGINT NOT NULL,
  source VARCHAR(24) NOT NULL, source_id VARCHAR(120) NOT NULL, network VARCHAR(20) NOT NULL,
  kind VARCHAR(20) NOT NULL, title VARCHAR(240) NOT NULL, caption TEXT NOT NULL, snapshot JSON NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY saved_proposal_identity(tenant_id,brand_id,source,source_id), KEY saved_proposal_brand(tenant_id,brand_id,id)
 )");
 $db->exec("CREATE TABLE IF NOT EXISTS saved_proposal_files (
  id BIGINT AUTO_INCREMENT PRIMARY KEY, saved_id BIGINT NOT NULL, position INT NOT NULL,
  filename CHAR(48) NOT NULL, mime VARCHAR(80) NOT NULL, bytes BIGINT NOT NULL, sha256 CHAR(64) NOT NULL,
  license VARCHAR(255) NOT NULL, provenance JSON NOT NULL,
  UNIQUE KEY saved_file_position(saved_id,position), UNIQUE KEY saved_file_name(filename),
  FOREIGN KEY(saved_id) REFERENCES saved_proposals(id) ON DELETE CASCADE
 )");
 db_add_column($db,'auto_proposal_batches','sequence','INT NOT NULL DEFAULT 0');
 db_add_index($db,'auto_proposal_batches','auto_proposal_sequence','UNIQUE KEY auto_proposal_sequence(tenant_id,brand_id,day_key,platform,shared,sequence)');
 if(db_index_exists($db,'auto_proposal_batches','auto_proposal_daily'))$db->exec('ALTER TABLE auto_proposal_batches DROP INDEX auto_proposal_daily');
};
