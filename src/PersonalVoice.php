<?php
declare(strict_types=1);
require_once __DIR__.'/CatalanVoiceAccess.php';
require_once __DIR__.'/CatalanVoiceStudio.php';
require_once __DIR__.'/SpeechService.php';
require_once __DIR__.'/MediaTools.php';

/**
 * The owner's personal Catalan voice as a platform engine ("ca-personal").
 * Text → pronunciation normalisation (lexicon, numbers, acronyms) → sentence
 * chunks → private ZipVoice-CA service with the active model version → one track
 * with natural pauses, speed control, timed segments (subtitles), WAV and MP3.
 * Never falls back to another voice: if the engine or the authorisation is not
 * available, it throws.
 */
const PERSONAL_VOICE_ID = 'ca-personal';
const PERSONAL_VOICE_CHUNK = 280;          // characters per synthesis request
const PERSONAL_VOICE_PAUSE = 0.28;         // between sentences (s)
const PERSONAL_VOICE_PARAGRAPH = 0.65;     // between paragraphs (s)

const CATALAN_UNITS = ['zero', 'un', 'dos', 'tres', 'quatre', 'cinc', 'sis', 'set', 'vuit', 'nou', 'deu', 'onze', 'dotze', 'tretze', 'catorze', 'quinze', 'setze', 'disset', 'divuit', 'dinou'];
const CATALAN_TENS = [2 => 'vint', 3 => 'trenta', 4 => 'quaranta', 5 => 'cinquanta', 6 => 'seixanta', 7 => 'setanta', 8 => 'vuitanta', 9 => 'noranta'];
const CATALAN_LETTERS = ['A' => 'a', 'B' => 'be', 'C' => 'ce', 'D' => 'de', 'E' => 'e', 'F' => 'efa', 'G' => 'ge', 'H' => 'hac', 'I' => 'i', 'J' => 'jota', 'K' => 'ca', 'L' => 'ela', 'M' => 'ema',
    'N' => 'ena', 'O' => 'o', 'P' => 'pe', 'Q' => 'cu', 'R' => 'erra', 'S' => 'essa', 'T' => 'te', 'U' => 'u', 'V' => 've baixa', 'W' => 've doble', 'X' => 'ics', 'Y' => 'i grega', 'Z' => 'zeta'];

/** Pure: cardinal number in Catalan (central standard, masculine), 0 – 999 999 999. */
function catalan_number_words(int $n): string {
    if ($n < 0) return 'menys '.catalan_number_words(-$n);
    if ($n < 20) return CATALAN_UNITS[$n];
    if ($n < 100) { $t = intdiv($n, 10); $u = $n % 10; return CATALAN_TENS[$t].($u ? ($t === 2 ? '-i-' : '-').CATALAN_UNITS[$u] : ''); }
    if ($n < 1000) { $h = intdiv($n, 100); $r = $n % 100; return ($h === 1 ? 'cent' : CATALAN_UNITS[$h].'-cents').($r ? ' '.catalan_number_words($r) : ''); }
    if ($n < 1_000_000) { $k = intdiv($n, 1000); $r = $n % 1000; return ($k === 1 ? 'mil' : catalan_number_words($k).' mil').($r ? ' '.catalan_number_words($r) : ''); }
    if ($n < 1_000_000_000) { $m = intdiv($n, 1_000_000); $r = $n % 1_000_000; return ($m === 1 ? 'un milió' : catalan_number_words($m).' milions').($r ? ' '.catalan_number_words($r) : ''); }
    return (string)$n;
}

/** Pure: "3,5" → "tres coma cinc"; "1.250" (thousands) → "mil dos-cents cinquanta". */
function catalan_numeral_words(string $s): string {
    if (preg_match('/^\d{1,3}(\.\d{3})+$/', $s)) return catalan_number_words((int)str_replace('.', '', $s));
    if (preg_match('/^(\d+)[,.](\d+)$/', $s, $m)) {
        $dec = ltrim($m[2], '0') === '' ? 'zero' : (strlen($m[2]) <= 2 && $m[2][0] !== '0' ? catalan_number_words((int)$m[2]) : implode(' ', array_map(fn($d) => CATALAN_UNITS[(int)$d], str_split($m[2]))));
        return catalan_number_words((int)$m[1]).' coma '.$dec;
    }
    return strlen($s) > 9 ? implode(' ', array_map(fn($d) => CATALAN_UNITS[(int)$d], str_split($s))) : catalan_number_words((int)$s);
}

/**
 * Pure: written text → what the voice should say. Lexicon entries (proper names,
 * foreign words, acronyms read as words) win; then times, percentages, currency,
 * numbers, and remaining acronyms spelled letter by letter.
 */
