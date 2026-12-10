<?php
declare(strict_types=1);
/**
 * Real speech engines through the platform: Piper narration in ca/es/en via the
 * narration entry point used by educational renders, then Whisper transcription of
 * the generated Spanish narration. Needs the self-hosted service (deployment/speech):
 *   STUDIO_TEST_SPEECH_URL=http://127.0.0.1:8765 STUDIO_TEST_SPEECH_TOKEN=<token>
 */
require __DIR__.'/bootstrap.php';
require_once TEST_ROOT.'/src/LocalNarration.php';
require_once TEST_ROOT.'/src/MediaTools.php';
$url = rtrim((string)getenv('STUDIO_TEST_SPEECH_URL'), '/');
$token = (string)getenv('STUDIO_TEST_SPEECH_TOKEN');
if ($url === '' || strlen($token) < 32) { echo "BLOCKED: servicio de voz no disponible: configura STUDIO_TEST_SPEECH_URL y STUDIO_TEST_SPEECH_TOKEN\n"; exit(77); }
$svc = speech_service(['speech_url' => $url, 'speech_token' => $token]);
$texts = ['ca' => 'Bon dia a tothom. Avui aprendrem a fer pa de massa mare a casa.', 'es' => 'Hola a todos. Hoy aprenderemos a hacer pan de masa madre en casa.', 'en' => 'Hello everyone. Today we will learn to bake sourdough bread at home.'];
$tmp = sys_get_temp_dir().'/speech-real-'.getmypid();
@mkdir($tmp, 0700, true);
foreach ($texts as $lang => $text) {
    $t0 = microtime(true);
    $r = speech_tts($svc, $text, $lang);
    file_put_contents("$tmp/$lang.wav", $r['wav']);
    $p = media_streams('/usr/bin/ffprobe', "$tmp/$lang.wav");
    check($p['audio'] !== null && $p['duration'] > 2 && $p['duration'] < 12, "$lang: real WAV of {$p['duration']} s");
    check(count($r['segments']) === 2 && $r['segments'][1]['end'] <= $r['duration'] + 0.01, "$lang: two timed sentences");
    echo "$lang Piper ".round(microtime(true) - $t0, 2)." s · {$r['voice']} · {$r['licence']}\n";
}
$t0 = microtime(true);
$tr = speech_transcribe($svc, "$tmp/es.wav", 'es');
$heard = mb_strtolower(implode(' ', array_column($tr['segments'], 'text')));
check(str_contains($heard, 'masa madre') && str_contains($heard, 'pan'), 'Whisper understands the Piper narration: '.$heard);
echo 'Whisper '.round(microtime(true) - $t0, 2)." s: $heard\n";
// Narration entry point used by educational renders goes to the service, not espeak.
putenv('STUDIO_CONFIG='.$tmp.'/cfg.php');
file_put_contents($tmp.'/cfg.php', '<?php return '.var_export(['speech_url' => $url, 'speech_token' => $token], true).';');
$bin = local_narration_binary('/usr/bin/espeak-ng');
check($bin === LOCAL_NARRATION_SERVICE, 'narration routed to Piper');
local_narration($bin, 'ca', 'Benvinguts al taller.', "$tmp/n.wav");
check(media_streams('/usr/bin/ffprobe', "$tmp/n.wav")['audio'] !== null, 'narration file written');
exec('rm -rf '.escapeshellarg($tmp));
echo 'Speech real engines OK ('.test_checks()." checks; Piper y faster-whisper reales en CPU)\n";
