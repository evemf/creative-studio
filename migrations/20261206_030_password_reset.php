<?php
return static function(PDO $db):void {$db->exec('CREATE TABLE IF NOT EXISTS password_resets (user_id BIGINT PRIMARY KEY, token_hash CHAR(64) NOT NULL UNIQUE, expires_at DATETIME NOT NULL, requested_at DATETIME NOT NULL) ENGINE=InnoDB');};
