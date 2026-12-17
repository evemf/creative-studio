<?php
declare(strict_types=1);
// Per-brand access inside a client workspace. No rows for a user = whole workspace (previous behaviour).
return static function(PDO $db):void {
 $db->exec('CREATE TABLE IF NOT EXISTS user_brand_access (user_id BIGINT NOT NULL, brand_id BIGINT NOT NULL, role VARCHAR(10) NOT NULL, granted_by BIGINT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY(user_id,brand_id), KEY brand_id(brand_id), CONSTRAINT uba_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE, CONSTRAINT uba_brand FOREIGN KEY(brand_id) REFERENCES brands(id) ON DELETE CASCADE)');
};
