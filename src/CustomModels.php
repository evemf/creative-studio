<?php
declare(strict_types=1);
require_once __DIR__.'/ComputeSafety.php';
require_once __DIR__.'/IntelligenceEngine.php';

/**
 * Custom models on the platform's private Ollama service.
 *
 * What each method really is (shown to users as such):
 *   instructions  Modelfile: FROM <base> + SYSTEM + PARAMETER. Same weights as the base model;
 *                 Ollama reuses the base layers ("using already created layer"), nothing is retrained.
 *   rag           instructions + retrieval from the tenant's knowledge at request time (phase 2). Same weights.
 *   lora          base + ADAPTER: a LoRA adapter trained elsewhere and imported on the Ollama host with
 *                 `ollama create -f Modelfile`. Studio generates the Modelfile and verifies the result
 *                 with /api/show; it does not train adapters.
 *   (training)    full fine-tuning is not offered: no GPU training pipeline exists in this platform.
 *
 * Ownership: tenant_id 0 = platform model, otherwise usable only by that tenant.
 * Ollama is reached only through the private Docker service (never exposed publicly).
 */
const CUSTOM_MODEL_METHODS = [
    'instructions' => 'Instrucciones y parámetros (Modelfile)',
    'rag' => 'Instrucciones + conocimiento recuperado (RAG)',
    'lora' => 'Adaptador LoRA importado',
];
const CUSTOM_MODEL_PARAMS = [
    // name => [min, max, type]
    'temperature' => [0.0, 2.0, 'float'], 'top_p' => [0.0, 1.0, 'float'], 'top_k' => [1, 200, 'int'], 'min_p' => [0.0, 1.0, 'float'],
    'repeat_penalty' => [0.5, 2.0, 'float'], 'repeat_last_n' => [-1, 4096, 'int'], 'num_ctx' => [2048, 32768, 'int'], 'num_predict' => [64, 8192, 'int'], 'seed' => [0, 2147483647, 'int'],
];
const CUSTOM_MODEL_THINK = ['off' => false, 'on' => true, 'low' => 'low', 'medium' => 'medium', 'high' => 'high'];
const CUSTOM_MODELS_PER_TENANT = 12;

final class OllamaAdmin {
    /** @var callable(string $method, string $path, ?array $body): array{status:int, body:array} */
    private $http;
    public function __construct(private string $base, ?callable $http = null) {
        $this->http = $http ?? static function (string $method, string $path, ?array $body) use ($base): array {
            $ch = curl_init($base.$path);
            curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 300,
                CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS, CURLOPT_HTTPHEADER => ['Content-Type: application/json']]);
            if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
            $raw = curl_exec($ch);
            $status = $raw === false ? 0 : (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);
            // Non-streamed responses are one JSON object; tolerate NDJSON by keeping the last line.
            $lines = is_string($raw) ? array_values(array_filter(explode("\n", trim($raw)))) : [];
            $json = $lines ? json_decode(end($lines), true) : null;
            return ['status' => $status, 'body' => is_array($json) ? $json : []];
        };
    }

    /** Only the private service (Docker network or localhost) may be administered. */
    public static function fromConfig(array $config, ?callable $http = null): self {
        $url = rtrim((string)($config['ollama_url'] ?? ''), '/');
        $local = (bool)preg_match('~^http://(?:localhost|127\.0\.0\.1)(?::\d{1,5})?$~D', $url);
        if (!studio_ollama_private_service($config) && !($local && ($config['ollama_owned_hardware_confirmed'] ?? false) === true)) {
            throw new RuntimeException('Ollama no está confirmado como servicio privado propio: no se pueden gestionar modelos');
        }
        return new self($url, $http);
    }

    public function call(string $method, string $path, ?array $body = null): array { return ($this->http)($method, $path, $body); }

    /** @return array<string,array{digest:string,size:int}> installed models */
    public function tags(): array {
        $r = $this->call('GET', '/api/tags');
        if ($r['status'] !== 200) throw new RuntimeException('Ollama no responde (HTTP '.$r['status'].')');
        $out = [];
        foreach ((array)($r['body']['models'] ?? []) as $m) if (is_string($m['name'] ?? null)) $out[$m['name']] = ['digest' => (string)($m['digest'] ?? ''), 'size' => (int)($m['size'] ?? 0)];
        return $out;
    }

    public function show(string $name): ?array {
        $r = $this->call('POST', '/api/show', ['model' => $name]);
        return $r['status'] === 200 ? $r['body'] : null;
    }

    public function create(string $name, string $from, string $system, array $parameters): void {
        $r = $this->call('POST', '/api/create', ['model' => $name, 'from' => $from, 'system' => $system, 'parameters' => $parameters, 'stream' => false]);
        if ($r['status'] !== 200 || ($r['body']['status'] ?? '') !== 'success') throw new RuntimeException('Ollama no creó el modelo (HTTP '.$r['status'].' '.mb_substr((string)($r['body']['error'] ?? ''), 0, 160).')');
    }

    public function delete(string $name): bool {
        $r = $this->call('DELETE', '/api/delete', ['model' => $name]);
        return $r['status'] === 200 || $r['status'] === 404;
    }
}

