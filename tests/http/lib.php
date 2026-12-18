<?php
declare(strict_types=1);
/**
 * HTTP test harness: fresh *_test database, isolated config/storage, PHP built-in
 * server serving public/ and a cookie-aware client. Never touches config.php.
 */
require_once __DIR__.'/../integration/bootstrap.php';

final class HttpEnv {
    public string $base;
    public string $dir;
    public string $configFile;
    /** @var resource|null */
    private $proc = null;

    public function __construct(public PDO $db, array $extraConfig = []) {
        $this->dir = sys_get_temp_dir().'/studio-http-'.bin2hex(random_bytes(4));
        foreach (['assets', 'voices'] as $d) mkdir($this->dir.'/'.$d, 0700, true);
        $port = 18000 + random_int(0, 1999);
        $this->base = 'http://127.0.0.1:'.$port;
        $cfg = $extraConfig + [
            'dsn' => getenv('STUDIO_TEST_DSN'), 'user' => (string)getenv('STUDIO_TEST_USER'), 'password' => (string)getenv('STUDIO_TEST_PASS'),
            'public_url' => $this->base, 'oauth_encryption_key' => base64_encode(random_bytes(32)), 'media_signing_key' => bin2hex(random_bytes(32)),
            'asset_root' => $this->dir.'/assets', 'voice_root' => $this->dir.'/voices', 'trivia_discovery' => false, 'allow_api' => false, 'allow_publish' => false,
            'monthly_api_calls' => 0, 'provider_keys' => [], 'meta_graph_version' => 'v23.0', 'facebook_accounts' => [], 'instagram_accounts' => [],
        ];
        $this->configFile = $this->dir.'/config.php';
        file_put_contents($this->configFile, '<?php return '.var_export($cfg, true).';');
        $env = getenv() + ['STUDIO_CONFIG' => $this->configFile];
        $env['STUDIO_CONFIG'] = $this->configFile;
        $this->proc = proc_open([PHP_BINARY, '-S', '127.0.0.1:'.$port, '-t', TEST_ROOT.'/public'], [1 => ['file', $this->dir.'/server.log', 'a'], 2 => ['file', $this->dir.'/server.log', 'a']], $pipes, TEST_ROOT, $env);
        for ($i = 0; $i < 50; $i++) { if (@fsockopen('127.0.0.1', $port)) return; usleep(100000); }
        throw new RuntimeException('Servidor de pruebas no arrancó');
    }

    public function stop(): void { if ($this->proc) { proc_terminate($this->proc); proc_close($this->proc); $this->proc = null; } }
    public function __destruct() { $this->stop(); }
    public function log(): string { return (string)@file_get_contents($this->dir.'/server.log'); }
}

final class HttpClient {
    private string $jar;
    public string $csrf = '';
    public function __construct(private HttpEnv $env) { $this->jar = $env->dir.'/jar-'.bin2hex(random_bytes(4)); }

    /** @return array{status:int,body:string,headers:string} */
    public function request(string $method, string $path, array $fields = [], array $files = [],array $headers=[]): array {
        $ch = curl_init($this->env->base.'/'.ltrim($path, '/'));
        $opts = [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_COOKIEJAR => $this->jar, CURLOPT_COOKIEFILE => $this->jar,
            CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 30, CURLOPT_PROXY => '', CURLOPT_NOPROXY => '*'];
        if ($method === 'POST') {
            $opts[CURLOPT_POST] = true;
            $post = $fields;
            foreach ($files as $k => $f) $post[$k] = new CURLFile($f[0], $f[1], $f[2] ?? basename($f[0]));
            $opts[CURLOPT_POSTFIELDS] = $files ? $post : http_build_query($fields);
        }
        if($headers)$opts[CURLOPT_HTTPHEADER]=$headers;
        curl_setopt_array($ch, $opts);
        $raw = (string)curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $hs = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);
        $body = substr($raw, $hs);
        if (preg_match('/name="csrf" value="([a-f0-9]{64})"/', $body, $m)) $this->csrf = $m[1];
        return ['status' => $status, 'body' => $body, 'headers' => substr($raw, 0, $hs)];
    }
    public function get(string $path): array { return $this->request('GET', $path); }
    public function post(string $path, array $fields = [], array $files = []): array {
        return $this->request('POST', $path, $fields + ['csrf' => $this->csrf], $files);
    }
    public function login(string $email, string $password): void {
        $this->get('index.php');
        $r = $this->post('index.php', ['action' => 'login', 'email' => $email, 'password' => $password]);
        $this->get('index.php');
        check($this->csrf !== '' && $r['status'] < 400, "login $email");
    }
}

function http_user(PDO $db, int $tenant, string $email, string $role = 'owner', bool $admin = false): string {
    $pw = 'Pw-'.bin2hex(random_bytes(8));
    $db->prepare('INSERT INTO users(tenant_id,email,password,role,platform_admin) VALUES(?,?,?,?,?)')->execute([$tenant, $email, password_hash($pw, PASSWORD_DEFAULT), $role, $admin ? 1 : 0]);
    return $pw;
}

/** Text a person can read on the page: drops script, style and template elements (data islands are not on screen). */
function visible_text(string $html): string {
    return html_entity_decode(strip_tags(preg_replace('#<(script|style|template)\b[^>]*>.*?</\1>#is', ' ', $html) ?? $html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
}
