<?php
declare(strict_types=1);
// bin/bootstrap-superadmin.php is idempotent, never takes or prints a password, never leaks the activation
// link into non-interactive output and never alters an existing password or another tenant.
require __DIR__.'/bootstrap.php';
require_once TEST_ROOT.'/src/Auth.php';
$db = test_db_fresh();
$client = test_tenant($db, 'Client existent');
$db->prepare('INSERT INTO users(tenant_id,email,password,role) VALUES(?,?,?,?)')->execute([$client, 'client@example.test', password_hash('Client!pass1', PASSWORD_DEFAULT), 'owner']);
$base = require getenv('STUDIO_CONFIG');
$run = function (array $args, array $cfgExtra = []) use ($base): array {
    $cfg = tempnam(sys_get_temp_dir(), 'sa-cfg'); file_put_contents($cfg, '<?php return '.var_export($cfgExtra + $base + ['public_url' => 'https://studio.example.test'], true).';');
    $p = proc_open(array_merge([PHP_BINARY, TEST_ROOT.'/bin/bootstrap-superadmin.php'], $args), [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, ['STUDIO_CONFIG' => $cfg] + getenv());
    $out = stream_get_contents($pipes[1]); $err = stream_get_contents($pipes[2]); $code = proc_close($p); unlink($cfg);
    return [$code, $out, $err];
};
$user = fn() => ($s = $db->prepare('SELECT * FROM users WHERE email=?')) && $s->execute(['owner@example.test']) ? $s->fetch() : null;

// 1. Fresh account, no mail transport, non-interactive output: account created, link withheld.
[$code, $out, $err] = $run(['Owner@Example.test']);
check($code === 3, 'without mail and without a terminal the script stops with a clear exit code');
check(!preg_match('/recover\.php\?token=/', $out.$err), 'activation link never reaches non-interactive output');
$u = $user();
check($u && (int)$u['platform_admin'] === 1 && (int)$u['active'] === 1 && $u['role'] === 'owner', 'superadmin created (email normalised)');
check((int)$u['tenant_id'] !== $client, 'superadmin never lands in a client workspace');
check((int)$db->query('SELECT COUNT(*) FROM password_resets WHERE user_id='.(int)$u['id'])->fetchColumn() === 1, 'one-use activation token stored');
check(strlen((string)$db->query('SELECT token_hash FROM password_resets WHERE user_id='.(int)$u['id'])->fetchColumn()) === 64, 'only the token digest is stored');
$hash = $u['password'];

// 2. Re-run: idempotent, no new link, password untouched, no duplicate tenant.
$tenants = (int)$db->query('SELECT COUNT(*) FROM tenants')->fetchColumn();
[$code, $out] = $run(['owner@example.test']);
check($code === 0 && str_contains($out, 'no se ha modificado'), 're-run reports the existing account');
check($user()['password'] === $hash && (int)$db->query('SELECT COUNT(*) FROM tenants')->fetchColumn() === $tenants, 're-run changes neither password nor tenants');

// 3. Privileges repaired without touching the password.
$db->prepare("UPDATE users SET platform_admin=0,active=0,role='viewer',password=? WHERE email=?")->execute([password_hash('Owner!pass1', PASSWORD_DEFAULT), 'owner@example.test']);
$hash = $user()['password'];
[$code] = $run(['owner@example.test']);
$u = $user();
check($code === 0 && (int)$u['platform_admin'] === 1 && (int)$u['active'] === 1 && $u['role'] === 'owner' && $u['password'] === $hash, 'privileges repaired, password kept');

// 4. --new-link with a real SMTP server: delivered, link works end to end through recover.php logic.
$dir = sys_get_temp_dir().'/sa-mail-'.bin2hex(random_bytes(3)); mkdir($dir, 0700);
foreach (["openssl req -x509 -newkey rsa:2048 -nodes -days 2 -subj /CN=CA -keyout $dir/ca.key -out $dir/ca.pem", "openssl req -newkey rsa:2048 -nodes -subj /CN=localhost -keyout $dir/s.key -out $dir/s.csr", "printf 'subjectAltName=DNS:localhost' > $dir/e", "openssl x509 -req -in $dir/s.csr -CA $dir/ca.pem -CAkey $dir/ca.key -CAcreateserial -days 2 -extfile $dir/e -out $dir/s.pem"] as $c) exec($c.' 2>/dev/null');
$sock = stream_socket_server('tcp://127.0.0.1:0'); $port = (int)substr(strrchr(stream_socket_get_name($sock, false), ':'), 1); fclose($sock);
$srv = proc_open(['python3', '-I', TEST_ROOT.'/tests/fixtures/smtp_server.py', 'tls', (string)$port, "$dir/s.pem", "$dir/s.key", 'mailer@example.test', 'Mail!pass1', "$dir/out.eml"], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $sp);
check(trim((string)fgets($sp[1])) === 'ready', 'test SMTP server ready');
try {
    [$code, $out, $err] = $run(['owner@example.test', '--new-link'], ['smtp_host' => 'localhost', 'smtp_port' => $port, 'smtp_security' => 'tls', 'smtp_user' => 'mailer@example.test', 'smtp_password' => 'Mail!pass1', 'smtp_cafile' => "$dir/ca.pem", 'welcome_mail_from' => 'mailer@example.test']);
    check($code === 0 && str_contains($out, 'enviado'), 'activation link mailed over SMTP: '.$out.$err);
    check(!str_contains($out.$err, 'token='), 'mailed link is not echoed');
    $mail = (string)file_get_contents("$dir/out.eml");
    $decoded = base64_decode(preg_replace('/\s+/', '', substr($mail, strpos($mail, "\r\n\r\n") + 4, -8)));
    check(preg_match('~recover\.php\?token=([a-f0-9]{64})~', $decoded, $m) === 1, 'mail contains the one-use link');
    $stored = (string)$db->query('SELECT token_hash FROM password_resets WHERE user_id='.(int)$user()['id'])->fetchColumn();
    check(hash_equals($stored, hash('sha256', $m[1])), 'mailed token matches the stored digest (new link replaced the old one)');
} finally { proc_terminate($srv); proc_close($srv); exec('rm -rf '.escapeshellarg($dir)); }
check((int)$db->query("SELECT COUNT(*) FROM audit_log WHERE action IN ('superadmin.bootstrap','superadmin.repair')")->fetchColumn() >= 3, 'every run is audited');
echo "Superadmin bootstrap OK ({$GLOBALS['__checks']} checks)\n";