function catalan_text_for_speech(string $text, array $lexicon = []): string {
    uksort($lexicon, fn($a, $b) => mb_strlen($b) <=> mb_strlen($a));
    $protected = [];
    foreach ($lexicon as $term => $spoken) {
        $text = preg_replace_callback('/(?<![\p{L}\p{N}])'.preg_quote((string)$term, '/').'(?![\p{L}\p{N}])/u'.(preg_match('/\p{Lu}{2,}/u', (string)$term) ? '' : 'i'),
            function () use ($spoken, &$protected) { $k = "\u{E000}".strtr((string)count($protected), "0123456789", "abcdefghij")."\u{E001}"; $protected[$k] = $spoken; return $k; }, $text) ?? $text;
    }
    $text = preg_replace_callback('/\b([01]?\d|2[0-3]):([0-5]\d)\b/u', fn($m) => catalan_number_words((int)$m[1]).((int)$m[2] ? ' i '.catalan_number_words((int)$m[2]) : ' en punt'), $text);
    $text = preg_replace_callback('/(\d+(?:[.,]\d+)?)\s?%/u', fn($m) => catalan_numeral_words($m[1]).' per cent', $text);
    $text = preg_replace_callback('/(\d+(?:[.,]\d+)?)\s?€/u', fn($m) => catalan_money_words($m[1]), $text);
    $text = preg_replace_callback('/€\s?(\d+(?:[.,]\d+)?)/u', fn($m) => catalan_money_words($m[1]), $text);
    $text = preg_replace_callback('/\d{1,3}(?:\.\d{3})+|\d+(?:,\d+)?/u', fn($m) => catalan_numeral_words($m[0]), $text);
    $text = preg_replace_callback('/(?<![\p{L}\x{E000}])(\p{Lu}{2,5})(?![\p{L}])/u', fn($m) => implode(' ', array_map(fn($c) => CATALAN_LETTERS[$c] ?? mb_strtolower($c), mb_str_split($m[1]))), $text);
    return strtr((string)$text, $protected);
}

function catalan_money_words(string $amount): string {
    if (preg_match('/^(\d+)[,.](\d{2})$/', $amount, $m)) return catalan_number_words((int)$m[1]).' euros'.((int)$m[2] ? ' amb '.catalan_number_words((int)$m[2]).' cèntims' : '');
    return catalan_numeral_words($amount).' euros';
}

/** Pure: paragraphs → sentences → chunks of ≤ PERSONAL_VOICE_CHUNK characters, each with the pause that follows it. */
function personal_voice_chunks(string $text,int $limit=PERSONAL_VOICE_CHUNK): array {
    if($limit<80||$limit>PERSONAL_VOICE_CHUNK)throw new InvalidArgumentException('Mida de fragment no vàlida');
    $out = [];
    $paragraphs = array_values(array_filter(array_map('trim', preg_split('/\n\s*\n/u', trim($text)) ?: []), fn($p) => $p !== ''));
    foreach ($paragraphs as $pi => $p) {
        $p = preg_replace('/\s+/u', ' ', $p);
        $sentences = preg_split('/(?<=[.!?…])\s+/u', $p) ?: [$p];
        $cur = '';
        $flush = function () use (&$cur, &$out) { if (trim($cur) !== '') $out[] = ['text' => trim($cur), 'pause' => PERSONAL_VOICE_PAUSE]; $cur = ''; };
        foreach ($sentences as $s) {
            while (mb_strlen($s) > $limit) {          // very long sentence: cut at a comma, else a space
                $head = mb_substr($s, 0, $limit);
                $cut = max((int)mb_strrpos($head, ','), (int)mb_strrpos($head, ';'));
                if ($cut < 80) $cut = (int)mb_strrpos($head, ' ');
                if ($cut < 40) $cut = $limit-1;
                $flush(); $out[] = ['text' => trim(mb_substr($s, 0, $cut + 1)), 'pause' => 0.18];
                $s = trim(mb_substr($s, $cut + 1));
            }
            if ($cur !== '' && mb_strlen($cur.' '.$s) > $limit) $flush();
            $cur = trim($cur.' '.$s);
        }
        $flush();
        if ($out && $pi < count($paragraphs) - 1) $out[count($out) - 1]['pause'] = PERSONAL_VOICE_PARAGRAPH;
    }
    if ($out) $out[count($out) - 1]['pause'] = 0.0;
    return $out;
}

