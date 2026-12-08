<?php
declare(strict_types=1);
/**
 * Caso G: a client cannot read or change another client's resources through HTTP.
 * Seeds tenant A with one row of every tenant-scoped kind, then acts as tenant B
 * (owner) against every endpoint with A's identifiers.
 */
require __DIR__.'/lib.php';

$db = test_db_fresh();
$env = new HttpEnv($db);
$mark = 'SECRETA'.bin2hex(random_bytes(6));
$A = test_tenant($db, 'Cliente '.$mark);
$B = test_tenant($db, 'Cliente B');
$pwA = http_user($db, $A, 'a@example.test');
$pwB = http_user($db, $B, 'b@example.test');

$ins = function (string $sql, array $p) use ($db): int { $db->prepare($sql)->execute($p); return (int)$db->lastInsertId(); };
$file = function (string $dir, string $content) use ($env): string { $n = bin2hex(random_bytes(24)); file_put_contents($env->dir.'/'.$dir.'/'.$n, $content); return $n; };
$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');

$brandA = $ins('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)', [$A, 'Marca '.$mark, 'Contexto '.$mark]);
$brandB = $ins('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)', [$B, 'Marca B', 'Contexto B']);
$jobA = $ins('INSERT INTO jobs(tenant_id,brand_id,brief,status,stage,results) VALUES(?,?,?,?,?,?)', [$A, $brandA, 'Brief '.$mark, 'review', 7,
    json_encode(['copy' => ['caption' => 'Caption '.$mark, 'headline' => 'h', 'cta' => 'c', 'hashtags' => ['x']], 'script' => ['hook' => $mark, 'cta' => 'c', 'scenes' => [['duration_seconds' => 3, 'narration' => $mark, 'visual' => 'v']]],
        'strategy' => ['calendar' => [['title' => $mark, 'caption' => $mark, 'date' => '2030-01-01', 'platforms' => ['instagram']]]]])]);
