<?php
declare(strict_types=1);
// Account-wide cumulative ceilings per provider (RunPod pilot: 10 USD lifetime).
// A provider listed here is fail-closed: nothing is reserved without a recent,
// verified balance snapshot and auto-recharge declared off.
return static function (PDO $db): void {
    $db->exec("CREATE TABLE IF NOT EXISTS provider_account_caps (
        provider VARCHAR(30) NOT NULL,
        currency CHAR(3) NOT NULL,
        cap_micros BIGINT NOT NULL,
        verified_balance_micros BIGINT NULL,
        autoreload_disabled BOOLEAN NOT NULL DEFAULT FALSE,
        verification_source VARCHAR(20) NULL,
        verification_note VARCHAR(300) NULL,
        verified_at DATETIME NULL,
        verified_by BIGINT NULL,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (provider, currency))");
    $db->exec("INSERT IGNORE INTO provider_account_caps(provider,currency,cap_micros) VALUES('runpod','USD',10000000)");
};
