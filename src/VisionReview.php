<?php
declare(strict_types=1);
require_once __DIR__.'/ImageEngine.php';
require_once __DIR__.'/ComputeSafety.php';

/**
 * Visual quality control and visual ranking.
 *
 * Two independent layers, both real measurements:
 *  1. Technical metrics computed with GD on the actual pixels (resolution,
 *     sharpness, exposure, contrast, colourfulness, perceptual hash).
 *  2. A vision-language model that looks at the image and returns a JSON
 *     verdict. Route order, chosen by measured latency on our infrastructure
 *     (10/12/2026):
 *       - Cloudflare Workers AI · Mistral Small 3.1 24B (Apache-2.0 weights):
 *         ~1–3 s, ≈10 neurons per review, same free daily quota and ledger as
 *         FLUX.2 (the free plan fails instead of billing).
 *       - Ollama · qwen3.5 (own Contabo server): ~4 min per image on CPU, only
 *         allowed for background batches ($allowSlow).
 *     If neither is available the verdict says so: it is never invented.
 */
const VISION_CF_MODEL = '@cf/mistralai/mistral-small-3.1-24b-instruct';
const VISION_CF_LICENSE = 'Apache-2.0 (pesos Mistral Small 3.1)';
// Published Workers AI rates for this model (USD per million tokens 0.351 in / 0.555 out) at 0.011 USD per 1,000 neurons.
const VISION_CF_NEURONS_IN = 31.91;
const VISION_CF_NEURONS_OUT = 50.46;

/** GD metrics on a 256 px grey thumbnail. Deterministic, no network. */
function vision_metrics(string $path): array {
    $raw = @file_get_contents($path);
    $im = is_string($raw) ? @imagecreatefromstring($raw) : false;
    if (!$im) throw new InvalidArgumentException('Imagen ilegible');
    $w = imagesx($im); $h = imagesy($im);
    $s = 256 / max($w, $h);
    $tw = max(8, (int)round($w * $s)); $th = max(8, (int)round($h * $s));
    $t = imagecreatetruecolor($tw, $th);
    imagecopyresampled($t, $im, 0, 0, 0, 0, $tw, $th, $w, $h);
    $g = []; $sum = 0.0; $sq = 0.0; $cf = 0.0; $rg = []; $yb = []; $clipLo = 0; $clipHi = 0;
    for ($y = 0; $y < $th; $y++) for ($x = 0; $x < $tw; $x++) {
        $c = imagecolorat($t, $x, $y); $r = ($c >> 16) & 255; $gg = ($c >> 8) & 255; $b = $c & 255;
        $l = 0.2126 * $r + 0.7152 * $gg + 0.0722 * $b;
        $g[$y][$x] = $l; $sum += $l; $sq += $l * $l;
        if ($l < 6) $clipLo++; if ($l > 249) $clipHi++;
        $rg[] = $r - $gg; $yb[] = 0.5 * ($r + $gg) - $b;
    }
    $n = $tw * $th; $mean = $sum / $n; $std = sqrt(max(0, $sq / $n - $mean * $mean));
    $lap = []; for ($y = 1; $y < $th - 1; $y++) for ($x = 1; $x < $tw - 1; $x++) $lap[] = 4 * $g[$y][$x] - $g[$y - 1][$x] - $g[$y + 1][$x] - $g[$y][$x - 1] - $g[$y][$x + 1];
    $lm = array_sum($lap) / max(1, count($lap)); $lv = 0.0; foreach ($lap as $v) $lv += ($v - $lm) ** 2; $lv /= max(1, count($lap));
    $stat = static function (array $a): array { $m = array_sum($a) / count($a); $v = 0.0; foreach ($a as $x) $v += ($x - $m) ** 2; return [$m, sqrt($v / count($a))]; };
    [$mrg, $srg] = $stat($rg); [$myb, $syb] = $stat($yb);
    $colour = sqrt($srg ** 2 + $syb ** 2) + 0.3 * sqrt($mrg ** 2 + $myb ** 2); // Hasler & Süsstrunk 2003
    return ['width' => $w, 'height' => $h, 'sharpness' => round($lv, 1), 'brightness' => round($mean, 1), 'contrast' => round($std, 1),
        'colourfulness' => round($colour, 1), 'clipped' => round(($clipLo + $clipHi) / $n, 4), 'dhash' => vision_dhash($im)];
}

