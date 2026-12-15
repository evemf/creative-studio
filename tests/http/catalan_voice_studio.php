<?php
declare(strict_types=1);
// Owner's Catalan voice studio over HTTP: measured takes, rejection of poor takes,
// validated replacement, transcript correction, deletion with dependencies, privacy.
require __DIR__.'/lib.php';
require_once TEST_ROOT.'/src/CatalanVoiceStudio.php';
$db = test_db_fresh();
$A = test_tenant($db, 'Eve'); $B = test_tenant($db, 'Client');
$pwO = http_user($db, $A, 'eve@example.test', 'owner', true);
$pwB = http_user($db, $B, 'client@example.test', 'owner');
$db->prepare("INSERT INTO brands(tenant_id,name,context) VALUES(?,?,'')")->execute([$A, 'Veu Eve']); $brand = (int)$db->lastInsertId();
$env = new HttpEnv($db);
$tmp = $env->dir.'/takes'; mkdir($tmp);
// Voice-like take: 180 Hz with syllabic envelope, faint room noise, short silences at the ends.
$take = function (string $name, string $filter) use ($tmp): string {
    $out = "$tmp/$name.wav";
    exec('ffmpeg -v error -y -f lavfi -i '.escapeshellarg($filter).' -ac 1 -ar 24000 -t 4 '.escapeshellarg($out), $o, $rc);
    if ($rc !== 0) throw new RuntimeException('ffmpeg');
    return $out;
};
$good = $take('good', "aevalsrc='if(between(t,0.3,3.7),0.12*sin(2*PI*180*t)*(0.65+0.35*sin(2*PI*4*t)),0)+0.0004*(random(0)-0.5)':s=24000");
$good2 = $take('good2', "aevalsrc='if(between(t,0.2,3.8),0.2*sin(2*PI*210*t)*(0.65+0.35*sin(2*PI*3*t)),0)+0.0004*(random(0)-0.5)':s=24000");
$noisy = $take('noisy', "aevalsrc='0.05*sin(2*PI*180*t)+0.08*(random(0)-0.5)':s=24000");
$clipped = $take('clipped', "aevalsrc='1.0*sin(2*PI*180*t)*(0.7+0.3*sin(2*PI*4*t))':s=24000,volume=6dB");

$o = new HttpClient($env); $o->login('eve@example.test', $pwO);
check($o->get('catalan-voice.php?brand='.$brand)['status'] === 200, 'owner opens the studio');
$save = fn(string $file, array $f = []) => $o->post('catalan-voice.php', $f + ['action' => 'save', 'brand' => $brand, 'consent' => '1', 'transcript' => CATALAN_PROMPTS[0], 'prompt' => '0', 'register' => 'narracio'], ['sample' => [$file, 'audio/wav', 'presa.wav']]);
$count = fn() => (int)$db->query("SELECT COUNT(*) FROM voice_samples WHERE language='ca'")->fetchColumn();

$r = $save($noisy);
check($count() === 0 && str_contains($r['body'], 'Massa soroll'), 'noisy take rejected and not stored');
$r = $save($clipped);
check($count() === 0 && str_contains($r['body'], 'Saturació'), 'clipped take rejected and not stored');
$r = $save($good);
$s1 = $db->query("SELECT * FROM voice_samples WHERE language='ca'")->fetch();
$m = json_decode((string)$s1['metrics'], true);
check($count() === 1 && $s1['register'] === 'narracio' && (int)$s1['prompt_index'] === 0, 'approved take stored with register and prompt');
check(abs($m['normalized']['speech_db'] + 20) < 1.5 && $m['normalized']['peak_db'] <= -0.9, 'speech normalised to −20 dBFS, peaks under −1 dBFS');
check($m['normalized']['duration'] < $m['original']['duration'], 'end silences trimmed');
check(is_file($env->dir.'/voices/'.$s1['filename']) && hash_file('sha256', $env->dir.'/voices/'.$s1['filename']) === $s1['sha256'], 'normalised file stored with hash');
check(str_contains($o->get('catalan-voice.php?brand='.$brand)['body'], 'mostra-'.$s1['id']), 'take listed with player');
check($o->get('voice.php?audio='.$s1['id'])['status'] === 200, 'owner can listen to the stored take');