/** Platform-approved base models: registered, enabled, self-hosted Ollama models with commercial licences. */
function custom_model_bases(PDO $db): array {
    return $db->query("SELECT id,model,label,license FROM ai_models WHERE provider='ollama' AND kind='llm' AND cost_class='self_hosted' AND commercial_use='yes' AND enabled=1
        AND owner_tenant_id IS NULL AND custom_version_id IS NULL ORDER BY quality DESC, model")->fetchAll();
}

/** Validate and normalise a definition. Pure: no I/O besides the base allowlist given. */
function custom_model_validate(array $in, array $bases): array {
    $slug = strtolower(trim((string)($in['slug'] ?? '')));
    if (!preg_match('/^[a-z0-9][a-z0-9-]{1,38}[a-z0-9]$/D', $slug)) throw new InvalidArgumentException('Identificador: 3–40 caracteres en minúsculas, números y guiones');
    $name = trim((string)($in['name'] ?? ''));
    if ($name === '' || mb_strlen($name) > 120) throw new InvalidArgumentException('Nombre de 1 a 120 caracteres');
    $spec = trim((string)($in['specialization'] ?? ''));
    if (mb_strlen($spec) > 300) throw new InvalidArgumentException('Especialidad de hasta 300 caracteres');
    $method = (string)($in['method'] ?? 'instructions');
    if (!isset(CUSTOM_MODEL_METHODS[$method])) throw new InvalidArgumentException('Método no válido');
    $base = (string)($in['base_model'] ?? '');
    if (!in_array($base, array_column($bases, 'model'), true)) throw new InvalidArgumentException('Modelo base no autorizado');
    $system = str_replace("\r\n", "\n", trim((string)($in['system_prompt'] ?? '')));
    if (mb_strlen($system) < 20 || mb_strlen($system) > 8000) throw new InvalidArgumentException('Instrucciones de sistema de 20 a 8000 caracteres');
    if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $system)) throw new InvalidArgumentException('Las instrucciones contienen caracteres de control');
    $params = [];
    foreach ((array)($in['parameters'] ?? []) as $k => $v) {
        if ($v === '' || $v === null) continue;
        [$min, $max, $type] = CUSTOM_MODEL_PARAMS[$k] ?? throw new InvalidArgumentException('Parámetro no admitido: '.$k);
        if (!is_numeric($v)) throw new InvalidArgumentException("Valor no numérico en $k");
        $v = $type === 'int' ? (int)$v : round((float)$v, 3);
        if ($v < $min || $v > $max) throw new InvalidArgumentException("$k fuera de rango ({$min}–{$max})");
        $params[$k] = $v;
    }
    $params['num_ctx'] ??= 8192;
    $think = (string)($in['think'] ?? 'off');
    if (!isset(CUSTOM_MODEL_THINK[$think])) throw new InvalidArgumentException('Razonamiento no válido');
    $adapter = trim((string)($in['adapter_ref'] ?? ''));
    if ($method === 'lora' && !preg_match('~^/[A-Za-z0-9_./-]{1,190}\.(gguf|safetensors)$~D', $adapter)) throw new InvalidArgumentException('LoRA: indica la ruta absoluta del adaptador en el servidor de Ollama (.gguf o .safetensors)');
    if ($method !== 'lora') $adapter = '';
    if ($adapter !== '' && str_contains($adapter, '..')) throw new InvalidArgumentException('Ruta de adaptador no válida');
    $cases = custom_model_cases($in['eval_cases'] ?? []);
    return compact('slug', 'name', 'method', 'base', 'system', 'params', 'think', 'adapter', 'cases') + ['specialization' => $spec];
}

