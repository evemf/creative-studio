<?php
declare(strict_types=1);
return static function(PDO $db):void {
 $db->exec("CREATE TABLE IF NOT EXISTS model_acceptance_runs (
  id BIGINT AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT NOT NULL, brand_id BIGINT NOT NULL, user_id BIGINT NOT NULL,
  capability VARCHAR(30) NOT NULL, job_table VARCHAR(30) NOT NULL, job_id BIGINT NOT NULL, model_id BIGINT NOT NULL,
  endpoint_ref VARCHAR(120) NOT NULL, quote_hash CHAR(64) NOT NULL, max_micros BIGINT NOT NULL, currency CHAR(3) NOT NULL,
  nonce CHAR(64) NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_model_test_nonce(tenant_id,nonce), UNIQUE KEY uq_model_test_job(job_table,job_id),
  INDEX idx_model_test_scope(tenant_id,capability,id)
 )");
};