// Replacement fails validation: the old take survives.
$save($noisy, ['replace' => (string)$s1['id']]);
check($count() === 1 && is_file($env->dir.'/voices/'.$s1['filename']), 'failed replacement keeps the previous take');
// Replacement passes: the old row and file are gone.
$save($good2, ['replace' => (string)$s1['id']]);
clearstatcache();
$s2 = $db->query("SELECT * FROM voice_samples WHERE language='ca'")->fetch();
check($count() === 1 && (int)$s2['id'] !== (int)$s1['id'] && !is_file($env->dir.'/voices/'.$s1['filename']), 'validated replacement removes the old take');

// Own text + transcript correction.
$save($good, ['transcript' => 'Avui parlo amb les meves paraules.', 'prompt' => '', 'register' => 'conversa']);
$s3 = (int)$db->query("SELECT MAX(id) FROM voice_samples")->fetchColumn();
check($db->query("SELECT prompt_index IS NULL FROM voice_samples WHERE id=$s3")->fetchColumn() == 1, 'own text stored without a guided prompt');
$o->post('catalan-voice.php', ['action' => 'update', 'brand' => $brand, 'id' => $s3, 'transcript' => 'Avui parlo, amb les meves paraules.', 'register' => 'entusiasme']);
check($db->query("SELECT CONCAT(transcript,'|',register) FROM voice_samples WHERE id=$s3")->fetchColumn() === 'Avui parlo, amb les meves paraules.|entusiasme', 'transcript and register corrected');

// Versions, lexicon and permissions from the studio page.
$o->post('catalan-voice.php', ['action' => 'make_reference', 'brand' => $brand, 'id' => $s3]);
$ref = (int)$db->query("SELECT id FROM voice_models WHERE kind='reference' AND reference_sample_id=$s3")->fetchColumn();
check($ref > 0, 'reference version created from an approved take');
$o->post('catalan-voice.php', ['action' => 'activate', 'brand' => $brand, 'id' => $ref]);
check($db->query("SELECT v FROM voice_owner_settings WHERE k='active_model'")->fetchColumn() === (string)$ref, 'version activated');
$o->post('catalan-voice.php', ['action' => 'lexicon', 'brand' => $brand, 'term' => 'FCSD', 'spoken' => 'efa ce essa de', 'kind' => 'acronym']);
$o->post('catalan-voice.php', ['action' => 'allowed', 'brand' => $brand, 'tenants' => [$B]]);
$page = $o->get('catalan-voice.php?brand='.$brand)['body'];
check(str_contains($page, 'efa ce essa de') && str_contains($page, 'Activa'), 'lexicon and active version shown');
check($db->query("SELECT v FROM voice_owner_settings WHERE k='allowed_tenants'")->fetchColumn() === (string)$B, 'owner sets which spaces may use her voice');
$db->prepare("DELETE FROM voice_owner_settings WHERE k='active_model'")->execute();

// Deletion with dependencies: profile revoked, dependent version retired with its weights, active selection cleared.
$db->prepare("INSERT INTO voice_profiles(tenant_id,brand_id,name,language,sample_id,consent_holder,consent_text,consent_user_id) VALUES(?,?,?,?,?,?,?,?)")->execute([$A, $brand, 'Eve', 'ca', $s2['id'], 'Eve', 'ok', 1]);
mkdir($env->dir.'/voices/models', 0700); file_put_contents($env->dir.'/voices/models/v1.pt', 'weights');
$db->prepare("INSERT INTO voice_models(tenant_id,brand_id,kind,status,label,base_model,corpus,artifact,created_by) VALUES(?,?,'finetune','ready','v1','ebellob/ZipVoice-CA',?,'v1.pt',1)")
    ->execute([$A, $brand, json_encode(['samples' => [['id' => (int)$s2['id'], 'sha256' => $s2['sha256']], ['id' => $s3]]])]);
