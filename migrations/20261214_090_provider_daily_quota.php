<?php
declare(strict_types=1);
// Platform-wide conservative request ceiling, shared across tenants and models.
return function (PDO $db): void {
    $db->exec("CREATE TABLE IF NOT EXISTS free_usage_provider_daily (
        provider VARCHAR(30) NOT NULL,
        day DATE NOT NULL,
        requests INT NOT NULL DEFAULT 0,
        PRIMARY KEY(provider, day))");
};
