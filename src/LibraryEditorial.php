<?php
declare(strict_types=1);
require_once __DIR__.'/ReusableBackgrounds.php';
require_once __DIR__.'/LibraryIntelligence.php';
require_once __DIR__.'/LibraryContent.php';

/**
 * Library → editorial proposals.
 *
 * A library image is never a proposal by itself: every plan pairs one or more
 * originals with curated or agent-ideated content and a layout chosen from what
 * the pixels allow (calm areas, blank signs and pages, split halves, cut-outs,
 * ordered phases). Documents stay fully layered and editable; renders that fail
 * the quality review are not published.
 */
const LIBRARY_EDITORIAL_VERSION = 'v4';
const LIBRARY_EDITORIAL_PER_RESOURCE = 3;
const LIBRARY_EDITORIAL_RENDER_REVISION = 5;
const LIBRARY_SEQUENCE_RENDER_REVISION = 6;

/** Invalidate only the compositions affected by a layout-specific change. */
function library_editorial_render_revision(string $layout): int {
    return $layout === 'sequence' ? LIBRARY_SEQUENCE_RENDER_REVISION : LIBRARY_EDITORIAL_RENDER_REVISION;
}

/** Asset metadata and empty observation prompts are not editorial copy. */
function library_editorial_copy_admissible(array $entry, array $row): bool {
    $title = trim((string)($entry['title'] ?? ''));
    $body = trim((string)($entry['body'] ?? ''));
    $p = json_decode((string)($row['provenance'] ?? ''), true) ?: [];
    $key = library_fold($title);
    if ($key === '' || mb_strlen($title) < 8 || $key === library_fold((string)($p['display_title'] ?? ''))) return false;
    if (preg_match('/^(?:amb|bg|pers|seq|sec|cartel|img|asset)[ _-]/iu', $title) || preg_match('/\.(?:png|jpe?g|webp|mp4)$/iu', $title)) return false;
    if (preg_match('/(?:qu[eé] detalle te llama m[aá]s la atenci[oó]n|observa qu[eé] cambia respecto a la etapa anterior)/iu', $title.' '.$body)) return false;
    return $body !== '' || !empty($entry['points']) || !empty($entry['options']) || !empty($entry['cta']);
}

/** Only renders reviewed by the current compositor are eligible for the public catalogue. */
function library_editorial_render_current(array $row): bool {
    $q = json_decode((string)($row['quality'] ?? ''), true) ?: [];
    return (int)($q['editorial_render_revision'] ?? 0) === library_editorial_render_revision((string)($q['layout'] ?? '')) && isset($q['errors']) && (int)$q['errors'] === 0;
}

// ---------------------------------------------------------------- sequences

/** [stem, stage] for numbered stages ("seq_girasol_3", "Mariposa fase 2", "3 · crisálida"), else null. */
function library_editorial_stage(string $title): ?array {
    $t = library_fold($title);
    $t = preg_replace('/^(?:sec|seq|secuencia|sequencia|sequence|serie|series|proceso|proces|process)\s+/', '', $t) ?? $t;
    if (preg_match('/^(.+?)\s+(?:fase|step|paso|pas|etapa|stage|phase)?\s*([1-9][0-9]?)$/', $t, $m)) $stem = $m[1];
    elseif (preg_match('/^([1-9][0-9]?)\s+(.+)$/', $t, $m)) { $stem = $m[2]; $m[2] = $m[1]; }
    else return null;
    $stem = trim(preg_replace('/\s+(?:fase|step|paso|pas|etapa|stage|phase)$/', '', $stem) ?? $stem);
    return $stem === '' ? null : [$stem, (int)$m[2]];
}

/** Ordered groups of stages: stem => [rows in order]. Duplicated stage numbers keep the most recent row. */
function library_editorial_sequences(array $rows): array {
    $groups = [];
    foreach ($rows as $r) {
        if (!in_array($r['mime'], ['image/png', 'image/jpeg'], true)) continue;
        $p = json_decode((string)$r['provenance'], true) ?: [];
        $stage = library_editorial_stage((string)($p['display_title'] ?? ''));
        if (!$stage || (($p['category'] ?? '') !== 'sequence' && !in_array('growth', library_concepts_in((string)($p['display_title'] ?? '').' '.implode(' ', (array)($p['tags'] ?? []))), true))) continue;
        [$stem, $n] = $stage;
        $groups[$stem][$n] = $r;
    }
    $out = [];
    foreach ($groups as $stem => $stages) {
        ksort($stages);
        if (count($stages) < 3 || count($stages) > 8 || array_key_first($stages) > 2) continue;
        $out[$stem] = array_values($stages);
    }
    return $out;
}

function library_sequence_info(string $stem, array $rows): array {
    $words = ' '.library_fold($stem).' ';
    foreach (library_sequence_knowledge() as $key => $k) foreach ($k['match'] as $m) if (str_contains($words, ' '.library_fold($m))) return ['key' => $key] + $k;
    // Unknown process: title from the stem, stage texts from the agent's description when available.
    $stages = [];
    foreach ($rows as $i => $r) {
        $p = json_decode((string)$r['provenance'], true) ?: [];
        $d = ($p['semantic']['status'] ?? '') === 'ready' ? trim((string)($p['semantic']['description'] ?? '')) : '';
        $stages[] = ['Etapa '.($i + 1), $d !== '' ? $d : 'Observa qué cambia respecto a la etapa anterior.'];
    }
    return ['key' => 'generic', 'title' => 'La evolución de '.$stem, 'intro' => 'Un proceso contado paso a paso, de principio a fin.', 'stages' => $stages,
        'closing' => ['¿Qué etapa te ha sorprendido más?', 'Cuéntanoslo en comentarios.'], 'source' => ''];
}

// ---------------------------------------------------------------- planning

/** Derived images grouped by original: [source_id => ['cutout' => row|null, 'segments' => [rows]]]. */
function library_derived_rows(PDO $db): array {
    try { $rows = $db->query("SELECT * FROM starter_assets WHERE concept='library-derived' AND status='accepted' AND mime IN ('image/png','image/jpeg') ORDER BY variant, page, id")->fetchAll(PDO::FETCH_ASSOC); }
    catch (PDOException) { return []; }
    $out = [];
    foreach ($rows as $r) {
        if (!is_file(starter_library_path($r))) continue;
        $src = (int)$r['variant'];
        $out[$src] ??= ['cutout' => null, 'segments' => [], 'poster' => null];
        if ($r['role'] === 'cutout') $out[$src]['cutout'] = $r; elseif ($r['role'] === 'segment') $out[$src]['segments'][(int)$r['page']] = $r; elseif ($r['role'] === 'poster') $out[$src]['poster'] = $r;
    }
    foreach ($out as &$d) { ksort($d['segments']); $d['segments'] = array_values($d['segments']); }
    return $out;
}


/**
 * Plans keyed by a stable id. Older resources claim content first, so adding
 * resources never reshuffles existing proposals; each content entry is used once.
 */