/** 64-bit difference hash as 16 hex chars (near-duplicate detection). */
function vision_dhash(GdImage $im): string {
    $t = imagecreatetruecolor(9, 8);
    imagecopyresampled($t, $im, 0, 0, 0, 0, 9, 8, imagesx($im), imagesy($im));
    $bits = '';
    for ($y = 0; $y < 8; $y++) for ($x = 0; $x < 8; $x++) {
        $a = imagecolorat($t, $x, $y); $b = imagecolorat($t, $x + 1, $y);
        $la = (($a >> 16) & 255) * 299 + (($a >> 8) & 255) * 587 + ($a & 255) * 114;
        $lb = (($b >> 16) & 255) * 299 + (($b >> 8) & 255) * 587 + ($b & 255) * 114;
        $bits .= $la > $lb ? '1' : '0';
    }
    $hex = ''; foreach (str_split($bits, 4) as $nib) $hex .= dechex(bindec($nib));
    return $hex;
}

function vision_hamming(string $a, string $b): int {
    $d = 0;
    for ($i = 0; $i < 16; $i++) $d += substr_count(decbin(hexdec($a[$i]) ^ hexdec($b[$i])), '1');
    return $d;
}

/** Technical gate: returns blocking problems (Spanish). */
function vision_technical_issues(array $m, int $minEdge = 1000): array {
    $out = [];
    if (min($m['width'], $m['height']) < $minEdge * 0.7) $out[] = 'resolución insuficiente ('.$m['width'].'×'.$m['height'].')';
    if ($m['sharpness'] < 40) $out[] = 'imagen desenfocada o sin detalle';
    if ($m['brightness'] < 25 || $m['brightness'] > 235) $out[] = 'exposición extrema';
    if ($m['contrast'] < 12) $out[] = 'contraste casi nulo';
    if ($m['clipped'] > 0.35) $out[] = 'demasiadas zonas quemadas o empastadas';
    return $out;
}

/** JPEG thumbnail bytes, longest side $max. */
function vision_thumb(string $path, int $max = 640, int $q = 82): string {
    $im = @imagecreatefromstring((string)file_get_contents($path));
    if (!$im) throw new InvalidArgumentException('Imagen ilegible');
    $w = imagesx($im); $h = imagesy($im); $s = min(1, $max / max($w, $h));
    $t = imagecreatetruecolor(max(1, (int)round($w * $s)), max(1, (int)round($h * $s)));
    imagecopyresampled($t, $im, 0, 0, 0, 0, imagesx($t), imagesy($t), $w, $h);
    ob_start(); imagejpeg($t, null, $q); return (string)ob_get_clean();
}

/** Extract the first JSON object from a model answer. */
function vision_json(string $text): ?array {
    $text = preg_replace('/^```(?:json)?|```$/m', '', trim($text)) ?? $text;
    $a = strpos($text, '{'); $b = strrpos($text, '}');
    if ($a === false || $b === false || $b <= $a) return null;
    $j = json_decode(substr($text, $a, $b - $a + 1), true);
    return is_array($j) ? $j : null;
}

/**
 * One vision chat. $images = list of JPEG/PNG bytes. Returns
 * ['text','engine','model','license','units','ms'] or throws with the reason.
 */
