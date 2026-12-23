<?php
declare(strict_types=1);
/**
 * Self-hosted CPU speech service (deployment/speech): Piper voices for ca/es/en and
 * faster-whisper transcription. Zero marginal cost on the platform's own server.
 * Config: speech_url (http only to internal hostnames/localhost, https otherwise) and speech_token (≥ 32 chars).
 */
function speech_service(?array $config = null): ?array {
    $config ??= function_exists('studio_config') ? studio_config() : [];
    $url = rtrim((string)($config['speech_url'] ?? ''), '/');
    $token = (string)($config['speech_token'] ?? '');
    if ($url === '' || $token === '') return null;
    $internal = preg_match('~^http://(?:localhost|127\.0\.0\.1|[a-z0-9][a-z0-9_-]{0,62})(?::\d{1,5})?$~D', $url);
    if (!$internal && !preg_match('~^https://[a-z0-9.-]+(?::\d{1,5})?$~iD', $url)) throw new RuntimeException('URL del servicio de voz no válida: usa un nombre interno de Docker o HTTPS');
    if (!preg_match('/^[A-Za-z0-9._~-]{32,256}$/D', $token)) throw new RuntimeException('Token del servicio de voz no válido');
    return ['url' => $url, 'token' => $token];
}

/** @return callable(string $method, string $url, array $headers, mixed $body, int $timeout): array{0:int,1:string} */
function speech_http(): callable {
    return static function (string $method, string $url, array $headers, mixed $body, int $timeout): array {
        $ch = curl_init($url);
        $data = '';
        curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $headers, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => $timeout,
            CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_WRITEFUNCTION => static function ($ch, $chunk) use (&$data) { if (strlen($data) + strlen($chunk) > 80 * 1024 * 1024) return 0; $data .= $chunk; return strlen($chunk); }]);
        if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        $ok = curl_exec($ch);
        $status = $ok === false ? 0 : (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        return [$status, $data];
    };
}

/** Safe structured failure: do not expose response bodies, voice data or URLs. */
final class SpeechRuntimeException extends RuntimeException {
    public function __construct(public readonly int $httpStatus, public readonly string $reasonCode='') {
        parent::__construct('Servicio de voz no disponible (HTTP '.$httpStatus.')'.($httpStatus===503?' · ocupado, sin modelos o recursos insuficientes':'').($reasonCode!==''?' · '.$reasonCode:''));
    }
}
function speech_failure_codes():array {
    return ['inference_filesystem_permissions','inference_memory','inference_dependency','inference_checkpoint_mismatch','inference_missing_file','inference_tokenizer','inference_subprocess_error','memory_pressure','busy','model missing','model files missing','inference timeout','inference subprocess failed','audio decoding failed','inference_output_missing','reference_conversion_failed','output_conversion_failed','reference_audio_invalid','output_audio_invalid','invalid output duration','reference duration must be 1–25 seconds','reference duration must be 1–20 seconds','checkpoint not available','unauthorized','service token missing','service token not configured','whisper model not installed','no decodable audio','voice model missing','voice model integrity failure','voice model load failure','empty voice output'];
}
function speech_failure_reason(int $status,string $raw):string {
    if(strlen($raw)>4096)return '';
    $body=json_decode($raw,true);
    $detail=is_array($body)?($body['detail']??null):null;
    return is_string($detail)&&in_array($detail,speech_failure_codes(),true)?$detail:'';
}
/** Only an explicit pre-inference busy response is safe to retry. */
function speech_runtime_busy(Throwable $e):bool {
    for($cause=$e;$cause!==null;$cause=$cause->getPrevious()){
        if($cause instanceof SpeechRuntimeException&&$cause->httpStatus===503&&$cause->reasonCode==='busy')return true;
    }
    return false;
}
function speech_safe_failure(Throwable $e):string {
    if($e instanceof SpeechRuntimeException){
        $status=$e->httpStatus>=0&&$e->httpStatus<=599?$e->httpStatus:0;
        return 'HTTP '.$status.($e->reasonCode!==''&&in_array($e->reasonCode,speech_failure_codes(),true)?' · '.$e->reasonCode:'');
    }
    return 'error de inferencia o audio';
}
function speech_safe_recorded_failure(mixed $reason):bool {
    if(!is_string($reason))return false;
    if($reason==='error de inferencia o audio')return true;
    if(!preg_match('/^HTTP [0-9]{1,3}(?: · (.+))?$/D',$reason,$m))return false;
    return !isset($m[1])||in_array($m[1],speech_failure_codes(),true);
}

