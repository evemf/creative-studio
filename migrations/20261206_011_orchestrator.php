<?php
declare(strict_types=1);
// Persistent multi-agent orchestrator: runs (campaigns), tasks as a DAG with
// leases, retries, approvals and versioned outputs, plus an event log.
return static function (PDO $db): void {
    $db->exec("CREATE TABLE IF NOT EXISTS orch_runs (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        tenant_id BIGINT NOT NULL,
        brand_id BIGINT NOT NULL,
        job_id BIGINT NULL UNIQUE,
        kind VARCHAR(30) NOT NULL DEFAULT 'campaign',
        mode VARCHAR(12) NOT NULL DEFAULT 'assisted',
        status VARCHAR(20) NOT NULL DEFAULT 'running',
        priority INT NOT NULL DEFAULT 0,
        budget_micros BIGINT NULL,
        input JSON NOT NULL,
        idempotency_key VARCHAR(120) NULL UNIQUE,
        created_by BIGINT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX(tenant_id, status, id), INDEX(status, priority),
        FOREIGN KEY(tenant_id) REFERENCES tenants(id), FOREIGN KEY(brand_id) REFERENCES brands(id))");
    $db->exec("CREATE TABLE IF NOT EXISTS orch_tasks (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        run_id BIGINT NOT NULL,
        tenant_id BIGINT NOT NULL,
        task_key VARCHAR(40) NOT NULL,
        capability VARCHAR(30) NOT NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'pending',
        block_reason VARCHAR(20) NULL,
        priority INT NOT NULL DEFAULT 0,
        attempts INT NOT NULL DEFAULT 0,
        max_attempts INT NOT NULL DEFAULT 3,
        timeout_seconds INT NOT NULL DEFAULT 300,
        available_at DATETIME NOT NULL DEFAULT '2000-01-01 00:00:00',
        lease_owner VARCHAR(80) NULL,
        lease_expires_at DATETIME NULL,
        requires_approval BOOLEAN NOT NULL DEFAULT FALSE,
        worker_id BIGINT NULL,
        version INT NOT NULL DEFAULT 1,
        revisions INT NOT NULL DEFAULT 0,
        input JSON NULL,
        output JSON NULL,
        error VARCHAR(300) NULL,
        approved_by BIGINT NULL,
        started_at DATETIME NULL,
        finished_at DATETIME NULL,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY(run_id, task_key),
        INDEX(status, available_at), INDEX(tenant_id, status), INDEX(worker_id, status),
        FOREIGN KEY(run_id) REFERENCES orch_runs(id) ON DELETE CASCADE)");
    $db->exec("CREATE TABLE IF NOT EXISTS orch_deps (
        task_id BIGINT NOT NULL,
        depends_on BIGINT NOT NULL,
        PRIMARY KEY(task_id, depends_on), INDEX(depends_on),
        FOREIGN KEY(task_id) REFERENCES orch_tasks(id) ON DELETE CASCADE,
        FOREIGN KEY(depends_on) REFERENCES orch_tasks(id) ON DELETE CASCADE)");
    $db->exec("CREATE TABLE IF NOT EXISTS orch_task_versions (
        task_id BIGINT NOT NULL,
        version INT NOT NULL,
        output JSON NULL,
        feedback TEXT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY(task_id, version),
        FOREIGN KEY(task_id) REFERENCES orch_tasks(id) ON DELETE CASCADE)");
    $db->exec("CREATE TABLE IF NOT EXISTS orch_events (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        tenant_id BIGINT NOT NULL,
        run_id BIGINT NOT NULL,
        task_id BIGINT NULL,
        type VARCHAR(40) NOT NULL,
        detail JSON NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX(tenant_id, run_id, id), INDEX(run_id, id))");
};
