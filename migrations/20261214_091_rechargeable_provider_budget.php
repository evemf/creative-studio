<?php
declare(strict_types=1);
// Preserve the amount, existing grants and history. Separate the operator's
// no-autoreload attestation from periodic read-only balance snapshots.
return static function (PDO $db): void {
    db_add_column($db,'provider_account_caps','autoreload_attested_at','DATETIME NULL');
    $db->exec("UPDATE provider_account_caps SET autoreload_attested_at=verified_at WHERE autoreload_disabled=1 AND autoreload_attested_at IS NULL");
};
