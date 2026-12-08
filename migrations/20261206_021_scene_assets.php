<?php
declare(strict_types=1);
// Clip assigned to each scene of a campaign run, used by the autonomous render.
return static function (PDO $db): void {
    $db->exec("CREATE TABLE IF NOT EXISTS orch_scene_assets (
        run_id BIGINT NOT NULL,
        scene_index INT NOT NULL,
        tenant_id BIGINT NOT NULL,
        resource_id BIGINT NOT NULL,
        assigned_by BIGINT NULL,
        assigned_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (run_id, scene_index),
        INDEX idx_scene_tenant (tenant_id, run_id))");
};
