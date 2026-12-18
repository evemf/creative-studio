<?php
declare(strict_types=1);
/**
 * Real Catalan voice engines through the platform's own evaluators (the same code as
 * Superadministración › Modelos): Piper Ona and Pau round-trip through faster-whisper, then
 * ZipVoice-CA zero-shot cloning from a synthetic Ona reference, transcribed again by Whisper.
 * Needs the self-hosted services (deployment/speech and deployment/zipvoice):
 *   STUDIO_TEST_SPEECH_URL=http://127.0.0.1:8765 STUDIO_TEST_SPEECH_TOKEN=<token>
 *   STUDIO_ZIPVOICE_URL=http://eveliax-zipvoice:8000 STUDIO_ZIPVOICE_TOKEN=<token>
 * Optional STUDIO_TEST_AUDIO_DIR keeps the generated WAVs for listening.
 * Technical acceptance: real audio, Whisper hears the text (WER <= 0.25). The stricter product
 * bar (WER <= 0.05, recorded as "passed" in model_evaluations) is reported, not assumed.
 */
require __DIR__.'/bootstrap.php';
require_once TEST_ROOT.'/src/ModelRegistry.php';
require_once TEST_ROOT.'/src/CatalanVoiceAccess.php';
require_once TEST_ROOT.'/src/MediaTools.php';
$url = rtrim((string)getenv('STUDIO_TEST_SPEECH_URL'), '/');
$token = (string)getenv('STUDIO_TEST_SPEECH_TOKEN');
if ($url === '' || strlen($token) < 32) { echo "BLOCKED: servicio de voz no disponible: configura STUDIO_TEST_SPEECH_URL y STUDIO_TEST_SPEECH_TOKEN\n"; exit(77); }
$cfg = ['speech_url' => $url, 'speech_token' => $token];
$db = test_db_fresh();
$tenant = test_tenant($db, 'Voice acceptance');
$db->prepare('INSERT INTO users(tenant_id,email,password,platform_admin) VALUES(?,?,?,1)')->execute([$tenant, 'voice-root@test', 'x']);
$actor = (int)$db->lastInsertId();
$keep = (string)getenv('STUDIO_TEST_AUDIO_DIR');
$summary = [];
$selected=(string)(getenv('STUDIO_TEST_VOICE_ENGINE')?:'all');
if(!in_array($selected,['all','ca-ona','ca-pau','zipvoice-ca'],true))throw new InvalidArgumentException('Unknown voice acceptance target');
$qualityFailures=[];

foreach (['ca-ona', 'ca-pau'] as $voice) {
    if($selected!=='all'&&$selected!==$voice)continue;
    $r = model_evaluate_speech($db, $cfg, $actor, null, 'ca', $voice)['ca'];
    $n = (int)$db->query("SELECT COUNT(*) FROM model_evaluations WHERE task='voice:ca:$voice' AND metric='roundtrip_wer_v4'")->fetchColumn();
    check($n === 2, "$voice: evaluation recorded for Piper and Whisper");
    check(count($r['samples']) >= 2 && !array_filter($r['samples'], static fn($s) => $s['voice'] !== $voice), "$voice: every sample synthesised with that voice");
    if($r['wer']>0.25)$qualityFailures[]="$voice: Whisper WER {$r['wer']}: {$r['heard']}";
    $summary[] = sprintf('%s · WER %.1f %% · RTF %s · barra de producto (≤5 %%): %s · oído: %s', $voice, $r['wer'] * 100, $r['rtf'] ?? '—', $r['passed'] ? 'sí' : 'no', $r['heard']);
    if ($keep !== '') {
        $a = speech_tts(speech_service($cfg), 'Hola, sóc '.($voice === 'ca-ona' ? 'l\'Ona' : 'en Pau').'. Aquesta veu s\'ha generat de veritat per a Creative Studio.', 'ca', 1.0, null, $voice);
        file_put_contents("$keep/$voice.wav", $a['wav']);
    }
}

if(in_array($selected,['all','zipvoice-ca'],true)){
if (catalan_voice_service() === null) {
    echo "BLOCKED: ZipVoice no configurado (STUDIO_ZIPVOICE_URL=http://eveliax-zipvoice:8000 y STUDIO_ZIPVOICE_TOKEN)\n".implode("\n", $summary)."\n";
    exit(77);
}
$t0 = hrtime(true);
$z = model_evaluate_zipvoice($db, $cfg, $actor);
$seconds = (hrtime(true) - $t0) / 1e9;
$rows = $db->query("SELECT metric,passed FROM model_evaluations WHERE model_key='zipvoice-ca' ORDER BY id")->fetchAll(PDO::FETCH_KEY_PAIR);
check(isset($rows['technical_inference_v1'], $rows['synthetic_reference_wer_v2'], $rows['synthesis_real_time_factor']), 'ZipVoice evaluation recorded');
check($z['duration'] > 1.5 && $z['duration'] < 30, 'ZipVoice returned real Catalan audio ('.round($z['duration'], 2).' s)');
if($z['wer']>0.25)$qualityFailures[]='ZipVoice WER '.round($z['wer'],3).': '.$z['heard'];
$summary[] = sprintf('zipvoice-ca · %.1f s de audio en %.1f s (RTF %.2f) · WER %.1f %% · barra de producto (≤5 %%): %s · oído: %s',
    $z['duration'], $seconds, $z['rtf'], $z['wer'] * 100, $z['passed'] ? 'sí' : 'no', $z['heard']);
if ($keep !== '') {
    $svc = speech_service($cfg);
    $prompt = 'Bon dia. Avui preparem un projecte nou amb molta il·lusió.';
    $ref = speech_tts($svc, $prompt, 'ca', 1.0, null, 'ca-ona');
    file_put_contents("$keep/zipvoice-reference.wav", $ref['wav']);
    $d = speech_call(catalan_voice_service(), '/clone', ['text' => 'La Fundació presenta avui una nova campanya en català, feta amb veu clonada.', 'prompt_text' => $prompt,
        'file' => new CURLFile("$keep/zipvoice-reference.wav", 'audio/wav', 'reference.wav')], false, 300, null);
    file_put_contents("$keep/zipvoice-clone.wav", base64_decode((string)$d['audio_b64'], true));
}
}
echo implode("\n", $summary)."\n";
if ($s = getenv('GITHUB_STEP_SUMMARY')) file_put_contents($s, "### Voz real en catalán\n\n- ".implode("\n- ", $summary)."\n", FILE_APPEND);
foreach($qualityFailures as $failure)fwrite(STDERR,"FAIL: ".$failure."\n");
if($qualityFailures)exit(1);
echo 'Voice engine acceptance OK: '.$selected.' ('.test_checks()." checks)\n";
