<?php
declare(strict_types=1);
require_once __DIR__.'/DesignRender.php';
require_once __DIR__.'/CreativeDirector.php';

/**
 * Professional review of a Design Studio document, measured on real pixels and
 * real font metrics (same typefaces as the editor):
 *  - text contrast against what is actually underneath (photo included),
 *  - text that does not fit its box, minimum legible size,
 *  - Instagram safe zones (story UI at top and bottom, feed margins),
 *  - overlapping texts, elements off the canvas,
 *  - typographic hierarchy and number of typefaces,
 *  - image resolution against its displayed size, pending image slots.
 * design_autofix() corrects what can be corrected without changing the idea.
 */

const DQ_SAFE = ['story' => [220, 1600], 'square' => [40, 1040], 'portrait' => [40, 1310], 'wide' => [40, 1040]];

function dq_issue(string $level, int $page, string $layer, string $code, string $msg): array {
    return ['level' => $level, 'page' => $page, 'layer' => $layer, 'code' => $code, 'message' => $msg];
}

/** Mean and worst-case luminance under a box, rendered without any text. */
function dq_under(GdImage $plain, float $scale, array $box): array {
    $x0 = (int)max(0, floor($box[0] * $scale)); $y0 = (int)max(0, floor($box[1] * $scale));
    $x1 = (int)min(imagesx($plain) - 1, ceil(($box[0] + $box[2]) * $scale)); $y1 = (int)min(imagesy($plain) - 1, ceil(($box[1] + $box[3]) * $scale));
    $l = [];
    $sx = max(1, intdiv($x1 - $x0, 24)); $sy = max(1, intdiv($y1 - $y0, 16));
    for ($y = $y0; $y <= $y1; $y += $sy) for ($x = $x0; $x <= $x1; $x += $sx) {
        $c = imagecolorat($plain, $x, $y);
        $l[] = cd_lum(sprintf('#%06x', $c & 0xFFFFFF));
    }
    if (!$l) return [0.5, 0.5, 0.5];
    sort($l);
    return [array_sum($l) / count($l), $l[(int)floor(count($l) * 0.1)], $l[(int)floor(count($l) * 0.9)]];
}

/** PNG/WebP with an alpha channel: a cut-out, never a background photo. */
function dq_has_alpha(string $path): bool {
    $h = @file_get_contents($path, false, null, 0, 32);
    if (!is_string($h)) return false;
    if (str_starts_with($h, "\x89PNG") && strlen($h) > 25) return in_array(ord($h[25]), [4, 6], true);
    if (str_starts_with($h, 'RIFF') && substr($h, 8, 4) === 'WEBP') return substr($h, 12, 4) === 'VP8L' || (substr($h, 12, 4) === 'VP8X' && (ord($h[20]) & 0x10));
    return false;
}

/** A photograph used as the page background (bottom of the stack, or named so) must cover the whole canvas. */
function dq_background_gap(array $layers, int $index, int $W, int $H, ?callable $resolve): bool {
    $l = $layers[$index];
    if ($l['type'] !== 'image' || !empty($l['hidden']) || (float)($l['opacity'] ?? 1) < 0.9) return false;
    $named = (bool)preg_match('/fondo|background|^bg\b/i', (string)$l['name']);
    $onlyColourBelow = true;
    for ($k = 0; $k < $index; $k++) if (empty($layers[$k]['hidden']) && !in_array($layers[$k]['type'], ['rect', 'gradient'], true)) { $onlyColourBelow = false; break; }
    if (!$named && !($onlyColourBelow && $l['w'] * $l['h'] >= 0.8 * $W * $H)) return false;
    if ($resolve) { $path = $resolve($l); if ($path && is_file($path) && dq_has_alpha($path)) return false; }
    $gaps = $l['x'] > 1 || $l['y'] > 1 || $l['x'] + $l['w'] < $W - 1 || $l['y'] + $l['h'] < $H - 1;
    return $gaps || ($l['fit'] ?? 'cover') === 'contain';
}

function dq_ratio(float $a, float $b): float { return (max($a, $b) + 0.05) / (min($a, $b) + 0.05); }

