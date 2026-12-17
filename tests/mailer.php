<?php
declare(strict_types=1);
// Real SMTP conversations against a local TLS server: implicit TLS, STARTTLS, AUTH PLAIN and LOGIN,
// certificate verification, wrong credentials, header injection and secrecy of the password.
require __DIR__.'/../src/Mailer.php';
require __DIR__.'/../src/ClientOnboarding.php';
$n = 0; $ok = function (bool $c, string $m) use (&$n) { $n++; if (!$c) { fwrite(STDERR, "FAIL: $m\n"); exit(1); } };
if (!is_executable(trim((string)shell_exec('command -v openssl'))) || !is_executable(trim((string)shell_exec('command -v python3')))) { echo "BLOCKED mailer: openssl/python3 missing\n"; exit(0); }
$dir = sys_get_temp_dir().'/studio-mail-'.bin2hex(random_bytes(4)); mkdir($dir, 0700);
$q = fn(string $s) => escapeshellarg($s);
// Test CA + server certificate for "localhost" (SAN), so verification is genuinely exercised.
$cmds = ["openssl req -x509 -newkey rsa:2048 -nodes -days 2 -subj /CN=StudioTestCA -keyout {$q("$dir/ca.key")} -out {$q("$dir/ca.pem")}",
    "openssl req -newkey rsa:2048 -nodes -subj /CN=localhost -keyout {$q("$dir/srv.key")} -out {$q("$dir/srv.csr")}",
    "printf 'subjectAltName=DNS:localhost' > {$q("$dir/san.ext")}",
    "openssl x509 -req -in {$q("$dir/srv.csr")} -CA {$q("$dir/ca.pem")} -CAkey {$q("$dir/ca.key")} -CAcreateserial -days 2 -extfile {$q("$dir/san.ext")} -out {$q("$dir/srv.pem")}"];
foreach ($cmds as $c) { exec($c.' 2>/dev/null', $o, $rc); if ($rc !== 0) { fwrite(STDERR, "FAIL: certificate setup\n"); exit(1); } }
$servers = [];
$start = function (string $mode, string $auth = 'PLAIN LOGIN') use ($dir, $q, &$servers): array {
    $sock = stream_socket_server('tcp://127.0.0.1:0'); $port = (int)substr(strrchr(stream_socket_get_name($sock, false), ':'), 1); fclose($sock);
    $out = "$dir/$mode-$port.eml";
    $p = proc_open(['python3', '-I', __DIR__.'/fixtures/smtp_server.py', $mode, (string)$port, "$dir/srv.pem", "$dir/srv.key", 'studio@example.test', 'S3cret!pass', $out, $auth], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $line = fgets($pipes[1]); if (trim((string)$line) !== 'ready') { fwrite(STDERR, "FAIL: smtp server did not start\n"); exit(1); }
    $servers[] = $p; return [$port, $out];
};
$cfg = fn(int $port, string $sec, array $extra = []) => $extra + ['smtp_host' => 'localhost', 'smtp_port' => $port, 'smtp_security' => $sec, 'smtp_user' => 'studio@example.test', 'smtp_password' => 'S3cret!pass', 'smtp_cafile' => "$dir/ca.pem", 'public_url' => 'https://studio.example.test', 'welcome_mail_from' => 'studio@example.test'];
$headers = ['From' => 'Eveliax Studio <studio@example.test>', 'MIME-Version' => '1.0', 'Content-Type' => 'text/plain; charset=UTF-8'];
try {
    [$tlsPort, $tlsOut] = $start('tls');
    [$stPort, $stOut] = $start('starttls', 'LOGIN');
    // 1. Implicit TLS + AUTH PLAIN, with a line starting with a dot (dot-stuffing).
    $ok(studio_mail_transport($cfg($tlsPort, 'tls'))('client@example.test', 'Activa tu acceso · prova', "Hola\n.línia amb punt\nAdéu\n", $headers), 'implicit TLS delivery: '.($GLOBALS['studio_mail_last_error'] ?? ''));
    $mail = (string)@file_get_contents($tlsOut);
    $ok(str_contains($mail, "\r\n.l") === false && str_contains($mail, "..l"), 'dot-stuffed body line reaches the server escaped');
    $ok(str_contains($mail, 'Subject: =?UTF-8?B?'.base64_encode('Activa tu acceso · prova').'?='), 'non-ASCII subject is RFC 2047 encoded');
    $ok(str_contains($mail, 'To: client@example.test') && str_contains($mail, 'Message-ID: <') && str_contains($mail, 'Date: '), 'standard headers present');
    // 2. STARTTLS + AUTH LOGIN through the real onboarding function.
    $url = client_activation_url($cfg($stPort, 'starttls'), str_repeat('ab', 32));
    $ok(client_activation_send($cfg($stPort, 'starttls'), 'Eveliax', 'nova@example.test', $url), 'activation link delivered over STARTTLS: '.($GLOBALS['studio_mail_last_error'] ?? ''));
    $body = (string)@file_get_contents($stOut);
    $ok(str_contains(base64_decode(preg_replace('/\s+/', '', substr($body, strpos($body, "\r\n\r\n") + 4, -8))), $url), 'activation link is in the delivered message');
    // 3. Untrusted certificate (no CA given): refused, nothing delivered.
    $before = (string)@file_get_contents($tlsOut);
    $c = $cfg($tlsPort, 'tls'); unset($c['smtp_cafile']);
    $ok(!studio_mail_transport($c)('client@example.test', 'x', 'x', $headers), 'unverifiable certificate is refused');
    $ok((string)@file_get_contents($tlsOut) === $before, 'nothing is sent over an unverified connection');
    // 4. Wrong password: false, error mentions the code but never the password.
    $ok(!studio_mail_transport($cfg($tlsPort, 'tls', ['smtp_password' => 'Wrong!pass9']))('client@example.test', 'x', 'x', $headers), 'wrong credentials fail');
    $ok(str_contains((string)$GLOBALS['studio_mail_last_error'], '535') && !str_contains((string)$GLOBALS['studio_mail_last_error'], 'Wrong'), 'error reports the SMTP code without the secret');
    // 5. Header injection and plaintext configuration are rejected.
    $ok(!studio_mail_transport($cfg($tlsPort, 'tls'))("client@example.test\r\nBcc: x@evil.test", 'x', 'x', $headers), 'recipient header injection rejected');
    $ok(!studio_mail_transport($cfg($tlsPort, 'tls'))('client@example.test', "Hi\r\nBcc: x@evil.test", 'x', $headers), 'subject header injection rejected');
    $threw = false; try { studio_smtp_config($cfg($tlsPort, 'none')); } catch (StudioMailError) { $threw = true; }
    $ok($threw, 'SMTP without TLS is not configurable');
    $smtp = new StudioSmtp(studio_smtp_config($cfg($tlsPort, 'tls'))); $smtp->send('studio@example.test', 'client@example.test', "Subject: t\r\n\r\nx");
    $ok(!str_contains(implode("\n", $smtp->transcript), base64_encode("\0studio@example.test\0S3cret!pass")) && str_contains(implode("\n", $smtp->transcript), '***'), 'credentials are masked in the transcript');
} finally {
    foreach ($servers as $p) { proc_terminate($p); proc_close($p); }
    array_map('unlink', glob("$dir/*") ?: []); @rmdir($dir);
}
echo "Mailer SMTP OK ($n checks)\n";