function vision_chat(PDO $db, array $config, string $prompt, array $images, int $maxTokens = 300, bool $allowSlow = false, ?callable $http = null): array {
    $t0 = (hrtime(true) / 1e9);
    $cf = !empty($config['_public_visual_review']) ? image_engine_blocker($db, $config, 'cloudflare') : 'Revisión externa no autorizada para recursos privados';
    if ($cf === null) {
        $st = image_engine_state($db, 'cloudflare');
        $cap = (int)($st['settings']['daily_cap'] ?? 0);
        $estimate = (int)ceil((300 + 1300 * count($images)) * VISION_CF_NEURONS_IN / 1000 + $maxTokens * VISION_CF_NEURONS_OUT / 1000);
        if (!image_engine_reserve($db, 'cloudflare', $estimate, $cap)) throw new ImageEngineQuota('Tope diario gratuito de Cloudflare alcanzado');
        $content = [['type' => 'text', 'text' => $prompt]];
        foreach ($images as $bytes) {
            $mime = str_starts_with($bytes, "\x89PNG") ? 'image/png' : 'image/jpeg';
            $content[] = ['type' => 'image_url', 'image_url' => ['url' => 'data:'.$mime.';base64,'.base64_encode($bytes)]];
        }
        $url = rtrim((string)($config['cloudflare_api_base'] ?? '') ?: 'https://api.cloudflare.com/client/v4', '/').'/accounts/'.$st['settings']['account_id'].'/ai/run/'.VISION_CF_MODEL;
        try {
            [$status, $body] = ($http ?? 'image_http')('POST', $url, ['Authorization: Bearer '.image_engine_secret($db, $config, 'cloudflare'), 'Content-Type: application/json'],
                json_encode(['messages' => [['role' => 'user', 'content' => $content]], 'max_tokens' => $maxTokens, 'temperature' => 0.1], JSON_THROW_ON_ERROR), 90);
        } catch (Throwable $e) { image_engine_release($db, 'cloudflare', $estimate); throw $e; }
        $j = json_decode((string)$body, true);
        if ($status !== 200 || !is_array($j)) {
            image_engine_release($db, 'cloudflare', $estimate);
            if ($status === 429) throw new ImageEngineQuota('Cuota gratuita del proveedor agotada');
            throw new RuntimeException('Revisión visual rechazada por Cloudflare ('.$status.')');
        }
        $usage = $j['result']['usage'] ?? [];
        $actual = isset($usage['prompt_tokens']) ? (int)ceil($usage['prompt_tokens'] * VISION_CF_NEURONS_IN / 1000 + ($usage['completion_tokens'] ?? 0) * VISION_CF_NEURONS_OUT / 1000) : $estimate;
        if ($actual < $estimate) image_engine_release($db, 'cloudflare', $estimate - $actual);
        $text = (string)($j['result']['choices'][0]['message']['content'] ?? $j['result']['response'] ?? '');
        return ['text' => $text, 'engine' => 'Cloudflare Workers AI', 'model' => VISION_CF_MODEL, 'license' => VISION_CF_LICENSE, 'units' => $actual, 'ms' => (int)round(((hrtime(true) / 1e9) - $t0) * 1000)];
    }
    $base = rtrim((string)($config['ollama_url'] ?? ''), '/');
    $model = (string)($config['vision_ollama_model'] ?? 'qwen3.5:4b');
    if ($allowSlow && (studio_ollama_private_service($config)||studio_free_model_allowed(['provider'=>'ollama','cost_class'=>'self_hosted'],$config))) {
        $payload = ['model' => $model, 'stream' => false, 'think' => false, 'options' => ['num_predict' => $maxTokens, 'temperature' => 0.1],
            'messages' => [['role' => 'user', 'content' => $prompt, 'images' => array_map('base64_encode', $images)]]];
        $headers=['Content-Type: application/json'];if(!empty($config['ollama_gateway_token']))$headers[]='Authorization: Bearer '.$config['ollama_gateway_token'];
        [$status, $body] = ($http ?? 'image_http')('POST', $base.'/api/chat', $headers, json_encode($payload, JSON_THROW_ON_ERROR), 900);
        $j = json_decode((string)$body, true);
        if ($status !== 200 || !is_array($j)) throw new RuntimeException('Ollama no ha completado la revisión visual ('.$status.')');
        return ['text' => (string)($j['message']['content'] ?? ''), 'engine' => 'Ollama (servidor propio)', 'model' => $model, 'license' => 'Apache-2.0 (Qwen3.5)', 'units' => 0, 'ms' => (int)round(((hrtime(true) / 1e9) - $t0) * 1000)];
    }
    throw new RuntimeException('Revisión visual no disponible: '.$cf.($allowSlow ? '; Ollama no configurado' : ''));
}

/**
 * Review one generated or selected image against its intent.
 * Returns metrics, technical issues, model verdict and an accept flag.
 */
