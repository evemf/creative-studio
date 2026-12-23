<?php
declare(strict_types=1);
/**
 * Personal Catalan voice end to end on a real database with real FFmpeg: reference
 * version, activation/rollback, long text in chunks with pauses and speed, subtitles,
 * WAV+MP3 storage in an authorised client brand, no fallback, revocation, owner-only
 * evaluation, fine-tune readiness/split/package and weight reception. The ZipVoice
 * service is replaced by a declared local transport that returns real WAV audio.
 */
require __DIR__.'/bootstrap.php';
require_once TEST_ROOT.'/src/PersonalVoice.php';
require_once TEST_ROOT.'/src/VoiceFinetune.php';
$db = test_db_fresh();
$config = studio_config() + ['media_signing_key' => str_repeat('ab', 32)];
$O = test_tenant($db, 'Eve'); $C = test_tenant($db, 'Client'); $X = test_tenant($db, 'Altre');
$db->prepare("INSERT INTO users(tenant_id,email,password,role,platform_admin) VALUES(?,?,?,?,1)")->execute([$O, 'eve@test', 'x', 'owner']); $owner = (int)$db->lastInsertId();
$db->prepare("INSERT INTO users(tenant_id,email,password,role) VALUES(?,?,?,?)")->execute([$C, 'c@test', 'x', 'editor']); $cu = (int)$db->lastInsertId();
$db->prepare("INSERT INTO users(tenant_id,email,password,role) VALUES(?,?,?,?)")->execute([$X, 'x@test', 'x', 'editor']); $xu = (int)$db->lastInsertId();
$db->prepare("INSERT INTO brands(tenant_id,name,context) VALUES(?,?,'')")->execute([$O, 'Veu']); $ob = (int)$db->lastInsertId();
$db->prepare("INSERT INTO brands(tenant_id,name,context) VALUES(?,?,'')")->execute([$C, 'Client']); $cb = (int)$db->lastInsertId();
@mkdir(voice_root(), 0700, true);
// A stored, analysed take (as the studio would save it).
$tmp = sys_get_temp_dir().'/pv-'.getmypid(); @mkdir($tmp);
exec("ffmpeg -v error -y -f lavfi -i \"aevalsrc='if(between(t,0.4,5.6),0.1*sin(2*PI*190*t)*(0.65+0.35*sin(2*PI*4*t)),0)+0.0003*(random(0)-0.5)':s=24000\" -t 6 -ac 1 -ar 24000 $tmp/take.wav");
$addTake = function (string $text, string $register = 'narracio') use ($db, $O, $ob, $tmp): int {
    // Distinct deterministic synthetic PCM takes, not copies of the same WAV.
    // Production deduplication must remain enabled for this integration test.
    static $takeNumber=0;$frequency=170+(++$takeNumber)*0.4;
    $name = bin2hex(random_bytes(24));$path=voice_root().'/'.$name;
    $filter="aevalsrc='if(between(t,0.4,5.6),0.1*sin(2*PI*$frequency*t)*(0.65+0.35*sin(2*PI*4*t)),0)+0.0003*(random(0)-0.5)':s=24000";
    exec('ffmpeg -v error -y -f lavfi -i '.escapeshellarg($filter).' -t 6 -ac 1 -ar 24000 -f wav '.escapeshellarg($path),$log,$rc);
    check($rc===0&&is_file($path),'distinct synthetic take created');
    $m = catalan_audio_metrics(catalan_audio_pcm($path));
    $db->prepare("INSERT INTO voice_samples(tenant_id,brand_id,filename,mime,bytes,transcript,language,register,duration_ms,sha256,metrics) VALUES(?,?,?,?,?,?,'ca',?,?,?,?)")
        ->execute([$O, $ob, $name, 'audio/wav', filesize($path), $text, $register, (int)($m['duration'] * 1000), hash_file('sha256', voice_root().'/'.$name), json_encode(['original' => $m, 'normalized' => $m])]);
    return (int)$db->lastInsertId();
};
$take = $addTake(CATALAN_PROMPTS[0]);