/** Quality analysis may inspect an incomplete document. Final export remains strict. */
function dq_plain_document(array $doc,int $pi,?callable $resolve,array &$issues):array {
    $layers=[];
    foreach($doc['pages'][$pi]['layers'] as $l){
        if(!empty($l['hidden'])||in_array($l['type'],['text','sticker'],true))continue;
        if($l['type']==='image'){
            if(!$resolve)continue; // structural review with no resolver, not an export
            try{$path=$resolve($l);$dim=$path&&is_file($path)&&filesize($path)<=50*1024*1024?@getimagesize($path):false;}catch(Throwable){$dim=false;}
            if(!$dim||$dim[0]<1||$dim[1]<1||$dim[0]*$dim[1]>40000000){
                $issues[]=dq_issue('error',$pi,$l['name']?:'image','missing_image','La imagen no está disponible o no se puede leer. Sustitúyela en el editor antes de exportar.');
                continue;
            }
        }
        $layers[]=$l;
    }
    $doc['pages'][$pi]['layers']=$layers;return $doc;
}

/**
 * @param callable|null $resolve image resolver (see design_media_resolver); without it pixel checks use flat colours only
 * @return array{score:int, issues:list<array>, summary:string}
 */
function design_quality(array $doc, ?callable $resolve = null): array {
    [$W, $H] = DESIGN_FORMATS[$doc['format']];
    [$safeTop, $safeBottom] = DQ_SAFE[$doc['format']];
    $issues = [];
    $renderer = new DesignRenderer($resolve ?? fn() => null);
    foreach ($doc['pages'] as $pi => $page) {
        $before=count($issues);
        $plainDoc=dq_plain_document($doc,$pi,$resolve,$issues);
        $incomplete=count($issues)>$before;
        $scale = 0.25;
        try{$plain=$renderer->page($plainDoc,$pi,(int)($W*$scale),1);}
        catch(RuntimeException $e){
            // A corrupt image can pass header checks but fail decoding. Keep the
            // editor usable, report the error, and don't approve a fake render.
            if(!$resolve)throw $e;
            $issues[]=dq_issue('error',$pi,'','missing_image','Una imagen no se pudo renderizar. Revisa los recursos de esta página.');
            $incomplete=true;$unused=[];
            $plain=$renderer->page(dq_plain_document($doc,$pi,null,$unused),$pi,(int)($W*$scale),1);
        }
        foreach ($page['layers'] as $bk => $bl) if (dq_background_gap($page['layers'], $bk, $W, $H, $resolve))
            $issues[] = dq_issue('warning', $pi, $bl['name'] !== '' ? $bl['name'] : $bl['type'], 'background_gap', 'La foto de fondo no ocupa todo el lienzo: debe cubrirlo sin márgenes.');
        $texts = []; $sizes = []; $fonts = [];
        foreach ($page['layers'] as $l) {
            if ($l['hidden']) continue;
            $name = $l['name'] !== '' ? $l['name'] : $l['type'];
            if ($l['type'] === 'rect' && str_starts_with($l['name'], 'slot:')) $issues[] = dq_issue('info', $pi, $name, 'pending_image', 'Imagen pendiente de generar en este hueco.');
            if ($l['type'] === 'image' && $resolve) {
                $path = $resolve($l);
                $dim = $path && is_file($path) ? @getimagesize($path) : false;
                if ($dim) {
                    $need = $l['fit'] === 'contain' ? min($l['w'] / $dim[0], $l['h'] / $dim[1]) : max($l['w'] / $dim[0], $l['h'] / $dim[1]);
                    if ($need > 1.6) $issues[] = dq_issue('warning', $pi, $name, 'low_resolution', sprintf('La imagen se amplía %.1f veces: se verá borrosa. Usa «Mejorar resolución».', $need));
                }
            }
            if ($l['type'] !== 'text' || trim($l['text']) === '') continue;
            $b = DesignRenderer::textBlock($l);
            $box = [$l['x'], $l['y'], $l['w'], $b['height']];
            // Quarter turns (vertical credits) occupy the box turned around its centre.
            $turned = abs(fmod(abs((float)$l['rotation']), 180) - 90) < 1;
            if ($turned) $box = [$l['x'] + $l['w'] / 2 - $b['height'] / 2, $l['y'] + $l['h'] / 2 - $l['w'] / 2, $b['height'], $l['w']];
            $texts[] = ['name' => $name, 'box' => $box];
            $sizes[] = (float)$l['size'];
            $fonts[$l['font']] = true;
            if ($b['height'] > $l['h'] + 2) $issues[] = dq_issue('warning', $pi, $name, 'overflow', 'El texto ocupa más que su caja.');
            if ($b['widest'] > $l['w'] + 2) $issues[] = dq_issue('error', $pi, $name, 'word_too_long', 'Una palabra no cabe en el ancho del texto.');
            if ($l['size'] < 20) $issues[] = dq_issue('error', $pi, $name, 'too_small', sprintf('Texto de %d px: ilegible en el móvil (mínimo 22 px).', $l['size']));
            elseif ($l['size'] < 22) $issues[] = dq_issue('warning', $pi, $name, 'small', sprintf('Texto de %d px: en el límite de legibilidad.', $l['size']));
            if ($box[0] < -1 || $box[1] < -1 || $box[0] + ($turned ? $box[2] : $b['widest']) > $W + 1 || $box[1] + $box[3] > $H + 1) $issues[] = dq_issue('error', $pi, $name, 'off_canvas', 'El texto se sale del formato.');
            elseif ($box[1] < $safeTop || $box[1] + $box[3] > $safeBottom) $issues[] = dq_issue('warning', $pi, $name, 'safe_zone', $doc['format'] === 'story' ? 'Texto bajo la interfaz de Instagram (zona superior o inferior de la story).' : 'Texto demasiado pegado al borde.');
            // Contrast on real pixels; text with its own background box is measured against that box.
            if($incomplete&&$l['bg']==='')continue;
            if ($l['bg'] !== '') { $min = dq_ratio(cd_lum($l['color']), cd_lum($l['bg'])); $mean = $min; }
            else { [$m, $lo, $hi] = dq_under($plain, $scale, $box); $t = cd_lum($l['color']); $min = min(dq_ratio($t, $lo), dq_ratio($t, $hi)); $mean = dq_ratio($t, $m); }
            $large = $l['size'] >= 32 || ($l['size'] >= 24 && $l['weight'] >= 600);
            $need = $large ? 3.0 : 4.5;
            if ($mean < $need) $issues[] = dq_issue('error', $pi, $name, 'contrast', sprintf('Contraste insuficiente (%.1f:1, mínimo %.1f:1).', $mean, $need));
            elseif ($min < $need * 0.8) $issues[] = dq_issue('warning', $pi, $name, 'contrast_uneven', sprintf('El fondo bajo el texto es irregular: en algunas zonas el contraste baja a %.1f:1.', $min));
        }
        for ($a = 0; $a < count($texts); $a++) for ($b2 = $a + 1; $b2 < count($texts); $b2++) {
            [$ax, $ay, $aw, $ah] = $texts[$a]['box']; [$bx, $by, $bw, $bh] = $texts[$b2]['box'];
            if ($ax < $bx + $bw - 4 && $bx < $ax + $aw - 4 && $ay < $by + $bh - 4 && $by < $ay + $ah - 4) $issues[] = dq_issue('error', $pi, $texts[$b2]['name'], 'overlap', 'Se superpone con «'.$texts[$a]['name'].'».');
        }
        if (count($fonts) > 3) $issues[] = dq_issue('warning', $pi, '', 'too_many_fonts', count($fonts).' tipografías distintas: usa 2 o 3 como máximo.');
        if (count($sizes) >= 2) { rsort($sizes); if ($sizes[0] / max(1, $sizes[1]) < 1.25 && $sizes[0] < 90) $issues[] = dq_issue('warning', $pi, '', 'weak_hierarchy', 'Jerarquía débil: el titular debería ser claramente mayor que el resto.'); }
        imagedestroy($plain);
    }
    $errors = count(array_filter($issues, fn($i) => $i['level'] === 'error'));
    $warnings = count(array_filter($issues, fn($i) => $i['level'] === 'warning'));
    $score = max(0, 100 - 22 * $errors - 7 * $warnings);
    $summary = $errors ? 'Hay '.$errors.' problema(s) que impiden publicar con calidad.' : ($warnings ? 'Publicable; revisa '.$warnings.' aviso(s).' : 'Lista para publicar: contraste, legibilidad y márgenes correctos.');
    return ['score' => $score, 'issues' => $issues, 'summary' => $summary, 'errors' => $errors, 'warnings' => $warnings];
}

