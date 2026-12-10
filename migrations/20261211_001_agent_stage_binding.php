<?php
declare(strict_types=1);
// A tenant can bind one active agent to each campaign stage (strategy, script, copy, creative, review):
// the orchestrator then runs that agent (its model, tools, knowledge and memory) for the stage.
return static function (PDO $db): void {
    if (!db_column_exists($db, 'agents', 'stage')) $db->exec('ALTER TABLE agents ADD COLUMN stage VARCHAR(20) NULL');
    db_add_index($db, 'agents', 'uq_agent_stage', 'UNIQUE INDEX uq_agent_stage (tenant_id, stage)');
};
