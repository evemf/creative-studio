<?php
declare(strict_types=1);
/*
 * Outgoing mail for invitations, welcome and password recovery.
 * SMTP with mandatory TLS (implicit 465 or STARTTLS 587) and authentication, using the mailbox we already
 * have (CDMON). Falls back to PHP mail() only when no SMTP host is configured, so local installs keep working.
 * The password is never logged or echoed: SMTP errors are reduced to the server's reply code.
 */

final class StudioMailError extends RuntimeException {}

/** Normalised SMTP settings, or null when SMTP is not configured. */
function studio_smtp_config(array $cfg): ?array {
    $host = trim((string)($cfg['smtp_host'] ?? ''));
    if ($host === '') return null;
    if (!preg_match('/^[A-Za-z0-9.-]{1,253}$/D', $host)) throw new StudioMailError('SMTP host no válido');
    $security = (string)($cfg['smtp_security'] ?? '');
    $port = (int)($cfg['smtp_port'] ?? 0);
    if ($security === '') $security = $port === 587 ? 'starttls' : 'tls';
    if (!in_array($security, ['tls', 'starttls'], true)) throw new StudioMailError('SMTP requiere TLS: usa tls (465) o starttls (587)');
    if ($port <= 0) $port = $security === 'tls' ? 465 : 587;
    if ($port > 65535) throw new StudioMailError('Puerto SMTP no válido');
    $user = (string)($cfg['smtp_user'] ?? '');
    $pass = (string)($cfg['smtp_password'] ?? '');
    if ($user === '' || $pass === '') throw new StudioMailError('SMTP requiere usuario y contraseña');
    return ['host' => $host, 'port' => $port, 'security' => $security, 'user' => $user, 'pass' => $pass,
        'timeout' => max(3, min(60, (int)($cfg['smtp_timeout'] ?? 20))),
        'cafile' => (string)($cfg['smtp_cafile'] ?? ''),
        'helo' => preg_replace('/[^A-Za-z0-9.-]/', '', (string)parse_url((string)($cfg['public_url'] ?? ''), PHP_URL_HOST)) ?: 'localhost'];
}

function studio_mail_header_value(string $v): string {
    if (preg_match('/[\r\n\0]/', $v)) throw new StudioMailError('Cabecera de correo no válida');
    return $v;
}

function studio_mail_encode_header(string $v): string {
    studio_mail_header_value($v);
    return preg_match('/[^\x20-\x7e]/', $v) ? '=?UTF-8?B?'.base64_encode($v).'?=' : $v;
}

/** Envelope address from "Name <a@b>" or "a@b". */
function studio_mail_address(string $v): string {
    studio_mail_header_value($v);
    $addr = preg_match('/<([^<>]+)>\s*$/', $v, $m) ? $m[1] : trim($v);
    if (!filter_var($addr, FILTER_VALIDATE_EMAIL)) throw new StudioMailError('Dirección de correo no válida');
    return $addr;
}

/** One SMTP conversation. $read/$write are injectable for tests; production uses a TLS-verified socket. */
final class StudioSmtp {
    /** @var resource */
    private $s;
    public array $transcript = [];

    public function __construct(private array $c) {}

    private function line(): string {
        $l = fgets($this->s, 4096);
        if ($l === false) throw new StudioMailError('El servidor SMTP cerró la conexión');
        return $l;
    }
    private function reply(array $ok): string {
        $all = '';
        do { $l = $this->line(); $all .= $l; } while (isset($l[3]) && $l[3] === '-');
        $code = (int)substr($l, 0, 3);
        $this->transcript[] = 'S: '.$code;
        if (!in_array($code, $ok, true)) throw new StudioMailError('SMTP respondió '.$code);
        return $all;
    }
    private function cmd(string $c, array $ok, bool $secret = false): string {
        if (fwrite($this->s, $c."\r\n") === false) throw new StudioMailError('No se pudo escribir en SMTP');
        $this->transcript[] = 'C: '.($secret ? '***' : $c);
        return $this->reply($ok);
    }
    private function context() {
        $ssl = ['verify_peer' => true, 'verify_peer_name' => true, 'allow_self_signed' => false, 'peer_name' => $this->c['host'], 'SNI_enabled' => true];
        if ($this->c['cafile'] !== '') $ssl['cafile'] = $this->c['cafile'];
        return stream_context_create(['ssl' => $ssl]);
    }

