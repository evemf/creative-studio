<?php
declare(strict_types=1);
// Model centre over HTTP: superadministration only, honest runtime health, real update check
// with a declared transport at function level, and evaluations rendered from the database.
require __DIR__.'/lib.php';
require_once TEST_ROOT.'/src/ModelRegistry.php';
require_once TEST_ROOT.'/src/ImageEngine.php';

$db = test_db_fresh();
$A = test_tenant($db, 'Cliente A');
$pwO = http_user($db, $A, 'owner-a@example.test');
$pwR = http_user($db, $A, 'root@example.test', 'owner', true);
$env = new HttpEnv($db);

// Registry invariants: every integrated or candidate model has a licence compatible with commercial use.
foreach (model_registry() as $k => $m) {
    check(in_array($m['status'], ['integrated', 'candidate', 'review', 'rejected'], true), "$k: valid status");
    if (in_array($m['status'], ['integrated', 'candidate'], true)) check(!preg_match('/non-?commercial|NC\b|no comercial/i', $m['weights']) || str_contains($m['weights'], 'depende'), "$k: no non-commercial weights in use");
}
check(!isset(model_registry()['hunyuanvideo']) && !isset(model_registry()['xtts-v2']), 'incompatible licences excluded from operational registry');

$o = new HttpClient($env); $o->login('owner-a@example.test', $pwO);
check($o->get('models.php')['status'] === 403, 'client owner cannot open the model centre');
$r = new HttpClient($env); $r->login('root@example.test', $pwR);
$page = $r->get('models.php');
check($page['status'] === 200 && str_contains($page['body'], 'Centro de modelos') && str_contains($page['body'], 'MOSS-SoundEffect v2.0'), 'superadmin sees the registry');
$plain = preg_replace('/\s+/', ' ', strip_tags($page['body']));
check(str_contains($plain, 'speech · SIN CONFIGURAR') && str_contains($plain, 'Falta STUDIO_SPEECH_URL') && preg_match('/Efectos y ambientes ?SIN CONFIGURAR ?Sin endpoint/u', $plain) === 1 && !str_contains($plain, 'speech · ACTIVO'), 'runtime health is honest when nothing is deployed');
check(str_contains($page['body'],'models-action-card')&&preg_match('/models\.css\?v=\d+/', $page['body'])===1&&str_contains($page['body'],'Versión desplegada:'),'redesigned layout and deployment identity present');
check(str_contains($page['body'],'Crear fondo con IA')&&str_contains($page['body'],'video-director.php'),'creation routes visible from the model centre');
check(str_contains($page['body'],'Resultados GPU conservados')&&str_contains($page['body'],'Catálogo técnico')&&str_contains($page['body'],'Configuración y comprobaciones'),'operational overview separates evidence from configuration');
check(str_contains($page['body'], 'disabled>Evaluar voz'), 'speech evaluation disabled without the service');
check(str_contains($page['body'],'disabled>Evaluar todas las voces')&&str_contains($page['body'],'Actualizar resultados'),'background voice queue controls visible and disabled without service');
$db->exec("INSERT INTO voice_acceptance_runs(target,requested_by,status,samples_total,created_at) VALUES('speech:ca-pau',1,'queued',8,UTC_TIMESTAMP())");
$page=$r->get('models.php');
check(str_contains($page['body'],'Últimos intentos')&&str_contains($page['body'],'En cola'),'queued attempt visible even if service is down');
check(str_contains($page['body'],'disabled>Evaluar ZipVoice-CA')&&str_contains($page['body'],'sin caducidad diaria')&&str_contains($page['body'],'base de datos de este entorno'),'local voice controls and evaluation freshness explained');
check(str_contains($page['headers'], "default-src 'self'"), 'CSP');

// Update check against a declared local transport (no network in tests).
$calls = 0;
$res = model_check_updates($db, function (string $url) use (&$calls): array {
    $calls++;
    if (str_contains($url, 'OpenMOSS-Team')) return [200, json_encode(['sha' => 'ffffffffffffffffffffffffffffffffffffffff', 'cardData' => ['license' => 'apache-2.0']])];
    if (str_contains($url, 'ACE-Step')) return [500, ''];
    $repo = substr($url, strlen('https://huggingface.co/api/models/'));
    foreach (model_registry() as $m) if ($m['repo'] === $repo) return [200, json_encode(['sha' => $m['revision'].str_repeat('0', 28), 'cardData' => ['license' => 'apache-2.0']])];
    return [404, ''];
});
check($res['moss-sfx']['update'] === true && $res['flux2-klein-4b']['update'] === false && isset($res['ace-step']['error']), 'updates detected, current and failures distinguished');
check(!isset($res['isnet']) && $calls >= 20, 'models without a pinned repo are skipped');
$db->prepare("INSERT INTO model_evaluations(model_key,task,metric,value,unit,passed,detail,evaluated_by) VALUES('piper','voice:ca','roundtrip_word_recall',0.875,'ratio',1,'{}',1)")->execute();
$page = $r->get('models.php');
check(str_contains($page['body'], 'nueva: <code>ffffffffffff</code>') && str_contains($page['body'], 'roundtrip_word_recall: 0.875'), 'update and evaluation rendered');
check($r->request('POST', 'models.php', ['action' => 'check_updates'])['status'] === 403, 'POST without CSRF rejected');
$env->stop();
echo 'HTTP model centre OK ('.test_checks()." checks)\n";