// Fake private service: returns real WAV whose length depends on the text; records what it was asked.
$asked = [];
$clone = function (string $text, array $m) use (&$asked, $tmp): string {
    $asked[] = ['text' => $text, 'version' => (int)$m['id'], 'kind' => $m['kind']];
    $d = max(0.5, mb_strlen($text) / 15);
    exec('ffmpeg -v error -y -f lavfi -i '.escapeshellarg("sine=f=220:d=$d").' -ac 1 -ar 24000 '.escapeshellarg("$tmp/out.wav"));
    return (string)file_get_contents("$tmp/out.wav");
};
putenv('STUDIO_ZIPVOICE_URL=http://eveliax-zipvoice:8000'); putenv('STUDIO_ZIPVOICE_TOKEN='.str_repeat('t', 40));

require_once TEST_ROOT.'/src/VoicePreview.php';
$previewId=voice_preview_enqueue($db,$O,$ob,$owner,'Bon dia, aquesta és una prova.',0,'narracio');
expect(InvalidArgumentException::class,fn()=>voice_preview_enqueue($db,$O,$ob,$owner,'Una altra prova.',0,'narracio'),'no concurrent preview');
expect(InvalidArgumentException::class,fn()=>voice_preview_enqueue($db,$C,$cb,$cu,'Bon dia a tothom.',0,''),'client cannot test private corpus');
$previewCalls=0;
voice_preview_tick($db,static function($text,$model)use($tmp,&$previewCalls){$previewCalls++;return (string)file_get_contents("$tmp/take.wav");});
$preview=voice_preview_list($db,$O,$ob,$owner)[0];
check((int)$preview['id']===$previewId&&$preview['status']==='done'&&(int)$preview['resource_id']>0&&$previewCalls===1,'private preview generates and saves WAV without active model');
$q=$db->prepare('SELECT filename FROM brand_resources WHERE tenant_id=? AND brand_id=? AND id=?');$q->execute([$O,$ob,$preview['resource_id']]);check(is_file(asset_root().'/'.$q->fetchColumn()),'preview output stored in owner library');
voice_preview_tick($db,static function()use(&$previewCalls){$previewCalls++;throw new RuntimeException('Unexpected retry');});check($previewCalls===1,'finished preview not repeated');
check(voice_preview_list($db,$C,$cb,$cu)===[],'preview history scoped to owner and brand');
$bad=voice_preview_enqueue($db,$O,$ob,$owner,'Segona prova.',0,'narracio');
voice_preview_tick($db,static function(){throw new RuntimeException('Servicio de voz no disponible (HTTP 504)');});
$failed=voice_preview_list($db,$O,$ob,$owner)[0];check((int)$failed['id']===$bad&&$failed['status']==='failed'&&$failed['resource_id']===null&&str_contains($failed['error'],'temps màxim'),'failed inference has actionable error and no fake resource');
require_once TEST_ROOT.'/src/PrivateVoice.php';
@mkdir(private_voice_root(),0700,true);$privateName=bin2hex(random_bytes(24));copy("$tmp/take.wav",private_voice_root().'/'.$privateName);
$db->prepare("INSERT INTO private_voice_profiles(tenant_id,brand_id,owner_user_id,label,filename,transcript,sha256,metrics,consent_at) VALUES(?,?,?,?,?,?,?,'{}',UTC_TIMESTAMP())")->execute([$C,$cb,$cu,'Private',$privateName,'Bon dia a tothom.',hash_file('sha256',private_voice_root().'/'.$privateName)]);$privateId=(int)$db->lastInsertId();
check(private_voice_model($db,$C,$cb,$cu,$privateId)!==null,'private owner can use profile');
$db->prepare("INSERT INTO user_brand_access(user_id,brand_id,role,granted_by) VALUES(?,?,'viewer',?)")->execute([$cu,$cb,$cu]);
check(private_voice_model($db,$C,$cb,$cu,$privateId)===null,'downgraded brand grant blocks existing voice');
$db->prepare('DELETE FROM user_brand_access WHERE user_id=? AND brand_id=?')->execute([$cu,$cb]);
check(private_voice_model($db,$C,$cb,$xu,$privateId)===null&&private_voice_model($db,$O,$ob,$owner,$privateId)===null,'other user and tenant cannot use private profile');
require_once TEST_ROOT.'/src/Podcast.php';
$privatePodcast=podcast_create($db,$C,$cb,$cu,'Un tema de prova','ca',1,['ca-private:'.$privateId,'ca-private:'.$privateId]);check($privatePodcast>0,'private voice selectable in podcast');
$privateAudio=private_voice_synthesize($db,$C,$cb,$cu,$privateId,'Bon dia a tothom.',[],$clone);check($privateAudio['voice']==='ca-private:'.$privateId,'private voice provenance');
private_voice_revoke($db,$C,$cb,$cu,$privateId);check(private_voice_model($db,$C,$cb,$cu,$privateId)===null,'revoked private voice cannot synthesize');
$db->prepare('DELETE FROM podcasts WHERE id=?')->execute([$privatePodcast]);$asked=[];
check(!personal_voice_status($db, $O, $owner)['ok'], 'no active version: personal voice unavailable');
expect(InvalidArgumentException::class, fn() => personal_voice_synthesize($db, $O, $owner, 'Hola a tothom.', [], $clone), 'no version means no synthesis (no fallback voice)');
$v1 = voice_model_create_reference($db, $O, $ob, $take, $owner);
voice_model_activate($db, $O, $ob, $v1, $owner);
check(personal_voice_status($db, $O, $owner)['ok'], 'owner can use the active version');

