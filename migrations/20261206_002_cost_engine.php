<?php
declare(strict_types=1);
// Cost Engine + Intelligence Engine persistence. Money is stored as integer
// micro-units (1 USD = 1_000_000) to avoid float rounding.
return function (PDO $db): void {
    $db->exec("CREATE TABLE IF NOT EXISTS ai_models (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        provider VARCHAR(30) NOT NULL,
        model VARCHAR(190) NOT NULL,
        label VARCHAR(190) NOT NULL DEFAULT '',
        cost_class VARCHAR(20) NOT NULL DEFAULT 'unknown',
        input_micros_per_mtok BIGINT NULL,
        output_micros_per_mtok BIGINT NULL,
        daily_request_limit INT NULL,
        commercial_use VARCHAR(10) NOT NULL DEFAULT 'unknown',
        license VARCHAR(120) NOT NULL DEFAULT '',
        data_policy VARCHAR(255) NOT NULL DEFAULT '',
        stages JSON NULL,
        languages JSON NULL,
        quality TINYINT NOT NULL DEFAULT 3,
        priority INT NOT NULL DEFAULT 0,
        enabled BOOLEAN NOT NULL DEFAULT FALSE,
        verified_at DATE NULL,
        notes TEXT NULL,
        UNIQUE KEY(provider, model))");
    $db->exec("CREATE TABLE IF NOT EXISTS ai_model_access (
        tenant_id BIGINT NOT NULL, model_id BIGINT NOT NULL, allowed BOOLEAN NOT NULL DEFAULT TRUE,
        PRIMARY KEY(tenant_id, model_id), FOREIGN KEY(model_id) REFERENCES ai_models(id))");
    // tenant_id 0 = platform-wide budget.
    $db->exec("CREATE TABLE IF NOT EXISTS budgets (
        tenant_id BIGINT NOT NULL,
        period CHAR(7) NOT NULL,
        limit_micros BIGINT NOT NULL DEFAULT 0,
        reserved_micros BIGINT NOT NULL DEFAULT 0,
        spent_micros BIGINT NOT NULL DEFAULT 0,
        PRIMARY KEY(tenant_id, period))");
    $db->exec("CREATE TABLE IF NOT EXISTS cost_policies (
        tenant_id BIGINT PRIMARY KEY,
        paid_policy VARCHAR(20) NOT NULL DEFAULT 'block',
        auto_approve_below_micros BIGINT NOT NULL DEFAULT 0,
        monthly_limit_micros BIGINT NOT NULL DEFAULT 0,
        alert_ratio DECIMAL(4,2) NOT NULL DEFAULT 0.80)");
    $db->exec("CREATE TABLE IF NOT EXISTS cost_reservations (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        tenant_id BIGINT NOT NULL,
        period CHAR(7) NOT NULL,
        idempotency_key VARCHAR(190) NOT NULL UNIQUE,
        model_id BIGINT NOT NULL,
        task_ref VARCHAR(120) NOT NULL,
        estimated_micros BIGINT NOT NULL,
        actual_micros BIGINT NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'reserved',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        settled_at DATETIME NULL,
        INDEX(tenant_id, status), INDEX(status, created_at))");
    $db->exec("CREATE TABLE IF NOT EXISTS cost_authorizations (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        tenant_id BIGINT NOT NULL,
        task_ref VARCHAR(120) NOT NULL,
        model_id BIGINT NOT NULL,
        estimated_micros BIGINT NOT NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'pending',
        approver VARCHAR(10) NOT NULL DEFAULT 'client',
        decided_by BIGINT NULL,
        decided_at DATETIME NULL,
        consumed BOOLEAN NOT NULL DEFAULT FALSE,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX(tenant_id, task_ref),
        INDEX(status, tenant_id))");
    $db->exec("CREATE TABLE IF NOT EXISTS free_usage_daily (
        model_id BIGINT NOT NULL, day DATE NOT NULL, requests INT NOT NULL DEFAULT 0,
        PRIMARY KEY(model_id, day))");
    $db->exec("CREATE TABLE IF NOT EXISTS ai_calls (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        tenant_id BIGINT NOT NULL,
        task_ref VARCHAR(120) NOT NULL,
        stage VARCHAR(30) NOT NULL,
        model_id BIGINT NULL,
        provider VARCHAR(30) NOT NULL DEFAULT '',
        model VARCHAR(190) NOT NULL DEFAULT '',
        cost_class VARCHAR(20) NOT NULL DEFAULT '',
        status VARCHAR(20) NOT NULL,
        latency_ms INT NULL,
        tokens_in INT NULL,
        tokens_out INT NULL,
        cost_micros BIGINT NOT NULL DEFAULT 0,
        cache_hit BOOLEAN NOT NULL DEFAULT FALSE,
        error_class VARCHAR(40) NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX(tenant_id, id), INDEX(model_id, id))");
    $db->exec("CREATE TABLE IF NOT EXISTS ai_cache (
        cache_key CHAR(64) PRIMARY KEY,
        tenant_id BIGINT NOT NULL,
        stage VARCHAR(30) NOT NULL,
        response JSON NOT NULL,
        hits INT NOT NULL DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        expires_at DATETIME NOT NULL,
        INDEX(tenant_id), INDEX(expires_at))");
    $db->exec("CREATE TABLE IF NOT EXISTS provider_health (
        model_id BIGINT PRIMARY KEY,
        consecutive_failures INT NOT NULL DEFAULT 0,
        open_until DATETIME NULL,
        last_error VARCHAR(40) NULL,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP)");
    $db->exec("CREATE TABLE IF NOT EXISTS notifications (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        tenant_id BIGINT NULL,
        audience VARCHAR(10) NOT NULL DEFAULT 'client',
        level VARCHAR(10) NOT NULL DEFAULT 'info',
        kind VARCHAR(40) NOT NULL,
        message VARCHAR(500) NOT NULL,
        dedupe_key VARCHAR(190) NULL UNIQUE,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        read_at DATETIME NULL,
        INDEX(tenant_id, read_at), INDEX(audience, read_at))");
};
