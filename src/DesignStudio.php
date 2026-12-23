<?php
declare(strict_types=1);
require_once __DIR__.'/Text.php';
require_once __DIR__.'/BrandKit.php';
require_once __DIR__.'/DesignEffects.php';

/**
 * Design Studio document (posts, carousels, stories, reel covers).
 * Every property is whitelisted and range-checked; unknown keys are dropped.
 * Older documents (font names like "system-ui", no styling keys) still load.
 */
const DESIGN_FORMATS = ['square' => [1080, 1080], 'portrait' => [1080, 1350], 'story' => [1080, 1920], 'wide' => [1920, 1080]];
const DESIGN_LAYER_TYPES = ['text', 'rect', 'image', 'circle', 'sticker', 'line'];
const DESIGN_STICKERS = ['link', 'question', 'poll', 'countdown', 'mention', 'hashtag', 'location'];

function studio_document(array $d): array {
    $format = $d['format'] ?? '';
    if (!isset(DESIGN_FORMATS[$format])) throw new InvalidArgumentException('Formato inválido');
    $pages = $d['pages'] ?? null;
    if (!is_array($pages) || count($pages) < 1 || count($pages) > 20) throw new InvalidArgumentException('Entre 1 y 20 páginas');
    $color = static function ($v, ?string $def = null, bool $allowEmpty = false): string {
        if ($allowEmpty && ($v === '' || $v === null)) return '';
        $v = $v ?? $def;
        if (!is_string($v) || !preg_match('/^#[0-9a-fA-F]{6}$/D', $v)) throw new InvalidArgumentException('Color inválido');
        return strtolower($v);
    };
    $num = static function ($v, float $min, float $max, float $def): float {
        if ($v === null || $v === '') return $def;
        if (!is_numeric($v) || !is_finite((float)$v)) throw new InvalidArgumentException('Valor numérico inválido');
        if ((float)$v < $min || (float)$v > $max) throw new InvalidArgumentException('Valor fuera de rango');
        return (float)$v;
    };
    $out = [];
    foreach ($pages as $p) {
        if (!is_array($p) || !is_array($p['layers'] ?? null) || count($p['layers']) > 60) throw new InvalidArgumentException('Capas inválidas (máx. 60 por página)');
        $layers = [];
        foreach ($p['layers'] as $l) {
            if (!is_array($l) || !in_array($l['type'] ?? '', DESIGN_LAYER_TYPES, true)) throw new InvalidArgumentException('Tipo de capa inválido');
            foreach (['x', 'y', 'w', 'h'] as $k) if (!is_numeric($l[$k] ?? null) || !is_finite((float)$l[$k])) throw new InvalidArgumentException('Geometría inválida');
            $a = ['type' => $l['type'], 'color' => $color($l['color'] ?? '#ffffff')];
            $a['x'] = (float)$l['x']; $a['y'] = (float)$l['y']; $a['w'] = (float)$l['w']; $a['h'] = (float)$l['h'];
            if ($a['w'] < 1 || $a['h'] < 1 || $a['w'] > 4000 || $a['h'] > 4000 || abs($a['x']) > 5000 || abs($a['y']) > 5000) throw new InvalidArgumentException('Geometría fuera de rango');
            $a['rotation'] = $num($l['rotation'] ?? 0, -360, 360, 0);
            $a['opacity'] = $num($l['opacity'] ?? 1, 0, 1, 1);
            $a['size'] = $num($l['size'] ?? 72, 8, 400, 72);
            $a['text'] = (string)($l['text'] ?? '');
            if ($l['type'] === 'text') $a['text'] = studio_render_text($a['text']);
            if (studio_text_length($a['text']) > 2000) throw new InvalidArgumentException('Texto demasiado largo');
            $font = (string)($l['font'] ?? 'modern');
            $a['font'] = isset(STUDIO_FONTS[$font]) ? $font : (LEGACY_FONTS[$font] ?? 'modern');
            $a['align'] = in_array($l['align'] ?? '', ['left', 'center', 'right'], true) ? $l['align'] : 'left';
            $a['weight'] = in_array((int)($l['weight'] ?? 600), [400, 600, 800], true) ? (int)($l['weight'] ?? 600) : 600;
            $a['italic'] = !empty($l['italic']);
            $a['uppercase'] = !empty($l['uppercase']);
            $a['lineHeight'] = $num($l['lineHeight'] ?? 1.2, 0.7, 3, 1.2);
            $a['letterSpacing'] = $num($l['letterSpacing'] ?? 0, -20, 80, 0);
            $a['bg'] = $color($l['bg'] ?? '', null, true);
            $a['stroke'] = $color($l['stroke'] ?? '', null, true);
            $a['strokeWidth'] = $num($l['strokeWidth'] ?? 0, 0, 60, 0);
            $a['shadow'] = !empty($l['shadow']);
            $a['radius'] = $num($l['radius'] ?? 0, 0, 2000, 0);
            $a['asset'] = (int)($l['asset'] ?? 0);
            $a['resource'] = (int)($l['resource'] ?? 0);
            $a['fit'] = ($l['fit'] ?? '') === 'contain' ? 'contain' : 'cover';
            $a['focusX'] = $num($l['focusX'] ?? 0.5, 0, 1, 0.5);
            $a['focusY'] = $num($l['focusY'] ?? 0.5, 0, 1, 0.5);
            foreach (['flipX','flipY','locked','hidden'] as $flag) if (isset($l[$flag]) && !is_bool($l[$flag])) throw new InvalidArgumentException('Indicador inválido');
            $a['flipX'] = !empty($l['flipX']);
            $a['flipY'] = !empty($l['flipY']);
            if (array_key_exists('saturation', $l) && !array_key_exists('saturate', $l)) { foreach (['brightness','contrast'] as $k) if (isset($l[$k]) && is_numeric($l[$k])) $l[$k] = (float)$l[$k]/100; $l['saturate'] = is_numeric($l['saturation']) ? (float)$l['saturation']/100 : $l['saturation']; }
            $a['brightness'] = $num($l['brightness'] ?? 1, 0, 2, 1);
            $a['contrast'] = $num($l['contrast'] ?? 1, 0, 2, 1);
            $a['saturate'] = $num($l['saturate'] ?? 1, 0, 3, 1);
            $a['grayscale'] = $num($l['grayscale'] ?? 0, 0, 1, 0);
            $a['blur'] = $num($l['blur'] ?? 0, 0, 30, 0);
            $a['sticker'] = in_array($l['sticker'] ?? '', DESIGN_STICKERS, true) ? $l['sticker'] : 'link';
            $a['locked'] = !empty($l['locked']);
            $a['hidden'] = !empty($l['hidden']);
            $a['name'] = studio_text_prefix((string)($l['name'] ?? ''), 60);
            // Gradient scrim for rectangles: transparent at one end, layer colour at the other.
            $a['fade'] = isset(DESIGN_FADES[(string)($l['fade'] ?? '')]) && $l['type'] === 'rect' ? $l['fade'] : '';
            // Effects (see DesignEffects.php). Unknown names fall back to none, like any other enumerated property.
            $pick = static fn(string $key, array $allowed, array $types): string => in_array($l['type'], $types, true) && is_string($l[$key] ?? null) && isset($allowed[$l[$key]]) ? $l[$key] : '';
            $a['mask'] = $pick('mask', DESIGN_MASKS, ['image', 'rect']);
            $a['texture'] = $pick('texture', DESIGN_TEXTURES, ['rect']);
            $a['blend'] = $pick('blend', DESIGN_BLENDS, ['image', 'rect', 'circle']);
            $a['duoDark'] = $l['type'] === 'image' ? $color($l['duoDark'] ?? '', null, true) : '';
            $a['duoLight'] = $a['duoDark'] !== '' ? $color($l['duoLight'] ?? '#ffffff') : '';
            $a['depth'] = in_array($l['type'], ['image', 'rect', 'circle'], true) ? $num($l['depth'] ?? 0, 0, 1, 0) : 0.0;
            $a['highlight'] = $l['type'] === 'text' ? studio_text_prefix((string)($l['highlight'] ?? ''), 200) : '';
            $a['highlightColor'] = $a['highlight'] !== '' ? $color($l['highlightColor'] ?? '#ffd23f') : '';
            $a['highlightStyle'] = $a['highlight'] !== '' && isset(DESIGN_HIGHLIGHTS[(string)($l['highlightStyle'] ?? '')]) ? $l['highlightStyle'] : ($a['highlight'] !== '' ? 'color' : '');
            $layers[] = $a;
        }
        $out[] = ['background' => $color($p['background'] ?? ''), 'background2' => $color($p['background2'] ?? '', null, true), 'layers' => $layers];
    }
    return ['format' => $format, 'pages' => $out];
}

/** Collect referenced media so the caller can authorise them. */
function studio_document_media(array $doc): array {
    $assets = $resources = [];
    foreach ($doc['pages'] as $p) foreach ($p['layers'] as $l) if ($l['type'] === 'image') {
        if ($l['resource']) $resources[] = $l['resource']; elseif ($l['asset']) $assets[] = $l['asset']; else throw new InvalidArgumentException('Imagen sin origen');
    }
    return [array_values(array_unique($assets)), array_values(array_unique($resources))];
}