// Long text: two paragraphs, numbers and an acronym, slower speed, MP3 export.
$text = "Bon dia a tothom. Avui us explico el projecte de la FCSD, que arrenca el 3 de març a les 9:30.\n\nHi participaran 25 persones voluntàries i el pressupost creix un 12%. Gràcies!";
$r = personal_voice_synthesize($db, $O, $owner, $text, ['speed' => 0.9, 'mp3' => true], $clone);
check(count($asked) === 2 && str_contains($asked[0]['text'], 'efa ce essa de') && str_contains($asked[0]['text'], 'nou i trenta') && str_contains($asked[1]['text'], 'vint-i-cinc') && str_contains($asked[1]['text'], 'dotze per cent'), 'text normalised before synthesis and split by paragraph');
check(str_starts_with($r['wav'], 'RIFF') && str_starts_with($r['mp3'], 'ID3') || substr($r['mp3'], 0, 2) === "\xFF\xFB", 'WAV and MP3 produced');
$raw = array_sum(array_map(fn($a) => max(0.5, mb_strlen($a['text']) / 15), $asked)) + PERSONAL_VOICE_PARAGRAPH;
check(abs($r['duration'] - $raw / 0.9) < 0.6, 'speed applied with paragraph pause (got '.$r['duration'].' s, expected '.round($raw / 0.9, 2).')');
check(count($r['segments']) === 2 && $r['segments'][1]['start'] > $r['segments'][0]['end'] && str_contains($r['srt'], '-->'), 'timed segments and SRT subtitles');

// Clients: forbidden until the owner allows them; then they can generate but never get her takes.
expect(InvalidArgumentException::class, fn() => personal_voice_synthesize($db, $C, $cu, 'Hola des del client.', [], $clone), 'unauthorised client cannot use the voice');
voice_owner_set($db, 'allowed_tenants', (string)$C);
$rc = personal_voice_synthesize($db, $C, $cu, 'Hola des del client.', ['mp3' => true], $clone);
$ids = personal_voice_store($db, $C, $cb, $rc, 'Locució');
check($db->query('SELECT COUNT(*) FROM brand_resources WHERE tenant_id='.$C)->fetchColumn() == 2 && isset($ids['wav'], $ids['mp3']), 'client output stored as WAV and MP3 in the client brand');
check(!$db->query("SELECT COUNT(*) FROM brand_resources WHERE tenant_id=$C AND original_name LIKE '%take%'")->fetchColumn(), 'no owner sample copied to the client');
expect(InvalidArgumentException::class, fn() => personal_voice_synthesize($db, $X, $xu, 'Hola.', [], $clone), 'other tenants still excluded');
expect(InvalidArgumentException::class, fn() => personal_voice_synthesize($db, $C, $cu, 'Hola.', ['version' => $v1], $clone), 'only the owner can choose a non-active version');

