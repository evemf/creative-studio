<?php
declare(strict_types=1);
// Incremental, recoverable indexing and low-memory semantic search:
//  - indexed_sha256 / indexed_model: skip re-indexing identical content;
//  - attempts / next_attempt_at: bounded retries instead of sources stuck in 'failed';
//  - embedding_bits: 1 bit per dimension (128 bytes for 1024 dims) for a Hamming pre-filter,
//    so a query does not need to load every float vector.
return static function (PDO $db): void {
    $add = static function (string $table, string $column, string $def) use ($db): void {
        if (!db_column_exists($db, $table, $column)) $db->exec("ALTER TABLE `$table` ADD COLUMN `$column` $def");
    };
    $add('knowledge_sources', 'indexed_sha256', 'CHAR(64) NULL');
    $add('knowledge_sources', 'indexed_model', 'VARCHAR(140) NULL');
    $add('knowledge_sources', 'attempts', 'INT NOT NULL DEFAULT 0');
    $add('knowledge_sources', 'next_attempt_at', "DATETIME NOT NULL DEFAULT '2000-01-01 00:00:00'");
    $add('knowledge_chunks', 'embedding_bits', 'VARBINARY(320) NULL');
    // Sources indexed before this migration get their 1-bit vectors computed from stored floats (no model call).
    $db->exec("UPDATE knowledge_sources SET indexed_sha256=content_sha256, indexed_model=NULL, status='pending' WHERE status='indexed'");
    db_add_index($db, 'knowledge_chunks', 'idx_chunk_vec', 'INDEX idx_chunk_vec (tenant_id, embedding_model, dims, id)');
};