$jobQ = $ins("INSERT INTO jobs(tenant_id,brand_id,brief,status,results) VALUES(?,?,?,'queued','{}')", [$A, $brandA, 'Cola '.$mark]);
$pubA = $ins("INSERT INTO publications(tenant_id,brand_id,caption,platform,status,scheduled_at) VALUES(?,?,?,'instagram','draft','2030-01-01 10:00:00')", [$A, $brandA, 'Pub '.$mark]);
$pubT = $ins("INSERT INTO publications(tenant_id,brand_id,caption,platform,status,scheduled_at) VALUES(?,?,?,'tiktok','draft','2030-01-01 10:00:00')", [$A, $brandA, 'TikTok '.$mark]);
$assetA = $ins('INSERT INTO publication_assets(publication_id,tenant_id,filename,mime,bytes,position) VALUES(?,?,?,?,?,0)', [$pubA, $A, $file('assets', $png.$mark), 'image/png', 100]);
$resA = $ins('INSERT INTO brand_resources(tenant_id,brand_id,filename,original_name,mime,bytes) VALUES(?,?,?,?,?,?)', [$A, $brandA, $file('assets', $png.$mark), 'foto-'.$mark.'.png', 'image/png', 100]);
$ins('INSERT INTO designs(job_id,tenant_id,document) VALUES(?,?,?)', [$jobA, $A, json_encode(['title' => $mark])]);
$ins('INSERT INTO creative_projects(job_id,tenant_id,document) VALUES(?,?,?)', [$jobA, $A, json_encode(['scenes' => [['duration_seconds' => 3, 'narration' => $mark, 'visual' => 'v']]])]);
$audioA = $ins("INSERT INTO project_audio(tenant_id,job_id,kind,filename,mime,bytes) VALUES(?,?,'music',?,'audio/wav',10)", [$A, $jobA, $file('assets', 'RIFF'.$mark)]);
$sampleA = $ins('INSERT INTO voice_samples(tenant_id,brand_id,filename,mime,bytes,transcript,language) VALUES(?,?,?,?,?,?,?)', [$A, $brandA, $file('voices', 'RIFF'.$mark), 'audio/wav', 10, $mark, 'ca']);
$profileA = $ins("INSERT INTO voice_profiles(tenant_id,brand_id,name,language,sample_id,consent_holder,consent_text,consent_user_id) VALUES(?,?,?,?,?,?,?,1)", [$A, $brandA, 'Voz '.$mark, 'ca', $sampleA, 'Titular '.$mark, 'Consiento']);
@mkdir($env->dir.'/voices/generated', 0700);
$vjobA = $ins("INSERT INTO voice_jobs(tenant_id,brand_id,profile_id,engine,language,text,status,output_file,output_mime,output_bytes) VALUES(?,?,?,'kokoro','es',?,'done',?,'audio/wav',10)", [$A, $brandA, $profileA, 'Texto '.$mark, $file('voices/generated', 'RIFF'.$mark)]);
$vjobF = $ins("INSERT INTO voice_jobs(tenant_id,brand_id,profile_id,engine,language,text,status) VALUES(?,?,?,'kokoro','es',?,'failed')", [$A, $brandA, $profileA, 'Fallo '.$mark]);
$noteA = $ins("INSERT INTO agent_memory(tenant_id,brand_id,agent,note) VALUES(?,?,'copy',?)", [$A, $brandA, 'Nota '.$mark]);
$workerA = $ins("INSERT INTO office_workers(tenant_id,role,name,slot) VALUES(?,'copy',?,3)", [$A, 'Agente '.$mark]);
$taskA = $ins("INSERT INTO office_tasks(tenant_id,worker_id,brand_id,brief,status) VALUES(?,?,?,?,'queued')", [$A, $workerA, $brandA, 'Tarea '.$mark]);
$ins('INSERT INTO office_identity(tenant_id,name) VALUES(?,?)', [$A, 'Oficina '.$mark]);
$watchA = $ins("INSERT INTO social_watch(tenant_id,brand_id,username) VALUES(?,?,?)", [$A, $brandA, 'perfil'.substr($mark, -6)]);
$ins("INSERT INTO media_generation(tenant_id,brand_id,kind,prompt) VALUES(?,?,'image',?)", [$A, $brandA, 'Prompt '.$mark]);
$model = test_model($db, 'paid', ['input_micros_per_mtok' => 1, 'output_micros_per_mtok' => 1]);
$authA = $ins("INSERT INTO cost_authorizations(tenant_id,task_ref,model_id,estimated_micros) VALUES(?,?,?,5)", [$A, 'job:'.$jobQ.':strategy', $model['id']]);
$ins("INSERT INTO notifications(tenant_id,kind,message) VALUES(?,'x',?)", [$A, 'Aviso '.$mark]);
$ins("INSERT INTO agent_memory(tenant_id,brand_id,agent,note) VALUES(?,?,'copy','nota B')", [$B, $brandB]);

/** Snapshot of every row belonging to A, to prove nothing changed. */
$snapshot = function () use ($db, $A): string {
    $out = [];
    foreach ($db->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) {
        if (!db_column_exists($db, $t, 'tenant_id') || in_array($t, ['ai_calls', 'audit_log', 'api_usage', 'budgets', 'cost_policies', 'notifications'], true)) continue;
        $s = $db->prepare("SELECT * FROM `$t` WHERE tenant_id=?"); $s->execute([$A]);
        $rows = $s->fetchAll();
        foreach ($rows as &$r) unset($r['updated_at'], $r['checked_at']);
        $out[$t] = $rows;
    }
    $s = $db->prepare('SELECT * FROM brands WHERE tenant_id=?'); $s->execute([$A]); $out['__brands'] = $s->fetchAll();
    return hash('sha256', json_encode($out));
};
$before = $snapshot();

$b = new HttpClient($env);
$b->login('b@example.test', $pwB);
check(!str_contains($b->get('index.php')['body'], $mark), 'B ve su panel sin datos de A');