// Revocation in the middle of a long job stops it.
$n = 0; $revoking = function (string $t, array $m) use (&$n, $clone, $db) { if (++$n === 2) voice_owner_set($db, 'allowed_tenants', ''); return $clone($t, $m); };
expect(InvalidArgumentException::class, fn() => personal_voice_synthesize($db, $C, $cu, "Primera part.\n\nSegona part.\n\nTercera part.", [], $revoking), 'revocation stops a running job');

// Rollback: a second version, then back to the first.
$take2 = $addTake('La llum de la tarda entra per la finestra.', 'conversa');
$v2 = voice_model_create_reference($db, $O, $ob, $take2, $owner);
voice_model_activate($db, $O, $ob, $v2, $owner);
$asked = []; personal_voice_synthesize($db, $O, $owner, 'Prova de versió.', [], $clone);
check($asked[0]['version'] === $v2, 'active version used');
voice_model_activate($db, $O, $ob, $v1, $owner);
$asked = []; personal_voice_synthesize($db, $O, $owner, 'Prova de versió.', [], $clone);
check($asked[0]['version'] === $v1, 'rollback to the previous version');
$e = voice_model_evaluate($db, $O, $ob, $owner, $v2, VOICE_EVAL_TEXT, $clone, fn(string $wav) => 'Bon dia avui us presento el nou projecte');
check($e['wer'] !== null && $e['wer'] > 0 && $e['rtf'] !== null && $db->query("SELECT JSON_EXTRACT(metrics,'$.evaluation.wer') FROM voice_models WHERE id=$v2")->fetchColumn() !== null, 'evaluation of a non-active version stores WER and real-time factor');
voice_model_rate($db, $O, $ob, $v2, ['similarity' => 4, 'pronunciation' => 5, 'naturalness' => 3]);
// Benchmark: whole held-out set in one synthesis, each sentence cut by its timings and transcribed apart.
$heard = [];
$asr = function (string $path, string $sentence) use (&$heard): string {
    $heard[] = (float)trim((string)shell_exec('ffprobe -v error -show_entries format=duration -of csv=p=0 '.escapeshellarg($path)));
    return $sentence === VOICE_BENCHMARK_SET['narracio'] ? 'Aquella tarda de novembre plovia sobre les teulades' : str_replace(['10', '20 %'], ['deu', 'vint per cent'], $sentence);
};
$asked = [];
$b = voice_model_benchmark($db, $O, $ob, $owner, $v2, $clone, $asr);
check(count($asked) === count(VOICE_BENCHMARK_SET) && count($b['items']) === 6 && count($heard) === 6, 'one synthesis chunk and one transcription per benchmark sentence');
check(abs($heard[0] - mb_strlen(catalan_text_for_speech(VOICE_BENCHMARK_SET['conversa'])) / 15) < 0.35, 'each cut matches its own sentence audio: '.$heard[0]);
check($b['items'][0]['wer'] === 0.0 && $b['items'][2]['wer'] === 0.0 && $b['worst'] === 'narracio' && $b['wer_mean'] > 0 && $b['set'] === voice_benchmark_set_hash(), 'per-sentence WER, numbers compared as spoken: '.json_encode(array_column($b['items'], 'wer')));
check((int)$db->query('SELECT COUNT(*) FROM brand_resources WHERE id='.(int)$b['resource']." AND tenant_id=$O AND brand_id=$ob")->fetchColumn() === 1, 'benchmark audio stored in the owner brand for listening');
voice_model_benchmark($db, $O, $ob, $owner, $v2, $clone, $asr);
$mv2 = json_decode((string)$db->query("SELECT metrics FROM voice_models WHERE id=$v2")->fetchColumn(), true);
check(count($mv2['benchmark_history']) === 1 && !isset($mv2['benchmark_history'][0]['items']) && isset($mv2['evaluation']), 'history kept compactly; earlier evaluation untouched');
$perfect = fn(string $p, string $sentence) => $sentence;
voice_model_benchmark($db, $O, $ob, $owner, $v1, $clone, $perfect);
$mv1 = json_decode((string)$db->query("SELECT metrics FROM voice_models WHERE id=$v1")->fetchColumn(), true);
$worse = fn(array $w) => (bool)array_filter($w, fn($x) => str_contains($x, 'S’entén pitjor'));
check((float)$mv1['benchmark']['wer_mean'] === 0.0 && $worse(voice_benchmark_compare($mv2, $mv1)) && !$worse(voice_benchmark_compare($mv1, $mv2)), 'a version that is understood worse than the active one is flagged before activation: '.json_encode([$mv1['benchmark']['wer_mean'], $mv2['benchmark']['wer_mean'], voice_benchmark_compare($mv2, $mv1), voice_benchmark_compare($mv1, $mv2)], JSON_UNESCAPED_UNICODE));
expect(InvalidArgumentException::class, fn() => voice_model_benchmark($db, $C, $cb, $cu, $v2, $clone, $perfect), 'another tenant cannot benchmark the owner voice');

