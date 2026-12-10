<?php
declare(strict_types=1);
// Model centre: real evaluation results and revision checks of the registry (src/ModelRegistry.php).
return static function (PDO $db): void {
    $db->exec("CREATE TABLE IF NOT EXISTS model_evaluations (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        model_key VARCHAR(40) NOT NULL,
        task VARCHAR(40) NOT NULL,
        metric VARCHAR(60) NOT NULL,
        value DECIMAL(12,4) NOT NULL,
        unit VARCHAR(12) NOT NULL,
        passed BOOLEAN NOT NULL,
        detail JSON NULL,
        evaluated_by BIGINT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_eval_model (model_key, task, metric, id))");
    $db->exec("CREATE TABLE IF NOT EXISTS model_checks (
        model_key VARCHAR(40) PRIMARY KEY,
        latest_revision VARCHAR(40) NULL,
        latest_license VARCHAR(120) NULL,
        update_available BOOLEAN NOT NULL DEFAULT FALSE,
        checked_at DATETIME NOT NULL,
        error VARCHAR(120) NULL)");
};
