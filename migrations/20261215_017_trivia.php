<?php
declare(strict_types=1);
// Infinite trivia bank: shared platform bank per language, editorial review, per-client usage.
return static function(PDO $db):void {
 $db->exec("CREATE TABLE IF NOT EXISTS trivia_items (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  language CHAR(2) NOT NULL,
  kind VARCHAR(16) NOT NULL,
  concept_key VARCHAR(160) NOT NULL,
  question TEXT NOT NULL,
  answer VARCHAR(300) NOT NULL,
  options JSON NOT NULL,
  explanation TEXT NOT NULL,
  sources JSON NOT NULL,
  verification VARCHAR(16) NOT NULL,
  status VARCHAR(16) NOT NULL DEFAULT 'pending',
  reviewed_by BIGINT NULL,
  reviewed_at TIMESTAMP NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY(language,concept_key),
  INDEX(language,status,kind))");
 $db->exec("CREATE TABLE IF NOT EXISTS trivia_uses (
  tenant_id BIGINT NOT NULL,
  item_id BIGINT NOT NULL,
  brand_id BIGINT NOT NULL,
  brief_id BIGINT NULL,
  user_id BIGINT NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY(tenant_id,item_id,brand_id),
  INDEX(item_id))");
};
