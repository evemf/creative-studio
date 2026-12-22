<?php
declare(strict_types=1);
// Operator confirmation that an exact provider key belongs to a free account (no billing access).
// Previously only an environment variable could hold it, so a route attested in the panel was
// cleared on the next worker tick and appeared blocked again after reloading. Only the key's
// SHA-256 is stored, never the key.
return static function (PDO $db): void {
    $db->exec("CREATE TABLE IF NOT EXISTS provider_key_confirmations (
        provider VARCHAR(40) PRIMARY KEY,
        key_sha256 CHAR(64) NOT NULL,
        confirmed_by BIGINT NOT NULL,
        confirmed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
};
