<?php
declare(strict_types=1);
// Subscriptions and invoicing (sandbox first). See src/Billing.php. Money in micro-units.
return static function (PDO $db): void {
    $db->exec("CREATE TABLE IF NOT EXISTS billing_tax_rates (
        code VARCHAR(30) PRIMARY KEY,
        label VARCHAR(120) NOT NULL,
        rate_bp INT NOT NULL,
        legal_note VARCHAR(300) NOT NULL DEFAULT '',
        active BOOLEAN NOT NULL DEFAULT TRUE)");
    // Plans are immutable once subscribed: a price change is a new plan code.
    $db->exec("CREATE TABLE IF NOT EXISTS billing_plans (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        code VARCHAR(40) NOT NULL UNIQUE,
        name VARCHAR(120) NOT NULL,
        currency CHAR(3) NOT NULL,
        price_micros BIGINT NOT NULL,
        interval_months TINYINT NOT NULL DEFAULT 1,
        entitlements JSON NOT NULL,
        active BOOLEAN NOT NULL DEFAULT TRUE,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)");
    $db->exec("CREATE TABLE IF NOT EXISTS billing_profiles (
        tenant_id BIGINT PRIMARY KEY,
        legal_name VARCHAR(200) NOT NULL,
        tax_id VARCHAR(40) NOT NULL DEFAULT '',
        address VARCHAR(400) NOT NULL DEFAULT '',
        country CHAR(2) NOT NULL,
        email VARCHAR(190) NOT NULL,
        tax_code VARCHAR(30) NOT NULL,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP)");
    $db->exec("CREATE TABLE IF NOT EXISTS billing_subscriptions (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        tenant_id BIGINT NOT NULL,
        plan_id BIGINT NOT NULL,
        status VARCHAR(12) NOT NULL DEFAULT 'incomplete',
        current_period_start DATETIME NOT NULL,
        current_period_end DATETIME NOT NULL,
        cancel_at_period_end BOOLEAN NOT NULL DEFAULT FALSE,
        past_due_since DATETIME NULL,
        canceled_at DATETIME NULL,
        provider VARCHAR(20) NOT NULL DEFAULT 'sandbox',
        provider_ref VARCHAR(190) NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_sub_tenant (tenant_id, status),
        INDEX idx_sub_renew (status, current_period_end))");
    // Gapless numbering per series (correlative invoices).
    $db->exec("CREATE TABLE IF NOT EXISTS billing_sequences (
        series VARCHAR(20) PRIMARY KEY,
        last_number BIGINT NOT NULL DEFAULT 0)");
    $db->exec("CREATE TABLE IF NOT EXISTS billing_invoices (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        tenant_id BIGINT NOT NULL,
        subscription_id BIGINT NULL,
        series VARCHAR(20) NOT NULL,
        number BIGINT NOT NULL,
        period_start DATETIME NULL,
        period_end DATETIME NULL,
        currency CHAR(3) NOT NULL,
        subtotal_micros BIGINT NOT NULL,
        tax_code VARCHAR(30) NOT NULL,
        tax_rate_bp INT NOT NULL,
        tax_micros BIGINT NOT NULL,
        total_micros BIGINT NOT NULL,
        line_items JSON NOT NULL,
        customer JSON NOT NULL,
        status VARCHAR(14) NOT NULL DEFAULT 'open',
        issued_at DATETIME NOT NULL,
        due_at DATETIME NOT NULL,
        paid_at DATETIME NULL,
        mode VARCHAR(8) NOT NULL DEFAULT 'sandbox',
        UNIQUE KEY uq_invoice_number (series, number),
        UNIQUE KEY uq_invoice_period (subscription_id, period_start),
        INDEX idx_invoice_tenant (tenant_id, id),
        INDEX idx_invoice_status (status, due_at))");
    $db->exec("CREATE TABLE IF NOT EXISTS billing_payments (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        invoice_id BIGINT NOT NULL,
        provider VARCHAR(20) NOT NULL,
        provider_ref VARCHAR(190) NOT NULL,
        amount_micros BIGINT NOT NULL,
        currency CHAR(3) NOT NULL,
        status VARCHAR(12) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_payment (provider, provider_ref))");
    // Every webhook delivery, verified or not; event_id makes processing idempotent.
    $db->exec("CREATE TABLE IF NOT EXISTS billing_webhook_events (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        provider VARCHAR(20) NOT NULL,
        event_id VARCHAR(190) NOT NULL,
        type VARCHAR(60) NOT NULL,
        payload_sha256 CHAR(64) NOT NULL,
        result VARCHAR(300) NOT NULL DEFAULT '',
        received_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_event (provider, event_id))");
    $db->exec("CREATE TABLE IF NOT EXISTS billing_usage (
        tenant_id BIGINT NOT NULL,
        period CHAR(7) NOT NULL,
        entitlement VARCHAR(40) NOT NULL,
        used INT NOT NULL DEFAULT 0,
        PRIMARY KEY (tenant_id, period, entitlement))");
};
