<?php
declare(strict_types=1);
// Central spend authorization (SpendGuard). See src/SpendGuard.php.
// Money in integer micro-units of the grant currency.
return static function (PDO $db): void {
    // Price profile per provider/model/operation, verified by the operator against the
    // provider's published pricing. Quotes are refused when it is missing or stale.
    $db->exec("CREATE TABLE IF NOT EXISTS spend_price_profiles (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        provider VARCHAR(30) NOT NULL,
        model VARCHAR(190) NOT NULL,
        operation VARCHAR(40) NOT NULL,
        profile JSON NOT NULL,
        source_url VARCHAR(500) NOT NULL,
        verified_at DATE NOT NULL,
        verified_by BIGINT NOT NULL,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_profile (provider, model, operation))");

    // Explicit, scoped, expiring authorization of a maximum amount.
    $db->exec("CREATE TABLE IF NOT EXISTS spend_grants (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        payer VARCHAR(10) NOT NULL,
        tenant_id BIGINT NOT NULL DEFAULT 0,
        provider VARCHAR(30) NOT NULL,
        model VARCHAR(190) NOT NULL DEFAULT '*',
        operation VARCHAR(40) NOT NULL DEFAULT '*',
        currency CHAR(3) NOT NULL,
        max_total_micros BIGINT NOT NULL,
        max_per_request_micros BIGINT NOT NULL,
        reserved_micros BIGINT NOT NULL DEFAULT 0,
        spent_micros BIGINT NOT NULL DEFAULT 0,
        ceiling_basis VARCHAR(30) NOT NULL,
        ceiling_amount_micros BIGINT NOT NULL,
        ceiling_evidence VARCHAR(500) NOT NULL,
        ceiling_attested_at DATE NOT NULL,
        sample_quote JSON NOT NULL,
        quote_hash CHAR(64) NOT NULL,
        status VARCHAR(12) NOT NULL DEFAULT 'pending',
        status_reason VARCHAR(300) NULL,
        created_by BIGINT NOT NULL,
        approved_by BIGINT NULL,
        approved_at DATETIME NULL,
        expires_at DATETIME NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_grant_scope (provider, status, tenant_id),
        INDEX idx_grant_expiry (status, expires_at))");

    // One row per billable request. idempotency_key makes a request impossible to send twice.
    $db->exec("CREATE TABLE IF NOT EXISTS spend_operations (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        grant_id BIGINT NOT NULL,
        tenant_id BIGINT NOT NULL,
        provider VARCHAR(30) NOT NULL,
        model VARCHAR(190) NOT NULL,
        operation VARCHAR(40) NOT NULL,
        idempotency_key VARCHAR(190) NOT NULL,
        quote JSON NOT NULL,
        max_micros BIGINT NOT NULL,
        status VARCHAR(12) NOT NULL DEFAULT 'reserved',
        remote_ref VARCHAR(190) NULL,
        actual_micros BIGINT NULL,
        note VARCHAR(300) NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        settled_at DATETIME NULL,
        UNIQUE KEY uq_spend_key (idempotency_key),
        INDEX idx_op_grant (grant_id, status),
        INDEX idx_op_remote (provider, remote_ref),
        INDEX idx_op_status (status, updated_at))");

    // Emergency stop per provider ('*' = everything).
    $db->exec("CREATE TABLE IF NOT EXISTS spend_switches (
        provider VARCHAR(30) PRIMARY KEY,
        stopped BOOLEAN NOT NULL DEFAULT TRUE,
        reason VARCHAR(300) NOT NULL,
        changed_by BIGINT NOT NULL,
        changed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP)");

    // Charges taken from provider invoices or usage exports, for reconciliation.
    $db->exec("CREATE TABLE IF NOT EXISTS provider_charges (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        provider VARCHAR(30) NOT NULL,
        external_ref VARCHAR(190) NOT NULL,
        remote_ref VARCHAR(190) NULL,
        amount_micros BIGINT NOT NULL,
        currency CHAR(3) NOT NULL,
        occurred_at DATETIME NOT NULL,
        source VARCHAR(20) NOT NULL,
        operation_id BIGINT NULL,
        imported_by BIGINT NOT NULL,
        imported_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        acknowledged_by BIGINT NULL,
        acknowledged_note VARCHAR(300) NULL,
        UNIQUE KEY uq_charge (provider, external_ref),
        INDEX idx_charge_remote (provider, remote_ref))");

    // LLM "free" routes: the operator states how the account is protected from charges.
    db_add_column($db, 'ai_models', 'billing_attestation', 'VARCHAR(30) NULL');
    db_add_column($db, 'ai_models', 'billing_attested_at', 'DATE NULL');
    db_add_column($db, 'ai_models', 'billing_evidence', 'VARCHAR(500) NULL');
};