check((int)$db->query("SELECT JSON_EXTRACT(metrics,'$.owner_rating.similarity') FROM voice_models WHERE id=$v2")->fetchColumn() === 4, 'owner listening scores stored');
voice_lexicon_save($db, $O, $ob, 'Eveliax', 'Evèliax', 'name');
$asked = []; personal_voice_synthesize($db, $O, $owner, 'Benvinguts a Eveliax.', [], $clone);
check($asked[0]['text'] === 'Benvinguts a Evèliax.', 'pronunciation lexicon applied');

// Integrations: podcast accepts the personal voice only where usable; whiteboard narrates with it; planner detects "amb la meva veu".
require_once TEST_ROOT.'/src/Podcast.php'; require_once TEST_ROOT.'/src/WhiteboardVideo.php'; require_once TEST_ROOT.'/src/BriefInterpreter.php';
$pid = podcast_create($db, $O, $ob, $owner, 'Com preparem el pa de massa mare', 'ca', 1, ['ca-personal', 'ca-personal']);
check($pid > 0, 'single-person podcast with the personal voice accepted for the owner');
expect(InvalidArgumentException::class, fn() => podcast_create($db, $O, $ob, $owner, 'How we bake bread at home', 'en', 1, ['ca-personal', 'en-joe']), 'personal voice refused outside Catalan');
expect(InvalidArgumentException::class, fn() => podcast_create($db, $X, null, $xu, 'Tema del podcast', 'ca', 1, ['ca-personal', 'ca-ona']), 'personal voice refused for unauthorised spaces');
$asked = [];
$wb = whiteboard_video_render(['title' => 'Pa de massa mare', 'language' => 'ca', 'format' => 'story', 'style' => 'chalk', 'steps' => ['Barreja', 'Fermenta'], 'narration' => ['Primer barregem la farina.', 'Després esperem 12 hores.']],
    ['ffprobe_binary' => '/usr/bin/ffprobe'], "$tmp/wb.mp4", null, personal_voice_tts_callable($db, $O, $owner, $clone));
check(count($asked) === 2 && str_contains($asked[1]['text'], 'dotze hores') && $wb['cues'] >= 2 && is_file("$tmp/wb.mp4"), 'whiteboard video narrated with the personal voice and subtitles');
$plan = BriefInterpreter::interpret('Fes un vídeo de pissarra sobre el reciclatge amb la meva veu');
$wbItem = array_values(array_filter($plan['items'] ?? [], fn($i) => ($i['kind'] ?? '') === 'whiteboard_video'))[0] ?? null;
check($wbItem && ($wbItem['voice'] ?? null) === 'ca-personal' && $wbItem['narration_language'] === 'ca', 'request "amb la meva veu" asks for the personal voice');

