<?php
declare(strict_types=1);
require_once __DIR__.'/DesignStudio.php';
require_once __DIR__.'/DesignRender.php';
require_once __DIR__.'/MediaTools.php';
require_once __DIR__.'/SpeechService.php';
require_once __DIR__.'/LocalNarration.php';

/**
 * Narrated whiteboard video rendered on the server (CPU only):
 *   board pages (one cumulative page per step, rendered by DesignRenderer with the editor's fonts;
 *   optional illustration per step from the brand library or the image engine)
 *   → per step: narration (Piper service, or espeak offline) whose real length sets the step length
 *   → wipe reveal of the new step over the previous board (xfade) → narration track
 *   → subtitles burned in a reserved bottom band from the speech engine's sentence timings.
 * Output: H.264 + AAC MP4; the caller verifies it with ffprobe.
 */
const WHITEBOARD_REVEAL_SECONDS = 0.9;
const WHITEBOARD_STYLES = [
    'chalk' => ['bg' => '#1d3b30', 'bg2' => '#10261e', 'fg' => '#f4f0db', 'accent' => '#f2d18a', 'frame' => '#8a6a44', 'title' => 'script', 'body' => 'rounded'],
    'paper' => ['bg' => '#f7f2e7', 'bg2' => '#ebe3d2', 'fg' => '#26313a', 'accent' => '#b0482a', 'frame' => '', 'title' => 'editorial', 'body' => 'modern'],
    'white' => ['bg' => '#ffffff', 'bg2' => '#eef2f4', 'fg' => '#1f3240', 'accent' => '#1769aa', 'frame' => '', 'title' => 'grotesk', 'body' => 'modern'],
    'digital' => ['bg' => '#0f1b31', 'bg2' => '#1f3753', 'fg' => '#f2f6ff', 'accent' => '#7fe0d3', 'frame' => '', 'title' => 'grotesk', 'body' => 'modern'],
];

/**
 * Board document for video: title band, numbered rows (2–6) and an optional illustration per step.
 * Page i shows steps 0..i; the bottom 17 % stays free for subtitles.
 */