/**
 * Correct what can be corrected while keeping the idea: shrink or grow text
 * boxes, recolour or add a scrim behind text on photos, move text into the safe
 * zone and separate overlapping texts. Returns [document, list of changes].
 */
function design_autofix(array $doc, ?callable $resolve = null): array {
    [$W, $H] = DESIGN_FORMATS[$doc['format']];
    [$safeTop, $safeBottom] = DQ_SAFE[$doc['format']];
    $changes = [];
    // Pages whose photographs cannot be read here: contrast was measured on the flat background,
    // not on the picture, so recolouring would hide white text on a dark photo. Leave colour alone.
    $blindPages = design_autofix_blind_pages($doc, $resolve);
    for ($round = 0; $round < 3; $round++) {
        $roundStart = $doc; $changesBefore = $changes;
        $q = design_quality($doc, $resolve);
        $missingPages=array_merge($blindPages,array_column(array_filter($q['issues'],fn($i)=>$i['code']==='missing_image'),'page'));
        $todo = array_filter($q['issues'], fn($i) => in_array($i['code'], ['overflow', 'word_too_long', 'too_small', 'contrast', 'contrast_uneven', 'safe_zone', 'overlap', 'off_canvas', 'background_gap'], true)&&!(in_array($i['page'],$missingPages,true)&&in_array($i['code'],['contrast','contrast_uneven'],true)));
        if (!$todo) break;
        foreach ($todo as $issue) {
            $layers = $doc['pages'][$issue['page']]['layers'];
            $idx = null;
            foreach ($layers as $k => $l) if (($l['name'] !== '' ? $l['name'] : $l['type']) === $issue['layer']) { $idx = $k; break; }
            if ($idx === null) { unset($layers); continue; }
            $l = $layers[$idx];
            switch ($issue['code']) {
                case 'background_gap':
                    if ($l['type'] !== 'image') break;
                    $l['x'] = 0; $l['y'] = 0; $l['w'] = $W; $l['h'] = $H; $l['fit'] = 'cover';
                    $changes[] = 'Foto de fondo «'.$issue['layer'].'» ampliada para cubrir todo el lienzo.'; break;
                case 'too_small':
                    $l['size'] = 22; $changes[] = 'Texto «'.$issue['layer'].'» aumentado a 22 px.'; break;
                case 'overflow':
                case 'word_too_long':
                    $before = $l['size'];
                    $l = cd_fit($l, (int)max(22, floor($l['size'] * 0.7)), (int)$l['size']);
                    $changes[] = 'Texto «'.$issue['layer'].'» ajustado a su caja ('.(int)$before.' → '.(int)$l['size'].' px).'; break;
                case 'off_canvas':
                case 'safe_zone':
                    $hgt = DesignRenderer::textBlock($l)['height'];
                    if ($l['y'] + $hgt > $safeBottom && $l['y'] >= $safeTop && $l['y'] < $safeBottom - 30) {
                        // Too low: shrink into the remaining safe space rather than climbing onto other text.
                        $l['h'] = $safeBottom - $l['y']; $before = $l['size'];
                        $l = cd_fit($l, (int)max(22, floor($l['size'] * 0.6)), (int)$l['size']);
                        if (DesignRenderer::textBlock($l)['height'] <= $safeBottom - $l['y']) { $changes[] = 'Texto «'.$issue['layer'].'» ajustado a la zona segura ('.(int)$before.' → '.(int)$l['size'].' px).'; break; }
                        $hgt = DesignRenderer::textBlock($l)['height'];
                    }
                    $ny = min(max($l['y'], $safeTop), $safeBottom - $hgt);
                    $nx = min(max($l['x'], 40), $W - 40 - $l['w']);
                    if ($ny >= $safeTop && (abs($ny - $l['y']) > 0.5 || abs($nx - $l['x']) > 0.5)) { $l['y'] = $ny; $l['x'] = max(0, $nx); $changes[] = 'Texto «'.$issue['layer'].'» movido a la zona segura.'; }
                    break;
                case 'contrast_uneven':
                    if ($l['size'] < 48) { $l['bg'] = $doc['pages'][$issue['page']]['background']; $l['color'] = cd_best_ink($l['bg']); $l['radius'] = 12; $changes[] = 'Fondo sólido detrás de «'.$issue['layer'].'».'; break; }
                    $found = false;
                    // Strengthen only graduated scrims (a flat block at full opacity would hide the photograph).
                    foreach ($layers as $xi => $x) if ($x['type'] === 'rect' && str_starts_with($x['name'], 'scrim')) {
                        if (($x['fade'] ?? '') !== '') { $layers[$xi]['opacity'] = 1.0; $layers[$xi]['y'] = max(0, min($x['y'], $l['y'] - 260)); $layers[$xi]['h'] = $H - $layers[$xi]['y']; }
                        else $layers[$xi]['opacity'] = min(0.78, max((float)$x['opacity'], 0.7));
                        $found = true;
                    }
                    unset($x);
                    if ($found) { $changes[] = 'Degradado reforzado bajo «'.$issue['layer'].'».'; break; }
                    // no scrim yet: same treatment as insufficient contrast
                case 'contrast':
                    $r = new DesignRenderer($resolve ?? fn() => null);
                    $unused=[];$plainDoc=dq_plain_document($doc,$issue['page'],$resolve,$unused);
                    $plain = $r->page($plainDoc, $issue['page'], (int)($W * 0.25), 1);
                    $b = DesignRenderer::textBlock($l);
                    [$mean, $lo, $hi] = dq_under($plain, 0.25, [$l['x'], $l['y'], $l['w'], $b['height']]);
                    $uneven = $hi - $lo > 0.25;
                    if ($uneven) {
                        // Busy photo: a soft scrim behind the text, as a photographer would use a grad filter.
                        // Graduated filter towards the nearest edge, so the photograph stays visible.
                        $lower = $l['y'] + $b['height'] / 2 > $H / 2;
                        $top = $lower ? max(0, $l['y'] - 220) : 0;
                        $bottom = $lower ? $H : min($H, $l['y'] + $b['height'] + 220);
                        $scrim = ['type' => 'rect', 'name' => 'scrim:auto', 'x' => 0, 'y' => $top, 'w' => $W, 'h' => $bottom - $top, 'color' => '#000000', 'opacity' => 0.82, 'fade' => $lower ? 'down' : 'up', 'radius' => 0];
                        $scrim = studio_document(['format' => $doc['format'], 'pages' => [['background' => '#000000', 'layers' => [$scrim]]]])['pages'][0]['layers'][0];
                        array_splice($layers, $idx, 0, [$scrim]);
                        $idx++;
                        $l['color'] = '#ffffff';
                        $changes[] = 'Velo oscuro añadido bajo «'.$issue['layer'].'» y texto en blanco.';
                    } else {
                        $bgHex = cd_lum('#ffffff') - $mean < $mean ? '#000000' : '#ffffff';
                        $old = $l['color'];
                        $l['color'] = cd_ensure_contrast($l['color'], $mean > 0.18 ? '#f0f0f0' : '#101010', 4.6);
                        if ($l['color'] === $old) $l['color'] = $mean > 0.18 ? '#111111' : '#ffffff';
                        $changes[] = 'Color de «'.$issue['layer'].'» ajustado para contraste AA.';
                    }
                    imagedestroy($plain);
                    break;
                case 'overlap':
                    $other = null;
                    if (preg_match('/«(.+)»/u', $issue['message'], $m)) foreach ($layers as $x) if (($x['name'] !== '' ? $x['name'] : $x['type']) === $m[1]) $other = $x;
                    if ($other) {
                        $ob = DesignRenderer::textBlock($other)['height'];
                        // Shrinking only works when the gap above can hold readable text (22 px minimum).
                        $room = $other['y'] - $l['y'] - 24;
                        $needed = DesignRenderer::textBlock(['size' => 22] + $l, 22)['height'];
                        if ($l['y'] >= $other['y'] || $room < $needed) { $l['y'] = $other['y'] + $ob + 24; $changes[] = 'Texto «'.$issue['layer'].'» desplazado para no superponerse.'; }
                        else { $l = cd_fit($l, 22, (int)$l['size']); $l['h'] = min($l['h'], $other['y'] - $l['y'] - 24); $l = cd_fit($l, 22, (int)$l['size']); $changes[] = 'Texto «'.$issue['layer'].'» reducido para no superponerse.'; }
                    }
                    break;
            }
            $layers[$idx] = $l;
            $doc['pages'][$issue['page']]['layers'] = $layers;
            unset($l, $layers);
        }
        $doc = studio_document($doc);
        // A correction may never lose content: if this round dropped, hid or pushed a layer off the page, undo it.
        $lost = design_autofix_losses($roundStart, $doc);
        if ($lost) { error_log('design_autofix reverted: '.implode('; ', $lost)); $doc = $roundStart; $changes = $changesBefore; break; }
    }
    return [$doc, array_values(array_unique($changes))];
}