$model = (int)$db->lastInsertId();
$db->prepare("INSERT INTO voice_owner_settings(k,v) VALUES(?,?)")->execute(['active_model', (string)$model]);
check(str_contains($o->get('catalan-voice.php?brand='.$brand)['body'], 'versió #'.$model), 'dependencies shown before deleting');
$o->post('catalan-voice.php', ['action' => 'delete', 'brand' => $brand, 'id' => $s2['id']]);
clearstatcache();
check(!$db->query("SELECT 1 FROM voice_samples WHERE id=".(int)$s2['id'])->fetchColumn() && !is_file($env->dir.'/voices/'.$s2['filename']), 'deletion removes row and file');
check($db->query("SELECT status FROM voice_profiles WHERE sample_id=".(int)$s2['id'])->fetchColumn() === 'revoked', 'profile using the take revoked');
check($db->query("SELECT status FROM voice_models WHERE id=$model")->fetchColumn() === 'retired' && !is_file($env->dir.'/voices/models/v1.pt'), 'dependent fine-tune retired and weights deleted');
check($db->query("SELECT v FROM voice_owner_settings WHERE k='active_model'")->fetchColumn() === '0', 'active voice cleared');

// Privacy: other users cannot open the studio or the owner's takes.
$c = new HttpClient($env); $c->login('client@example.test', $pwB);
check($c->get('catalan-voice.php')['status'] === 403, 'clients cannot open the owner studio');
check($c->get('voice.php?audio='.$s3)['status'] === 404, 'clients cannot download the owner takes');
$use = $c->get('catalan-voice-use.php');
check($use['status'] === 200 && str_contains($use['body'], 'No se substitueix per cap altra veu') && str_contains($use['body'], 'disabled'), 'authorised client sees the honest unavailable state, no fallback');
// Independent voices over HTTP: create, separate corpus, restart without deletion, restore; clients excluded.
$page = $o->get('catalan-voice.php?brand='.$brand);
check(str_contains($page['body'], 'id="veus"') && str_contains($page['body'], 'Veu principal') && str_contains($page['body'], 'value="full"'), 'voices section and full-corpus option shown');
$takesBefore = (int)$db->query('SELECT COUNT(*) FROM voice_samples')->fetchColumn();
$main = (int)$db->query("SELECT id FROM voice_identities WHERE brand_id=$brand ORDER BY id LIMIT 1")->fetchColumn();
check($o->post('catalan-voice.php', ['action' => 'identity_create', 'brand' => $brand, 'name' => 'Narració pausada'])['status'] === 302, 'voice created');
$page = $o->get('catalan-voice.php?brand='.$brand); $plain = preg_replace('/\s+/', ' ', strip_tags($page['body']));
check(str_contains($plain, '1. Enregistrament · Narració pausada') && str_contains($plain, 'Narració pausada · en ús'), 'new voice in use');
check(str_contains($o->post('catalan-voice.php', ['action' => 'identity_reset', 'brand' => $brand, 'identity' => $main])['body'], 'Confirma el reinici'), 'restart needs confirmation');
check($o->post('catalan-voice.php', ['action' => 'identity_reset', 'brand' => $brand, 'identity' => $main, 'confirm' => '1'])['status'] === 302, 'corpus restarted');
check((int)$db->query('SELECT COUNT(*) FROM voice_samples')->fetchColumn() === $takesBefore && $db->query("SELECT status FROM voice_identities WHERE id=$main")->fetchColumn() === 'archived', 'takes kept, old corpus archived');
check($o->post('catalan-voice.php', ['action' => 'identity_restore', 'brand' => $brand, 'identity' => $main])['status'] === 302 && $db->query("SELECT status FROM voice_identities WHERE id=$main")->fetchColumn() === 'active', 'corpus restored');
$c->post('catalan-voice.php', ['action' => 'identity_reset', 'brand' => $brand, 'identity' => $main, 'confirm' => '1']);
check($db->query("SELECT status FROM voice_identities WHERE id=$main")->fetchColumn() === 'active', 'clients cannot restart the owner corpus');
echo 'HTTP Catalan voice studio OK ('.test_checks()." checks)\n";