/** Active model version chosen by the owner: reference sample (+ fine-tuned checkpoint if any). */
function personal_voice_active(PDO $db, ?int $version = null): ?array {
    $id = $version ?? (int)voice_owner_get($db, 'active_model', '0');
    if ($id < 1) return null;
    $owner = catalan_voice_owner_id($db);
    $q = $db->prepare("SELECT m.*, s.filename ref_file, s.transcript ref_text FROM voice_models m JOIN voice_samples s ON s.id=m.reference_sample_id AND s.tenant_id=m.tenant_id AND s.brand_id=m.brand_id
        JOIN users u ON u.tenant_id=m.tenant_id AND u.id=? AND u.active=1 AND u.platform_admin=1 WHERE m.id=? AND m.status='ready' AND s.language='ca'");
    $q->execute([$owner, $id]);
    $m = $q->fetch();
    if (!$m || !preg_match('/^[a-f0-9]{48}$/D', (string)$m['ref_file']) || !is_file(voice_root().'/'.$m['ref_file'])) return null;
    if ($m['kind'] === 'finetune' && (!$m['artifact'] || !preg_match('/^[a-z0-9_.-]{1,80}\.pt$/D', (string)$m['artifact']))) return null;
    return $m;
}

function personal_voice_lexicon(PDO $db, int $tenant, int $brand): array {
    try { $q = $db->prepare('SELECT term,spoken FROM voice_lexicon WHERE tenant_id=? AND brand_id=?'); $q->execute([$tenant, $brand]); return $q->fetchAll(PDO::FETCH_KEY_PAIR); }
    catch (PDOException) { return []; }
}

/** Is the personal voice usable right now for this requester? Returns the reason when not. */
function personal_voice_status(PDO $db, int $tenant, int $user): array {
    if (!catalan_voice_job_allowed($db, $tenant, $user)) return ['ok' => false, 'reason' => 'La titular no ha autoritzat aquest espai a fer servir la seva veu'];
    if (!catalan_voice_service()) return ['ok' => false, 'reason' => 'El servei privat ZipVoice-CA no està desplegat'];
    if (!personal_voice_active($db)) return ['ok' => false, 'reason' => 'La titular encara no ha activat cap versió de la seva veu'];
    return ['ok' => true, 'reason' => ''];
}

/**
 * Synthesise long text with the personal voice. $clone is injectable for tests.
 * Returns wav bytes, optional mp3 bytes, timed segments (after speed), duration and provenance.
 */
function personal_voice_synthesize(PDO $db, int $tenant, int $user, string $text, array $opt = [], ?callable $clone = null): array {
    if (!catalan_voice_job_allowed($db, $tenant, $user)) throw new InvalidArgumentException('La veu personal no està autoritzada per a aquest espai');
    $version = isset($opt['version']) ? (int)$opt['version'] : null;
    if ($version !== null && (int)catalan_voice_owner_id($db) !== $user) throw new InvalidArgumentException('Només la titular pot provar versions no actives');
    $resolve = fn()=>catalan_voice_job_allowed($db,$tenant,$user)?personal_voice_active($db,$version):null;
    return voice_synthesize_reference($db,$tenant,$user,$text,$opt,$resolve,PERSONAL_VOICE_ID,$clone);
}

/** Choose a short, complete, transcribed prefix of this same reference. Only
 * exact word alignment can shorten a recording: never pair a clipped waveform
 * with the full transcript or substitute somebody else's voice. */
function catalan_voice_reference_excerpt(string $transcript,array $segments,float $duration):?array {
    if(!is_finite($duration)||$duration<=10||$duration>35)return null;
    $source=preg_split('/\s+/u',trim($transcript),-1,PREG_SPLIT_NO_EMPTY)?:[];
    $key=static fn(string $word):string=>preg_replace('/[^\p{L}\p{N}]+/u','',mb_strtolower($word))??'';
    $heard=[];$last=0.;
    foreach($segments as $segment)foreach($segment['words']??[] as $word){
        $text=$word['word']??null;$start=$word['start']??null;$end=$word['end']??null;
        if(!is_string($text)||!is_numeric($start)||!is_numeric($end))return null;
        $start=(float)$start;$end=(float)$end;
        if(!is_finite($start)||!is_finite($end)||$start<0||$end<=$start||$start<$last-.04||$end>$duration+.05)return null;
        if($key($text)!=='')$heard[]=['key'=>$key($text),'start'=>$start,'end'=>min($duration,$end)];
        $last=$end;
    }
    if(count($heard)<4||count($source)<4)return null;
    $start=max(0.,$heard[0]['start']-.15);$fallback=null;$index=0;
    foreach($source as $i=>$word){
        $k=$key($word);if($k==='')continue;
        if(!isset($heard[$index])||$k!==$heard[$index]['key'])break;
        $end=$heard[$index]['end'];$next=$heard[$index+1]['start']??$duration;
        ++$index;
        // Never clip into the next word. Complete sentences win over clauses.
        $clipEnd=max($end,min($end+.15,$next-.025,$duration));$length=$clipEnd-$start;
        if($length>9.0)break;
        if($length<3.0||$index<4||$next<$end+.06)continue;
        $result=['start'=>$start,'end'=>$clipEnd,'text'=>implode(' ',array_slice($source,0,$i+1))];
        if(preg_match('/[.!?…][\x{201D}\x{00BB}\x{2019}]?$/u',$word))return $result;
        if(preg_match('/[,;:]$/u',$word)&&$next-$end>=.15)$fallback=$result;
    }
    return $fallback;
}

/** Prepare once per request. Keep the approved original if no exact alignment
 * is available, provided it fits ZipVoice's safe reference window. */
function personal_voice_prepare_reference(array $model,string $dir):array {
    $source=voice_root().'/'.$model['ref_file'];$text=(string)$model['ref_text'];
    $probe=media_streams('/usr/bin/ffprobe',$source);$duration=(float)($probe['duration']??0);
    if(empty($probe['audio'])||!is_finite($duration)||$duration<1||$duration>30.1)throw new RuntimeException('Referència de veu no vàlida');
    if($duration>10){
        try{
            $speech=speech_service();
            if($speech&&$speech['url']==='http://eveliax-speech:8000'){
                $tr=speech_transcribe($speech,$source,'ca');
                $clip=catalan_voice_reference_excerpt($text,$tr['segments'],$duration);
                if($clip){
                    $path=$dir.'/reference-excerpt.wav';
                    media_ffmpeg('/usr/bin/ffmpeg',['-i',$source,'-ss',sprintf('%.3f',$clip['start']),'-t',sprintf('%.3f',$clip['end']-$clip['start']),'-vn','-ac','1','-ar','24000','-c:a','pcm_s16le',$path],30);
                    $check=media_streams('/usr/bin/ffprobe',$path);
                    if(!empty($check['audio'])&&($check['duration']??0)>=2.9&&$check['duration']<=9.1)return ['path'=>$path,'text'=>$clip['text']];
                }
            }
        }catch(Throwable $e){error_log('Voice reference alignment unavailable: '.get_class($e));}
    }
    if($duration>20)throw new RuntimeException('La referència supera 20 segons i no s’ha pogut alinear una frase curta. Selecciona una presa de 3–9 segons amb la transcripció exacta.');
    return ['path'=>$source,'text'=>$text];
}

/** Shared synthesis pipeline; the caller provides a scoped, revocation-aware model resolver. */
function voice_synthesize_reference(PDO $db,int $tenant,int $user,string $text,array $opt,callable $resolve,string $voiceId,?callable $clone=null):array {
    $text = trim($text);
    if (!preg_match('//u', $text) || mb_strlen($text) < 3 || mb_strlen($text) > 20000 || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $text)) throw new InvalidArgumentException('Text de veu no vàlid (3–20.000 caràcters)');
    $speed = (float)($opt['speed'] ?? 1.0);
    if ($speed < 0.8 || $speed > 1.25) throw new InvalidArgumentException('Velocitat entre 0,8 i 1,25');
    $model = $resolve() ?? throw new InvalidArgumentException('La veu personal no té cap versió activa');
    $svc = catalan_voice_service();
    if (!$clone && !$svc) throw new RuntimeException('Servei privat ZipVoice-CA no disponible: no es genera cap locució');
    $lexicon = personal_voice_lexicon($db, (int)$model['tenant_id'], (int)$model['brand_id']) + (array)($opt['lexicon'] ?? []);
    $chunks = personal_voice_chunks($text,(int)($opt['chunk_chars']??180));
    if (count($chunks) > 120) throw new InvalidArgumentException('Text massa llarg per a una sola locució');
    $ffmpeg = '/usr/bin/ffmpeg'; $ffprobe = '/usr/bin/ffprobe';
    $dir = sys_get_temp_dir().'/studio-pv-'.bin2hex(random_bytes(8));
    if (!$db->query("SELECT GET_LOCK('studio_zipvoice',0)")->fetchColumn()) throw new RuntimeException('Motor de veu personal ocupat');
    if (!mkdir($dir, 0700)){$db->query("SELECT RELEASE_LOCK('studio_zipvoice')");throw new RuntimeException('Temporal no disponible');}
    $t0 = hrtime(true);
    try {
        $reference=null;
        if(!$clone){
            $reference=personal_voice_prepare_reference($model,$dir);
            $clone=static fn(string $chunk,array $m):string=>personal_voice_service_clone($svc,$chunk,$m,$reference);
        }
        $inputs = []; $filters = []; $segments = []; $t = 0.0;
        foreach ($chunks as $i => $c) {
            $current = $resolve();   // revocation or version change stops the job
            if (!$current || (int)$current['id'] !== (int)$model['id'] || ($current['ref_file']??null)!==($model['ref_file']??null) || ($current['ref_text']??null)!==($model['ref_text']??null)) throw new InvalidArgumentException('Autorització o referència de veu modificada durant la generació');
            $spoken=catalan_text_for_speech($c['text'], $lexicon);
            if(mb_strlen($spoken)>500)throw new InvalidArgumentException('Fragment massa llarg després de normalitzar la pronunciació');
            $wav = $clone($spoken, $model);
            if (strlen($wav) < 100 || strlen($wav)>20*1024*1024 || substr($wav, 0, 4) !== 'RIFF' || substr($wav, 8, 4) !== 'WAVE') throw new RuntimeException('Àudio neuronal invàlid');
            if(file_put_contents("$dir/c$i.wav", $wav)!==strlen($wav))throw new RuntimeException('Àudio temporal incomplet');
            $d = (float)media_streams($ffprobe, "$dir/c$i.wav")['duration'];
            $segments[] = ['start' => round($t / $speed, 3), 'end' => round(($t + $d) / $speed, 3), 'text' => $c['text']];
            $t += $d + $c['pause'];
            $inputs = array_merge($inputs, ['-i', "$dir/c$i.wav"]);
            $filters[] = "[$i:a]aresample=24000,aformat=channel_layouts=mono,apad=pad_dur={$c['pause']}[a$i]";
        }
        $n = count($chunks);
        $chain = 'concat=n='.$n.':v=0:a=1'.(abs($speed - 1.0) > 0.001 ? ',atempo='.sprintf('%.3f', $speed) : '').',loudnorm=I=-16:TP=-1.5:LRA=11:linear=true[out]';
        media_ffmpeg($ffmpeg, array_merge($inputs, ['-filter_complex', implode(';', $filters).';'.implode('', array_map(fn($i) => "[a$i]", range(0, $n - 1))).$chain, '-map', '[out]', '-ar', '24000', '-ac', '1', '-c:a', 'pcm_s16le', "$dir/out.wav"]), (int)ceil(60 + $t * 2));
        $result = ['wav' => (string)file_get_contents("$dir/out.wav"), 'duration' => (float)media_streams($ffprobe, "$dir/out.wav")['duration'], 'segments' => $segments,
            'voice' => $voiceId, 'model' => 'ebellob/ZipVoice-CA', 'version' => (int)$model['id'], 'version_kind' => $model['kind'], 'chunks' => $n, 'speed' => $speed];
        if (!empty($opt['mp3'])) { media_ffmpeg($ffmpeg, ['-i', "$dir/out.wav", '-c:a', 'libmp3lame', '-b:a', '160k', "$dir/out.mp3"], 120); $result['mp3'] = (string)file_get_contents("$dir/out.mp3"); }
         $current=$resolve();if(!$current||(int)$current['id']!==(int)$model['id']||($current['ref_file']??null)!==($model['ref_file']??null)||($current['ref_text']??null)!==($model['ref_text']??null))throw new InvalidArgumentException('Autorització o referència de veu modificada durant la generació');
        $result['srt'] = speech_segments_srt($segments);
        $result['seconds'] = round((hrtime(true) - $t0) / 1e9, 1);
        audit($db, $user, $tenant, 'voice.ca_personal_used', 'voice_model:'.$model['id'], ['chars' => mb_strlen($text), 'chunks' => $n, 'duration' => $result['duration']]);
        return $result;
    } finally {
        exec('rm -rf '.escapeshellarg($dir));
        $db->query("SELECT RELEASE_LOCK('studio_zipvoice')");
    }
}

