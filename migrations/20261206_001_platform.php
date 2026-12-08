<?php
declare(strict_types=1);
// Platform administration: roles, super-admin, audit trail, login throttling.
return function (PDO $db): void {
    db_add_column($db, 'users', 'role', "VARCHAR(20) NOT NULL DEFAULT 'owner'");
    db_add_column($db, 'users', 'platform_admin', 'BOOLEAN NOT NULL DEFAULT FALSE');
    db_add_column($db, 'users', 'active', 'BOOLEAN NOT NULL DEFAULT TRUE');
    db_add_column($db, 'users', 'created_at', 'TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP');
    db_add_column($db, 'tenants', 'created_at', 'TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP');
    db_add_column($db, 'tenants', 'suspended_reason', 'VARCHAR(255) NULL');
    db_add_column($db, 'tenants', 'storage_limit_mb', 'INT NOT NULL DEFAULT 2048');
    db_add_column($db, 'tenants', 'monthly_task_limit', 'INT NOT NULL DEFAULT 500');
    $db->exec('CREATE TABLE IF NOT EXISTS audit_log (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        actor_user_id BIGINT NULL,
        tenant_id BIGINT NULL,
        action VARCHAR(60) NOT NULL,
        target VARCHAR(120) NULL,
        detail JSON NULL,
        ip VARCHAR(45) NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX(tenant_id, id), INDEX(actor_user_id, id), INDEX(action, id))');
    $db->exec('CREATE TABLE IF NOT EXISTS login_attempts (
        throttle_key CHAR(64) PRIMARY KEY,
        failures INT NOT NULL DEFAULT 0,
        locked_until DATETIME NULL,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP)');
    // Existing tables lacked tenant indexes / FKs used by isolation checks.
    db_add_index($db, 'jobs', 'jobs_tenant', 'INDEX jobs_tenant (tenant_id, id)');
    // The first user of the first tenant (created by bin/install.php) is the platform owner.
    $db->exec('UPDATE users SET platform_admin=1 WHERE id=(SELECT id FROM (SELECT MIN(id) id FROM users) x) AND NOT EXISTS (SELECT 1 FROM (SELECT 1 FROM users WHERE platform_admin=1) y)');
};
