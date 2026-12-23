<?php
declare(strict_types=1);
// Speech service adapter with a declared local transport: request shape, validation,
// URL policy, SRT cues; and narration routing (Piper service replaces espeak when configured).
require __DIR__.'/../src/LocalNarration.php';
$n = 0;
$ok = function (bool $c, string $m) use (&$n) { if (!$c) { echo "FAIL: $m\n"; exit(1); } $n++; };
$throws = function (string $cls, callable $f, string $m) use (&$n) { try { $f(); } catch (Throwable $e) { if ($e instanceof $cls) { $n++; return; } echo "FAIL: $m (".get_class($e).": {$e->getMessage()})\n"; exit(1); } echo "FAIL: $m (no exception)\n"; exit(1); };
$token = str_repeat('s', 40);
$ok(speech_service([]) === null, 'not configured -> null');
$ok(speech_service(['speech_url' => 'http://eveliax-speech:8000', 'speech_token' => $token])['url'] === 'http://eveliax-speech:8000', 'internal docker hostname allowed over http');
$throws(RuntimeException::class, fn() => speech_service(['speech_url' => 'http://speech.example.com', 'speech_token' => $token]), 'public host must use https');
$throws(RuntimeException::class, fn() => speech_service(['speech_url' => 'https://speech.example.com', 'speech_token' => 'short']), 'short token refused');
$svc = ['url' => 'http://eveliax-speech:8000', 'token' => $token];
$sent = [];
$wav = 'RIFF'.pack('V', 36).'WAVEfmt '.str_repeat("\0", 24);
$http = function (string $m, string $url, array $h, mixed $body, int $t) use (&$sent, $wav): array {
    $sent[] = [$url, $h, $body];
    if (str_ends_with($url, '/tts')) return [200, json_encode(['audio_b64' => base64_encode($wav), 'duration' => 3.2, 'voice' => 'ca_ES-upc_ona-medium', 'licence' => 'CC BY-SA 3.0 ES',
        'segments' => [['text' => 'Bon dia.', 'start' => 0, 'end' => 1.1], ['text' => 'Avui fem pa.', 'start' => 1.28, 'end' => 3.2]]])];
    return [200, json_encode(['language' => 'es', 'duration' => 4.0, 'segments' => [['start' => 0.2, 'end' => 3.9, 'text' => ' Hola a todos y bienvenidos a esta clase sobre pan de masa madre hecho en casa con calma']]])];
};
$r = speech_tts($svc, 'Bon dia. Avui fem pa.', 'ca', 1.0, $http);
$ok($r['quality_check']===null,'legacy worker with no quality metadata remains compatible');
$ok(speech_quality_report(['method'=>'local-unprompted-asr-v1','status'=>'checked','checked_segments'=>1,'repaired_segments'=>1,'attempted_repairs'=>1,'word_errors'=>0,'reference_words'=>5])['repaired_segments']===1,'bounded repair metadata retained');
$ok(speech_quality_report(['status'=>'checked','method'=>'external'])===null,'untrusted quality labels rejected');
$ok($r['synthesis_profile']===null,'legacy worker with no profile remains compatible');
$ok(speech_profile_id('catalan-clear-v1')==='catalan-clear-v1'&&speech_profile_id('secret path /token')===null,'profile labels are safe and bounded');
$ok($r['wav'] === $wav && count($r['segments']) === 2 && $r['segments'][1]['start'] === 1.28, 'wav and sentence timings returned');
$ok(in_array('Authorization: Bearer '.$token, $sent[0][1], true) && json_decode($sent[0][2], true)['language'] === 'ca', 'bearer token and language sent');
$throws(InvalidArgumentException::class, fn() => speech_tts($svc, 'hola', 'fr', 1.0, $http), 'unsupported language refused locally');
$throws(InvalidArgumentException::class, fn() => speech_tts($svc, "x\x01", 'es', 1.0, $http), 'control chars refused');
$throws(RuntimeException::class, fn() => speech_tts($svc, 'hola', 'es', 1.0, fn() => [200, json_encode(['audio_b64' => base64_encode('ID3...')])]), 'non-WAV refused');
$throws(RuntimeException::class, fn() => speech_tts($svc, 'hola', 'es', 1.0, fn() => [503, '']), 'busy reported');
$ok(speech_failure_reason(502,'{"detail":"output_audio_invalid"}')==='output_audio_invalid','fixed output diagnostic retained');
$ok(speech_failure_reason(422,'{"detail":"reference_audio_invalid"}')==='reference_audio_invalid','invalid reference distinguishable from runtime failure');
$ok(speech_failure_reason(502,'{"detail":"inference_dependency"}')==='inference_dependency','fixed ZipVoice cause retained');
$ok(speech_failure_reason(502,'{"detail":"private token or arbitrary server path"}')==='','arbitrary remote details never propagated');
$ok(speech_failure_reason(502,str_repeat('x',4097))==='','oversize detail ignored');
$ok(speech_safe_recorded_failure('HTTP 502 · inference_dependency')&&!speech_safe_recorded_failure('HTTP 502 · arbitrary detail'),'stored safe failure whitelist');
try{speech_call($svc,'/clone',[],true,10,fn()=>[502,'{"detail":"inference_dependency"}']);$ok(false,'error expected');}catch(SpeechRuntimeException $e){$ok(speech_safe_failure($e)==='HTTP 502 · inference_dependency','structured transport failure');}
$tmp = tempnam(sys_get_temp_dir(), 'sp'); file_put_contents($tmp, 'audio');
$t = speech_transcribe($svc, $tmp, 'es', $http);
$ok($t['segments'][0]['text'] === 'Hola a todos y bienvenidos a esta clase sobre pan de masa madre hecho en casa con calma' && end($sent)[2]['file'] instanceof CURLFile, 'transcription uploads the file');
$wordResult=speech_transcribe($svc,$tmp,'ca',static fn()=>[200,json_encode(['language'=>'ca','duration'=>2,'segments'=>[['start'=>0.1,'end'=>1.7,'text'=>'Bon dia!','words'=>[['start'=>0.1,'end'=>0.6,'word'=>' Bon'],['start'=>0.7,'end'=>1.7,'word'=>' dia!'],['start'=>5,'end'=>6,'word'=>'invalid']]]]])]);
$ok(count($wordResult['segments'][0]['words'])===2&&$wordResult['segments'][0]['words'][1]['start']===0.7,'measured word timings retained, invalid word discarded');
$srt = speech_segments_srt($t['segments']);
$ok(str_starts_with($srt, "1\n00:00:00,200 --> ") && substr_count($srt, '-->') === 2, 'long segment split into two cues: '.$srt);
foreach (explode("\n", $srt) as $line) if (!str_contains($line, '-->')) $ok(mb_strlen($line) <= 42, 'line ≤ 42 chars');
// Narration routing: with the service configured, espeak is no longer required.
$cfgFile = sys_get_temp_dir().'/speech-cfg-'.getmypid().'.php';
file_put_contents($cfgFile, '<?php return '.var_export(['speech_url' => 'http://eveliax-speech:8000', 'speech_token' => $token], true).';');
putenv('STUDIO_CONFIG='.$cfgFile);
if (!function_exists('studio_config')) { function studio_config(): array { return require getenv('STUDIO_CONFIG'); } }
$ok(local_narration_binary() === LOCAL_NARRATION_SERVICE, 'Piper service selected over espeak');
@unlink($tmp); @unlink($cfgFile);
echo "Speech service adapter OK ($n checks; transporte local declarado)\n";

$ok(speech_caption_lines('L’àvia explica il·lusions i històries màgiques amb precisió.')===['L’àvia explica il·lusions i històries','màgiques amb precisió.'],'Catalan wrapping preserves Unicode');
$timed=speech_segments_srt([['start'=>0,'end'=>5,'text'=>'Bon dia! Com estàs?','words'=>[['start'=>.1,'end'=>.4,'word'=>'Bon'],['start'=>.5,'end'=>.9,'word'=>'dia!'],['start'=>2,'end'=>2.3,'word'=>'Com'],['start'=>2.4,'end'=>2.8,'word'=>'estàs?']]]]);
$ok(str_contains($timed,'00:00:00,100 --> 00:00:00,900')&&str_contains($timed,'00:00:02,000 --> 00:00:02,800'),'measured word timing and pauses preserved');
$throws(RuntimeException::class,fn()=>speech_transcribe($svc,__FILE__,'ca',static fn()=>[200,json_encode(['language'=>'es','duration'=>1,'segments'=>[]])]),'wrong transcription language refused');