function vision_review(PDO $db, array $config, string $path, string $intent, array $opt = []): array {
    $m = vision_metrics($path);
    $tech = vision_technical_issues($m, (int)($opt['min_edge'] ?? 1000));
    $r = ['metrics' => $m, 'technical' => $tech, 'model' => null, 'score' => null, 'accept' => false, 'issues' => $tech];
    if ($tech && empty($opt['review_anyway'])) return $r;
    $prompt = "You are a strict art director reviewing an image for professional social media use.\nIntended content: ".mb_substr($intent, 0, 600)."\n".
        "Return ONLY JSON: {\"adherence\":0-10,\"craft\":0-10,\"realism\":0-10 (use 10 for illustrations if style is consistent),\"text_or_watermark\":true|false,\"deformities\":true|false,\"people_identifiable\":true|false,\"brand_logos_visible\":true|false,\"issues\":[\"short english\"],\"summary\":\"max 20 words\"}.\n".
        "Penalise: garbled letters, watermarks, extra fingers, distorted faces or products, plastic look, clutter, low commercial value.";
    try {
        $v = vision_chat($db, $config, $prompt, [vision_thumb($path, 768)], 260, (bool)($opt['allow_slow'] ?? false), $opt['http'] ?? null);
    } catch (Throwable $e) {
        $r['issues'][] = 'revisión visual no disponible: '.$e->getMessage();
        return $r;
    }
    $j = vision_json($v['text']) ?? [];
    $num = static fn($k) => max(0, min(10, (float)($j[$k] ?? 0)));
    $score = round(0.45 * $num('adherence') + 0.35 * $num('craft') + 0.20 * $num('realism'), 1);
    $issues = array_values(array_filter(array_map(fn($s) => mb_substr((string)$s, 0, 120), (array)($j['issues'] ?? []))));
    if (!empty($j['text_or_watermark'])) $issues[] = 'texto o marca de agua visible';
    if (!empty($j['deformities'])) $issues[] = 'deformaciones visibles';
    if (!empty($j['brand_logos_visible'])) $issues[] = 'logotipos de terceros visibles';
    $r['model'] = ['engine' => $v['engine'], 'model' => $v['model'], 'license' => $v['license'], 'units' => $v['units'], 'ms' => $v['ms'], 'verdict' => $j];
    $r['score'] = $j ? $score : null;
    $r['issues'] = array_merge($tech, $issues);
    $r['accept'] = $j && !$tech && $score >= (float)($opt['threshold'] ?? 7.0) && empty($j['text_or_watermark']) && empty($j['deformities']) && empty($j['brand_logos_visible']);
    $r['summary'] = mb_substr((string)($j['summary'] ?? ''), 0, 200);
    return $r;
}

/**
 * Rank up to 9 candidate images for a need in ONE vision call (numbered contact sheet).
 * $thumbs: list of image bytes. Returns [index => ['score','reason']] or [] if unavailable.
 */
function vision_rank(PDO $db, array $config, string $need, array $thumbs, ?callable $http = null): array {
    $thumbs = array_slice(array_values($thumbs), 0, 9);
    if (!$thumbs) return [];
    $cell = 300; $cols = min(3, count($thumbs)); $rows = (int)ceil(count($thumbs) / $cols);
    $sheet = imagecreatetruecolor($cols * $cell, $rows * $cell);
    imagefill($sheet, 0, 0, imagecolorallocate($sheet, 255, 255, 255));
    $font = dirname(__DIR__).'/fonts/modern-800.ttf';
    foreach ($thumbs as $i => $bytes) {
        $im = @imagecreatefromstring($bytes); if (!$im) continue;
        $w = imagesx($im); $h = imagesy($im); $s = min(($cell - 8) / $w, ($cell - 8) / $h);
        $dw = (int)($w * $s); $dh = (int)($h * $s); $x = ($i % $cols) * $cell + (int)(($cell - $dw) / 2); $y = intdiv($i, $cols) * $cell + (int)(($cell - $dh) / 2);
        imagecopyresampled($sheet, $im, $x, $y, 0, 0, $dw, $dh, $w, $h);
        $bx = ($i % $cols) * $cell + 4; $by = intdiv($i, $cols) * $cell + 4;
        imagefilledrectangle($sheet, $bx, $by, $bx + 34, $by + 30, imagecolorallocate($sheet, 0, 0, 0));
        if (is_file($font)) imagettftext($sheet, 18, 0, $bx + 9, $by + 24, imagecolorallocate($sheet, 255, 255, 255), $font, (string)($i + 1));
        else imagestring($sheet, 5, $bx + 12, $by + 8, (string)($i + 1), imagecolorallocate($sheet, 255, 255, 255));
    }
    ob_start(); imagejpeg($sheet, null, 85); $jpg = (string)ob_get_clean();
    $prompt = "The contact sheet shows ".count($thumbs)." numbered candidate images. Need: ".mb_substr($need, 0, 400)."\n".
        "Score each image 0-10 for how well it fits the need as a professional social media visual (relevance, composition, quality, room for a headline, no watermark/text, no identifiable private people unless required).\n".
        "Return ONLY JSON: {\"scores\":[{\"n\":1,\"score\":0-10,\"reason\":\"max 12 words\"}]}";
    try { $v = vision_chat($db, $config, $prompt, [$jpg], 80 + 30 * count($thumbs), false, $http); } catch (Throwable) { return []; }
    $out = [];
    foreach ((array)(vision_json($v['text'])['scores'] ?? []) as $s) {
        $n = (int)($s['n'] ?? 0) - 1;
        if ($n >= 0 && $n < count($thumbs)) $out[$n] = ['score' => max(0, min(10, (float)($s['score'] ?? 0))), 'reason' => mb_substr((string)($s['reason'] ?? ''), 0, 120), 'units' => $v['units']];
    }
    return $out;
}
