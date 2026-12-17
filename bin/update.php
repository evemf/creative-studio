<?php
declare(strict_types=1);
/**
 * Safe update of an existing installation from this release folder.
 *
 *   php bin/update.php --target=/ruta/instalacion [--dry-run] [--remove-obsolete] [--skip-db-backup]
 *   php bin/update.php --target=/ruta/instalacion --rollback=AAAAmmdd-HHMMSS
 *
 * Steps: preflight → backup (code tar.gz + database SQL) → copy release files →
 * obsolete-file report (moved to the backup with --remove-obsolete) → migrations
 * → MANIFEST. Never touches config.php, .env, private-assets/, private-voices/,
 * backups/ or .git/. The database is restored manually (command printed).
 */
if (PHP_SAPI !== 'cli') exit(1);
$opt = getopt('', ['target:', 'dry-run', 'remove-obsolete', 'skip-db-backup', 'rollback:']);
$release = realpath(dirname(__DIR__));
$target = isset($opt['target']) ? rtrim((string)$opt['target'], '/') : '';
$dry = isset($opt['dry-run']);
$say = fn(string $m) => print($m.PHP_EOL);
$fail = function (string $m): never { fwrite(STDERR, "ERROR: $m\n"); exit(1); };

if ($target === '' || !is_dir($target)) $fail('Indica --target con la carpeta de la instalación existente.');
$target = realpath($target);
if ($target === $release) $fail('Descomprime la nueva versión en otra carpeta y ejecuta este script desde ella.');
const PROTECTED_PATHS = ['.campaign-images.json', 'runtime-config', 'config.php', '.env', 'ai-routes.php', 'private-assets', 'private-voices', 'backups', '.git', 'uploads', 'data', 'storage', 'vendor', 'node_modules'];
$isProtected = function (string $rel): bool {
    foreach (PROTECTED_PATHS as $p) if ($rel === $p || str_starts_with($rel, $p.'/')) return true;
    return str_starts_with(basename($rel), '.env');
};

/** @return array<string,string> relative path => sha256 */
$scan = function (string $root) use ($isProtected): array {
    $out = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if (!$f->isFile()) continue;
        $rel = substr($f->getPathname(), strlen($root) + 1);
        if ($isProtected($rel) || $rel === 'MANIFEST.txt') continue;
        $out[$rel] = hash_file('sha256', $f->getPathname());
    }
    ksort($out);
    return $out;
};
$readManifest = function (string $file): array {
    $m = [];
    if (is_file($file)) foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $l) if (preg_match('/^([a-f0-9]{64})  (.+)$/', $l, $x)) $m[$x[2]] = $x[1];
    return $m;
};

// ---------------------------------------------------------------- rollback
if (isset($opt['rollback'])) {
    $ts = (string)$opt['rollback'];
    if (!preg_match('/^\d{8}-\d{6}$/D', $ts) || !is_file($tar = "$target/backups/$ts/code.tar.gz")) $fail('Copia no encontrada: backups/'.$ts);
    $say("Restaurando código desde backups/$ts …");
    $current = $scan($target);
    $phar = new PharData($tar);
    $listed = [];
    foreach (new RecursiveIteratorIterator($phar) as $f) $listed[] = substr($f->getPathname(), strlen('phar://'.$tar) + 1);
    foreach (array_diff(array_keys($current), $listed) as $extra) if (!$dry) unlink("$target/$extra");
    if (!$dry) $phar->extractTo($target, null, true);
    $say('Código restaurado. Para restaurar también la base de datos:');
    $say("  gunzip -c $target/backups/$ts/database.sql.gz | mysql -u USUARIO -p NOMBRE_BD");
    exit(0);
}

// ---------------------------------------------------------------- preflight
$say("Nueva versión: $release");
$say("Instalación:   $target");
if (!is_file("$target/config.php")) $fail('La instalación no tiene config.php.');
foreach (['pdo_mysql', 'mbstring', 'curl', 'sodium', 'fileinfo', 'zlib', 'phar'] as $ext) if (!extension_loaded($ext)) $fail("Falta la extensión PHP $ext.");
if (PHP_VERSION_ID < 80300) $fail('Se requiere PHP 8.3 o superior.');
$new = $scan($release);
$cur = $scan($target);
$oldManifest = $readManifest("$target/MANIFEST.txt");
$changed = array_keys(array_filter($new, fn($h, $p) => ($cur[$p] ?? null) !== $h, ARRAY_FILTER_USE_BOTH));
// Obsolete: shipped by the previous release (manifest) or living in code folders, and absent now.
$codeDirs = ['src/', 'public/', 'bin/', 'migrations/', 'tests/', 'docs/', 'gpu-workers/'];
$candidates = $oldManifest ? array_keys($oldManifest) : array_filter(array_keys($cur), fn($p) => (bool)array_filter($codeDirs, fn($d) => str_starts_with($p, $d)) || !str_contains($p, '/'));
$obsolete = array_values(array_filter($candidates, fn($p) => !isset($new[$p]) && isset($cur[$p]) && !$isProtected($p)));
$say(sprintf('Archivos nuevos o modificados: %d · obsoletos detectados: %d', count($changed), count($obsolete)));
foreach (array_slice($obsolete, 0, 50) as $p) $say("  obsoleto: $p");
if ($dry) { $say('Simulación terminada (--dry-run): no se ha modificado nada.'); exit(0); }