/** Evaluation cases: prompt + checks (json keys, language, max_words, must_include, must_avoid). */
function custom_model_cases(mixed $cases): array {
    if (is_string($cases)) $cases = trim($cases) === '' ? [] : json_decode($cases, true);
    if (!is_array($cases)) throw new InvalidArgumentException('Casos de evaluación: JSON no válido');
    if (count($cases) > 20) throw new InvalidArgumentException('Máximo 20 casos de evaluación');
    $out = [];
    foreach (array_values($cases) as $i => $c) {
        $prompt = trim((string)($c['prompt'] ?? ''));
        if ($prompt === '' || mb_strlen($prompt) > 2000) throw new InvalidArgumentException('Caso '.($i + 1).': consulta de 1 a 2000 caracteres');
        $lang = (string)($c['language'] ?? '');
        if ($lang !== '' && !in_array($lang, ['ca', 'es', 'en'], true)) throw new InvalidArgumentException('Caso '.($i + 1).': idioma no válido');
        $list = fn($v) => array_values(array_filter(array_map(fn($x) => mb_substr(trim((string)$x), 0, 80), is_array($v) ? $v : [])));
        $out[] = ['prompt' => $prompt, 'language' => $lang, 'max_words' => max(0, min(2000, (int)($c['max_words'] ?? 0))), 'must_include' => $list($c['must_include'] ?? []), 'must_avoid' => $list($c['must_avoid'] ?? [])];
    }
    return $out;
}

/** Human-readable Modelfile equivalent to what is sent to /api/create (kept with every version). */
function custom_model_modelfile(string $base, string $system, array $params, string $adapter = ''): string {
    $lines = ['FROM '.$base];
    if ($adapter !== '') $lines[] = 'ADAPTER '.$adapter;
    foreach ($params as $k => $v) $lines[] = 'PARAMETER '.$k.' '.$v;
    $lines[] = 'SYSTEM """'.str_replace('"""', '\"\"\"', $system).'"""';
    return implode("\n", $lines)."\n";
}

function custom_model_ollama_name(int $tenant, string $slug, int $version): string {
    return 'studio/t'.$tenant.'-'.$slug.':v'.$version;
}

function custom_model_row(PDO $db, int $tenant, int $id, bool $forUpdate = false): array {
    $s = $db->prepare('SELECT * FROM custom_models WHERE id=? AND tenant_id=?'.($forUpdate ? ' FOR UPDATE' : ''));
    $s->execute([$id, $tenant]);
    return $s->fetch() ?: throw new InvalidArgumentException('Modelo no encontrado');
}

