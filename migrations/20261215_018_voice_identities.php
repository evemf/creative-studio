<?php
declare(strict_types=1);
// Independent voices (corpus + versions) per brand; a corpus can be archived and restarted without deleting takes.
return static function(PDO $db):void {
 $db->exec("CREATE TABLE IF NOT EXISTS voice_identities (
  id INT AUTO_INCREMENT PRIMARY KEY,
  tenant_id BIGINT NOT NULL,
  brand_id BIGINT NOT NULL,
  name VARCHAR(80) NOT NULL,
  description VARCHAR(240) NOT NULL DEFAULT '',
  status VARCHAR(12) NOT NULL DEFAULT 'active',
  created_by BIGINT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  archived_at DATETIME NULL,
  INDEX(tenant_id,brand_id,status))");
 $has=static function(string $table,string $col)use($db):bool{$q=$db->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?');$q->execute([$table,$col]);return (int)$q->fetchColumn()>0;};
 foreach(['voice_samples','voice_models'] as $t)if(!$has($t,'identity_id'))$db->exec("ALTER TABLE $t ADD COLUMN identity_id INT NULL, ADD INDEX(identity_id)");
 // Existing Catalan corpora become the brand's «Veu principal».
 $pairs=$db->query("SELECT tenant_id,brand_id FROM voice_samples WHERE language='ca' AND identity_id IS NULL UNION SELECT tenant_id,brand_id FROM voice_models WHERE identity_id IS NULL")->fetchAll();
 foreach($pairs as $p){
  $db->prepare("INSERT INTO voice_identities(tenant_id,brand_id,name) VALUES(?,?,'Veu principal')")->execute([$p['tenant_id'],$p['brand_id']]);$id=(int)$db->lastInsertId();
  $db->prepare("UPDATE voice_samples SET identity_id=? WHERE tenant_id=? AND brand_id=? AND language='ca' AND identity_id IS NULL")->execute([$id,$p['tenant_id'],$p['brand_id']]);
  $db->prepare('UPDATE voice_models SET identity_id=? WHERE tenant_id=? AND brand_id=? AND identity_id IS NULL')->execute([$id,$p['tenant_id'],$p['brand_id']]);
 }
};