// ---------------------------------------------------------------- backup
$ts = gmdate('Ymd-His');
$dir = "$target/backups/$ts";
if (!mkdir($dir, 0700, true)) $fail('No se puede crear la carpeta de copias.');
file_put_contents("$target/backups/.htaccess", "Require all denied\nDeny from all\n");
$tarFile = "$dir/code.tar";
$phar = new PharData($tarFile);
foreach (array_keys($cur) as $p) $phar->addFile("$target/$p", $p);
if (is_file("$target/MANIFEST.txt")) $phar->addFile("$target/MANIFEST.txt", 'MANIFEST.txt');
$phar->compress(Phar::GZ);
unset($phar);
unlink($tarFile);
$say("Copia del código: backups/$ts/code.tar.gz");
if (!isset($opt['skip-db-backup'])) {
    $cfg = require "$target/config.php";
    try {
        $db = new PDO($cfg['dsn'], $cfg['user'], $cfg['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]);
        $gz = gzopen("$dir/database.sql.gz", 'wb6');
        gzwrite($gz, "-- Creative Studio backup $ts UTC\nSET FOREIGN_KEY_CHECKS=0;\n");
        foreach ($db->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM) as [$table, $type]) {
            if ($type !== 'BASE TABLE') continue;
            $create = $db->query("SHOW CREATE TABLE `$table`")->fetch(PDO::FETCH_NUM)[1];
            gzwrite($gz, "DROP TABLE IF EXISTS `$table`;\n$create;\n");
            // Generated columns are recomputed by the server and refuse explicit values on restore: dump
            // only stored data, with the column list so the INSERT does not depend on column order.
            $cols = array_values(array_map(fn($c) => $c['Field'], array_filter($db->query("SHOW COLUMNS FROM `$table`")->fetchAll(PDO::FETCH_ASSOC), fn($c) => !str_contains(strtoupper((string)$c['Extra']), 'GENERATED'))));
            $list = '`'.implode('`,`', array_map(fn($c) => str_replace('`', '``', $c), $cols)).'`';
            $rows = $db->query("SELECT $list FROM `$table`", PDO::FETCH_NUM);
            $batch = [];
            foreach ($rows as $r) {
                $batch[] = '('.implode(',', array_map(fn($v) => $v === null ? 'NULL' : $db->quote((string)$v), $r)).')';
                if (count($batch) >= 200) { gzwrite($gz, "INSERT INTO `$table` ($list) VALUES ".implode(',', $batch).";\n"); $batch = []; }
            }
            if ($batch) gzwrite($gz, "INSERT INTO `$table` ($list) VALUES ".implode(',', $batch).";\n");
        }
        gzwrite($gz, "SET FOREIGN_KEY_CHECKS=1;\n");
        gzclose($gz);
        $say("Copia de la base de datos: backups/$ts/database.sql.gz");
    } catch (Throwable $e) {
        $fail('No se pudo copiar la base de datos ('.$e->getMessage().'). No se ha modificado nada; usa --skip-db-backup solo si ya tienes una copia.');
    }
}

// ---------------------------------------------------------------- apply
try {
    foreach ($changed as $p) {
        $dest = "$target/$p";
        if (!is_dir(dirname($dest)) && !mkdir(dirname($dest), 0755, true)) throw new RuntimeException("No se puede crear ".dirname($p));
        if (!copy("$release/$p", $dest.'.tmp-update') || !rename($dest.'.tmp-update', $dest)) throw new RuntimeException("No se puede escribir $p");
        if (str_starts_with($p, 'bin/') || str_ends_with($p, '.sh')) @chmod($dest, 0755);
    }
    if ($obsolete && isset($opt['remove-obsolete'])) {
        foreach ($obsolete as $p) {
            if (!is_dir(dirname("$dir/obsolete/$p"))) mkdir(dirname("$dir/obsolete/$p"), 0700, true);
            rename("$target/$p", "$dir/obsolete/$p");
        }
        $say(count($obsolete).' archivos obsoletos movidos a backups/'.$ts.'/obsolete/');
    } elseif ($obsolete) {
        $say('Archivos obsoletos conservados. Revísalos y vuelve a ejecutar con --remove-obsolete para retirarlos.');
    }
    $out = []; exec('STUDIO_CONFIG='.escapeshellarg("$target/config.php").' '.escapeshellarg(PHP_BINARY).' '.escapeshellarg("$target/bin/migrate.php").' 2>&1', $out, $code); // always the target's own configuration
    foreach ($out as $l) $say('  '.$l);
    if ($code !== 0) throw new RuntimeException('Las migraciones han fallado');
    $lines = [];
    foreach ($new as $p => $h) $lines[] = "$h  $p";
    file_put_contents("$target/MANIFEST.txt", implode("\n", $lines)."\n");
} catch (Throwable $e) {
    fwrite(STDERR, 'ERROR: '.$e->getMessage()."\nPara volver atrás: php bin/update.php --target=$target --rollback=$ts\n");
    exit(1);
}
$say("Actualización completada. Copia de seguridad en backups/$ts (rollback: --rollback=$ts).");
