<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/Migrations.php';
if (PHP_SAPI !== 'cli') exit(1);
$db = db();
schema_apply_base($db, __DIR__.'/../schema.sql');
echo "Base schema applied\n";
foreach (migrations_run($db) as $v) echo "Applied $v\n";
echo "Migrations up to date\n";