function speech_call(array $svc, string $path, mixed $body, bool $json, int $timeout, ?callable $http): array {
    $headers = ['Authorization: Bearer '.$svc['token'], 'Accept: application/json'];
    if ($json) $headers[] = 'Content-Type: application/json';
    [$status, $raw] = ($http ?? speech_http())('POST', $svc['url'].$path, $headers, $json ? json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) : $body, $timeout);
    if ($status !== 200) throw new SpeechRuntimeException($status,speech_failure_reason($status,$raw));
    $d = json_decode($raw, true);
    if (!is_array($d)) throw new RuntimeException('Respuesta del servicio de voz no válida');
    return $d;
}

/** Neural narration. Returns WAV bytes and sentence timings (exact subtitle cues). */
/** Voices installed in deployment/speech (two per language, commercially usable data). */
const SPEECH_VOICES = [
    'ca-ona' => ['ca', 'Ona', 'F'], 'ca-pau' => ['ca', 'Pau', 'M'],
    'es-dave' => ['es', 'Dave', 'M'], 'es-sharvard-f' => ['es', 'Sara', 'F'],
    'en-lj' => ['en', 'Linda', 'F'], 'en-joe' => ['en', 'Joe', 'M'],
];

/** Safe provenance from the owned speech worker; older deployments remain compatible. */
function speech_profile_id(mixed $profile): ?string {
    return is_string($profile)&&preg_match('/^[a-z0-9][a-z0-9-]{0,63}$/D',$profile)?$profile:null;
}
/** Preserve the worker's bounded quality evidence without trusting free text. */
function speech_quality_report(mixed $raw):?array {
    if(!is_array($raw)||($raw['method']??null)!=='local-unprompted-asr-v1'||!in_array($raw['status']??null,['checked','partial','not_checked','unavailable'],true))return null;
    $report=['method'=>'local-unprompted-asr-v1','status'=>$raw['status']];
    foreach(['checked_segments','repaired_segments','attempted_repairs','word_errors','reference_words'] as $key){
        if(!is_int($raw[$key]??null)||$raw[$key]<0||$raw[$key]>5000)return null;
        $report[$key]=$raw[$key];
    }
    if($report['repaired_segments']>$report['checked_segments']||$report['repaired_segments']>$report['attempted_repairs']||$report['attempted_repairs']>2)return null;
    return $report;
}
function speech_tts(array $svc, string $text, string $language, float $speed = 1.0, ?callable $http = null, ?string $voice = null): array {
    if ($voice !== null && (SPEECH_VOICES[$voice][0] ?? null) !== $language) throw new InvalidArgumentException('Voz no disponible para este idioma');
    $text = trim($text);
    if (!in_array($language, ['ca', 'es', 'en'], true)) throw new InvalidArgumentException('Idioma de locución no disponible');
    if (!preg_match('//u', $text) || $text === '' || mb_strlen($text) > 5000 || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $text)) throw new InvalidArgumentException('Texto de locución no válido');
    if ($speed < 0.7 || $speed > 1.4) throw new InvalidArgumentException('Velocidad no válida');
    $d = speech_call($svc, '/tts', ['text' => $text, 'language' => $language, 'speed' => $speed] + ($voice !== null ? ['voice' => $voice] : []), true, 120, $http);
    $wav = is_string($d['audio_b64'] ?? null) ? base64_decode($d['audio_b64'], true) : false;
    if (!is_string($wav) || !str_starts_with($wav, 'RIFF') || substr($wav, 8, 4) !== 'WAVE') throw new RuntimeException('El servicio de voz no devolvió un WAV');
    if ($voice !== null && ($d['voice'] ?? null) !== $voice) throw new RuntimeException('El servicio devolvió una voz distinta de la solicitada');
    if (!is_numeric($d['duration'] ?? null) || (float)$d['duration']<=0) throw new RuntimeException('Duración de locución no válida');
    $segments = [];
    foreach ((array)($d['segments'] ?? []) as $s) {
        if (!is_array($s) || !is_numeric($s['start'] ?? null) || !is_numeric($s['end'] ?? null) || !is_string($s['text'] ?? null)) throw new RuntimeException('Tiempos de locución no válidos');
        $segments[] = ['start' => (float)$s['start'], 'end' => (float)$s['end'], 'text' => $s['text']];
    }
    return ['wav' => $wav, 'segments' => $segments, 'duration' => (float)($d['duration'] ?? 0), 'voice' => (string)($d['voice'] ?? ''), 'licence' => (string)($d['licence'] ?? ''), 'synthesis_profile'=>speech_profile_id($d['synthesis_profile']??null),'quality_check'=>speech_quality_report($d['quality_check']??null), 'engine'=>($d['engine']??'piper')==='matxa-v2'?'Matxa-TTS v2':'Piper'];
}