$gets = ['index.php', 'index.php?view=all', 'overview.php', 'operations.php', 'operations.php?count=1', 'activity.php', 'agents.php', 'brand.php', 'calendar.php', 'calendar.php?view=list',
    'consumo.php', 'connections.php', 'design.php', "design.php?id=$jobA", "editor.php?id=$jobA", "journey.php?id=$pubA", 'learning.php', 'publications.php',
    "quick.php?campaign=$jobA&piece=0", 'quick.php', "reel.php?id=$jobA", "reel.php?id=$jobA&audio=music", "reel.php?id=$jobA&voice=$vjobA", 'resources.php',
    "resources.php?file=$resA", "resources.php?file=$resA&download=1", "photo.php?resource=$resA", 'social.php', "social.php?brand=$brandA", 'sound.php', "subtitles.php?id=$jobA",
    "tiktok.php?id=$pubT", "assets.php?id=$assetA", "assets.php?id=$assetA&download=1", 'voice.php', "voice.php?audio=$sampleA", "voice.php?output=$vjobA", "voice.php?output=$vjobA&download=1",
    'voice.php?jobs=1', "campaign.php?id=$jobA", "campaign.php?id=$jobQ", "generate.php?brand=$brandA", 'generate.php', 'office-action.php', 'team-action.php', 'admin.php', "delivery.php?id=$assetA&exp=".(time() + 60).'&sig=00'];
$leaks = [];
foreach ($gets as $path) {
    $r = $b->get($path);
    if (str_contains($r['body'], $mark) || str_contains($r['body'], substr($mark, 7))) $leaks[] = "GET $path";
    if ($r['status'] >= 500) $leaks[] = "GET $path -> HTTP {$r['status']}";
}
$b->get('index.php');
$posts = [
    ['index.php', ['action' => 'cancel', 'id' => $jobQ]], ['index.php', ['action' => 'resume', 'id' => $jobA]], ['index.php', ['action' => 'job', 'brand' => $brandA, 'brief' => 'x']],
    ['index.php', ['action' => 'handoff', 'id' => $jobA, 'platform' => 'instagram']],
    ['office-action.php', ['action' => 'cancel', 'id' => $jobQ]], ['office-action.php', ['action' => 'create', 'brand' => $brandA, 'brief' => 'x']],
    ['team-action.php', ['action' => 'rename', 'id' => $workerA, 'name' => 'Robado']], ['team-action.php', ['action' => 'retire', 'id' => $workerA]],
    ['team-action.php', ['action' => 'cancel', 'task' => $taskA]], ['team-action.php', ['action' => 'request', 'id' => $workerA, 'brand' => $brandA, 'brief' => 'x']],
    ['team-action.php', ['action' => 'move', 'id' => $workerA, 'slot' => 0]],
    ['publications.php', ['action' => 'cancel', 'id' => $pubA]], ['publications.php', ['action' => 'schedule', 'id' => $pubA]], ['publications.php', ['action' => 'library', 'id' => $pubA, 'resource' => $resA]],
    ['calendar.php', ['id' => $pubA, 'when' => '2031-01-01T10:00']],
    ['learning.php', ['delete' => $noteA]], ['learning.php', ['note' => 'x', 'brand' => $brandA, 'agent' => 'copy']],
    ['social.php', ['remove' => $watchA, 'brand' => $brandA]], ['social.php', ['brand' => $brandA, 'username' => 'otro']],
    ['consumo.php', ['action' => 'decide', 'id' => $authA, 'decision' => 'approve']],
    ['voice.php', ['action' => 'revoke', 'id' => $profileA]], ['voice.php', ['action' => 'sample_delete', 'id' => $sampleA]], ['voice.php', ['action' => 'retry', 'id' => $vjobF]],
    ['voice.php', ['action' => 'cancel', 'id' => $vjobA]], ['voice.php', ['action' => 'generate', 'id' => $profileA, 'text' => 'hola', 'profile' => $profileA, 'brand' => $brandA]],
    ['design.php?id='.$jobA, ['document' => json_encode(['title' => 'robado']), 'revision' => 1]], ['design.php', ['action' => 'attach', 'id' => $jobA, 'platform' => 'instagram']],
    ['reel.php?id='.$jobA, ['document' => json_encode(['scenes' => []]), 'revision' => 1]], ['reel.php?id='.$jobA, ['action' => 'audio_delete', 'kind' => 'music']],
    ['reel-export.php', ['job' => $jobA, 'caption' => 'x']], ['editor.php?id='.$jobA, ['title' => 'robado']], ['journey.php?id='.$pubA, ['action' => 'x']],
    ['quick.php', ['action' => 'save', 'brand' => $brandA, 'caption' => 'x', 'platform' => 'instagram', 'format' => 'feed', 'resource' => $resA]],
    ['brand.php', ['brand' => $brandA, 'name' => 'robada', 'colors' => '#000000']], ['generate.php', ['brand' => $brandA, 'kind' => 'image', 'prompt' => 'x']],
    ['campaign.php?id='.$jobQ, ['action' => 'cancel']], ['campaign.php?id='.$jobA, ['action' => 'approve', 'task' => 1]], ['campaign.php?id='.$jobA, ['action' => 'changes', 'task' => 1, 'feedback' => 'x']],
    ['tiktok.php?id='.$pubT, ['privacy_level' => 'SELF_ONLY', 'consent' => 1]], ['resources.php', ['photo_save' => $resA]],
];
foreach ($posts as [$path, $fields]) {
    $r = $b->post($path, $fields);
    if (str_contains($r['body'], $mark)) $leaks[] = "POST $path ".json_encode($fields);
    if ($r['status'] >= 500) $leaks[] = "POST $path -> HTTP {$r['status']} ".substr(strip_tags($r['body']), 0, 120);
}
$after = $snapshot();
// Positive control: the same session can change its own data, so rejections above are not CSRF/auth artefacts.
$own = (int)$db->query("SELECT id FROM office_workers WHERE tenant_id=$B ORDER BY id LIMIT 1")->fetchColumn();
$b->get('index.php');
$b->post('team-action.php', ['action' => 'rename', 'id' => $own, 'name' => 'Nombre propio']);
check($db->query("SELECT name FROM office_workers WHERE id=$own")->fetchColumn() === 'Nombre propio', 'control positivo: B modifica sus propios datos');
if ($leaks) { fwrite(STDERR, "Hallazgos:\n - ".implode("\n - ", $leaks)."\n"); }
check(!$leaks, 'ninguna fuga ni error 5xx al actuar como B sobre recursos de A');
check($before === $after, 'los datos de A no cambian tras las peticiones de B');