/** Create or edit the definition (a draft until built). Editing never changes built versions. */
function custom_model_save(PDO $db, int $tenant, int $user, array $in, ?int $id = null): int {
    $d = custom_model_validate($in, custom_model_bases($db));
    $vals = [$d['name'], $d['specialization'], $d['method'], $d['base'], $d['system'], json_encode($d['params']), $d['think'], $d['adapter'] ?: null, json_encode($d['cases'], JSON_UNESCAPED_UNICODE)];
    if ($id) {
        $row = custom_model_row($db, $tenant, $id);
        if ($row['status'] === 'retired') throw new InvalidArgumentException('Modelo retirado: no se puede modificar');
        if ($row['slug'] !== $d['slug']) throw new InvalidArgumentException('El identificador no se puede cambiar');
        $db->prepare('UPDATE custom_models SET name=?,specialization=?,method=?,base_model=?,system_prompt=?,parameters=?,think=?,adapter_ref=?,eval_cases=? WHERE id=? AND tenant_id=?')->execute([...$vals, $id, $tenant]);
        audit($db, $user, $tenant ?: null, 'custom_model.update', 'custom_model:'.$id, ['method' => $d['method'], 'base' => $d['base']]);
        return $id;
    }
    $s = $db->prepare("SELECT COUNT(*) FROM custom_models WHERE tenant_id=? AND status<>'retired'");
    $s->execute([$tenant]);
    if ((int)$s->fetchColumn() >= CUSTOM_MODELS_PER_TENANT) throw new InvalidArgumentException('Límite de '.CUSTOM_MODELS_PER_TENANT.' modelos personalizados activos');
    try {
        $db->prepare('INSERT INTO custom_models(tenant_id,slug,name,specialization,method,base_model,system_prompt,parameters,think,adapter_ref,eval_cases,created_by) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([$tenant, $d['slug'], ...$vals, $user]);
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') throw new InvalidArgumentException('Ya existe un modelo con ese identificador');
        throw $e;
    }
    $id = (int)$db->lastInsertId();
    audit($db, $user, $tenant ?: null, 'custom_model.create', 'custom_model:'.$id, ['method' => $d['method'], 'base' => $d['base']]);
    return $id;
}

/**
 * Build a new immutable version on Ollama and make it the active one.
 * Identical configuration to the active version → no new version (idempotent).
 * LoRA versions are created on the host with the generated Modelfile; here they are only verified.
 */
function custom_model_build(PDO $db, array $config, int $tenant, int $user, int $id, ?OllamaAdmin $ollama = null): array {
    $ollama ??= OllamaAdmin::fromConfig($config);
    $row = custom_model_row($db, $tenant, $id);
    if ($row['status'] === 'retired') throw new InvalidArgumentException('Modelo retirado');
    $bases = custom_model_bases($db);
    $d = custom_model_validate(['slug' => $row['slug'], 'name' => $row['name'], 'specialization' => $row['specialization'], 'method' => $row['method'], 'base_model' => $row['base_model'],
        'system_prompt' => $row['system_prompt'], 'parameters' => json_decode($row['parameters'], true), 'think' => $row['think'], 'adapter_ref' => $row['adapter_ref'], 'eval_cases' => $row['eval_cases'] ?? '[]'], $bases);
    $installed = $ollama->tags();
    if (!isset($installed[$d['base']])) throw new RuntimeException('El modelo base '.$d['base'].' no está descargado en Ollama');
    $modelfile = custom_model_modelfile($d['base'], $d['system'], $d['params'], $d['adapter']);
    $sha = hash('sha256', $modelfile.'|think='.$d['think'].'|method='.$d['method']);
    if ($row['active_version_id']) {
        $s = $db->prepare("SELECT * FROM custom_model_versions WHERE id=? AND status='active'"); $s->execute([$row['active_version_id']]);
        if (($v = $s->fetch()) && $v['config_sha256'] === $sha) return ['version_id' => (int)$v['id'], 'version' => (int)$v['version'], 'ollama_name' => $v['ollama_name'], 'unchanged' => true];
    }
    $s = $db->prepare('SELECT COALESCE(MAX(version),0)+1 FROM custom_model_versions WHERE custom_model_id=?'); $s->execute([$id]);
    $version = (int)$s->fetchColumn();
    if ($version > 50) throw new InvalidArgumentException('Límite de versiones alcanzado: retira el modelo y crea otro');
    $name = custom_model_ollama_name($tenant, $d['slug'], $version);
    $db->prepare("INSERT INTO custom_model_versions(custom_model_id,tenant_id,version,ollama_name,modelfile,config_sha256,base_digest,status,built_by) VALUES(?,?,?,?,?,?,?,'building',?)")
        ->execute([$id, $tenant, $version, $name, $modelfile, $sha, $installed[$d['base']]['digest'], $user]);
    $vid = (int)$db->lastInsertId();
    try {
        if ($d['method'] === 'lora') {
            // Imported by the operator on the Ollama host; verify the adapter layer really exists.
            $show = $ollama->show($name);
            if (!$show) throw new RuntimeException('Crea el modelo en el servidor con: ollama create '.$name.' -f <Modelfile de esta versión>, y vuelve a pulsar «Construir»');
            if (!str_contains((string)($show['modelfile'] ?? ''), 'ADAPTER')) throw new RuntimeException('El modelo existe en Ollama pero no contiene un adaptador LoRA');
        } else {
            $ollama->create($name, $d['base'], $d['system'], $d['params']);
            $show = $ollama->show($name) ?? throw new RuntimeException('Ollama no muestra el modelo recién creado');
            if (!str_contains((string)($show['system'] ?? $show['modelfile'] ?? ''), mb_substr($d['system'], 0, 40))) throw new RuntimeException('Ollama no aplicó las instrucciones de sistema');
        }
    } catch (Throwable $e) {
        $db->prepare("UPDATE custom_model_versions SET status='failed',error=? WHERE id=?")->execute([mb_substr($e->getMessage(), 0, 300), $vid]);
        if ($d['method'] !== 'lora') $ollama->delete($name);
        throw $e instanceof RuntimeException || $e instanceof InvalidArgumentException ? $e : new RuntimeException('Error al construir el modelo');
    }
    $db->beginTransaction();
    try {
        $baseRow = array_values(array_filter($bases, fn($b) => $b['model'] === $d['base']))[0];
        $db->prepare("INSERT INTO ai_models(provider,model,label,cost_class,input_micros_per_mtok,output_micros_per_mtok,commercial_use,license,data_policy,languages,quality,priority,enabled,verified_at,notes,kind,owner_tenant_id,inference,custom_version_id)
            VALUES('ollama',?,?,'self_hosted',0,0,'yes',?,'Inferencia en servidor propio, sin API externa','[\"es\",\"ca\",\"en\"]',3,0,1,UTC_DATE(),?,'llm',?,?,?)")
            ->execute([$name, mb_substr($d['name'].' v'.$version, 0, 190), $baseRow['license'], CUSTOM_MODEL_METHODS[$d['method']].' sobre '.$d['base'].'. Mismos pesos que el modelo base.',
                $tenant ?: null, json_encode(['think' => CUSTOM_MODEL_THINK[$d['think']], 'keep_alive' => '10m', 'system' => $d['system']], JSON_UNESCAPED_UNICODE), $vid]);
        $aiId = (int)$db->lastInsertId();
        if ($row['active_version_id']) {
            $db->prepare("UPDATE custom_model_versions SET status='superseded' WHERE id=? AND status='active'")->execute([$row['active_version_id']]);
            $db->prepare('UPDATE ai_models SET enabled=0 WHERE custom_version_id=?')->execute([$row['active_version_id']]);
        }
        $db->prepare("UPDATE custom_model_versions SET status='active',ai_model_id=? WHERE id=?")->execute([$aiId, $vid]);
        $db->prepare("UPDATE custom_models SET status='active',active_version_id=? WHERE id=?")->execute([$vid, $id]);
        $db->commit();
    } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
    audit($db, $user, $tenant ?: null, 'custom_model.build', 'custom_model:'.$id, ['version' => $version, 'ollama' => $name]);
    return ['version_id' => $vid, 'version' => $version, 'ollama_name' => $name, 'ai_model_id' => $aiId, 'unchanged' => false];
}

/** Make an earlier built version active again (its Ollama model must still exist). */
function custom_model_activate(PDO $db, array $config, int $tenant, int $user, int $id, int $versionId, ?OllamaAdmin $ollama = null): void {
    $ollama ??= OllamaAdmin::fromConfig($config);
    $row = custom_model_row($db, $tenant, $id);
    $s = $db->prepare("SELECT * FROM custom_model_versions WHERE id=? AND custom_model_id=? AND tenant_id=? AND status IN ('superseded','active')");
    $s->execute([$versionId, $id, $tenant]);
    $v = $s->fetch() ?: throw new InvalidArgumentException('Versión no disponible');
    if (!$ollama->show($v['ollama_name'])) throw new RuntimeException('La versión ya no existe en Ollama');
    $db->beginTransaction();
    try {
        $db->prepare("UPDATE custom_model_versions SET status='superseded' WHERE custom_model_id=? AND status='active'")->execute([$id]);
        $db->prepare('UPDATE ai_models SET enabled=0 WHERE custom_version_id IN (SELECT id FROM custom_model_versions WHERE custom_model_id=?)')->execute([$id]);
        $db->prepare("UPDATE custom_model_versions SET status='active' WHERE id=?")->execute([$versionId]);
        $db->prepare('UPDATE ai_models SET enabled=1 WHERE custom_version_id=?')->execute([$versionId]);
        $db->prepare("UPDATE custom_models SET status='active',active_version_id=? WHERE id=?")->execute([$versionId, $id]);
        $db->commit();
    } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
    audit($db, $user, $tenant ?: null, 'custom_model.activate', 'custom_model:'.$id, ['version_id' => $versionId]);
}

/** Retire: disable every version, delete them from Ollama (base weights stay untouched). */
function custom_model_retire(PDO $db, array $config, int $tenant, int $user, int $id, ?OllamaAdmin $ollama = null): array {
    $ollama ??= OllamaAdmin::fromConfig($config);
    custom_model_row($db, $tenant, $id);
    $s = $db->prepare("SELECT id,ollama_name,status FROM custom_model_versions WHERE custom_model_id=? AND tenant_id=? AND status IN ('active','superseded','failed','building')");
    $s->execute([$id, $tenant]);
    $notDeleted = [];
    foreach ($s->fetchAll() as $v) {
        if (!$ollama->delete($v['ollama_name'])) $notDeleted[] = $v['ollama_name'];
        $db->prepare("UPDATE custom_model_versions SET status='retired',retired_at=UTC_TIMESTAMP() WHERE id=?")->execute([$v['id']]);
        $db->prepare('UPDATE ai_models SET enabled=0 WHERE custom_version_id=?')->execute([$v['id']]);
    }
    $db->prepare("UPDATE custom_models SET status='retired',active_version_id=NULL WHERE id=? AND tenant_id=?")->execute([$id, $tenant]);
    audit($db, $user, $tenant ?: null, 'custom_model.retire', 'custom_model:'.$id, ['not_deleted' => $notDeleted]);
    return $notDeleted;
}

/**
 * Run the model's evaluation cases on its active version through the Intelligence Engine
 * (self-hosted, zero cost), score each check and store the results in model_evaluations.
 */
function custom_model_evaluate(PDO $db, array $config, int $tenant, int $user, int $id, ?IntelligenceEngine $engine = null, int $runAs = 0): array {
    $runAs = $tenant ?: $runAs;
    if ($runAs < 1) throw new InvalidArgumentException('Los modelos de plataforma se evalúan en nombre de un cliente');
    $row = custom_model_row($db, $tenant, $id);
    if (!$row['active_version_id']) throw new InvalidArgumentException('Construye el modelo antes de evaluarlo');
    $cases = json_decode((string)($row['eval_cases'] ?? '[]'), true) ?: [];
    if (!$cases) throw new InvalidArgumentException('Define al menos un caso de evaluación');
    $s = $db->prepare('SELECT v.version, m.id ai_id FROM custom_model_versions v JOIN ai_models m ON m.custom_version_id=v.id WHERE v.id=?');
    $s->execute([$row['active_version_id']]);
    $v = $s->fetch() ?: throw new RuntimeException('Versión activa sin modelo registrado');
    $cfg = $config; $cfg['ai_execution_policy'] = 'self_hosted';
    $engine ??= intelligence_engine($db, $runAs, $cfg);
    $key = 'custom:'.$id.':v'.$v['version'];
    $ins = $db->prepare('INSERT INTO model_evaluations(model_key,task,metric,value,unit,passed,detail,evaluated_by) VALUES(?,?,?,?,?,?,?,?)');
    $report = []; $passedAll = 0;
    foreach ($cases as $i => $c) {
        $t0 = hrtime(true);
        try {
            $out = $engine->run($runAs, 'custom_eval', ['task' => $c['prompt'], 'language' => $c['language'], 'no_cache' => true], 'custom-eval:'.$id.':'.$i.':'.bin2hex(random_bytes(4)),
                'Respond in JSON as {"answer": string}. '.($c['language'] ? 'Write the answer in '.['ca' => 'Catalan', 'es' => 'Spanish', 'en' => 'English'][$c['language']].'.' : ''),
                static fn(array $r): array => is_string($r['answer'] ?? null) ? $r : throw new RuntimeException('Respuesta sin answer'), 1200, [(int)$v['ai_id']]);
            $answer = $out['answer']; $error = null;
        } catch (Throwable $e) { $answer = ''; $error = mb_substr($e->getMessage(), 0, 200); }
        $ms = (int)((hrtime(true) - $t0) / 1e6);
        $checks = custom_model_score($answer, $c, $error === null);
        $ok = !in_array(false, $checks, true);
        $passedAll += $ok ? 1 : 0;
        $detail = json_encode(['case' => $i, 'checks' => $checks, 'answer' => mb_substr($answer, 0, 600), 'error' => $error, 'latency_ms' => $ms], JSON_UNESCAPED_UNICODE);
        $ins->execute([$key, 'case:'.$i, 'checks_passed', count(array_filter($checks)) / max(1, count($checks)), 'ratio', $ok ? 1 : 0, $detail, $user]);
        $ins->execute([$key, 'case:'.$i, 'latency', $ms, 'ms', $error === null ? 1 : 0, $detail, $user]);
        $report[] = ['case' => $i, 'passed' => $ok, 'checks' => $checks, 'latency_ms' => $ms, 'error' => $error, 'answer' => mb_substr($answer, 0, 300)];
    }
    $ins->execute([$key, 'suite', 'cases_passed', $passedAll / count($cases), 'ratio', $passedAll === count($cases) ? 1 : 0, json_encode(['cases' => count($cases)]), $user]);
    audit($db, $user, $tenant ?: null, 'custom_model.evaluate', 'custom_model:'.$id, ['version' => (int)$v['version'], 'passed' => $passedAll, 'cases' => count($cases)]);
    return $report;
}

/** Deterministic checks of one answer. Language detection is lexical and labelled as such. */
function custom_model_score(string $answer, array $case, bool $completed): array {
    $lower = mb_strtolower($answer);
    $checks = ['completed' => $completed && trim($answer) !== ''];
    if ($case['max_words'] > 0) $checks['max_words'] = count(preg_split('/\s+/u', trim($answer), -1, PREG_SPLIT_NO_EMPTY)) <= $case['max_words'];
    foreach ($case['must_include'] as $w) $checks['includes:'.$w] = str_contains($lower, mb_strtolower($w));
    foreach ($case['must_avoid'] as $w) $checks['avoids:'.$w] = !str_contains($lower, mb_strtolower($w));
    if ($case['language'] !== '' && $checks['completed']) {
        require_once __DIR__.'/LanguageDetect.php';
        $checks['language:'.$case['language']] = studio_detect_language($answer) === $case['language'];
    }
    return $checks;
}