/** Visual evolution is a metaphor, not the subject of every editorial. */
function library_sequence_metaphor(string $stem,int $count,int $variant=0):array {
 $key=library_fold($stem);$families=[
 'growth'=>['title'=>'El progreso no siempre se ve','intro'=>'Un pequeño paso repetido puede ayudarte a avanzar sin esperar el momento perfecto.','steps'=>[
 ['Empieza por algo pequeño','Elige una acción que puedas completar hoy, incluso si dispones de poco tiempo.'],
 ['Crea las condiciones','Reserva un momento y elimina una distracción concreta. Facilita repetir la acción.'],
 ['Acepta la incertidumbre','No confundas la falta de resultados inmediatos con la falta de progreso.'],
 ['Revisa lo aprendido','Anota qué funcionó y cambia una sola variable en el siguiente intento.'],
 ['Consolida el cambio','Mantén lo útil y fija un objetivo alcanzable para la próxima semana.']],
 'closing'=>['¿Qué puedes empezar hoy?','Elige un paso pequeño y ponle fecha.']],
 'change'=>['title'=>'Cambiar no es volver a empezar','intro'=>'Una transición puede conservar lo aprendido y abrir nuevas posibilidades.','steps'=>[
 ['Reconoce el punto de partida','Escribe qué quieres conservar y qué necesitas cambiar.'],
 ['Cuestiona una costumbre','Identifica una rutina que ya no te acerca a tu objetivo.'],
 ['Prueba sin comprometerlo todo','Haz un experimento pequeño, reversible y con una fecha de revisión.'],
 ['Ajusta el rumbo','Utiliza lo observado para decidir qué repetir, modificar o abandonar.'],
 ['Integra lo que funciona','Convierte el cambio en una práctica concreta, sin exigir perfección.']],
 'closing'=>['¿Qué etapa estás viviendo?','Comparte una decisión pequeña que te haya ayudado a cambiar.']],
 'learning'=>['title'=>'Aprender es cambiar de estrategia','intro'=>'Una habilidad se construye con práctica deliberada, no solo acumulando información.','steps'=>[
 ['Define una pregunta','Delimita qué quieres entender o ser capaz de hacer.'],
 ['Prueba con un ejemplo','Aplica una idea a una situación real y observa dónde te cuesta.'],
 ['Busca una explicación','Contrasta el error con una fuente fiable o con alguien que tenga experiencia.'],
 ['Vuelve a intentarlo','Cambia la estrategia y compara el resultado con el primer intento.'],
 ['Explica lo aprendido','Resume la idea con tus propias palabras y úsala en otro contexto.']],
 'closing'=>['¿Qué estás aprendiendo ahora?','Guarda esta guía para tu próxima sesión de práctica.']],
 'process'=>['title'=>'Del propósito al resultado','intro'=>'Un proyecto mejora cuando sus decisiones se convierten en pasos comprobables.','steps'=>[
 ['Concreta el objetivo','Describe un resultado observable, no una intención abstracta.'],
 ['Reduce el alcance','Separa lo imprescindible de lo que puede esperar.'],
 ['Construye una primera versión','Prueba una solución pequeña con las condiciones reales.'],
 ['Escucha y corrige','Busca evidencias, comentarios y errores antes de añadir más complejidad.'],
 ['Mide y documenta','Compara el resultado con el objetivo y guarda lo que aprendiste.']],
 'closing'=>['¿Cuál es tu próximo paso?','Define una acción que puedas terminar esta semana.']]];
 $preferred=preg_match('/mariposa|papallona|butterfly|oruga/',$key)?'change':(preg_match('/semilla|girasol|planta|seed|flower/',$key)?'growth':(preg_match('/pastel|cake|cocin/',$key)?'process':'learning'));
 $order=[$preferred];foreach(array_keys($families) as $family){if($family!==$preferred)$order[]=$family;}$name=$order[(($variant%count($order))+count($order))%count($order)];$e=$families[$name];$stages=[];
 // Keep every original stage, with a meaningful independent editorial step.
 if($count<=5){for($i=0;$i<$count;$i++)$stages[]=$e['steps'][(int)round($i*4/max(1,$count-1))];}
 else{$stages=$e['steps'];array_splice($stages,2,0,array_slice([['Busca apoyo','Pide una observación concreta a alguien de confianza.'],['Registra una señal','Compara el avance con tu punto de partida, no con el de otra persona.'],['Haz espacio','Reduce una exigencia secundaria para dedicar atención al cambio.']],0,$count-5));}
 return ['key'=>'metaphor-'.$name,'title'=>$e['title'],'intro'=>$e['intro'],'stages'=>$stages,'closing'=>$e['closing'],'source'=>'','concepts'=>['growth']];
}
function library_editorial_plans(array $rows, array $derived = []): array {
    usort($rows, static fn($a, $b) => (int)$a['id'] <=> (int)$b['id']);
    $plans = []; $used = []; $bank = library_content_bank();
    // Clean cut-outs replace their original in compositions; the original stays in the library.
    $clean = static fn(array $r): array => $derived[(int)$r['id']]['cutout'] ?? $r;
    $groups = array_map(static fn($stages) => array_map($clean, $stages), library_editorial_sequences($rows));
    // One picture with several separable phases becomes its own sequence.
    foreach ($rows as $r) {
        $segments = $derived[(int)$r['id']]['segments'] ?? [];
        if (count($segments) < 3 || count($segments) > 8) continue;
        $p = json_decode((string)$r['provenance'], true) ?: [];
        if (library_editorial_stage((string)($p['display_title'] ?? ''))) continue;
        $groups[library_fold((string)($p['display_title'] ?? 'proceso')) ?: 'proceso'] = $segments;
    }
    foreach ($groups as $stem => $stages) {
        // A new composition revision prevents old literal renders being reused.
        // Add a distinct editorial angle using the same ordered visual assets.
        for($variant=0;$variant<2;$variant++){
            $info=library_sequence_metaphor($stem,count($stages),$variant);
            $key='lib-'.substr(hash('sha256',LIBRARY_EDITORIAL_VERSION.'|sequence-editorial-v2|'.implode('|',array_column($stages,'sha256')).($variant?'|metaphor-'.$variant:'')),0,32);
            $plans[$key]=['kind'=>'carousel','layout'=>'sequence','format'=>'portrait','rows'=>$stages,'sequence'=>$info,'goal'=>'educativo','genre'=>'sequence','title'=>$info['title'],'tags'=>['evolución','cambio','aprendizaje','progreso','carrusel']];
        }
    }
    // Candidates per resource, then round-robin allocation: every resource gets one proposal
    // before any gets a second; each content entry is used once.
    $resources = [];
    foreach ($rows as $r) {
        if (!in_array($r['mime'], ['image/png', 'image/jpeg'], true)) continue;
        $p = json_decode((string)$r['provenance'], true) ?: [];
        if (($p['category'] ?? '') === 'sequence') continue;
        $profile = library_profile($r);
        $concepts = array_keys($profile['concepts']);
        if (!$concepts && !$profile['ideas']) continue;
        $arch = $profile['archetype'];
        if ($arch === 'cutout') $r = $clean($r);
        $cands = [];
        foreach ($bank as $e) {
            $fit = $e['fit'] ?? null;
            if ($fit !== null && !in_array($arch, $fit, true)) continue;
            if ($fit === null && $arch === 'sign') continue; // signs need content written for a sign
            if ($e['genre'] === 'dilemma' && $arch === 'surface') continue;
            $overlap = array_intersect($e['concepts'], $concepts);
            if (!$overlap) continue;
            $score = count($overlap) * 10 + (in_array($e['concepts'][0], $concepts, true) ? 6 : 0) + ($fit === null ? 0 : ($fit[0] === $arch ? 8 : -4)) + crc32($e['id'].$r['sha256']) % 5;
            $cands[] = [$score, $e];
        }
        foreach ($profile['ideas'] as $i => $idea) {
            if ($arch === 'sign' && !in_array($idea['genre'], ['question', 'greeting'], true)) continue;
            $cands[] = [9 - $i, ['id' => 'idea-'.substr($r['sha256'], 0, 16).'-'.$i, 'genre' => $idea['genre'] === 'tip' ? 'reflection' : $idea['genre'], 'goal' => $idea['genre'] === 'greeting' ? 'branding' : 'entretenimiento',
                'kicker' => ['question' => 'Pregunta del día', 'dilemma' => 'Tú eliges', 'greeting' => 'Para ti', 'reflection' => 'Para pensar', 'challenge' => 'Reto de la semana'][$idea['genre']] ?? 'Para ti',
                'title' => $idea['title'], 'body' => $idea['body'], 'agent_idea' => true, 'concepts' => $concepts]];
        }
        usort($cands, static fn($a, $b) => $b[0] <=> $a[0]);
        if ($cands) $resources[] = ['row' => $r, 'arch' => $arch, 'concepts' => $concepts, 'cands' => $cands, 'genres' => [], 'taken' => 0];
    }
    // Neutral videos become reels/stories with animated text; the derived poster frame drives layout and contrast.
    foreach ($rows as $r) {
        if ($r['mime'] !== 'video/mp4' || !($poster = $derived[(int)$r['id']]['poster'] ?? null)) continue;
        $profile = library_profile($r); $concepts = array_keys($profile['concepts']); $cands = [];
        foreach ($bank as $e) {
            if (!in_array($e['genre'], ['quote', 'fact', 'question', 'reflection', 'greeting', 'challenge'], true) || (($e['fit'] ?? null) !== null && !in_array('photo', $e['fit'], true))) continue;
            $overlap = array_intersect($e['concepts'], $concepts);
            // A neutral video (no recognisable theme) still carries a reflection, a question or a quote.
            if (!$overlap && !in_array($e['genre'], ['quote', 'reflection', 'question'], true)) continue;
            $cands[] = [count($overlap) * 10 + crc32($e['id'].$r['sha256']) % 5, $e];
        }
        foreach ($profile['ideas'] as $i => $idea) $cands[] = [9 - $i, ['id' => 'idea-'.substr($r['sha256'], 0, 16).'-'.$i, 'genre' => $idea['genre'] === 'tip' ? 'reflection' : $idea['genre'], 'goal' => 'entretenimiento',
            'kicker' => ['question' => 'Pregunta del día', 'greeting' => 'Para ti', 'reflection' => 'Para pensar', 'challenge' => 'Reto de la semana'][$idea['genre']] ?? 'Para ti', 'title' => $idea['title'], 'body' => $idea['body'], 'agent_idea' => true, 'concepts' => $concepts]];
        usort($cands, static fn($a, $b) => $b[0] <=> $a[0]);
        if ($cands) $resources[] = ['row' => $poster, 'video' => $r, 'arch' => 'video', 'concepts' => $concepts, 'cands' => $cands, 'genres' => [], 'taken' => 0];
    }
    $n = 0;
    for ($round = 0; $round < LIBRARY_EDITORIAL_PER_RESOURCE; $round++) {
        foreach ($resources as &$res) {
            foreach ($res['cands'] as [, $e]) {
                if (isset($used[$e['id']]) || isset($res['genres'][$e['genre']]) || !library_editorial_copy_admissible($e, $res['video'] ?? $res['row'])) continue;
                $used[$e['id']] = true; $res['genres'][$e['genre']] = true; $res['taken']++; $n++;
                $r = $res['row']; $arch = $res['arch'];
                $kind = $arch === 'video' ? 'reel' : ($e['genre'] === 'quiz' ? 'carousel' : (in_array($arch, ['sign', 'surface'], true) ? 'post' : (($n + (int)$r['id']) % 2 ? 'story' : 'post')));
                $key = 'lib-'.substr(hash('sha256', LIBRARY_EDITORIAL_VERSION.'|'.$kind.'|'.$e['id'].'|'.($res['video']['sha256'] ?? $r['sha256'])), 0, 32);
                $plans[$key] = ['kind' => $kind, 'layout' => $arch, 'format' => in_array($kind, ['story', 'reel'], true) ? 'story' : 'portrait', 'rows' => [$r], 'entry' => $e, 'video' => $res['video'] ?? null, 'genre' => $e['genre'], 'goal' => $e['goal'] ?? 'entretenimiento',
                    'title' => $e['title'], 'tags' => array_values(array_unique(array_merge(array_map(static fn($c) => library_concept_labels()[$c] ?? $c, array_values(array_intersect($e['concepts'] ?? [], $res['concepts']))), [$e['genre'] === 'quiz' ? 'trivial' : $e['genre']])))];
                break;
            }
        }
        unset($res);
    }
    return $plans;
}