function personal_voice_service_clone(array $svc, string $chunk, array $model, ?array $reference=null): string {
    $body = ['text' => $chunk, 'prompt_text' => (string)($reference['text']??$model['ref_text']), 'file' => new CURLFile($reference['path']??voice_root().'/'.$model['ref_file'], 'application/octet-stream', 'reference')];
    if ($model['kind'] === 'finetune') $body['checkpoint'] = (string)$model['artifact'];
    $r = speech_call($svc, '/clone', $body, false, 600, null);
    $wav = base64_decode((string)($r['audio_b64'] ?? ''), true);
    if (!is_string($wav) || ($r['model'] ?? '') !== 'ebellob/ZipVoice-CA') throw new RuntimeException('Resposta del servei de veu invàlida');
    return $wav;
}

/** Same signature as speech_tts() so editors can call either engine; never substitutes another voice. */
function personal_voice_tts_callable(PDO $db, int $tenant, int $user, ?callable $clone = null): callable {
    return static function (string $text, string $lang, float $speed = 1.0) use ($db, $tenant, $user, $clone): array {
        if ($lang !== 'ca') throw new InvalidArgumentException('La veu personal només parla català');
        $r = personal_voice_synthesize($db, $tenant, $user, $text, ['speed' => $speed], $clone);
        return ['wav' => $r['wav'], 'segments' => $r['segments'], 'duration' => $r['duration']];
    };
}