// A itself still sees its own data (the probe is meaningful).
$a = new HttpClient($env);
$a->login('a@example.test', $pwA);
check(str_contains($a->get("resources.php?file=$resA")['body'], $mark), 'A descarga su propio recurso');
check(str_contains($a->get("journey.php?id=$pubA")['body'], $mark), 'A abre su publicación');
check(str_contains($a->get("voice.php?output=$vjobA")['body'], $mark), 'A escucha su narración');
// Viewer role cannot mutate.
$pwV = http_user($db, $A, 'v@example.test', 'viewer');
$v = new HttpClient($env);
$v->login('v@example.test', $pwV);
$v->get('index.php');
$after = $snapshot();
$v->post('team-action.php', ['action' => 'rename', 'id' => $workerA, 'name' => 'Cambio']);
$v->post('index.php', ['action' => 'cancel', 'id' => $jobQ]);
check($snapshot() === $after, 'un usuario de solo lectura no modifica datos');
// Requests without CSRF token are rejected.
$a->csrf = 'f'.str_repeat('0', 63);
$a->post('team-action.php', ['action' => 'rename', 'id' => $workerA, 'name' => 'Sin CSRF']);
check($snapshot() === $after, 'peticiones sin CSRF válido se rechazan');
$env->stop();
echo 'HTTP isolation OK ('.test_checks()." checks, ".count($gets).' GET, '.count($posts)." POST)\n";