// Fine-tune: not ready with little audio; with enough takes, deterministic split and recipe package.
check(!voice_finetune_readiness($db, $O, $ob)['ready'], 'two takes are not enough to fine-tune');
for ($i = 0; $i < 140; $i++) $addTake(CATALAN_PROMPTS[$i % count(CATALAN_PROMPTS)], array_keys(CATALAN_REGISTERS)[$i % 6]);
$ready = voice_finetune_readiness($db, $O, $ob);
check($ready['ready'] && $ready['train_minutes'] >= VOICE_FINETUNE_MIN_MINUTES && $ready['dev'] >= 3 && $ready['test'] >= 3, 'corpus ready: train/dev/test split · '.json_encode($ready['blocking']));
$hashes=array_column(array_merge($ready['split']['train'],$ready['split']['dev'],$ready['split']['test']),'sha256');
check(count($hashes)===count(array_unique($hashes)),'no duplicate audio across train/dev/test');
$duplicate=$ready['split']['train'][0];$duplicate['id']=999999;
$splitWithDuplicate=voice_finetune_split(array_merge($ready['split']['train'],$ready['split']['dev'],$ready['split']['test'],[$duplicate]));
check(in_array('gravació duplicada',array_column($splitWithDuplicate['excluded'],'reason'),true),'duplicate recording still excluded');
$again = voice_finetune_readiness($db, $O, $ob);
check(array_column($again['split']['dev'], 'id') === array_column($ready['split']['dev'], 'id'), 'split is deterministic');
$req = voice_finetune_request($db, $O, $ob, $owner);
check($db->query("SELECT status FROM voice_models WHERE id={$req['id']}")->fetchColumn() === 'draft' && $req['quote'] === null, 'request stays draft without endpoint or tariff');
expect(InvalidArgumentException::class, fn() => voice_finetune_launch($db, $config, $O, $ob, $req['id'], $owner, false), 'launch needs consent to transfer the corpus');
expect(InvalidArgumentException::class, fn() => voice_finetune_launch($db, $config, $O, $ob, $req['id'], $owner, true), 'launch needs a GPU endpoint');
$pkg = "$tmp/pkg.tar.gz"; $p = voice_finetune_package($ready['split'], $pkg, VOICE_FINETUNE_DEFAULTS);
exec('tar -tzf '.escapeshellarg($pkg), $list);
$x = "$tmp/x"; @mkdir($x); exec('tar -C '.escapeshellarg($x).' -xzf '.escapeshellarg($pkg));
$row = explode("\t", trim(explode("\n", (string)file_get_contents("$x/custom_train.tsv"))[0]));
check(in_array('./custom_train.tsv', $list, true) && in_array('./custom_dev.tsv', $list, true) && count($row) === 3 && is_file("$x/".$row[2]), 'package in recipe TSV format with audio');
check(count(json_decode((string)file_get_contents("$x/manifest.json"), true)['files']) === $p['files'], 'manifest lists every file with its hash');

// A token and a PK header never prove that a neural checkpoint can run.
$db->prepare("UPDATE voice_models SET status='training' WHERE id=?")->execute([$req['id']]);
$put=voice_finetune_token($config,$req['id'],'put');
expect(InvalidArgumentException::class,fn()=>voice_finetune_token_check($config,voice_finetune_token($config,$req['id'],'get'),'put'),'download token cannot upload');
file_put_contents("$tmp/bad.pt",'not weights');
expect(InvalidArgumentException::class,fn()=>voice_finetune_receive($db,$config,$put,"$tmp/bad.pt",hash_file('sha256',"$tmp/bad.pt")),'fake weights refused');
$fh=fopen("$tmp/w.pt",'wb');fwrite($fh,"PK\x03\x04");ftruncate($fh,60*1024*1024);fclose($fh);
expect(InvalidArgumentException::class,fn()=>voice_finetune_receive($db,$config,$put,"$tmp/w.pt",hash_file('sha256',"$tmp/w.pt")),'fake ZIP with plausible size refused');
check($db->query("SELECT status FROM voice_models WHERE id={$req['id']}")->fetchColumn()==='training','invalid bytes cannot activate a fine-tuned model');
exec('rm -rf '.escapeshellarg($tmp));
echo 'Personal voice integration OK ('.test_checks()." checks; ZipVoice simulated with a declared local transport, FFmpeg real)\n";
