<?php
declare(strict_types=1);
// Shared, platform-owned starter library: generated once, reused by every client.
return static function(PDO $db):void {
 $db->exec("CREATE TABLE IF NOT EXISTS starter_assets(
  id INT AUTO_INCREMENT PRIMARY KEY,
  concept VARCHAR(40) NOT NULL,
  role VARCHAR(20) NOT NULL,
  page TINYINT NOT NULL DEFAULT 0,
  variant INT NOT NULL DEFAULT 1,
  status VARCHAR(12) NOT NULL,
  filename VARCHAR(80) NOT NULL,
  mime VARCHAR(40) NOT NULL,
  bytes INT NOT NULL,
  width INT NOT NULL DEFAULT 0,
  height INT NOT NULL DEFAULT 0,
  duration_ms INT NOT NULL DEFAULT 0,
  sha256 CHAR(64) NOT NULL,
  dhash CHAR(16) NULL,
  engine VARCHAR(80) NOT NULL,
  model VARCHAR(120) NOT NULL DEFAULT '',
  license VARCHAR(255) NOT NULL,
  prompt TEXT NULL,
  seed BIGINT NULL,
  units INT NOT NULL DEFAULT 0,
  cost_micros INT NOT NULL DEFAULT 0,
  elapsed_ms INT NOT NULL DEFAULT 0,
  quality JSON NULL,
  provenance JSON NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_starter_sha(sha256),
  INDEX idx_starter_concept(concept,status,role)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
};
