<?php
declare(strict_types=1);
// bin/update.php against a throwaway installation that uses the *_test database.
require __DIR__.'/bootstrap.php';

$db = test_db_fresh();
$db->exec("INSERT INTO tenants(name) VALUES('Dato que debe sobrevivir')");
$tmp = sys_get_temp_dir().'/studio-update-'.bin2hex(random_bytes(4));
$old = "$tmp/install";
mkdir("$old/src", 0777, true); mkdir("$old/bin", 0777, true); mkdir("$old/private-assets", 0777, true); mkdir("$old/.git", 0777, true);
$config = "<?php return ['dsn'=>".var_export(getenv('STUDIO_TEST_DSN'), true).",'user'=>".var_export((string)getenv('STUDIO_TEST_USER'), true).",'password'=>".var_export((string)getenv('STUDIO_TEST_PASS'), true).",'mi_ajuste'=>'local'];";
file_put_contents("$old/config.php", $config);
file_put_contents("$old/private-assets/foto", 'privado');
file_put_contents("$old/.git/HEAD", 'ref: refs/heads/develop');
file_put_contents("$old/src/Legacy.php", '<?php // obsoleto');
file_put_contents("$old/src/core.php", '<?php // versión antigua');
$run = function (string $args) use ($old): array { exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(TEST_ROOT.'/bin/update.php').' --target='.escapeshellarg($old).' '.$args.' 2>&1', $out, $code); return [$code, implode("\n", $out)]; };

[$code, $out] = $run('--dry-run');
check($code === 0 && str_contains($out, 'obsoleto: src/Legacy.php'), 'simulación detecta archivos obsoletos');
check(file_get_contents("$old/src/core.php") === '<?php // versión antigua', 'la simulación no modifica nada');

[$code, $out] = $run('--remove-obsolete');
check($code === 0, "actualización correcta:\n$out");
check(file_get_contents("$old/config.php") === $config, 'config.php conservado');
check(file_get_contents("$old/private-assets/foto") === 'privado' && is_file("$old/.git/HEAD"), 'archivos privados e historial Git intactos');
check(!is_file("$old/src/Legacy.php"), 'obsoleto retirado de la instalación');
check(file_get_contents("$old/src/core.php") === file_get_contents(TEST_ROOT.'/src/core.php'), 'código actualizado');
preg_match('/backups\/(\d{8}-\d{6})/', $out, $m);
$ts = $m[1] ?? '';
check($ts !== '' && is_file("$old/backups/$ts/code.tar.gz") && is_file("$old/backups/$ts/obsolete/src/Legacy.php"), 'copia de código y de obsoletos');
$sql = gzdecode((string)file_get_contents("$old/backups/$ts/database.sql.gz"));
check(str_contains($sql, 'Dato que debe sobrevivir') && str_contains($sql, 'CREATE TABLE `tenants`'), 'copia de la base de datos con datos');
check(is_file("$old/MANIFEST.txt") && (int)$db->query("SELECT COUNT(*) FROM schema_migrations")->fetchColumn() >= 11, 'manifiesto escrito y migraciones aplicadas');
check((int)$db->query("SELECT COUNT(*) FROM tenants WHERE name='Dato que debe sobrevivir'")->fetchColumn() === 1, 'los datos siguen en la base de datos');

[$code, $out] = $run('--rollback='.$ts);
check($code === 0 && file_get_contents("$old/src/core.php") === '<?php // versión antigua' && is_file("$old/src/Legacy.php"), "rollback restaura el código:\n$out");
check(file_get_contents("$old/config.php") === $config && !is_file("$old/src/Orchestrator.php"), 'rollback conserva la configuración y retira archivos nuevos');
exec('rm -rf '.escapeshellarg($tmp));
echo 'Update integration OK ('.test_checks()." checks)\n";