/** Store a personal-voice result in the requesting brand: WAV and MP3 resources, subtitles in provenance. */
function personal_voice_store(PDO $db, int $tenant, int $brand, array $r, string $label): array {
    require_once __DIR__.'/Assets.php';
    $q = $db->prepare('SELECT 1 FROM brands WHERE id=? AND tenant_id=?'); $q->execute([$brand, $tenant]);
    if (!$q->fetchColumn()) throw new InvalidArgumentException('Marca no disponible');
    $root = asset_root();
    if (!is_dir($root) && !mkdir($root, 0700, true)) throw new RuntimeException('Emmagatzematge no disponible');
    $prov = ['generated' => true, 'ai_generated' => true, 'engine' => 'ZipVoice-CA (servei privat)', 'model' => $r['model'], 'license' => 'Apache-2.0', 'voice' => $r['voice'],
        'voice_version' => $r['version'], 'voice_version_kind' => $r['version_kind'], 'speed' => $r['speed'], 'chunks' => $r['chunks'], 'seconds' => $r['seconds'], 'srt' => $r['srt'], 'segments' => $r['segments']];
    $ids = [];
    foreach (array_filter(['wav' => $r['wav'], 'mp3' => $r['mp3'] ?? null]) as $ext => $bytes) {
        asset_require_space(strlen($bytes));
        $name = bin2hex(random_bytes(24));
        if (file_put_contents($root.'/'.$name, $bytes) !== strlen($bytes) || !chmod($root.'/'.$name, 0600)) { @unlink($root.'/'.$name); throw new RuntimeException('No s’ha pogut desar'); }
        $db->prepare('INSERT INTO brand_resources(tenant_id,brand_id,filename,original_name,mime,bytes,provenance) VALUES(?,?,?,?,?,?,?)')
            ->execute([$tenant, $brand, $name, $label.' '.gmdate('Y-m-d H-i-s').'.'.$ext, $ext === 'wav' ? 'audio/wav' : 'audio/mpeg', strlen($bytes), json_encode($prov, JSON_UNESCAPED_UNICODE)]);
        $ids[$ext] = (int)$db->lastInsertId();
    }
    return $ids;
}