function whiteboard_document(array $input, array $images = []): array {
    $format = (string)($input['format'] ?? 'story');
    if (!in_array($format, ['story', 'wide', 'square'], true)) throw new InvalidArgumentException('Formato de vídeo no válido');
    $style = WHITEBOARD_STYLES[(string)($input['style'] ?? 'chalk')] ?? throw new InvalidArgumentException('Estilo no válido');
    $title = trim((string)($input['title'] ?? ''));
    $steps = array_values((array)($input['steps'] ?? []));
    if ($title === '' || mb_strlen($title) > 80) throw new InvalidArgumentException('Título de 1 a 80 caracteres');
    if (count($steps) < 2 || count($steps) > 6) throw new InvalidArgumentException('Entre 2 y 6 pasos');
    foreach ($steps as $i => $s) if (!is_string($s) || trim($s) === '' || mb_strlen($s) > 110) throw new InvalidArgumentException('El paso '.($i + 1).' debe tener entre 1 y 110 caracteres');
    [$w, $h] = DESIGN_FORMATS[$format];
    $kit=is_array($input['kit']??null)?$input['kit']:[];
    if($kit&&$style['bg']==='#ffffff'){require_once __DIR__.'/CreativeDirector.php';$roles=cd_brand_roles($kit);$style['accent']=cd_ensure_contrast($roles['accent'],$style['bg'],4.5);$style['title']='script';}
    $n = count($steps);
    $m = $w * 0.08;
    $hasImages = (bool)array_filter($images);
    // Illustration column on wide boards; on vertical boards a shared illustration area above the rows.
    $imgBox = null;
    if ($hasImages) $imgBox = $format === 'wide' ? [$w * 0.60, $h * 0.22, $w * 0.32, $h * 0.56] : [$m, $h * 0.19, $w - 2 * $m, $h * 0.25];
    $top = $format === 'wide' ? $h * 0.24 : ($hasImages ? $h * 0.47 : $h * 0.22);
    $bottom = $h * 0.81;
    $rowsW = $format === 'wide' && $hasImages ? $w * 0.50 : $w - 2 * $m;
    $rowH = ($bottom - $top) / $n;
    $text = min($h * ($format === 'wide' ? 0.042 : 0.03), $rowH * 0.34);
    $diam = min($rowH * 0.7, $text * 1.9);
    $layer = fn(array $l) => $l + ['locked' => true];
    $pages = [];
    for ($p = 0; $p < $n; $p++) {
        $L = [];
        if ($style['frame'] !== '') foreach ([[0, 0, $w, 14], [0, $h - 14, $w, 14], [0, 0, 14, $h], [$w - 14, 0, 14, $h]] as [$x, $y, $ww, $hh]) $L[] = $layer(['type' => 'rect', 'x' => $x, 'y' => $y, 'w' => $ww, 'h' => $hh, 'color' => $style['frame'], 'name' => 'frame']);
        $L[] = $layer(['type' => 'text', 'x' => $m, 'y' => $h * 0.07, 'w' => $w - 2 * $m, 'h' => $h * 0.1, 'text' => $title, 'size' => min($h * 0.055, $w * 0.075), 'color' => $style['fg'], 'font' => $style['title'], 'weight' => 800, 'align' => 'center', 'lineHeight' => 1.05, 'name' => 'title']);
        if(!empty($kit['logo']))$L[]=$layer(['type'=>'image','x'=>$w*.08,'y'=>$h*.012,'w'=>$w*.13,'h'=>$h*.045,'resource'=>(int)$kit['logo'],'fit'=>'contain','name'=>'logo']);
        $L[] = $layer(['type' => 'rect', 'x' => $w * 0.3, 'y' => $h * 0.165, 'w' => $w * 0.4, 'h' => 5, 'color' => $style['accent'], 'name' => 'rule']);
        $img = null;
        for ($i = $p; $i >= 0; $i--) if (!empty($images[$i])) { $img = (int)$images[$i]; break; }
        if ($imgBox && $img) $L[] = $layer(['type' => 'image', 'x' => $imgBox[0], 'y' => $imgBox[1], 'w' => $imgBox[2], 'h' => $imgBox[3], 'resource' => $img, 'fit' => 'contain', 'radius' => 18, 'name' => 'illustration']);
        for ($i = 0; $i <= $p; $i++) {
            $y = $top + $i * $rowH + ($rowH - $diam) / 2;
            $L[] = $layer(['type' => 'circle', 'x' => $m, 'y' => $y, 'w' => $diam, 'h' => $diam, 'color' => $style['bg'], 'stroke' => $style['accent'], 'strokeWidth' => 5, 'name' => 'badge']);
            $L[] = $layer(['type' => 'text', 'x' => $m, 'y' => $y + $diam * 0.16, 'w' => $diam, 'h' => $diam * 0.7, 'text' => (string)($i + 1), 'size' => $diam * 0.5, 'color' => $style['accent'], 'font' => 'modern', 'weight' => 800, 'align' => 'center', 'name' => 'number']);
            $L[] = $layer(['type' => 'text', 'x' => $m + $diam * 1.35, 'y' => $y + ($diam - $text * 1.25) / 2, 'w' => $rowsW - $diam * 1.35, 'h' => $text * 2.4, 'text' => trim($steps[$i]),
                'size' => $text, 'color' => $style['fg'], 'font' => $style['body'], 'weight' => $i === $p ? 800 : 600, 'lineHeight' => 1.12, 'opacity' => $i === $p ? 1 : 0.78, 'name' => 'step']);
        }
        $pages[] = ['background' => $style['bg'], 'background2' => $style['bg2'], 'layers' => $L];
    }
    return studio_document(['format' => $format, 'pages' => $pages]);
}

/**
 * @param array{title:string,steps:list<string>,narration?:list<string>,language:string,style?:string,format?:string,images?:list<int|null>} $input
 * @param callable|null $tts fn(string $text, string $lang): array{wav:string,segments:list<array{start:float,end:float,text:string}>}
 * @return array{duration:float,segments:int,cues:int,engine:string,srt:string}
 */
