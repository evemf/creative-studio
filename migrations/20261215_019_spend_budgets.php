<?php
declare(strict_types=1);
// Standing monthly budgets. Each one is explicitly approved once and opens a grant per
// calendar month (UTC) within its limits; grants stay the only thing reservations use.
return static function (PDO $db): void {
    $db->exec("CREATE TABLE IF NOT EXISTS spend_budgets (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        payer VARCHAR(10) NOT NULL,
        tenant_id BIGINT NOT NULL DEFAULT 0,
        provider VARCHAR(30) NOT NULL,
        model VARCHAR(190) NOT NULL DEFAULT '*',
        operation VARCHAR(40) NOT NULL DEFAULT '*',
        currency CHAR(3) NOT NULL,
        monthly_micros BIGINT NOT NULL,
        per_request_micros BIGINT NOT NULL,
        ceiling_basis VARCHAR(30) NOT NULL,
        ceiling_evidence VARCHAR(500) NOT NULL,
        sample_model VARCHAR(190) NOT NULL,
        sample_operation VARCHAR(40) NOT NULL,
        sample_units INT NOT NULL,
        valid_until DATE NOT NULL,
        status VARCHAR(10) NOT NULL DEFAULT 'active',
        status_reason VARCHAR(300) NULL,
        last_renewal_error VARCHAR(300) NULL,
        approved_by BIGINT NOT NULL,
        approved_at DATETIME NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        KEY budget_scope (provider, status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    db_add_column($db, 'spend_grants', 'budget_id', 'BIGINT NULL');
    db_add_column($db, 'spend_grants', 'budget_period', 'CHAR(7) NULL');
    db_add_index($db, 'spend_grants', 'grant_budget_period', 'UNIQUE KEY grant_budget_period (budget_id, budget_period)');
};