    public function send(string $from, string $to, string $data): void {
        $c = $this->c; $err = 0; $msg = '';
        $scheme = $c['security'] === 'tls' ? 'tls' : 'tcp';
        $s = @stream_socket_client($scheme.'://'.$c['host'].':'.$c['port'], $err, $msg, $c['timeout'], STREAM_CLIENT_CONNECT, $this->context());
        if (!is_resource($s)) throw new StudioMailError('No se pudo conectar con SMTP ('.$c['host'].':'.$c['port'].')');
        $this->s = $s; stream_set_timeout($s, $c['timeout']);
        try {
            $this->reply([220]);
            $ehlo = $this->cmd('EHLO '.$c['helo'], [250]);
            if ($c['security'] === 'starttls') {
                if (!preg_match('/^250[ -]STARTTLS/mi', $ehlo)) throw new StudioMailError('El servidor SMTP no ofrece STARTTLS');
                $this->cmd('STARTTLS', [220]);
                if (!@stream_socket_enable_crypto($s, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) throw new StudioMailError('Fallo de TLS con SMTP (certificado no válido)');
                $ehlo = $this->cmd('EHLO '.$c['helo'], [250]);
            }
            if (preg_match('/^250[ -]AUTH[ =][^\r\n]*\bPLAIN\b/mi', $ehlo)) {
                $this->cmd('AUTH PLAIN '.base64_encode("\0".$c['user']."\0".$c['pass']), [235], true);
            } else {
                $this->cmd('AUTH LOGIN', [334]);
                $this->cmd(base64_encode($c['user']), [334], true);
                $this->cmd(base64_encode($c['pass']), [235], true);
            }
            $this->cmd('MAIL FROM:<'.$from.'>', [250]);
            $this->cmd('RCPT TO:<'.$to.'>', [250, 251]);
            $this->cmd('DATA', [354]);
            // Dot-stuffing and CRLF normalisation (RFC 5321 4.5.2).
            $data = preg_replace("/\r?\n/", "\r\n", $data);
            $data = preg_replace('/^\./m', '..', $data);
            $this->cmd(rtrim($data, "\r\n")."\r\n.", [250]);
            try { $this->cmd('QUIT', [221]); } catch (StudioMailError) {}
        } finally { fclose($s); }
    }
}

/** Full RFC 5322 message. $headers may contain Content-Type / Content-Transfer-Encoding for the body. */
function studio_mail_message(string $from, string $to, string $subject, string $body, array $headers): string {
    $h = ['Date' => gmdate('D, d M Y H:i:s').' +0000',
        'Message-ID' => '<'.bin2hex(random_bytes(16)).'@'.substr(strrchr(studio_mail_address($from), '@'), 1).'>',
        'From' => $from, 'To' => $to, 'Subject' => studio_mail_encode_header($subject)];
    foreach ($headers as $k => $v) {
        if (!preg_match('/^[A-Za-z][A-Za-z0-9-]{0,60}$/D', (string)$k) || in_array(strtolower((string)$k), ['to', 'subject', 'bcc', 'cc'], true)) continue;
        $h[$k] = studio_mail_header_value((string)$v);
    }
    $out = '';
    foreach ($h as $k => $v) $out .= $k.': '.$v."\r\n";
    return $out."\r\n".$body;
}

/**
 * Transport with the same signature as mail(): ($to, $subject, $body, $headers array) => bool.
 * Throws nothing; returns false and records the reason in $GLOBALS['studio_mail_last_error'].
 */
function studio_mail_transport(array $cfg): callable {
    return static function (string $to, string $subject, string $body, array $headers) use ($cfg): bool {
        $GLOBALS['studio_mail_last_error'] = null;
        try {
            $to = studio_mail_address($to);
            studio_mail_header_value($subject);
            $smtp = studio_smtp_config($cfg);
            if ($smtp === null) {
                foreach ($headers as $v) studio_mail_header_value((string)$v);
                return @mail($to, studio_mail_encode_header($subject), $body, $headers);
            }
            $from = (string)($headers['From'] ?? '');
            $envelope = studio_mail_address($from);
            (new StudioSmtp($smtp))->send($envelope, $to, studio_mail_message($from, $to, $subject, $body, $headers));
            return true;
        } catch (Throwable $e) {
            $GLOBALS['studio_mail_last_error'] = $e instanceof StudioMailError ? $e->getMessage() : 'Error de correo';
            error_log('studio mail: '.$GLOBALS['studio_mail_last_error']);
            return false;
        }
    };
}