/** Social caption for a plan: complete, attributed and without internal names. */
function library_editorial_caption(array $p): string {
    if (($p['layout'] ?? '') === 'sequence') {
        $s = $p['sequence'];
        $lines = [$s['title'], $s['intro'], ''];
        foreach ($s['stages'] as $i => $st) if ($i < count($p['rows'])) $lines[] = ($i + 1).'. '.$st[0].': '.$st[1];
        $lines[] = ''; $lines[] = $s['closing'][0].' '.$s['closing'][1];
        if (!empty($s['source'])) $lines[] = 'Fuente: '.$s['source'];
        return trim(implode("\n", $lines));
    }
    $e = $p['entry'];
    $parts = [$e['title']];
    if (!empty($e['body'])) $parts[] = $e['body'];
    if (!empty($e['points'])) $parts[] = implode("\n", array_map(static fn($x, $i) => ($i + 1).'. '.$x, $e['points'], array_keys($e['points'])));
    if ($e['genre'] === 'quiz') { $parts[] = implode("\n", array_map(static fn($o, $i) => chr(65 + $i).') '.$o, $e['options'], array_keys($e['options']))); $parts[] = 'Desliza para ver la respuesta.'; }
    if ($e['genre'] === 'dilemma' && !empty($e['options'])) $parts[] = implode(' o ', $e['options']).': ¿con cuál te quedas?';
    if (!empty($e['credit'])) $parts[] = '— '.$e['credit'];
    if (!empty($e['source'])) $parts[] = 'Fuente: '.$e['source'];
    if (!empty($e['cta'])) $parts[] = $e['cta'];
    return trim(implode("\n\n", $parts));
}

function library_editorial_catalogue(PDO $db): array {
    $out = [];
    foreach (library_editorial_plans(reusable_background_rows($db), library_derived_rows($db)) as $key => $p) {
        $e = $p['entry'] ?? [];
        $out[$key] = ['kind' => $p['kind'], 'platform' => 'instagram', 'title' => $p['title'], 'headline' => $p['title'], 'body' => library_editorial_caption($p), 'cta' => (string)($e['cta'] ?? ''),
            'goal' => $p['goal'], 'style' => match ($p['layout']) { 'sign' => 'mockup', 'cutout', 'sequence' => 'illustration', default => 'photo' }, 'piece' => $p['kind'] === 'carousel' ? 'educational' : 'post',
            'format' => in_array($p['kind'], ['story', 'reel'], true) ? 'story' : ($p['kind'] === 'carousel' ? 'carousel' : 'portrait'), 'colors' => ['#29251f', '#b98b37', '#faf6ed'], 'tags' => $p['tags'],
            'points' => $p['layout'] === 'sequence' ? array_map(static fn($s) => $s[0], array_slice($p['sequence']['stages'], 0, count($p['rows']))) : ($e['points'] ?? []),
            'language' => $e['lang'] ?? 'es', 'genre' => $p['genre'], 'agent_idea' => !empty($e['agent_idea'])];
    }
    return $out;
}

// ---------------------------------------------------------------- layout primitives

function library_visual_of(array $r): array {
    $p = json_decode((string)$r['provenance'], true) ?: [];
    $v = is_array($p['visual'] ?? null) ? $p['visual'] : [];
    if (!isset($v['width'])) { $v['width'] = (int)($r['width'] ?? 1080) ?: 1080; $v['height'] = (int)($r['height'] ?? 1350) ?: 1350; }
    return $v;
}

/** Placement of an image covering the canvas, and the function mapping image fractions to canvas points. */
function library_cover(array $v, float $W, float $H, float $fx, float $fy): array {
    $sc = max($W / $v['width'], $H / $v['height']); $dw = $v['width'] * $sc; $dh = $v['height'] * $sc;
    $dx = ($W - $dw) * $fx; $dy = ($H - $dh) * $fy;
    return ['map' => static fn(float $x, float $y): array => [$dx + $x * $dw, $dy + $y * $dh], 'dw' => $dw, 'dh' => $dh];
}

/**
 * Place a (transparent) image so that its visible content fills a box, never
 * upscaling more than 2×. Returns [layer, map] where map converts image fractions.
 */
function library_fit_content(array $r, array $v, string $name, float $bx, float $by, float $bw, float $bh, string $valign = 'bottom'): array {
    $c = $v['content_box'] ?? ['x' => 0, 'y' => 0, 'w' => 1, 'h' => 1];
    $iw = (float)$v['width']; $ih = (float)$v['height'];
    $s = min($bw / max(1, $c['w'] * $iw), $bh / max(1, $c['h'] * $ih), 2.0);
    $lw = $iw * $s; $lh = $ih * $s;
    $cx = $bx + ($bw - $c['w'] * $lw) / 2 - $c['x'] * $lw;
    $cy = ($valign === 'bottom' ? $by + $bh - $c['h'] * $lh : ($valign === 'center' ? $by + ($bh - $c['h'] * $lh) / 2 : $by)) - $c['y'] * $lh;
    $layer = ['type' => 'image', 'name' => $name, 'resource' => (int)$r['id'], 'x' => round($cx, 1), 'y' => round($cy, 1), 'w' => round($lw, 1), 'h' => round($lh, 1), 'fit' => 'contain'];
    return [$layer, static fn(float $x, float $y): array => [$cx + $x * $lw, $cy + $y * $lh], ['x' => $cx + $c['x'] * $lw, 'y' => $cy + $c['y'] * $lh, 'w' => $c['w'] * $lw, 'h' => $c['h'] * $lh]];
}

/** Most saturated colour of the palette, adjusted to read on $bg. */
function library_accent(array $v, string $bg, string $fallback): string {
    $best = null; $sat = -1;
    foreach ($v['palette'] ?? [] as $p) { [$r, $g, $b] = library_hex_rgb($p['hex']); $s = max($r, $g, $b) - min($r, $g, $b); if ($s > $sat && $p['share'] > 0.03) { $sat = $s; $best = $p['hex']; } }
    if (!$best || $sat < 50) return $fallback;
    $dark = cd_lum($bg) < 0.3;
    $c = $best;
    for ($i = 0; $i < 8 && cd_contrast($c, $bg) < 4.6; $i++) $c = cd_mix($c, $dark ? '#ffffff' : '#000000', 0.22);
    return cd_contrast($c, $bg) >= 4.5 ? $c : $fallback;
}

/** Soft, slightly tinted base colour for illustrated (cut-out) layouts. */
function library_soft_base(array $v, int $salt): string {
    $tones = ['#f4efe4', '#e9f0e6', '#eef0f6', '#f6ebe3', '#f3f0e1'];
    $base = $tones[$salt % count($tones)];
    foreach ($v['palette'] ?? [] as $p) { [$r, $g, $b] = library_hex_rgb($p['hex']); if (max($r, $g, $b) - min($r, $g, $b) > 60) return cd_mix($base, $p['hex'], 0.12); }
    return $base;
}

/**
 * Vertical stack of editorial texts inside [x, top..bottom], anchored top, bottom or center.
 * Items: [name, text, font, weight, min, max, extra]. Headline sizes first; the body never
 * competes with it (hierarchy ≥ 1.3×).
 */
