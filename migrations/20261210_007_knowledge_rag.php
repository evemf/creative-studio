<?php
declare(strict_types=1);
// Knowledge and memory with real retrieval: sources scoped to tenant → brand → agent,
// chunks with offsets, embeddings (float32) and a FULLTEXT index for keyword fallback.
// Legacy studio_knowledge_documents rows are imported once as pending sources.
return static function (PDO $db): void {
    $db->exec("CREATE TABLE IF NOT EXISTS knowledge_sources (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        tenant_id BIGINT NOT NULL,
        brand_id BIGINT NULL,
        agent_key VARCHAR(60) NULL,
        kind VARCHAR(20) NOT NULL,
        title VARCHAR(190) NOT NULL,
        origin VARCHAR(255) NULL,
        mime VARCHAR(100) NULL,
        body MEDIUMTEXT NOT NULL,
        content_sha256 CHAR(64) NOT NULL,
        scope_key VARCHAR(120) NOT NULL,
        version INT NOT NULL DEFAULT 1,
        status VARCHAR(12) NOT NULL DEFAULT 'pending',
        error VARCHAR(300) NULL,
        chunk_count INT NOT NULL DEFAULT 0,
        embedding_model VARCHAR(120) NULL,
        indexed_at DATETIME NULL,
        flags JSON NULL,
        created_by BIGINT NOT NULL DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_knowledge_content (tenant_id, scope_key, content_sha256),
        INDEX idx_knowledge_scope (tenant_id, brand_id, agent_key, kind),
        INDEX idx_knowledge_status (status, updated_at)) DEFAULT CHARSET=utf8mb4");
    $db->exec("CREATE TABLE IF NOT EXISTS knowledge_chunks (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        source_id BIGINT NOT NULL,
        tenant_id BIGINT NOT NULL,
        brand_id BIGINT NULL,
        agent_key VARCHAR(60) NULL,
        position INT NOT NULL,
        heading VARCHAR(255) NULL,
        text TEXT NOT NULL,
        char_start INT NOT NULL,
        char_end INT NOT NULL,
        chunk_sha256 CHAR(64) NOT NULL,
        embedding MEDIUMBLOB NULL,
        embedding_model VARCHAR(120) NULL,
        dims SMALLINT NULL,
        suspicious BOOLEAN NOT NULL DEFAULT FALSE,
        INDEX idx_chunk_source (source_id, position),
        INDEX idx_chunk_scope (tenant_id, brand_id, agent_key),
        INDEX idx_chunk_hash (tenant_id, chunk_sha256, embedding_model),
        FULLTEXT KEY ft_chunk_text (text)) DEFAULT CHARSET=utf8mb4");
    if ($db->query("SHOW TABLES LIKE 'studio_knowledge_documents'")->fetchColumn()) {
        $db->exec("INSERT IGNORE INTO knowledge_sources(tenant_id,brand_id,kind,title,origin,mime,body,content_sha256,scope_key,status)
            SELECT tenant_id, brand_id, 'document', LEFT(title,190), CONCAT('legacy:', id), 'text/plain', body, SHA2(body,256), CONCAT('b', brand_id), 'pending' FROM studio_knowledge_documents");
    }
};
