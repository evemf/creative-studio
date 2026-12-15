<?php
declare(strict_types=1);

/**
 * Versioned, idempotent migrations portable across MySQL 5.7/8 and MariaDB.
 * Each file in /migrations returns a callable(PDO): void. Applied versions are
 * recorded in schema_migrations; a migration is never applied twice.
 */
function migrations_dir(): string { return dirname(__DIR__).'/migrations'; }

function db_column_exists(PDO $db, string $table, string $column): bool {
    $s = $db->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?');
    $s->execute([$table, $column]);
    return (bool)$s->fetchColumn();
}

function db_index_exists(PDO $db, string $table, string $index): bool {
    $s = $db->prepare('SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND INDEX_NAME=?');
    $s->execute([$table, $index]);
    return (bool)$s->fetchColumn();
}

function db_add_column(PDO $db, string $table, string $column, string $definition): void {
    if (!preg_match('/^[a-z_]+$/D', $table) || !preg_match('/^[a-z_][a-z0-9_]*$/D', $column)) throw new InvalidArgumentException('Bad identifier');
    if (!db_column_exists($db, $table, $column)) $db->exec("ALTER TABLE `$table` ADD COLUMN `$column` $definition");
}

function db_add_index(PDO $db, string $table, string $index, string $definition): void {
    if (!db_index_exists($db, $table, $index)) $db->exec("ALTER TABLE `$table` ADD $definition");
}

/** @return list<string> versions applied in this run */
function migrations_run(PDO $db, ?string $dir = null): array {
    $dir ??= migrations_dir();
    $db->exec('CREATE TABLE IF NOT EXISTS schema_migrations (version VARCHAR(80) PRIMARY KEY, applied_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)');
    $lock = $db->query("SELECT GET_LOCK('studio_migrations', 30)")->fetchColumn();
    if (!$lock) throw new RuntimeException('Another migration is running');
    $applied = [];
    try {
        $done = array_flip($db->query('SELECT version FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN));
        $files = glob($dir.'/*.php') ?: [];
        sort($files, SORT_STRING);
        foreach ($files as $file) {
            $version = basename($file, '.php');
            if (isset($done[$version])) continue;
            $migration = require $file;
            if (!is_callable($migration)) throw new RuntimeException("Migration $version is not callable");
            // DDL auto-commits in MySQL: each step must itself be idempotent.
            $migration($db);
            $db->prepare('INSERT INTO schema_migrations(version) VALUES(?)')->execute([$version]);
            $applied[] = $version;
        }
    } finally {
        $db->query("SELECT RELEASE_LOCK('studio_migrations')");
    }
    return $applied;
}

function schema_apply_base(PDO $db, string $schemaFile): void {
    if (!is_file($schemaFile) || !is_readable($schemaFile)) throw new RuntimeException('Base schema missing or unreadable');
    $schema = file_get_contents($schemaFile);
    if ($schema === false || trim($schema) === '') throw new RuntimeException('Base schema empty or unreadable');
    foreach (explode(';', $schema) as $sql) if (trim($sql) !== '') $db->exec($sql);
    if (!db_column_exists($db, 'publications', 'format')) $db->exec("ALTER TABLE publications ADD COLUMN format VARCHAR(20) NOT NULL DEFAULT 'feed'");
}