/**
 * Evaluate one version on a text the owner never recorded: real synthesis stored in the
 * owner's brand, real-time factor, and intelligibility (WER of the self-hosted Whisper
 * transcript) when the speech service is configured. Listening scores are added by the owner.
 */
function voice_model_evaluate(PDO $db, int $tenant, int $brand, int $user, int $version, string $text = VOICE_EVAL_TEXT, ?callable $clone = null, ?callable $transcribe = null): array {
    voice_model_get($db, $tenant, $brand, $version);
    $r = personal_voice_synthesize($db, $tenant, $user, $text, ['version' => $version, 'mp3' => false], $clone);
    $ids = personal_voice_store($db, $tenant, $brand, $r, 'Avaluació veu v'.$version);
    $eval = ['text' => $text, 'resource' => $ids['wav'], 'duration' => $r['duration'], 'seconds' => $r['seconds'], 'rtf' => $r['duration'] > 0 ? round($r['seconds'] / $r['duration'], 2) : null, 'at' => gmdate('c')];
    $svc = speech_service();
    if ($transcribe || $svc) {
        $tmp = tempnam(sys_get_temp_dir(), 'pv-eval-'); file_put_contents($tmp, $r['wav']);
        try {
            $t = $transcribe ? $transcribe($tmp) : implode(' ', array_column(speech_transcribe($svc, $tmp, 'ca')['segments'], 'text'));
            $eval['asr'] = $t; $eval['wer'] = voice_wer_spoken($text, $t);
        } finally { @unlink($tmp); }
    } else $eval['wer'] = null;
    $q = $db->prepare('SELECT metrics FROM voice_models WHERE id=?'); $q->execute([$version]);
    $metrics = json_decode((string)$q->fetchColumn(), true) ?: [];
    $metrics['evaluation'] = $eval;
    $db->prepare('UPDATE voice_models SET metrics=? WHERE id=?')->execute([json_encode($metrics, JSON_UNESCAPED_UNICODE), $version]);
    return $eval;
}

// ---------------------------------------------------------------- benchmark: comparable, held-out, per register

/**
 * Held-out benchmark: one sentence per register, never in the guided corpus, covering the hard
 * features of central Catalan (l·l, ny, ix/tx, vowel contrasts, apostrophes, numbers, questions and
 * exclamations). Changing a sentence changes the set hash, so old and new scores are never mixed.
 */