function library_stack(array $items, float $x, float $w, float $top, float $bottom, string $anchor, string $ink, string $align = 'left'): array {
    $items = array_values(array_filter($items, static fn($i) => trim((string)$i[1]) !== ''));
    $gap = ['kicker' => 20, 'headline' => 28, 'body' => 24, 'points' => 24, 'meta' => 18, 'cta' => 18, 'options' => 24];
    for ($shrink = 1.0; $shrink > 0.5; $shrink -= 0.1) {
        $layers = []; $headline = null;
        foreach ($items as [$name, $text, $font, $weight, $min, $max, $extra]) {
            $base = preg_replace('/-.*/', '', $name);
            $mx = (int)max($min, round($max * $shrink));
            if ($headline !== null && in_array($base, ['body', 'points', 'options'], true)) $mx = (int)max($min, min($mx, floor($headline / 1.3)));
            $box = ['headline' => 0.42, 'body' => 0.36, 'points' => 0.5, 'options' => 0.3][$base] ?? 0.12;
            // Fit 4 % narrower: renders at other scales must not wrap differently.
            $layer = cd_fit(cd_text($name, $text, $x, 0, $w * 0.96, max(40, ($bottom - $top) * $box), $font, $weight, $extra['color'] ?? $ink, ['align' => $align] + $extra), $min, $mx);
            $layer['w'] = $w; $layer['x'] = $x;
            $layer['h'] = (float)ceil(DesignRenderer::textBlock($layer)['height']) + 4;
            if ($base === 'headline') $headline = $layer['size'];
            $layers[] = $layer;
        }
        $total = 0.0;
        foreach ($layers as $i => $l) $total += $l['h'] + ($i ? $gap[preg_replace('/-.*/', '', $l['name'])] ?? 20 : 0);
        if ($total <= $bottom - $top) break;
    }
    $y = $anchor === 'bottom' ? $bottom - $total : ($anchor === 'center' ? $top + ($bottom - $top - $total) / 2 : $top);
    foreach ($layers as $i => &$l) { if ($i) $y += $gap[preg_replace('/-.*/', '', $l['name'])] ?? 20; $l['y'] = round($y, 1); $y += $l['h']; }
    unset($l);
    return $layers;
}

/** Content items for an entry (kicker, headline, body/points, meta, cta) with sizes for the format. */
function library_items(array $e, string $format, string $ink, string $accent, string $headlineFont = 'editorial'): array {
    $story = $format === 'story';
    $items = [['kicker', mb_strtoupper((string)($e['kicker'] ?? '')), 'grotesk', 600, 24, 28, ['letterSpacing' => 2, 'color' => $accent]]];
    $items[] = ['headline', (string)$e['title'], $headlineFont, 800, 40, $story ? 92 : 80, ['lineHeight' => 1.08]];
    if (!empty($e['points'])) $items[] = ['points', implode("\n", array_map(static fn($p, $i) => ($i + 1).'  '.$p, $e['points'], array_keys($e['points']))), 'modern', 400, 26, 38, ['lineHeight' => 1.35]];
    elseif (($e['genre'] ?? '') === 'quote') $items[] = ['body', (string)$e['body'], $headlineFont, 400, 28, $story ? 50 : 44, ['italic' => true, 'lineHeight' => 1.3]];
    elseif (!empty($e['body'])) $items[] = ['body', (string)$e['body'], 'modern', 400, 26, $story ? 42 : 38, ['lineHeight' => 1.3]];
    if (!empty($e['credit'])) $items[] = ['meta', '— '.$e['credit'], 'modern', 600, 22, 26, ['lineHeight' => 1.25]];
    elseif (!empty($e['source'])) $items[] = ['meta', 'Fuente: '.$e['source'], 'modern', 400, 22, 24, ['lineHeight' => 1.25]];
    if (!empty($e['cta'])) $items[] = ['cta', '→ '.$e['cta'], 'modern', 800, 24, 30, ['color' => $accent]];
    return $items;
}

/** Choose top or bottom for text from the pixels, the agent's text_space and the entry. */
function library_text_side(array $v, array $semantic): string {
    $space = $semantic['text_space'] ?? [];
    $calm = ['top' => 0, 'bottom' => 0];
    foreach ($v['text_zones'] ?? [] as $z) if (isset($calm[$z['name']])) $calm[$z['name']] = (float)$z['calm'];
    if (in_array('top', $space, true)) $calm['top'] += 15;
    if (in_array('bottom', $space, true)) $calm['bottom'] += 15;
    return $calm['top'] > $calm['bottom'] + 8 ? 'top' : 'bottom';
}

// ---------------------------------------------------------------- page builders

/** Keep the long editorial copy in the social caption instead of shrinking it into a poster.
 * Preserve quotations, factual explanations and multi-page teaching content in full. */