/** Whisper transcription of an audio or video file with word timings. */
function speech_transcribe(array $svc, string $path, ?string $language = null, ?callable $http = null): array {
    if (!is_file($path) || filesize($path) > 100 * 1024 * 1024) throw new InvalidArgumentException('Archivo no válido para transcribir');
    if ($language !== null && !in_array($language, ['ca', 'es', 'en'], true)) throw new InvalidArgumentException('Idioma no válido');
    $body = ['file' => new CURLFile($path, 'application/octet-stream', 'media')];
    if ($language !== null) $body['language'] = $language;
    $d = speech_call($svc, '/transcribe', $body, false, 600, $http);
    if($language!==null&&($d['language']??null)!==$language)throw new RuntimeException('La transcripción no conserva el idioma solicitado');
    $out = [];
    foreach ((array)($d['segments'] ?? []) as $s) {
        if (!is_array($s)||!is_numeric($s['start'] ?? null) || !is_numeric($s['end'] ?? null)) continue;
        $start=(float)$s['start'];$end=(float)$s['end'];
        if(!is_finite($start)||!is_finite($end)||$start<0||$end<=$start||!is_string($s['text']??null))continue;
        $segment=['start'=>$start,'end'=>$end,'text'=>trim($s['text'])];
        $words=[];$last=$start;
        foreach(array_slice(is_array($s['words']??null)?$s['words']:[],0,500) as $w){
            if(!is_array($w)||!is_numeric($w['start']??null)||!is_numeric($w['end']??null)||!is_string($w['word']??null))continue;
            $a=(float)$w['start'];$b=(float)$w['end'];$text=trim($w['word']);
            if(!is_finite($a)||!is_finite($b)||$a<$start-.1||$b>$end+.1||$b<=$a||$a<$last-.1||$text===''||mb_strlen($text)>100)continue;
            $a=max($last,$a);if($b<=$a)continue;
            $words[]=['start'=>$a,'end'=>$b,'word'=>$text];$last=$b;
        }
        if($words)$segment['words']=$words;
        $out[]=$segment;
    }
    return ['language' => (string)($d['language'] ?? ''), 'duration' => (float)($d['duration'] ?? 0), 'segments' => $out];
}

/** SRT from timed segments, split into readable cues of ≤ 42 characters per line, two lines max. */
function speech_segments_srt(array $segments): string {
    $out = []; $n = 0;
    foreach ($segments as $s) {
        $text = trim(preg_replace('/\s+/u', ' ', (string)$s['text']) ?? '');
        if ($text === '' || $s['end'] <= $s['start']) continue;
        $timed=$s['words']??[];
        if($timed&&implode(' ',array_column($timed,'word'))===$text){
            $cue=[];$flush=static function()use(&$cue,&$out,&$n):void{
                if(!$cue)return;
                $lines=speech_caption_lines(implode(' ',array_column($cue,'word')));
                $out[]=++$n."\n".speech_srt_time($cue[0]['start']).' --> '.speech_srt_time($cue[count($cue)-1]['end'])."\n".implode("\n",$lines)."\n";$cue=[];
            };
            foreach($timed as $word){
                if($cue&&(count(speech_caption_lines(implode(' ',array_column([...$cue,$word],'word'))))>2||$word['start']-$cue[count($cue)-1]['end']>.65||$word['end']-$cue[0]['start']>5))$flush();
                $cue[]=$word;
            }
            $flush();continue;
        }
        $words = explode(' ', $text); $cues = []; $cur = '';
        foreach ($words as $w) { if ($cur !== '' && count(speech_caption_lines($cur.' '.$w)) > 2) { $cues[] = $cur; $cur = $w; } else $cur = trim($cur.' '.$w); }
        $cues[] = $cur;
        $total = array_sum(array_map('mb_strlen', $cues)); $t = (float)$s['start']; $span = (float)$s['end'] - (float)$s['start'];
        foreach ($cues as $c) {
            $d = $span * mb_strlen($c) / max(1, $total);
            $lines = implode("\n",speech_caption_lines($c));
            $out[] = ++$n."\n".speech_srt_time($t).' --> '.speech_srt_time($t + $d)."\n".$lines."\n";
            $t += $d;
        }
    }
    return implode("\n", $out);
}
/** UTF-8 wrapping: preserve Catalan accents, apostrophes and middle dots. */
function speech_caption_lines(string $text,int $limit=42):array {
 $lines=[];$line='';
 foreach(preg_split('/\s+/u',trim($text),-1,PREG_SPLIT_NO_EMPTY)?:[] as $word){
  if($line!==''&&mb_strlen($line.' '.$word)>$limit){$lines[]=$line;$line='';}
  while(mb_strlen($word)>$limit){$lines[]=mb_substr($word,0,$limit);$word=mb_substr($word,$limit);}
  if($word!=='')$line=$line===''?$word:$line.' '.$word;
 }
 if($line!=='')$lines[]=$line;
 return $lines;
}
function speech_srt_time(float $s): string {
    $ms = (int)round(max(0, $s) * 1000);
    return sprintf('%02d:%02d:%02d,%03d', intdiv($ms, 3600000), intdiv($ms % 3600000, 60000), intdiv($ms % 60000, 1000), $ms % 1000);
}