const VOICE_BENCHMARK_SET = [
    'conversa' => 'Escolta, ahir vaig trobar la Núria a la plaça del Pi i em va dir que l’any que ve se’n va a viure a Girona. Què me’n dius?',
    'narracio' => 'Aquella tarda de novembre plovia sobre les teulades, i la plaça, il·luminada per uns fanals vells, es buidava a poc a poc.',
    'formacio' => 'Recordeu que la fotosíntesi transforma l’energia de la llum en energia química, i que les plantes també necessiten aigua i diòxid de carboni.',
    'publicitat' => 'Aquest dissabte, a les 10 del matí, obrim la nova botiga del carrer Major. Vine a descobrir-la i emporta’t un 20 % de descompte!',
    'entusiasme' => 'Ho hem aconseguit! Després de mesos de feina, l’equip ha guanyat el premi i estem feliços de compartir-ho amb tothom!',
    'serenitat' => 'Respira a poc a poc, deixa anar les espatlles i escolta el xiuxiueig del vent entre els pins. No cal córrer.',
];
const VOICE_BENCHMARK_WER_TOLERANCE = 0.05;   // worse than the active version by more than this → warn
const VOICE_BENCHMARK_PACE = [0.8, 1.25];     // speaking rate relative to the owner's own recordings

function voice_benchmark_set_hash(): string { return substr(hash('sha256', json_encode(VOICE_BENCHMARK_SET, JSON_UNESCAPED_UNICODE)), 0, 12); }