function library_photo_overlay_entry(array $e): array {
    $body = trim((string)($e['body'] ?? ''));
    if (mb_strlen($body) <= 150 || !in_array($e['genre'] ?? '', ['question','reflection','greeting','challenge'], true)) return $e;
    $sentences = preg_split('/(?<=[.!?])\s+/u', $body, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $first = $sentences[0] ?? '';
    $e['body'] = mb_strlen($first) <= 150 ? $first : '';
    return $e;
}

/** Full-bleed photograph, gradient scrim on the calm side, text over it. */
function library_page_photo(array $r, array $e, array $f, int $salt, float $strength = 0.0, array $extraItems = []): array {
    $v = library_visual_of($r); $p = json_decode((string)$r['provenance'], true) ?: [];
    $side = library_text_side($v, (array)($p['semantic'] ?? []));
    $W = $f['W']; $H = $f['H']; $m = $f['m'];
    $zone = null; foreach ($v['text_zones'] ?? [] as $z) if ($z['name'] === $side) $zone = $z;
    $zl = (int)($zone['luminance'] ?? 90); $calm = (float)($zone['calm'] ?? 40);
    // Light and calm areas keep dark ink over a light veil; everything else a dark grad filter.
    $light = $zl > 175 && $calm > 55 && $strength < 0.1;
    $darkest = !empty($v['palette']) ? array_reduce($v['palette'], static fn($c, $p) => $c === null || cd_lum($p['hex']) < cd_lum($c) ? $p['hex'] : $c) : '#111111';
    $veil = $light ? cd_mix('#fbf8f2', $v['palette'][0]['hex'] ?? '#ffffff', 0.08) : cd_mix('#0c0b0a', $darkest, 0.25);
    $ink = $light ? '#1d1a16' : '#fffaf0';
    $accent = library_accent($v, $light ? '#fbf8f2' : '#151311', $light ? '#6b4a12' : '#f3d28c');
    $layers = [['type' => 'image', 'name' => 'image:background', 'resource' => (int)$r['id'], 'x' => 0, 'y' => 0, 'w' => $W, 'h' => $H, 'fit' => 'cover', 'focusX' => 0.5, 'focusY' => $side === 'bottom' ? 0.62 : 0.38]];
    $align = $salt % 3 === 0 ? 'center' : 'left';
    $items = array_merge(library_items(library_photo_overlay_entry($e), $f['format'], $ink, $accent), $extraItems);
    // Text first (at most ~half the frame), then a grad filter that is fully dense under it.
    $limit = $H * (0.5 + min(0.12, $strength));
    $area = $side === 'bottom' ? [max($f['top'], $f['bottom'] - $limit), $f['bottom'] - 10] : [$f['top'], min($f['bottom'], $f['top'] + $limit)];
    $text = library_stack($items, $m, $W - 2 * $m, $area[0], $area[1], $side === 'bottom' ? 'bottom' : 'top', $ink, $align);
    $blockTop = min(array_column($text, 'y')); $blockBottom = max(array_map(static fn($t) => $t['y'] + $t['h'], $text));
    $opacity = min(0.96, ($light ? 0.8 : 0.84) + $strength);
    $feather = $H * 0.2;
    if ($side === 'bottom') {
        $solidTop = max(0, $blockTop - 40);
        $layers[] = cd_rect('degradado', 0, max(0, $solidTop - $feather), $W, $feather, $veil, ['fade' => 'down', 'opacity' => $opacity]);
        $layers[] = cd_rect('velo', 0, $solidTop, $W, $H - $solidTop, $veil, ['opacity' => $opacity]);
    } else {
        $solidBottom = min($H, $blockBottom + 40);
        $layers[] = cd_rect('velo', 0, 0, $W, $solidBottom, $veil, ['opacity' => $opacity]);
        $layers[] = cd_rect('degradado', 0, $solidBottom, $W, $feather, $veil, ['fade' => 'up', 'opacity' => $opacity]);
    }
    if ($strength >= 0.1) foreach ($text as &$t) $t['shadow'] = !$light; unset($t);
    return ['background' => $veil, 'layers' => array_merge($layers, $text)];
}

/** Text written inside a detected blank surface (page, letter, wall), no scrim. */
function library_page_surface(array $r, array $e, array $f, int $salt, array $extraItems = []): ?array {
    $v = library_visual_of($r); $W = $f['W']; $H = $f['H'];
    $panel = $v['panel'] ?? null;
    if (!$panel) {
        foreach ($v['text_zones'] ?? [] as $z) if (in_array($z['name'], ['top', 'bottom'], true)) { $panel = ['x' => 0.06, 'y' => $z['name'] === 'top' ? 0.05 : 0.5, 'w' => 0.88, 'h' => 0.45, 'luminance' => $z['luminance']]; break; }
        if (!$panel) return null;
    }
    $fy = min(1, max(0, $panel['y'] + $panel['h'] / 2 > 0.5 ? 0.6 : 0.4));
    $cover = library_cover($v, $W, $H, 0.5, $fy);
    [$x0, $y0] = $cover['map']((float)$panel['x'], (float)$panel['y']); [$x1, $y1] = $cover['map']((float)($panel['x'] + $panel['w']), (float)($panel['y'] + $panel['h']));
    $x0 = max($x0, 40); $x1 = min($x1, $W - 40); $y0 = max($y0, DQ_SAFE[$f['format']][0] + 10); $y1 = min($y1, DQ_SAFE[$f['format']][1] - 10);
    $pw = $x1 - $x0; $ph = $y1 - $y0;
    if ($pw < 420 || $ph < 300) return null;
    $padX = $pw * 0.09; $padY = $ph * 0.08;
    $dark = ($panel['luminance'] ?? 200) < 120;
    $ink = $dark ? '#fbf6ea' : '#221d17';
    $accent = library_accent($v, $dark ? '#1a1816' : '#f7f3ea', $dark ? '#f0cf86' : '#7a4f10');
    $items = array_merge(library_items($e, $f['format'], $ink, $accent, ($e['genre'] ?? '') === 'quote' ? 'classic' : 'editorial'), $extraItems);
    $text = library_stack($items, $x0 + $padX, $pw - 2 * $padX, $y0 + $padY, $y1 - $padY, 'center', $ink, 'center');
    return ['background' => $dark ? '#1a1816' : '#f7f3ea', 'layers' => array_merge([['type' => 'image', 'name' => 'image:background', 'resource' => (int)$r['id'], 'x' => 0, 'y' => 0, 'w' => $W, 'h' => $H, 'fit' => 'cover', 'focusX' => 0.5, 'focusY' => $fy]], $text)];
}

/** Person or hand holding a blank sign: the message goes on the sign. */
function library_page_sign(array $r, array $e, array $f, int $salt): ?array {
    $v = library_visual_of($r); $panel = $v['panel'] ?? null;
    if (!$panel) return null;
    $W = $f['W']; $H = $f['H'];
    $base = library_soft_base($v, $salt);
    $layers = [cd_rect('fondo', 0, 0, $W, $H, $base), cd_circle('acento', $W * ($salt % 2 ? 0.58 : 0.12), $H * 0.18, $W * 0.78, cd_mix($base, '#c9a25a', 0.35), ['opacity' => 0.45])];
    [$img, $map] = library_fit_content($r, $v, 'image:sign', 40, 60, $W - 80, $H - 60, 'bottom');
    $layers[] = $img;
    [$x0, $y0] = $map((float)$panel['x'], (float)$panel['y']); [$x1, $y1] = $map((float)($panel['x'] + $panel['w']), (float)($panel['y'] + $panel['h']));
    $pw = $x1 - $x0; $ph = $y1 - $y0;
    if ($pw < 360 || $ph < 200) return null;
    $ink = ($panel['luminance'] ?? 220) < 120 ? '#ffffff' : '#1b1814';
    $text = library_stack([['headline', (string)$e['title'], 'impact', 800, 40, 110, ['lineHeight' => 1.02]], ['body', (string)($e['body'] ?? ''), 'rounded', 600, 24, 40, ['lineHeight' => 1.2]]],
        $x0 + $pw * 0.08, $pw * 0.84, $y0 + $ph * 0.1, $y1 - $ph * 0.1, 'center', $ink, 'center');
    return ['background' => $base, 'layers' => array_merge($layers, $text)];
}

/** Transparent cut-out on a soft base with a ground shadow, text on the free side. */
function library_page_cutout(array $r, array $e, array $f, int $salt): array {
    $v = library_visual_of($r); $W = $f['W']; $H = $f['H']; $m = $f['m'];
    // Cutouts are large editorial subjects, not thumbnail photos on a universal beige card.
    $dark = $salt % 3 === 0;
    $base = $dark ? cd_mix('#151c23', $v['palette'][0]['hex'] ?? '#151c23', 0.12) : library_soft_base($v, $salt);
    $ink = $dark ? '#fffaf2' : '#1f1b16'; $accent = library_accent($v, $base, $dark ? '#f3d28c' : '#6b4a12');
    $imgTop = $H * 0.38;
    [$img, , $box] = library_fit_content($r, $v, 'image:subject', $m, $imgTop, $W - 2 * $m, $f['bottom'] - $imgTop - 20, 'bottom');
    $layers = [cd_rect('fondo', 0, 0, $W, $H, $base), cd_circle('acento', $W / 2 - $W * 0.42, $box['y'] + $box['h'] / 2 - $W * 0.42, $W * 0.84, cd_mix($base, $accent, 0.16), ['opacity' => 0.8]),
        library_ellipse('sombra', $box['x'] + $box['w'] * 0.15, $box['y'] + $box['h'] - 18, $box['w'] * 0.7, 36, 0.12), $img];
    $text = library_stack(library_items($e, $f['format'], $ink, $accent), $m, $W - 2 * $m, $f['top'], $imgTop - 30, 'top', $ink, 'left');
    return ['background' => $base, 'layers' => array_merge($layers, $text)];
}

/** Soft elliptical ground shadow under a cut-out. */
function library_ellipse(string $name, float $x, float $y, float $w, float $h, float $opacity): array {
    return array_merge(cd_circle($name, $x, $y, $w, '#000000', ['opacity' => $opacity]), ['h' => $h]);
}

/** Two options as pill buttons below the copy (dilemmas). */
function library_options_row(array $options, float $x, float $w, float $y, string $ink, string $fill): array {
    $gap = 28; $bw = ($w - $gap) / 2; $out = [];
    foreach (array_slice($options, 0, 2) as $i => $o) {
        $bx = $x + $i * ($bw + $gap);
        $out[] = cd_rect('opcion-fondo-'.($i + 1), $bx, $y, $bw, 96, $fill, ['radius' => 48, 'opacity' => 0.94]);
        $out[] = cd_fit(cd_text('opcion-'.($i + 1), $o, $bx + 20, $y + 22, $bw - 40, 54, 'grotesk', 800, $ink, ['align' => 'center']), 24, 40);
    }
    return $out;
}

/** Build every page of a plan (one variant), without quality decisions. */
function library_editorial_pages(array $p, float $strength = 0.0, bool $fallback = false): array {
    $f = cd_frame($p['format']); $r = $p['rows'][0]; $salt = (int)$r['id'];
    if ($p['layout'] === 'sequence') return library_sequence_pages($p, $f);
    $e = $p['entry']; $layout = $fallback ? 'photo' : $p['layout'];
    $page = match ($layout) {
        'sign' => library_page_sign($r, $e, $f, $salt),
        'surface' => library_page_surface($r, $e, $f, $salt),
        'cutout' => library_page_cutout($r, $e, $f, $salt),
        default => null,
    };
    if (($e['genre'] ?? '') === 'dilemma' && !empty($e['options']) && $page === null) {
        $v = library_visual_of($r);
        $page = library_page_photo($r, ['body' => ''] + $e, $f, $salt, $strength);
        $last = end($page['layers']); $y = $last['y'] + $last['h'] + 36;
        $ink = $last['color'];
        if ($y + 110 > $f['bottom']) { foreach ($page['layers'] as &$l) if ($l['type'] === 'text') $l['y'] -= ($y + 110 - $f['bottom']); unset($l); $y = $f['bottom'] - 110; }
        $light = cd_lum($ink) < 0.3;
        $page['layers'] = array_merge($page['layers'], library_options_row($e['options'], $f['m'], $f['W'] - 2 * $f['m'], $y, $light ? '#fffaf0' : '#1d1a16', $light ? '#1d1a16' : '#fffaf0'));
    }
    $page ??= $layout === 'cutout' ? library_page_cutout($r, $e, $f, $salt) : library_page_photo($r, $e, $f, $salt, $strength);
    $pages = [$page];
    if (($e['genre'] ?? '') === 'quiz') {
        $opts = implode("\n", array_map(static fn($o, $i) => chr(65 + $i).'   '.$o, $e['options'], array_keys($e['options'])));
        $question = ['kicker' => $e['kicker'], 'title' => $e['title'], 'genre' => 'quiz', 'cta' => 'Desliza para ver la respuesta'];
        $answer = ['kicker' => 'Respuesta', 'title' => $e['answer'], 'body' => $e['explanation'] ?? '', 'source' => $e['source'] ?? '', 'genre' => 'answer'];
        $optionItems = [['options', $opts, 'grotesk', 600, 26, 40, ['lineHeight' => 1.6]]];
        $surface = $layout === 'surface' ? [library_page_surface($r, $question, $f, $salt, $optionItems), library_page_surface($r, $answer, $f, $salt + 1)] : [null, null];
        $pages = $surface[0] && $surface[1] ? $surface : [library_page_photo($r, $question, $f, $salt, $strength, $optionItems), library_page_photo($r, $answer, $f, $salt + 1, max(0.08, $strength))];
    }
    return $pages;
}

/** One editorial page per available ordered visual stage; the first also carries the hook.
 * The introduction and closing CTA are preserved in library_editorial_caption().
 * Do not fabricate extra visual phases or recycle an earlier/later stage as a cover. */
function library_sequence_pages(array $p, array $f): array {
    $s = $p['sequence']; $rows = array_values($p['rows']); $n = count($rows); $W = $f['W']; $H = $f['H']; $m = $f['m'];
    $ids = array_map('intval', array_column($rows, 'id'));
    if ($n < 3 || $n > 8 || count($s['stages'] ?? []) !== $n || count($ids) !== $n || count(array_unique($ids)) !== $n || min($ids) <= 0) {
        throw new InvalidArgumentException('La secuencia visual requiere una imagen distinta por etapa editorial.');
    }
    $vLast = library_visual_of($rows[$n - 1]);
    $base = library_soft_base($vLast, crc32($s['title'])); $ink = '#1e1a15';
    $accent = library_accent($vLast, $base, '#4d6b2a');
    $pages = [];
    $progress = static function (int $i) use ($n, $m, $W, $f, $accent, $base): array {
        $out = []; $w = ($W - 2 * $m - ($n - 1) * 12) / $n;
        for ($k = 0; $k < $n; $k++) $out[] = cd_rect('progreso-'.($k + 1), $m + $k * ($w + 12), $f['bottom'] - 14, $w, 10, $k <= $i ? $accent : cd_mix($base, '#000000', 0.12), ['radius' => 5]);
        return $out;
    };
    foreach ($rows as $i => $r) {
        $v = library_visual_of($r);
        [$stageTitle, $stageText] = $s['stages'][$i];
        $headline = $i === 0 ? $s['title'] : $stageTitle;
        $layers = [cd_rect('fondo', 0, 0, $W, $H, $base),
            cd_circle('acento', $W * (0.16 + 0.05 * ($i % 3)), $H * 0.2, $W * 0.68, cd_mix($base, $accent, 0.12), ['opacity' => 0.7])];
        $head = library_stack([['kicker', 'ETAPA '.($i + 1).' DE '.$n, 'grotesk', 600, 24, 28, ['letterSpacing' => 2, 'color' => $accent]], ['headline', $headline, 'editorial', 800, 44, 76, ['lineHeight' => 1.05]]], $m, $W - 2 * $m, $f['top'], $f['top'] + 210, 'top', $ink);
        $bodyTop = $f['bottom'] - 270;
        $body = library_stack([['body', $stageText, 'modern', 400, 30, 40, ['lineHeight' => 1.3]]], $m, $W - 2 * $m, $bodyTop, $f['bottom'] - 40, 'bottom', $ink);
        $imgTop = end($head)['y'] + end($head)['h'] + 30; $imgBottom = $body[0]['y'] - 30;
        [$img, , $box] = library_fit_content($r, $v, 'image:etapa-'.($i + 1), $m, $imgTop, $W - 2 * $m, $imgBottom - $imgTop, 'center');
        $layers[] = library_ellipse('sombra', $box['x'] + $box['w'] * 0.18, $box['y'] + $box['h'] - 14, $box['w'] * 0.64, 28, 0.1);
        $layers[] = $img;
        $pages[] = ['background' => $base, 'layers' => array_merge($layers, $head, $body, $progress($i))];
    }
    return $pages;
}

/**
 * Compose and review a plan. Tries the primary layout, then stronger contrast,
 * then the photographic fallback. Returns [document, quality] or null.
 */
function library_editorial_compose(array $p, callable $resolve): ?array {
    // Video frames change over time: start with a firmer veil behind the text.
    $attempts = match ($p['layout']) { 'sequence' => [[0.0, false]], 'video' => [[0.12, false], [0.22, false]], default => [[0.0, false], [0.12, false], [0.0, true], [0.14, true]] };
    $best = null;
    foreach ($attempts as [$strength, $fallback]) {
        try { $doc = studio_document(['format' => $p['format'], 'pages' => library_editorial_pages($p, $strength, $fallback)]); }
        catch (InvalidArgumentException $e) { error_log('Library compose '.$p['title'].': '.$e->getMessage()); continue; }
        $q = design_quality($doc, $resolve);
        if ($q['errors'] === 0 && $q['warnings'] <= 1) return [$doc, $q];
        if ($q['errors'] === 0 && ($best === null || $q['warnings'] < $best[1]['warnings'])) $best = [$doc, $q];
    }
    return $best && $best[1]['warnings'] <= 3 ? $best : null;
}

/** Backwards-compatible single-document builder (used by tests and the editor). */
function library_editorial_document(array $p, ?string $format = null): array {
    if ($format !== null) $p['format'] = $format;
    return studio_document(['format' => $p['format'] ?? 'portrait', 'pages' => library_editorial_pages($p)]);
}

/** Shared composition contract for preview and delivery: the same plan recomposed for the destination network, quality-gated. */
function library_editorial_destination(PDO $db, string $id, string $network): array {
    require_once __DIR__.'/NetworkProfiles.php';
    $p = library_editorial_plans(reusable_background_rows($db), library_derived_rows($db))[$id] ?? throw new InvalidArgumentException('Propuesta no disponible');
    $target = studio_proposal_format($p['kind'], $network, $p['format'] ?? 'portrait');
    // Proposal formats map onto canvas sizes: carousels are 4:5 pages, vertical carousels 9:16.
    $canvas = ['carousel' => 'portrait', 'vertical_carousel' => 'story'][$target] ?? $target;
    $resolve = starter_library_resolver($db);
    $out = library_editorial_compose(['format' => $canvas] + $p, $resolve);
    // Unreadable at the destination size: keep the approved composition (same pages, same layers) rather than fail.
    $out ??= ($canvas !== ($p['format'] ?? 'portrait') ? library_editorial_compose($p, $resolve) : null);
    if (!$out) throw new RuntimeException('La composición de destino requiere revisión.');
    return $out[0];
}

/**
 * Render pending plans and retire proposals that are no longer planned
 * (originals and client drafts are never touched). Returns rendered count.
 */
function library_editorial_refresh(PDO $db, int $limit = 6): int {
    if (!$db->query("SELECT GET_LOCK('studio_library_editorial',0)")->fetchColumn()) return 0;
    try {
        $plans = library_editorial_plans(reusable_background_rows($db), library_derived_rows($db));
        // Retire deficient or superseded compositions from the active catalogue (files are kept).
        $active = $db->query("SELECT DISTINCT concept FROM starter_assets WHERE concept LIKE 'lib-%' AND role IN ('composite','video') AND status='accepted'")->fetchAll(PDO::FETCH_COLUMN);
        $stale = array_values(array_diff($active, array_keys($plans)));
        if ($stale) {
            $q = $db->prepare("UPDATE starter_assets SET status='retired' WHERE concept=? AND role IN ('composite','video','shot') AND status='accepted'");
            foreach ($stale as $c) $q->execute([$c]);
            library_agent_log($db, 0, 'retire', 'catalogue', 'done', count($stale).' composiciones antiguas retiradas del catálogo activo; originales y borradores intactos.');
        }
        $done = 0; $q = $db->prepare("SELECT quality FROM starter_assets WHERE concept=? AND role IN ('composite','video') AND status='accepted'");
        $failed = $db->prepare("SELECT COUNT(*) FROM library_agent_activity WHERE action='compose' AND target=? AND status='failed' AND created_at>UTC_TIMESTAMP()-INTERVAL 1 DAY");
        $resolve = starter_library_resolver($db);
        foreach ($plans as $key => $p) {
            if ($done >= $limit) break;
            $q->execute([$key]); $existing = $q->fetchAll(PDO::FETCH_ASSOC);
            if ($existing && count(array_filter($existing, 'library_editorial_render_current')) === count($existing)) continue;
            // Compose only once the pixels have been analysed (a fast local step that never blocks for long).
            foreach ($p['rows'] as $row) if (!is_array((json_decode((string)$row['provenance'], true) ?: [])['visual'] ?? null)) continue 2;
            try { $failed->execute([$key]); if ((int)$failed->fetchColumn() >= 2) continue; } catch (PDOException) {}
            try {
                $composed = library_editorial_compose($p, $resolve);
                if (!$composed) { library_agent_log($db, 0, 'compose', $key, 'failed', $p['title'].': ninguna composición superó la revisión de calidad.'); continue; }
                [$doc, $quality] = $composed;
                $quality += ['concept' => 'library_'.$p['genre'], 'layout' => $p['layout'], 'editorial_render_revision' => library_editorial_render_revision($p['layout'])];
                if ($p['kind'] === 'reel') {
                    $seconds = library_editorial_render_reel($db, $key, $p, $doc, $quality);
                    $done++;
                    library_agent_log($db, 0, 'compose', $key, 'done', $p['title'].' · reel de '.round($seconds).' s con texto animado · calidad '.$quality['score'], 'DesignRenderer + FFmpeg');
                    continue;
                }
                starter_library_render($db, $key, 1, $doc, $quality, (int)$p['rows'][0]['id']);
                $done++;
                library_agent_log($db, 0, 'compose', $key, 'done', $p['title'].' · '.count($doc['pages']).' página(s) · calidad '.$quality['score'], 'DesignRenderer');
            } catch (Throwable $e) { error_log('Library editorial '.$key.': '.$e->getMessage()); library_agent_log($db, 0, 'compose', $key, 'failed', $p['title'].': '.get_class($e)); }
        }
        return $done;
    } finally { $db->query("SELECT RELEASE_LOCK('studio_library_editorial')"); }
}

/**
 * Reel/story from a neutral library video: the checked composition becomes two transparent overlays
 * (headline group, then body group) that fade and rise in over the video, 1080×1920 H.264, no audio.
 * Stores the MP4 (role video) and a poster (role shot); previous versions are retired, never deleted.
 */
function library_editorial_render_reel(PDO $db, string $key, array $p, array $doc, array $quality): float {
    $src = starter_library_path($p['video']);
    $d = library_video_duration($src); $len = max(7.0, min(15.0, $d > 0 ? $d : 8.0));
    $r = new DesignRenderer(starter_library_resolver($db));
    $dir = sys_get_temp_dir().'/lib-reel-'.bin2hex(random_bytes(5)); mkdir($dir, 0700);
    try {
        $first = static fn(array $l) => $l['type'] !== 'image' && ($l['type'] !== 'text' || in_array($l['name'] ?? '', ['kicker', 'headline'], true));
        $second = static fn(array $l) => $l['type'] === 'text' && !in_array($l['name'] ?? '', ['kicker', 'headline'], true);
        foreach (['a' => $first, 'b' => $second] as $n => $keep) { $im = $r->overlay($doc, 0, $keep); imagepng($im, "$dir/$n.png", 6); imagedestroy($im); }
        $filter = '[0:v]scale=1080:1920:force_original_aspect_ratio=increase,crop=1080:1920,fps=30,setsar=1,format=yuv420p[v];'
            .'[1:v]format=rgba,fade=t=in:st=0.4:d=0.8:alpha=1[a];[2:v]format=rgba,fade=t=in:st=1.5:d=0.8:alpha=1[b];'
            ."[v][a]overlay=x=0:y='max(0,(1.2-t)*50)':shortest=1[va];[va][b]overlay=x=0:y='max(0,(2.3-t)*50)':shortest=1,format=yuv420p[out]";
        $cmd = [library_ffmpeg(), '-nostdin', '-loglevel', 'error', '-y', '-stream_loop', '-1', '-i', $src, '-loop', '1', '-framerate', '30', '-i', "$dir/a.png", '-loop', '1', '-framerate', '30', '-i', "$dir/b.png",
            '-filter_complex', $filter, '-map', '[out]', '-t', sprintf('%.2F', $len), '-an', '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '21', '-pix_fmt', 'yuv420p', '-movflags', '+faststart', "$dir/out.mp4"];
        $t0 = hrtime(true) / 1e9;
        exec(implode(' ', array_map('escapeshellarg', $cmd)).' 2>&1', $o, $code);
        if ($code !== 0 || !is_file("$dir/out.mp4") || filesize("$dir/out.mp4") < 10000) throw new RuntimeException('FFmpeg no pudo montar el reel: '.mb_substr(implode(' ', $o), 0, 200));
        $video = (string)file_get_contents("$dir/out.mp4");
        $poster = $r->encode($r->page($doc, 0, null, 2), 'jpeg', 88);
        $meta = static fn(int $ms) => ['page' => 0, 'status' => 'pending', 'engine' => 'Studio · director de arte, renderizador propio y FFmpeg', 'model' => 'DesignRenderer (GD) + FFmpeg (H.264)', 'width' => 1080, 'height' => 1920,
            'duration_ms' => (int)round($len * 1000), 'license' => 'Composición propia de Studio sobre recurso de la biblioteca', 'units' => 0, 'elapsed_ms' => $ms, 'quality' => $quality, 'ai_generated' => false,
            'provenance' => ['source_asset' => (int)$p['video']['id'], 'overlay_document' => $doc]];
        $ms = (int)round((hrtime(true) / 1e9 - $t0) * 1000);
        $db->beginTransaction();
        try {
            $lock = $db->prepare("SELECT id FROM starter_assets WHERE concept=? AND variant=1 AND role IN ('video','shot') FOR UPDATE"); $lock->execute([$key]); $lock->fetchAll();
            $vid = starter_library_store($db, $key, 'video', 1, $video, $meta($ms));
            $shot = starter_library_store($db, $key, 'shot', 1, $poster, $meta(0));
            $db->prepare("UPDATE starter_assets SET status='retired' WHERE concept=? AND variant=1 AND role IN ('video','shot') AND status='accepted' AND id NOT IN (?,?)")->execute([$key, $vid, $shot]);
            $db->prepare("UPDATE starter_assets SET status='accepted',quality=? WHERE id IN (?,?) AND concept=?")->execute([json_encode($quality,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE), $vid, $shot, $key]);
            $db->commit();
        } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
        return $len;
    } finally { array_map('unlink', glob("$dir/*") ?: []); @rmdir($dir); }
}

/**
 * Brand adaptation of an editable library composition (at draft time, per brand): accent colour,
 * heading and body fonts and the logo as its own layer, placed where it touches no text.
 * Every change is verified with the quality check; anything that lowers readability is dropped,
 * so the result is never worse than the generic proposal. Returns null when nothing applies.
 */
function library_editorial_brand(array $doc, array $kit, callable $resolve): ?array {
    $brandName=mb_substr(trim((string)($kit['name']??'')),0,80);
    if (empty($kit['configured'])&&$brandName==='') return null;
    $base = design_quality($doc, $resolve);
    $accept = static fn(array $q) => empty($q['errors']) && $q['warnings'] <= $base['warnings'] && $q['score'] >= $base['score'] - 4;
    $colors = array_values(array_filter(empty($kit['configured'])?[]:(array)($kit['colors'] ?? []), static fn($c) => is_string($c) && preg_match('/^#[0-9a-f]{6}$/i', $c)));
    // Accent: the most saturated brand colour (not black or white).
    $accent = null; $best = 0.0;
    foreach ($colors as $c) { [$r, $g, $b] = sscanf($c, '#%02x%02x%02x'); $sat = (max($r, $g, $b) - min($r, $g, $b)) / 255; if ($sat > $best) { $best = $sat; $accent = $c; } }
    $steps = [];
    if ($accent && $best > 0.18) $steps[] = static function (array $d) use ($accent) { foreach ($d['pages'] as &$p) foreach ($p['layers'] as &$l) if ($l['type'] === 'text' && in_array($l['name'] ?? '', ['kicker', 'cta'], true)) $l['color'] = $accent; unset($p, $l); return $d; };
    $heading = empty($kit['configured'])?'':(string)($kit['heading_font'] ?? ''); $body = empty($kit['configured'])?'':(string)($kit['body_font'] ?? '');
    if (isset(STUDIO_FONTS[$heading]) || isset(STUDIO_FONTS[$body])) $steps[] = static function (array $d) use ($heading, $body) {
        foreach ($d['pages'] as &$p) foreach ($p['layers'] as &$l) {
            if ($l['type'] !== 'text') continue;
            $n = $l['name'] ?? '';
            $font = $n === 'headline' ? $heading : (in_array($n, ['body', 'points', 'meta'], true) ? $body : '');
            if (!isset(STUDIO_FONTS[$font]) || $font === $l['font']) continue;
            // Same box, new face: refit so the text never overflows its layer.
            $l['font'] = $font; $l = cd_fit($l, (int)max(22, floor($l['size'] * 0.7)), (int)$l['size']);
        }
        unset($p, $l);
        return $d;
    };
    // The original mark is placed only where it stays legible and does not show as a pasted box:
    // an opaque logo needs a zone matching its own backdrop, a transparent one needs contrast with its ink.
    // Otherwise the brand signs with its name in plain type, without chips or frames.
    $logoFile = !empty($kit['logo']) ? $resolve(['type' => 'image', 'resource' => (int)$kit['logo'], 'asset' => 0]) : null;
    $logoLook = is_string($logoFile) ? library_logo_look($logoFile) : null;
    if ($logoLook) $steps[] = static function (array $d) use ($kit, $resolve, $logoLook) {
        [$W, $H] = DESIGN_FORMATS[$d['format']]; [$top, $bottom] = DQ_SAFE[$d['format']]; $m = 70; $s = $d['format'] === 'story' ? 170 : 140;
        $aspect = (float)($kit['logo_aspect'] ?? 1) ?: 1.0; $lw = (int)round($aspect >= 1 ? $s * min(2.2, $aspect) : $s); $lh = (int)round($aspect >= 1 ? $lw / min(2.2, $aspect) : $s);
        foreach ($d['pages'] as $pi => &$p) {
            $boxes = array_map(static fn($l) => [$l['x'], $l['y'], $l['x'] + $l['w'], $l['y'] + $l['h']], array_filter($p['layers'], static fn($l) => in_array($l['type'], ['text', 'sticker'], true)));
            $preview = null;
            foreach ([[$W - $m - $lw, $bottom - $lh], [$W - $m - $lw, $top], [$m, $bottom - $lh], [$m, $top]] as [$x, $y]) {
                $free = true; foreach ($boxes as [$x1, $y1, $x2, $y2]) if ($x < $x2 + 24 && $x + $lw > $x1 - 24 && $y < $y2 + 24 && $y + $lh > $y1 - 24) { $free = false; break; }
                if (!$free) continue;
                $preview ??= library_page_preview($d, $pi, $resolve);
                if (!library_logo_fits($logoLook, library_zone_rgb($preview, $x / $W, $y / $H, $lw / $W, $lh / $H), library_zone_lums($preview, $x / $W, $y / $H, $lw / $W, $lh / $H))) continue;
                $p['layers'][] = ['type' => 'image', 'name' => 'logo-marca', 'x' => $x, 'y' => $y, 'w' => $lw, 'h' => $lh, 'resource' => (int)$kit['logo'], 'asset' => 0, 'fit' => 'contain', 'opacity' => 1.0];
                break;
            }
            if ($preview) imagedestroy($preview);
        }
        unset($p);
        return $d;
    };
    if($brandName!=='')$steps[]=static function(array $d)use($brandName,$kit,$resolve){
        foreach($d['pages'] as $p)foreach($p['layers'] as $l)if(in_array($l['name']??'',['logo-marca','brand-name'],true))throw new LogicException('Already signed');
        [$W,$H]=DESIGN_FORMATS[$d['format']];[$top,$bottom]=DQ_SAFE[$d['format']];$w=(int)round($W*.30);$h=62;$m=70;
        foreach($d['pages'] as $pi=>&$p){$preview=null;foreach([[$W-$m-$w,$top],[$m,$top],[$W-$m-$w,$bottom-$h],[$m,$bottom-$h]] as [$x,$y]){
            $free=true;foreach($p['layers'] as $l){if(!in_array($l['type'],['text','sticker'],true))continue;if($x<$l['x']+$l['w']+16&&$x+$w>$l['x']-16&&$y<$l['y']+$l['h']+16&&$y+$h>$l['y']-16){$free=false;break;}}
            if(!$free)continue;$preview??=library_page_preview($d,$pi,$resolve);[$r,$g,$b]=library_zone_rgb($preview,$x/$W,$y/$H,$w/$W,$h/$H);$light=(.2126*$r+.7152*$g+.0722*$b)/255>.55;
            $p['layers'][]=cd_fit(cd_text('brand-name',$brandName,$x+8,$y+6,$w-16,$h-12,$kit['body_font']??'modern',700,$light?'#171717':'#ffffff',['align'=>$x<$W/2?'left':'right','lineHeight'=>1,'shadow'=>!$light]),18,30);break;
        }if($preview)imagedestroy($preview);}unset($p);return $d;
    };
    $out = $doc; $changed = false;
    foreach ($steps as $step) {
        try { $next = studio_document($step($out)); } catch (Throwable) { continue; }
        if ($accept(design_quality($next, $resolve))) { $out = $next; $changed = true; }
    }
    return $changed ? $out : null;
}

/** Read-only personalised preview. Starter and brand resource IDs have independent
 * namespaces; map the selected brand mark to an ephemeral ID not present in the document.
 * Nothing is copied into either library, and the ephemeral document is never persisted. */
function library_editorial_brand_preview(PDO $db,int $tenant,int $brand,array $doc):array {
    require_once __DIR__.'/WorkspaceScope.php';
    require_once __DIR__.'/BrandKit.php';
    $q=$db->prepare('SELECT name FROM brands WHERE tenant_id=? AND id=? AND '.workspace_public_brand_sql());
    $q->execute([$tenant,$brand]);$name=$q->fetchColumn();
    if($name===false)throw new InvalidArgumentException('Marca no disponible en este espacio');
    $kit=brand_kit($db,$tenant,$brand)+['name'=>$name];
    $resolve=starter_library_resolver($db);$logoPath=null;
    if(!empty($kit['logo'])){
        $q=$db->prepare("SELECT filename FROM brand_resources WHERE tenant_id=? AND brand_id=? AND id=? AND mime IN ('image/png','image/jpeg')");
        $q->execute([$tenant,$brand,(int)$kit['logo']]);$filename=$q->fetchColumn();
        if(is_string($filename)&&preg_match('/^[a-f0-9]{48}$/D',$filename)&&!is_link($path=asset_root().'/'.$filename)&&is_file($path))$logoPath=$path;
    }
    if($logoPath!==null){
        [, $ids]=studio_document_media($doc);$virtual=1+max(array_merge([0],$ids));$kit['logo']=$virtual;
        $starterResolve=$resolve;$resolve=static fn(array $layer):?string=>(int)($layer['resource']??0)===$virtual?$logoPath:$starterResolve($layer);
    }else $kit['logo']=null;
    return [library_editorial_brand($doc,$kit,$resolve)??$doc,$resolve];
}

/** Low-resolution render of one page, to judge where brand marks stay legible. */
function library_page_preview(array $doc, int $page, callable $resolve): GdImage {
    require_once __DIR__.'/DesignRender.php';
    return (new DesignRenderer($resolve))->page($doc, $page, 270, 1);
}
/** Average colour of a zone given in page fractions. */
function library_zone_rgb(GdImage $im, float $fx, float $fy, float $fw, float $fh): array {
    $w = imagesx($im); $h = imagesy($im); $t = [0, 0, 0]; $n = 0;
    for ($i = 0; $i < 6; $i++) for ($j = 0; $j < 6; $j++) {
        $c = imagecolorsforindex($im, imagecolorat($im, max(0, min($w - 1, (int)(($fx + ($i + .5) * $fw / 6) * $w))), max(0, min($h - 1, (int)(($fy + ($j + .5) * $fh / 6) * $h)))));
        $t[0] += $c['red']; $t[1] += $c['green']; $t[2] += $c['blue']; $n++;
    }
    return array_map(static fn($v) => $v / $n, $t);
}
/** How a logo file looks: an opaque uniform backdrop (e.g. a JPEG on white) or transparent, and its ink luminance. */
function library_logo_look(string $file): ?array {
    $im = @imagecreatefromstring((string)file_get_contents($file)); if (!$im) return null;
    $w = imagesx($im); $h = imagesy($im); $edge = []; $alpha = 0; $ink = 0.0; $inkN = 0;
    foreach ([[0, 0], [$w - 1, 0], [0, $h - 1], [$w - 1, $h - 1], [(int)($w / 2), 0], [(int)($w / 2), $h - 1], [0, (int)($h / 2)], [$w - 1, (int)($h / 2)]] as [$x, $y]) { $c = imagecolorsforindex($im, imagecolorat($im, $x, $y)); $edge[] = $c; $alpha += $c['alpha']; }
    $backdrop = null;
    if ($alpha / count($edge) < 20) {
        $avg = [array_sum(array_column($edge, 'red')) / 8, array_sum(array_column($edge, 'green')) / 8, array_sum(array_column($edge, 'blue')) / 8];
        $spread = 0; foreach ($edge as $c) $spread = max($spread, abs($c['red'] - $avg[0]) + abs($c['green'] - $avg[1]) + abs($c['blue'] - $avg[2]));
        if ($spread < 60) $backdrop = $avg;
    }
    for ($i = 0; $i < 24; $i++) for ($j = 0; $j < 24; $j++) {
        $c = imagecolorsforindex($im, imagecolorat($im, (int)(($i + .5) * $w / 24), (int)(($j + .5) * $h / 24)));
        if ($c['alpha'] > 100) continue;
        if ($backdrop && abs($c['red'] - $backdrop[0]) + abs($c['green'] - $backdrop[1]) + abs($c['blue'] - $backdrop[2]) < 45) continue;
        $ink += (.2126 * $c['red'] + .7152 * $c['green'] + .0722 * $c['blue']) / 255; $inkN++;
    }
    imagedestroy($im);
    return ['backdrop' => $backdrop, 'ink' => $inkN ? $ink / $inkN : .5];
}
/** Luminance samples of a zone (page fractions): a mean hides the bright patch behind a pale mark. */
function library_zone_lums(GdImage $im, float $fx, float $fy, float $fw, float $fh): array {
    $w = imagesx($im); $h = imagesy($im); $out = [];
    for ($i = 0; $i < 8; $i++) for ($j = 0; $j < 8; $j++) { $c = imagecolorsforindex($im, imagecolorat($im, max(0, min($w - 1, (int)(($fx + ($i + .5) * $fw / 8) * $w))), max(0, min($h - 1, (int)(($fy + ($j + .5) * $fh / 8) * $h))))); $out[] = (.2126 * $c['red'] + .7152 * $c['green'] + .0722 * $c['blue']) / 255; }
    return $out;
}
function library_logo_fits(array $look, array $zone, array $lums = []): bool {
    if ($look['backdrop']) return abs($zone[0] - $look['backdrop'][0]) + abs($zone[1] - $look['backdrop'][1]) + abs($zone[2] - $look['backdrop'][2]) < 54;
    $lums = $lums ?: [(.2126 * $zone[0] + .7152 * $zone[1] + .0722 * $zone[2]) / 255];
    $ok = 0; foreach ($lums as $l) { $hi = max($l, $look['ink']) + .05; $lo = min($l, $look['ink']) + .05; if ($hi / $lo >= 2.2) $ok++; }
    return $ok / count($lums) >= .9;
}