function whiteboard_video_render(array $input, array $config, string $out, ?callable $resolveImage = null, ?callable $tts = null): array {
    $lang = (string)($input['language'] ?? '');
    if (!in_array($lang, ['ca', 'es', 'en'], true)) throw new InvalidArgumentException('Idioma de narración no válido');
    $images = array_values((array)($input['images'] ?? []));
    if (($images||!empty($input['kit']['logo'])) && !$resolveImage) throw new InvalidArgumentException('Las ilustraciones necesitan la biblioteca de la marca');
    $doc = whiteboard_document($input, $images);
    $format = $doc['format'];
    $steps = array_values($input['steps']);
    $narr = array_values($input['narration'] ?? []);
    foreach ($steps as $i => $s) {
        $txt = trim((string)($narr[$i] ?? $s));
        if ($txt === '' || mb_strlen($txt) > 600 || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $txt)) throw new InvalidArgumentException('Narración del paso '.($i + 1).' no válida (1–600 caracteres)');
        $narr[$i] = $txt;
    }
    [$engine, $tts] = whiteboard_tts($config, $tts);
    $ffmpeg = (string)($config['ffmpeg_binary'] ?? '/usr/bin/ffmpeg');
    $ffprobe = (string)($config['ffprobe_binary'] ?? '/usr/bin/ffprobe');
    $renderer = new DesignRenderer($resolveImage ?? static fn() => throw new RuntimeException('Sin imágenes'));
    [$w, $h] = DESIGN_FORMATS[$format];
    $dir = sys_get_temp_dir().'/studio-wb-'.bin2hex(random_bytes(6));
    if (!mkdir($dir, 0700)) throw new RuntimeException('Temporal no disponible');
    try {
        // Board before step 1: background, frame, title and rule only.
        $blank = $doc; $blank['pages'] = [['background' => $doc['pages'][0]['background'], 'background2' => $doc['pages'][0]['background2'],
            'layers' => array_values(array_filter($doc['pages'][0]['layers'], fn($l) => in_array($l['name'], ['frame', 'title', 'rule','logo'], true)))]];
        file_put_contents("$dir/p-1.png", $renderer->encode($renderer->page($blank, 0, $w, 2)));
        $cues = []; $t = 0.0; $clips = [];
        $lead = WHITEBOARD_REVEAL_SECONDS * 0.5;
        foreach ($steps as $i => $s) {
            file_put_contents("$dir/p$i.png", $renderer->encode($renderer->page($doc, $i, $w, 2)));
            $speech = $tts(($i === 0 ? trim((string)$input['title']).'. ' : '').$narr[$i], $lang);
            file_put_contents("$dir/a$i.wav", $speech['wav']);
            $spoken = narration_duration($ffprobe, "$dir/a$i.wav");
            $seconds = round(max(2.5, $lead + $spoken + 0.7), 2);
            foreach ($speech['segments'] as $seg) $cues[] = ['start' => $t + $lead + (float)$seg['start'], 'end' => $t + $lead + min((float)$seg['end'], $spoken), 'text' => (string)$seg['text']];
            $prev = $i === 0 ? "$dir/p-1.png" : "$dir/p".($i - 1).'.png';
            $reveal = WHITEBOARD_REVEAL_SECONDS;
            media_ffmpeg($ffmpeg, ['-loop', '1', '-t', (string)($reveal + 0.2), '-i', $prev, '-loop', '1', '-t', (string)$seconds, '-i', "$dir/p$i.png", '-i', "$dir/a$i.wav",
                '-filter_complex', "[0:v]scale=$w:$h,fps=30,settb=AVTB,format=yuv420p[a];[1:v]scale=$w:$h,fps=30,settb=AVTB,format=yuv420p[b];[a][b]xfade=transition=wiperight:duration=$reveal:offset=0.1,trim=duration=$seconds,setpts=PTS-STARTPTS[v];"
                    ."[2:a]aresample=48000,aformat=channel_layouts=mono,adelay=".(int)round($lead * 1000).":all=1,apad,atrim=duration=$seconds,asetpts=PTS-STARTPTS[au]",
                '-map', '[v]', '-map', '[au]', '-t', (string)$seconds, '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '20', '-threads', '2', '-pix_fmt', 'yuv420p', '-c:a', 'aac', '-b:a', '128k', '-ar', '48000', "$dir/c$i.mp4"], 180);
            $clips[] = "$dir/c$i.mp4";
            $t += $seconds;
        }
        file_put_contents("$dir/list.txt", implode("\n", array_map(fn($c) => "file '".basename($c)."'", $clips)));
        media_ffmpeg($ffmpeg, ['-f', 'concat', '-safe', '0', '-i', "$dir/list.txt", '-c', 'copy', "$dir/joined.mp4"]);
        file_put_contents("$dir/cues.ass", whiteboard_ass($cues, $w, $h));
        $fonts = dirname(__DIR__).'/fonts';
        if (!preg_match('~^/[A-Za-z0-9_./-]+$~D', $dir) || !preg_match('~^/[A-Za-z0-9_./-]+$~D', $fonts)) throw new RuntimeException('Ruta temporal inválida');
        media_ffmpeg($ffmpeg, ['-i', "$dir/joined.mp4", '-vf', "ass=$dir/cues.ass:fontsdir=$fonts", '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '20', '-threads', '2', '-pix_fmt', 'yuv420p',
            '-c:a', 'copy', '-movflags', '+faststart', $out], (int)ceil(60 + $t * 6));
        return ['duration' => round($t, 2), 'segments' => count($steps), 'cues' => count($cues), 'engine' => $engine, 'srt' => speech_segments_srt($cues)];
    } finally {
        exec('rm -rf '.escapeshellarg($dir));
    }
}

/** ASS subtitles at the video's native resolution, in the reserved bottom band. */
function whiteboard_ass(array $cues, int $w, int $h): string {
    $size = (int)round($h * ($w > $h ? 0.05 : 0.032));
    $margin = (int)round($h * 0.05);
    $time = static function (float $s): string { $cs = (int)round(max(0, $s) * 100); return sprintf('%d:%02d:%02d.%02d', intdiv($cs, 360000), intdiv($cs % 360000, 6000), intdiv($cs % 6000, 100), $cs % 100); };
    $out = "[Script Info]\nScriptType: v4.00+\nPlayResX: $w\nPlayResY: $h\nWrapStyle: 0\nScaledBorderAndShadow: yes\n\n[V4+ Styles]\n"
        ."Format: Name, Fontname, Fontsize, PrimaryColour, SecondaryColour, OutlineColour, BackColour, Bold, Italic, Underline, StrikeOut, ScaleX, ScaleY, Spacing, Angle, BorderStyle, Outline, Shadow, Alignment, MarginL, MarginR, MarginV, Encoding\n"
        ."Style: Default,Inter,$size,&H00FFFFFF,&H00FFFFFF,&H00141414,&H96000000,-1,0,0,0,100,100,0,0,1,".max(3, (int)round($size / 12)).",0,2,".(int)round($w * 0.07).','.(int)round($w * 0.07).",$margin,1\n\n"
        ."[Events]\nFormat: Layer, Start, End, Style, Name, MarginL, MarginR, MarginV, Effect, Text\n";
    foreach ($cues as $c) {
        $text = str_replace(['\\', '{', '}', "\n", "\r"], ['', '(', ')', ' ', ' '], trim((string)$c['text']));
        if ($text === '' || $c['end'] <= $c['start']) continue;
        $out .= 'Dialogue: 0,'.$time((float)$c['start']).','.$time((float)$c['end']).",Default,,0,0,0,,$text\n";
    }
    return $out;
}

/** Piper service when configured; offline espeak otherwise (sentence timings estimated by length). */
function whiteboard_tts(array $config, ?callable $tts): array {
    if ($tts) return ['custom', $tts];
    $svc = speech_service($config);
    if ($svc) return ['piper', static fn(string $text, string $lang): array => speech_tts($svc, $text, $lang)];
    $bin = local_narration_binary((string)($config['local_narration_binary'] ?? ''));
    $ffprobe = (string)($config['ffprobe_binary'] ?? '/usr/bin/ffprobe');
    return ['espeak', static function (string $text, string $lang) use ($bin, $ffprobe): array {
        $tmp = tempnam(sys_get_temp_dir(), 'wb-espeak-');
        try {
            local_narration($bin, $lang, $text, $tmp);
            $wav = (string)file_get_contents($tmp);
            $total = narration_duration($ffprobe, $tmp);
        } finally { @unlink($tmp); }
        $parts = preg_split('/(?<=[.!?…;:])\s+/u', trim($text)) ?: [$text];
        $chars = max(1, array_sum(array_map('mb_strlen', $parts))); $t = 0.0; $segments = [];
        foreach ($parts as $p) { $d = $total * mb_strlen($p) / $chars; $segments[] = ['start' => $t, 'end' => $t + $d, 'text' => $p]; $t += $d; }
        return ['wav' => $wav, 'segments' => $segments];
    }];
}