/** Pages with a visible image layer that the resolver cannot read (or no resolver at all). */
function design_autofix_blind_pages(array $doc, ?callable $resolve): array {
    $blind = [];
    foreach ($doc['pages'] as $pi => $p) foreach ($p['layers'] as $l) {
        if ($l['type'] !== 'image' || !empty($l['hidden'])) continue;
        $ok = false;
        if ($resolve) { try { $path = $resolve($l); $ok = is_string($path) && $path !== '' && is_file($path); } catch (Throwable) { $ok = false; } }
        if (!$ok) { $blind[] = $pi; break; }
    }
    return $blind;
}

/**
 * Invariants of a safe correction, page by page: every layer of the original is still there with its
 * type and content, still visible, at least partly on the canvas, and text keeps its colour distinct from its own label.
 */
function design_autofix_losses(array $before, array $after): array {
    [$W, $H] = DESIGN_FORMATS[$after['format']];
    $lost = [];
    if (count($before['pages']) !== count($after['pages'])) return ['page count changed'];
    $key = static fn(array $l): string => $l['type'].'|'.($l['name'] ?? '').'|'.md5((string)($l['text'] ?? '').'|'.(string)($l['resource'] ?? '').'|'.(string)($l['asset'] ?? '').'|'.(string)($l['src'] ?? '').'|'.(string)($l['sticker'] ?? ''));
    foreach ($before['pages'] as $pi => $page) {
        $now = [];
        foreach ($after['pages'][$pi]['layers'] as $l) $now[$key($l)][] = $l;
        foreach ($page['layers'] as $l) {
            $k = $key($l);
            if (empty($now[$k])) { $lost[] = "page $pi: layer «".($l['name'] ?: $l['type'])."» removed"; continue; }
            $n = array_shift($now[$k]);
            $name = $n['name'] ?: $n['type'];
            if (empty($l['hidden']) && !empty($n['hidden'])) $lost[] = "page $pi: «{$name}» hidden";
            if ((float)$l['opacity'] > 0.05 && (float)$n['opacity'] <= 0.05) $lost[] = "page $pi: «{$name}» made transparent";
            $onBefore = $l['x'] < $W && $l['y'] < $H && $l['x'] + $l['w'] > 0 && $l['y'] + $l['h'] > 0;
            $onAfter = $n['x'] < $W && $n['y'] < $H && $n['x'] + $n['w'] > 0 && $n['y'] + $n['h'] > 0;
            if ($onBefore && !$onAfter) $lost[] = "page $pi: «{$name}» moved off the canvas";
            if ($n['type'] === 'text' && ($n['bg'] ?? '') !== '' && strtolower((string)$n['bg']) === strtolower((string)$n['color'])) $lost[] = "page $pi: «{$name}» same colour as its label";
        }
    }
    return $lost;
}