/** Pure: words, for speaking rate. */
function voice_word_count(string $text): int { return count(preg_split('/[^\p{L}\p{N}·’\'-]+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY)); }

/** Pure: intelligibility with numbers and symbols read the same way on both sides. */
function voice_wer_spoken(string $ref, string $hyp): float { return voice_wer(catalan_text_for_speech($ref), catalan_text_for_speech($hyp)); }

/** The owner's natural speaking rate (words per minute) measured on her approved takes. */
function voice_owner_wpm(array $samples): ?float {
    $words = 0; $sec = 0.0;
    foreach ($samples as $s) {
        $m = $s['metrics']['normalized'] ?? null;
        if (!$m || ($m['duration'] ?? 0) <= 0) continue;
        // Only voiced time counts: pauses inside a take are not speaking rate.
        $words += voice_word_count((string)$s['transcript']); $sec += (float)$m['duration'] * max(0.35, min(1.0, (float)($m['speech_ratio'] ?? 1)));
    }
    return $sec >= 20 ? round($words / $sec * 60, 1) : null;
}

/** Pure: summary of per-sentence results. */
function voice_benchmark_summary(array $items, float $audioSeconds, float $computeSeconds, ?float $ownerWpm): array {
    $wers = array_values(array_filter(array_column($items, 'wer'), fn($w) => $w !== null));
    $words = array_sum(array_map(fn($i) => voice_word_count(catalan_text_for_speech($i['text'])), $items));
    $voiced = array_sum(array_map(fn($i) => max(0.0, $i['end'] - $i['start']), $items));
    $wpm = $voiced > 0 ? round($words / $voiced * 60, 1) : null;
    return ['set' => voice_benchmark_set_hash(), 'sentences' => count($items), 'wer_mean' => $wers ? round(array_sum($wers) / count($wers), 3) : null, 'wer_max' => $wers ? max($wers) : null,
        'worst' => $wers ? $items[array_search(max($wers), array_column($items, 'wer'), true)]['register'] : null,
        'rtf' => $audioSeconds > 0 ? round($computeSeconds / $audioSeconds, 2) : null, 'wpm' => $wpm, 'owner_wpm' => $ownerWpm,
        'pace_ratio' => $wpm && $ownerWpm ? round($wpm / $ownerWpm, 2) : null];
}

/**
 * Pure: reasons to hesitate before activating $candidate instead of $active. Empty = no evidence
 * against it. Only like-for-like numbers are compared (same benchmark set).
 */
function voice_benchmark_compare(array $candidateMetrics, ?array $activeMetrics): array {
    $c = $candidateMetrics['benchmark'] ?? null; $a = $activeMetrics['benchmark'] ?? null; $w = [];
    if (!$c) return ['Encara no té cap avaluació comparable: passa-li la prova de referència abans d’activar-la'];
    if ($c['pace_ratio'] !== null && ($c['pace_ratio'] < VOICE_BENCHMARK_PACE[0] || $c['pace_ratio'] > VOICE_BENCHMARK_PACE[1]))
        $w[] = 'Ritme '.($c['pace_ratio'] < 1 ? 'més lent' : 'més ràpid').' que el teu (×'.$c['pace_ratio'].')';
    if ($a && ($a['set'] ?? '') === $c['set']) {
        if ($c['wer_mean'] !== null && $a['wer_mean'] !== null && $c['wer_mean'] > $a['wer_mean'] + VOICE_BENCHMARK_WER_TOLERANCE)
            $w[] = 'S’entén pitjor que la versió activa (WER '.$c['wer_mean'].' davant '.$a['wer_mean'].')';
        $avg = fn(?array $r) => $r ? (($r['similarity'] + $r['pronunciation'] + $r['naturalness']) / 3) : null;
        $rc = $avg($candidateMetrics['owner_rating'] ?? null); $ra = $avg($activeMetrics['owner_rating'] ?? null);
        if ($rc !== null && $ra !== null && $rc <= $ra - 0.5) $w[] = 'La valores pitjor que la versió activa ('.round($rc, 1).' davant '.round($ra, 1).' de 5)';
    }
    return $w;
}

/**
 * Run the benchmark on one version: real synthesis of the whole set in one take (one sentence per
 * chunk, so the timings delimit each sentence), stored in the owner's brand for listening; each
 * sentence transcribed separately by the self-hosted Whisper when configured. Nothing is estimated.
 */
function voice_model_benchmark(PDO $db, int $tenant, int $brand, int $user, int $version, ?callable $clone = null, ?callable $transcribe = null): array {
    $m = voice_model_get($db, $tenant, $brand, $version);
    $text = implode("\n\n", VOICE_BENCHMARK_SET);
    $r = personal_voice_synthesize($db, $tenant, $user, $text, ['version' => $version, 'mp3' => false], $clone);
    if (count($r['segments']) !== count(VOICE_BENCHMARK_SET)) throw new RuntimeException('La prova no s’ha pogut segmentar per frases');
    $ids = personal_voice_store($db, $tenant, $brand, $r, 'Prova de referència veu v'.$version);
    $svc = $transcribe ? null : speech_service();
    $items = []; $dir = sys_get_temp_dir().'/studio-bench-'.bin2hex(random_bytes(6));
    if (!mkdir($dir, 0700)) throw new RuntimeException('Temporal no disponible');
    try {
        file_put_contents("$dir/all.wav", $r['wav']);
        $i = 0;
        foreach (VOICE_BENCHMARK_SET as $reg => $sentence) {
            $seg = $r['segments'][$i++];
            $item = ['register' => $reg, 'text' => $sentence, 'start' => $seg['start'], 'end' => $seg['end'], 'asr' => null, 'wer' => null];
            if ($transcribe || $svc) {
                media_ffmpeg('/usr/bin/ffmpeg', ['-i', "$dir/all.wav", '-ss', sprintf('%.3f', $seg['start']), '-to', sprintf('%.3f', $seg['end'] + 0.1), '-c:a', 'pcm_s16le', "$dir/s$i.wav"], 30);
                $hyp = $transcribe ? (string)$transcribe("$dir/s$i.wav", $sentence) : implode(' ', array_column(speech_transcribe($svc, "$dir/s$i.wav", 'ca')['segments'], 'text'));
                $item['asr'] = mb_substr($hyp, 0, 400); $item['wer'] = voice_wer_spoken($sentence, $hyp);
            }
            $items[] = $item;
        }
    } finally { exec('rm -rf '.escapeshellarg($dir)); }
    $bench = voice_benchmark_summary($items, $r['duration'], (float)$r['seconds'], voice_owner_wpm(catalan_samples($db, $tenant, $brand)))
        + ['items' => $items, 'resource' => $ids['wav'], 'transcriber' => $transcribe ? 'injectat' : ($svc ? 'whisper-propi' : null), 'at' => gmdate('c')];
    $db->beginTransaction();
    try {
        $q = $db->prepare('SELECT metrics FROM voice_models WHERE id=? FOR UPDATE'); $q->execute([$version]);
        $metrics = json_decode((string)$q->fetchColumn(), true) ?: [];
        $metrics['benchmark_history'] = array_slice(array_merge([array_diff_key($metrics['benchmark'] ?? [], ['items' => 1])], $metrics['benchmark_history'] ?? []), 0, 10);
        $metrics['benchmark_history'] = array_values(array_filter($metrics['benchmark_history']));
        $metrics['benchmark'] = $bench;
        $db->prepare('UPDATE voice_models SET metrics=? WHERE id=?')->execute([json_encode($metrics, JSON_UNESCAPED_UNICODE), $version]);
        $db->commit();
    } catch (Throwable $e) { $db->rollBack(); throw $e; }
    audit($db, $user, $tenant, 'voice.benchmark', 'voice_model:'.$version, ['set' => $bench['set'], 'wer_mean' => $bench['wer_mean'], 'pace_ratio' => $bench['pace_ratio']]);
    return $bench;
}