/** 0–100: how different the proposals are (visual family, colour strategy, layout). */
function design_diversity(array $proposals): int {
    $n = count($proposals); if ($n < 2) return 0;
    $pairs = 0; $sum = 0.0;
    for ($a = 0; $a < $n; $a++) for ($b = $a + 1; $b < $n; $b++) {
        $pa = $proposals[$a]; $pb = $proposals[$b];
        $d = ($pa['family'] !== $pb['family'] ? 0.4 : 0) + ($pa['strategy'] !== $pb['strategy'] ? 0.3 : 0) + ($pa['concept'] !== $pb['concept'] ? 0.15 : 0)
            + ($pa['fonts']['head'] !== $pb['fonts']['head'] ? 0.15 : 0);
        $sum += $d; $pairs++;
    }
    return (int)round(100 * $sum / $pairs);
}

/** Explain readiness independently of the numerical layout score. */
function design_readiness(array $quality): array {
    $codes = array_column($quality['issues'] ?? [], 'code');
    if (in_array('missing_image', $codes, true)) return ['state'=>'missing','label'=>'Falta una imagen original','publish'=>false];
    if (in_array('pending_image', $codes, true)) return ['state'=>'pending','label'=>'Imágenes por completar','publish'=>false];
    if (!empty($quality['errors'])) return ['state'=>'review','label'=>'Necesita correcciones','publish'=>true];
    return ['state'=>'ready','label'=>'Lista para revisión visual','publish'=>true];
}
