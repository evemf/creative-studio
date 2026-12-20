<?php
declare(strict_types=1);

/**
 * Library intelligence: what a resource really shows and how it can be used.
 *
 * Three independent sources, combined into one profile:
 *  1. Visual analysis on the actual pixels (GD, no network, always available):
 *     palette, luminance, transparency, free areas for text, blank surfaces
 *     (signs, pages, walls), split compositions and separable phases.
 *  2. The vision agent (free Cloudflare quota for shared media, own Ollama for
 *     private media): objects, themes, moods, style and editorial ideas.
 *  3. File and folder names, only as complementary evidence.
 * Concepts are multilingual (ca/es/en) so a search in any language finds them.
 */

/** Concept => terms in Catalan, Spanish and English (accent-free, lower case; multiword allowed). */
function library_lexicon(): array {
    static $lex = null;
    if ($lex !== null) return $lex;
    $raw = [
        'christmas' => ['nadal', 'nadales', 'navidad', 'navideno', 'christmas', 'xmas', 'noel', 'pessebre', 'belen', 'arbol de navidad', 'tio de nadal', 'tio', 'papa noel', 'santa claus', 'estrella de navidad'],
        'kings' => ['reis', 'reyes', 'reyes magos', 'reis mags', 'three kings', 'wise men', 'carta a los reyes', 'cartareyes', 'epifania', 'epiphany'],
        'new_year' => ['any nou', 'ano nuevo', 'nochevieja', 'cap d any', 'new year', 'uvas', 'campanadas'],
        'autumn' => ['tardor', 'otono', 'autumn', 'fall', 'castanyada', 'castanada', 'castanya', 'castana', 'chestnut', 'panellets', 'hojas secas'],
        'winter' => ['hivern', 'invierno', 'winter', 'neu', 'nieve', 'snow', 'nevado', 'frio', 'fred', 'muneco de nieve', 'snowman'],
        'spring' => ['primavera', 'spring', 'flors', 'flores', 'flowers', 'floracion', 'blossom', 'sant jordi'],
        'summer' => ['estiu', 'verano', 'summer', 'vacances', 'vacaciones', 'holidays', 'sombrilla', 'parasol'],
        'beach' => ['platja', 'playa', 'beach', 'sorra', 'arena', 'sand', 'costa', 'coast', 'orilla', 'shore'],
        'sea' => ['mar', 'mares', 'sea', 'ocean', 'oceano', 'onades', 'olas', 'waves', 'barco', 'vaixell', 'boat', 'yate', 'yacht'],
        'river' => ['riu', 'rio', 'river', 'aigua', 'agua', 'water', 'arroyo', 'stream', 'cascada', 'waterfall'],
        'mountain' => ['muntanya', 'montana', 'mountain', 'montserrat', 'cim', 'cumbre', 'peak', 'paisaje', 'paisatge', 'landscape'],
        'sky' => ['cel', 'cielo', 'sky', 'nubes', 'nuvols', 'clouds', 'celestial', 'heaven', 'paradis', 'paraiso'],
        'night_sky' => ['estrelles', 'estrellas', 'stars', 'estellado', 'estrellado', 'via lactea', 'milky way', 'galaxia', 'galaxy', 'astronomia', 'astronomy', 'univers', 'universo', 'universe', 'nit', 'noche', 'night'],
        'sunset' => ['posta de sol', 'atardecer', 'sunset', 'capvespre', 'ocaso', 'golden hour', 'puesta de sol', 'amanecer', 'sunrise'],
        'rain' => ['pluja', 'lluvia', 'rain', 'plou', 'llueve', 'tormenta', 'storm', 'paraguas', 'umbrella'],
        'fire' => ['foc', 'fuego', 'fire', 'llamas', 'flames', 'infierno', 'infern', 'hell', 'brasas', 'chimenea', 'xemeneia', 'fireplace'],
        'sport' => ['esport', 'deporte', 'sport', 'sports', 'pilota', 'pelota', 'balon', 'ball', 'futbol', 'football', 'soccer', 'basquet', 'baloncesto', 'basketball', 'tenis', 'tennis', 'golf', 'voleibol', 'volleyball', 'rugby', 'beisbol', 'baseball', 'billar', 'billiards', 'hockey', 'cricket', 'competicion', 'competition'],
        'fitness' => ['gimnas', 'gimnasio', 'gym', 'fitness', 'entrenament', 'entrenamiento', 'training', 'workout', 'pesas', 'weights', 'ejercicio', 'exercici', 'exercise'],
        'dance' => ['ball', 'baile', 'dance', 'dancing', 'zumba', 'bailar', 'ballar', 'coreografia'],
        'party' => ['festa', 'fiesta', 'party', 'disco', 'discoteca', 'nightclub', 'club', 'neon', 'celebracio', 'celebracion', 'celebration', 'brindis', 'toast', 'cheers'],
        'food' => ['menjar', 'comida', 'food', 'gastronomia', 'gastronomy', 'plat', 'plato', 'dish', 'cuina', 'cocina', 'cooking', 'restaurant', 'restaurante', 'cena', 'sopar', 'dinner', 'dinar', 'almuerzo', 'lunch', 'postre', 'dessert'],
        'wine' => ['vi', 'vino', 'wine', 'copa', 'copas', 'glass', 'cava', 'champan', 'champagne', 'enologia', 'bodega'],
        'drink' => ['beguda', 'bebida', 'drink', 'coctel', 'cocktail', 'zumo', 'juice', 'cafe', 'coffee', 'te', 'tea'],
        'beauty' => ['bellesa', 'belleza', 'beauty', 'maquillatge', 'maquillaje', 'makeup', 'cosmetica', 'cosmetics', 'pintalabios', 'lipstick', 'brochas', 'brushes', 'perfume'],
        'hygiene' => ['dutxa', 'ducha', 'shower', 'bany', 'bano', 'bathroom', 'higiene', 'hygiene', 'jabon', 'sabo', 'soap', 'toalla', 'tovallola', 'towel'],
        'pool' => ['piscina', 'pool', 'swimming', 'natacion', 'natacio', 'cesped', 'gespa', 'lawn'],
        'reading' => ['lectura', 'llegir', 'leer', 'reading', 'llibre', 'libro', 'book', 'books', 'novela', 'novel', 'biblioteca', 'library', 'literatura', 'literature', 'poesia', 'poetry', 'poema', 'poem', 'cita', 'quote'],
        'notebook' => ['llibreta', 'libreta', 'notebook', 'quadern', 'cuaderno', 'pagina', 'page', 'paper', 'papel', 'hoja en blanco', 'blank page', 'diario', 'diary', 'agenda'],
        'board' => ['pissarra', 'pizarra', 'blackboard', 'chalkboard', 'whiteboard', 'tiza', 'guix', 'chalk', 'aula', 'classroom', 'escola', 'escuela', 'school', 'educacio', 'educacion', 'education', 'leccion', 'lesson'],
        'office' => ['oficina', 'office', 'documents', 'documentos', 'papers', 'papeles', 'escritorio', 'escriptori', 'desk', 'feina', 'trabajo', 'work', 'productividad', 'productivity', 'portatil', 'laptop'],
        'home' => ['casa', 'llar', 'hogar', 'home', 'salo', 'salon', 'living room', 'sofa', 'sala', 'televisio', 'television', 'tv', 'manta', 'blanket', 'mantas', 'calcetines', 'mitjons', 'socks'],
        'rest' => ['descans', 'descanso', 'rest', 'llit', 'cama', 'bed', 'dormir', 'sleep', 'son', 'sueno', 'relax', 'relaxacio', 'relajacion', 'siesta'],
        'sadness' => ['tristesa', 'tristeza', 'sadness', 'sad', 'trist', 'triste', 'plorar', 'llorar', 'cry', 'crying', 'llagrimes', 'lagrimas', 'tears', 'pena', 'dolor', 'mencry', 'womancry'],
        'joy' => ['alegria', 'joy', 'happy', 'feliz', 'felic', 'sonrisa', 'somriure', 'smile', 'riure', 'reir', 'laugh', 'amics', 'amigos', 'friends', 'amistad', 'amistat', 'friendship'],
        'love' => ['amor', 'love', 'romantic', 'romantico', 'romanticas', 'parella', 'pareja', 'couple', 'enamorats', 'enamorados', 'san valentin', 'sant valenti', 'valentine', 'cita romantica', 'banco', 'banc', 'bench'],
        'duality' => ['yin', 'yang', 'yinyang', 'yinyan', 'dualidad', 'dualitat', 'duality', 'opuestos', 'oposats', 'opposites', 'equilibrio', 'equilibri', 'balance', 'blanco y negro', 'blanc i negre', 'black and white', 'cielo e infierno'],
        'sign' => ['cartell', 'cartel', 'sign', 'pancarta', 'banner', 'placard', 'letrero', 'rotulo', 'mockup', 'pizarra en blanco', 'blank sign', 'cartro', 'carton', 'cardboard'],
        'wall' => ['paret', 'pared', 'wall', 'mur', 'muro', 'ladrillo', 'maon', 'brick', 'paredblanca', 'parednegra'],
        'person' => ['persona', 'person', 'people', 'gente', 'gent', 'home', 'hombre', 'man', 'dona', 'mujer', 'woman', 'retrato', 'retrat', 'portrait', 'pers'],
        'nature' => ['natura', 'naturaleza', 'nature', 'bosc', 'bosque', 'forest', 'arbre', 'arbol', 'tree', 'verd', 'verde', 'green', 'medio ambiente', 'medi ambient', 'environment', 'ecologia', 'ecology', 'sostenibilidad', 'sustainability'],
        'plant' => ['planta', 'plant', 'llavor', 'semilla', 'seed', 'brot', 'brote', 'sprout', 'germinacio', 'germinacion', 'germination', 'fulla', 'hoja', 'leaf', 'leaves', 'girasol', 'gira-sol', 'sunflower', 'botanica', 'botany', 'jardin', 'jardi', 'garden'],
        'insect' => ['papallona', 'mariposa', 'butterfly', 'monarca', 'monarch', 'eruga', 'oruga', 'caterpillar', 'crisalida', 'chrysalis', 'capullo', 'pupa', 'insecte', 'insecto', 'insect', 'metamorfosi', 'metamorfosis', 'metamorphosis'],
        'growth' => ['creixement', 'crecimiento', 'growth', 'evolucio', 'evolucion', 'evolution', 'transformacio', 'transformacion', 'transformation', 'proces', 'proceso', 'process', 'etapa', 'etapas', 'stages', 'fase', 'fases', 'phases', 'cicle de vida', 'ciclo de vida', 'life cycle', 'secuencia', 'sequence', 'sequencies'],
        'animal' => ['animal', 'animals', 'animales', 'gos', 'perro', 'dog', 'gat', 'gato', 'cat', 'mascota', 'pet'],
        'city' => ['ciutat', 'ciudad', 'city', 'carrer', 'calle', 'street', 'poble', 'pueblo', 'village', 'urbano', 'urban', 'arquitectura', 'architecture'],
        'music' => ['musica', 'music', 'concert', 'concierto', 'cancion', 'canco', 'song', 'dj', 'altavoz', 'speaker'],
        'technology' => ['tecnologia', 'technology', 'ordinador', 'ordenador', 'computer', 'mobil', 'movil', 'smartphone', 'pantalla', 'screen', 'digital'],
        'health' => ['salut', 'salud', 'health', 'benestar', 'bienestar', 'wellbeing', 'wellness', 'cuidado', 'cura', 'care'],
        'education' => ['aprendre', 'aprender', 'learn', 'learning', 'formacio', 'formacion', 'training course', 'microformacion', 'curs', 'curso', 'course', 'consejo', 'consell', 'tip', 'tips'],
    ];
    $lex = [];
    foreach ($raw as $concept => $terms) $lex[$concept] = array_values(array_unique(array_map('library_fold', $terms)));
    return $lex;
}

/** Human labels for concepts (Spanish UI; Catalan and English stay searchable). */
function library_concept_labels(): array {
    return ['christmas' => 'Navidad', 'kings' => 'Reyes Magos', 'new_year' => 'Año nuevo', 'autumn' => 'Otoño', 'winter' => 'Invierno', 'spring' => 'Primavera', 'summer' => 'Verano',
        'beach' => 'Playa', 'sea' => 'Mar', 'river' => 'Río', 'mountain' => 'Montaña y paisaje', 'sky' => 'Cielo', 'night_sky' => 'Cielo nocturno', 'sunset' => 'Atardecer', 'rain' => 'Lluvia',
        'fire' => 'Fuego', 'sport' => 'Deporte', 'fitness' => 'Entrenamiento', 'dance' => 'Baile', 'party' => 'Fiesta y celebración', 'food' => 'Gastronomía', 'wine' => 'Vino y brindis',
        'drink' => 'Bebidas', 'beauty' => 'Belleza', 'hygiene' => 'Higiene y bienestar', 'pool' => 'Piscina', 'reading' => 'Lectura y literatura', 'notebook' => 'Libretas y páginas',
        'board' => 'Pizarras y aula', 'office' => 'Trabajo y oficina', 'home' => 'Hogar', 'rest' => 'Descanso', 'sadness' => 'Tristeza', 'joy' => 'Alegría y amistad', 'love' => 'Amor y pareja',
        'duality' => 'Dualidad y contraste', 'sign' => 'Carteles y mockups', 'wall' => 'Paredes y superficies', 'person' => 'Personas', 'nature' => 'Naturaleza', 'plant' => 'Plantas',
        'insect' => 'Mariposas e insectos', 'growth' => 'Procesos y crecimiento', 'animal' => 'Animales', 'city' => 'Ciudad', 'music' => 'Música', 'technology' => 'Tecnología',
        'health' => 'Salud', 'education' => 'Educación'];
}

/** Accent-free lower case with single spaces. */
function library_fold(string $s): string {
    $s = mb_strtolower(trim($s));
    $t = class_exists('Normalizer') ? Normalizer::normalize($s, Normalizer::FORM_D) : $s;
    if (is_string($t)) $s = preg_replace('/\p{Mn}+/u', '', $t) ?? $s;
    $s = strtr($s, ['ŀl' => 'l', 'l·l' => 'll', '·' => '', 'ç' => 'c', 'ñ' => 'n', '’' => ' ', "'" => ' ']);
    return trim(preg_replace('/[^a-z0-9]+/', ' ', $s) ?? '');
}

/** Name parts that carry no meaning (prefixes, sizes, versions). */
function library_noise_word(string $w): bool {
    return strlen($w) < 3 || ctype_digit($w) || in_array($w, ['bg', 'amb', 'sec', 'seq', 'img', 'image', 'imagen', 'imatge', 'foto', 'photo', 'png', 'jpg', 'jpeg', 'mp4', 'final', 'copy', 'copia', 'version', 'backgrounds', 'background', 'assets', 'images', 'imagenes', 'no', 'the', 'and', 'del', 'los', 'las', 'les', 'una', 'uno', 'con', 'per', 'para', 'por', 'que', 'des'], true);
}

/** Concepts found in a text, by whole term or by term prefix of a compound word (min. 4 letters). */
function library_concepts_in(string $text): array {
    $fold = ' '.library_fold($text).' ';
    if (trim($fold) === '') return [];
    $words = array_values(array_filter(explode(' ', trim($fold)), static fn($w) => !library_noise_word($w)));
    $found = [];
    foreach (library_lexicon() as $concept => $terms) {
        foreach ($terms as $term) {
            if (str_contains($term, ' ')) { if (str_contains($fold, ' '.$term.' ')) { $found[$concept] = true; break; } continue; }
            foreach ($words as $w) {
                $rest = strlen($w) - strlen($term);
                // Whole word, plural/derived form or compound ("cenavino"), or a truncated long word ("castany").
                if ($w === $term || ($rest > 0 && $rest <= 9 && strlen($term) >= 4 && str_starts_with($w, $term) && (strlen($term) >= 5 || $rest >= 4)) || (strlen($w) >= 6 && strlen($term) - strlen($w) <= 5 && str_starts_with($term, $w))) { $found[$concept] = true; break 2; }
            }
        }
    }
    return array_keys($found);
}

/** Every searchable word of a concept (all languages), for indexes and client-side filters. */
function library_concept_terms(array $concepts): array {
    $lex = library_lexicon(); $labels = library_concept_labels(); $out = [];
    foreach ($concepts as $c) { foreach ($lex[$c] ?? [] as $t) $out[$t] = true; if (isset($labels[$c])) $out[library_fold($labels[$c])] = true; }
    return array_keys($out);
}

// ---------------------------------------------------------------- visual analysis on real pixels

/** Decode an image (or the middle frame of a video) into a GD image, or null. */
function library_decode(string $path, string $mime): ?GdImage {
    if ($mime === 'video/mp4') {
        $tmp = tempnam(sys_get_temp_dir(), 'lib-frame-');
        if ($tmp === false) return null;
        try {
            $ffmpeg = function_exists('studio_setting') ? (string)studio_setting('ffmpeg_binary', '/usr/bin/ffmpeg') : '/usr/bin/ffmpeg';
            require_once __DIR__.'/MediaTools.php';
            foreach (['1','0'] as $at) {
                try {
                    media_ffmpeg($ffmpeg,['-protocol_whitelist','file,pipe','-ss',$at,'-threads','1','-i',$path,'-map','0:v:0','-frames:v','1','-filter_threads','1','-vf','scale=480:480:force_original_aspect_ratio=decrease','-an','-threads','1','-c:v','mjpeg','-f','image2','-update','1',$tmp],15);
                    clearstatcache(true,$tmp);
                    $im=filesize($tmp)?@imagecreatefromjpeg($tmp):false;
                    if($im)return $im;
                }catch(RuntimeException $e){}
            }
            return null;
        } finally { @unlink($tmp); }
    }
    $raw = @file_get_contents($path);
    if (!is_string($raw) || $raw === '') return null;
    $im = @imagecreatefromstring($raw);
    return $im ?: null;
}

/**
 * Deterministic visual profile. Coordinates are fractions of the image (0..1).
 *  palette        dominant colours with share
 *  luminance      mean 0..255 of visible pixels
 *  transparent    share of transparent pixels (cut-outs)
 *  content_box    bounding box of visible content
 *  text_zones     bands ranked by visual calm (best first) with their luminance
 *  panel          largest calm, uniform rectangle (sign, page, wall) or null
 *  split          'vertical' / 'horizontal' when two halves strongly contrast
 *  segments       separable visual parts (several phases in one image)
 */
function library_visual_analysis(string $path, string $mime): array {
    $src = library_decode($path, $mime);
    if (!$src) throw new InvalidArgumentException('Imagen ilegible');
    $W = imagesx($src); $H = imagesy($src);
    $n = 120; $k = min(1, $n / max($W, $H)); $w = max(8, (int)round($W * $k)); $h = max(8, (int)round($H * $k));
    $im = imagecreatetruecolor($w, $h);
    imagealphablending($im, false); imagesavealpha($im, true);
    imagefill($im, 0, 0, imagecolorallocatealpha($im, 0, 0, 0, 127));
    imagecopyresampled($im, $src, 0, 0, 0, 0, $w, $h, $W, $H);
    imagedestroy($src);
    $lum = []; $alpha = []; $rgb = []; $bins = []; $sumL = 0.0; $vis = 0; $transparent = 0;
    $minX = $w; $minY = $h; $maxX = -1; $maxY = -1;
    for ($y = 0; $y < $h; $y++) for ($x = 0; $x < $w; $x++) {
        $c = imagecolorat($im, $x, $y);
        $a = ($c >> 24) & 0x7f; $r = ($c >> 16) & 0xff; $g = ($c >> 8) & 0xff; $b = $c & 0xff;
        $i = $y * $w + $x; $alpha[$i] = $a; $rgb[$i] = [$r, $g, $b];
        $l = 0.2126 * $r + 0.7152 * $g + 0.0722 * $b; $lum[$i] = $l;
        if ($a > 100) { $transparent++; continue; }
        $vis++; $sumL += $l;
        $minX = min($minX, $x); $maxX = max($maxX, $x); $minY = min($minY, $y); $maxY = max($maxY, $y);
        $key = (($r >> 5) << 6) | (($g >> 5) << 3) | ($b >> 5);
        $bins[$key] ??= [0, 0, 0, 0]; $bins[$key][0]++; $bins[$key][1] += $r; $bins[$key][2] += $g; $bins[$key][3] += $b;
    }
    imagedestroy($im);
    $total = $w * $h;
    $transparentShare = $transparent / $total;
    $isCutout = $mime === 'image/png' && $transparentShare > 0.08;
    // Local detail: mean absolute luminance step to right and bottom neighbours.
    $detail = [];
    for ($y = 0; $y < $h; $y++) for ($x = 0; $x < $w; $x++) {
        $i = $y * $w + $x; $d = 0.0; $m = 0;
        if ($x + 1 < $w) { $d += abs($lum[$i] - $lum[$i + 1]); $m++; }
        if ($y + 1 < $h) { $d += abs($lum[$i] - $lum[$i + $w]); $m++; }
        $detail[$i] = $m ? $d / $m : 0.0;
    }
    arsort($bins);
    $palette = [];
    foreach (array_slice($bins, 0, 12, true) as $bin) {
        $hex = sprintf('#%02x%02x%02x', (int)round($bin[1] / $bin[0]), (int)round($bin[2] / $bin[0]), (int)round($bin[3] / $bin[0]));
        $dup = false;
        foreach ($palette as &$p) if (library_color_distance($p['hex'], $hex) < 48) { $p['share'] += $bin[0] / max(1, $vis); $dup = true; break; }
        unset($p);
        if (!$dup) $palette[] = ['hex' => $hex, 'share' => $bin[0] / max(1, $vis)];
        if (count($palette) >= 5) break;
    }
    usort($palette, static fn($a, $b) => $b['share'] <=> $a['share']);
    foreach ($palette as &$p) $p['share'] = round($p['share'], 3); unset($p);
    // Bands where text can sit: calm (low detail) and, for cut-outs, empty.
    $band = static function (float $x0, float $y0, float $x1, float $y1) use ($w, $h, $lum, $alpha, $detail): array {
        $sx = (int)floor($x0 * $w); $ex = max($sx + 1, (int)ceil($x1 * $w)); $sy = (int)floor($y0 * $h); $ey = max($sy + 1, (int)ceil($y1 * $h));
        $d = 0.0; $l = 0.0; $l2 = 0.0; $empty = 0; $m = 0;
        for ($y = $sy; $y < $ey; $y++) for ($x = $sx; $x < $ex; $x++) { $i = $y * $w + $x; $m++; if ($alpha[$i] > 100) { $empty++; continue; } $d += $detail[$i]; $l += $lum[$i]; $l2 += $lum[$i] * $lum[$i]; }
        $vis = max(1, $m - $empty); $mean = $l / $vis;
        return ['detail' => round($d / $vis, 2), 'luminance' => (int)round($mean), 'spread' => (int)round(sqrt(max(0, $l2 / $vis - $mean * $mean))), 'empty' => round($empty / max(1, $m), 3)];
    };
    $zones = [];
    foreach (['top' => [0, 0, 1, 0.34], 'bottom' => [0, 0.66, 1, 1], 'middle' => [0, 0.33, 1, 0.67], 'left' => [0, 0, 0.45, 1], 'right' => [0.55, 0, 1, 1]] as $name => $r) {
        $z = $band(...$r) + ['name' => $name];
        // Calm = little detail and an even tone; empty areas of a cut-out are the calmest.
        $z['calm'] = round(max(0, 100 - $z['detail'] * 6 - $z['spread'] * 0.6) * (1 - $z['empty']) + 100 * $z['empty'], 1);
        $zones[] = $z;
    }
    usort($zones, static fn($a, $b) => $b['calm'] <=> $a['calm']);
    // Largest calm uniform rectangle (maximal rectangle in a binary matrix).
    $flat = [];
    for ($y = 0; $y < $h; $y++) for ($x = 0; $x < $w; $x++) { $i = $y * $w + $x; $flat[$i] = $alpha[$i] <= 60 && $detail[$i] < 4.5 ? 1 : 0; }
    $panel = library_max_rectangle($flat, $w, $h);
    if ($panel) {
        [$px, $py, $pw, $ph] = $panel; $sum = [0, 0, 0]; $l = 0.0; $m = 0;
        for ($y = $py; $y < $py + $ph; $y++) for ($x = $px; $x < $px + $pw; $x++) { $c = $rgb[$y * $w + $x]; $sum[0] += $c[0]; $sum[1] += $c[1]; $sum[2] += $c[2]; $l += $lum[$y * $w + $x]; $m++; }
        $mean = [$sum[0] / $m, $sum[1] / $m, $sum[2] / $m];
        // Grow over connected pixels of the same surface (texture, soft light), then inset slightly.
        $queue = [($py + intdiv($ph, 2)) * $w + $px + intdiv($pw, 2)]; $seen = [$queue[0] => true]; $gx0 = $px; $gy0 = $py; $gx1 = $px + $pw - 1; $gy1 = $py + $ph - 1;
        while ($queue) {
            $j = array_pop($queue); $x = $j % $w; $y = intdiv($j, $w);
            $gx0 = min($gx0, $x); $gx1 = max($gx1, $x); $gy0 = min($gy0, $y); $gy1 = max($gy1, $y);
            foreach ([[1, 0], [-1, 0], [0, 1], [0, -1]] as [$dx, $dy]) {
                $nx = $x + $dx; $ny = $y + $dy; if ($nx < 0 || $ny < 0 || $nx >= $w || $ny >= $h) continue;
                $k = $ny * $w + $nx; if (isset($seen[$k])) continue; $seen[$k] = true;
                if ($alpha[$k] <= 60 && library_color_distance_rgb($rgb[$k], $mean) < 42) $queue[] = $k;
            }
        }
        $filled = count($seen);
        if (($gx1 - $gx0 + 1) * ($gy1 - $gy0 + 1) < $total * 0.7 && $filled < $total * 0.7) {
            $ix = (int)round(($gx1 - $gx0 + 1) * 0.04); $iy = (int)round(($gy1 - $gy0 + 1) * 0.05);
            [$px, $py, $pw, $ph] = [$gx0 + $ix, $gy0 + $iy, max(1, $gx1 - $gx0 + 1 - 2 * $ix), max(1, $gy1 - $gy0 + 1 - 2 * $iy)];
        }
        $area = ($pw * $ph) / $total;
        $panel = $area >= 0.06 && $pw >= $w * 0.22 && $ph >= $h * 0.12 ? ['x' => round($px / $w, 3), 'y' => round($py / $h, 3), 'w' => round($pw / $w, 3), 'h' => round($ph / $h, 3), 'area' => round($area, 3),
            'color' => sprintf('#%02x%02x%02x', (int)round($sum[0] / $m), (int)round($sum[1] / $m), (int)round($sum[2] / $m)), 'luminance' => (int)round($l / $m)] : null;
    }
    // Split composition: two halves of opposite tone, each fairly even.
    $split = null;
    $L = $band(0, 0, 0.5, 1); $R = $band(0.5, 0, 1, 1); $T = $band(0, 0, 1, 0.5); $B = $band(0, 0.5, 1, 1);
    if (!$isCutout && abs($L['luminance'] - $R['luminance']) > 85) $split = ['axis' => 'vertical', 'first' => $L['luminance'], 'second' => $R['luminance']];
    elseif (!$isCutout && abs($T['luminance'] - $B['luminance']) > 110) $split = ['axis' => 'horizontal', 'first' => $T['luminance'], 'second' => $B['luminance']];
    // Separable parts: connected components of visible pixels (cut-outs) or of non-background pixels.
    $segments = [];
    $plainBackground = !$isCutout && library_background_is_plain($rgb, $alpha, $w, $h);
    if ($isCutout || $plainBackground) {
        $bg = $rgb[0];
        $mask = [];
        for ($i = 0; $i < $total; $i++) $mask[$i] = $isCutout ? ($alpha[$i] <= 100 ? 1 : 0) : (library_color_distance_rgb($rgb[$i], $bg) > 40 ? 1 : 0);
        $segments = library_components($mask, $w, $h);
    }
    // White box inside a "transparent" PNG, or an object photographed on a plain light background.
    $matte = false;
    if ($maxX >= 0 && ($isCutout || $plainBackground)) {
        $edge = 0; $white = 0;
        for ($x = $minX; $x <= $maxX; $x++) foreach ([$minY, $maxY] as $y) { $i = $y * $w + $x; if ($alpha[$i] > 100) continue; $edge++; if (min($rgb[$i]) > 205 && $detail[$i] < 8) $white++; }
        for ($y = $minY; $y <= $maxY; $y++) foreach ([$minX, $maxX] as $x) { $i = $y * $w + $x; if ($alpha[$i] > 100) continue; $edge++; if (min($rgb[$i]) > 205 && $detail[$i] < 8) $white++; }
        $matte = $edge > 20 && $white / $edge > 0.55;
    }
    $content = $maxX >= 0 ? ['x' => round($minX / $w, 3), 'y' => round($minY / $h, 3), 'w' => round(($maxX - $minX + 1) / $w, 3), 'h' => round(($maxY - $minY + 1) / $h, 3)] : ['x' => 0, 'y' => 0, 'w' => 1, 'h' => 1];
    $meanL = $vis ? $sumL / $vis : 0;
    $tags = [];
    if ($isCutout) $tags[] = 'fondo transparente';
    $tags[] = $meanL < 70 ? 'tonos oscuros' : ($meanL > 185 ? 'tonos luminosos' : 'tonos medios');
    $warm = 0.0; $sat = 0.0;
    foreach ($palette as $p) { [$r, $g, $b] = library_hex_rgb($p['hex']); $warm += ($r - $b) * $p['share']; $sat += (max($r, $g, $b) - min($r, $g, $b)) * $p['share']; }
    if ($warm > 35) $tags[] = 'colores cálidos'; elseif ($warm < -25) $tags[] = 'colores fríos';
    if ($sat < 25) $tags[] = 'colores neutros'; elseif ($sat > 110) $tags[] = 'colores vivos';
    if ($panel && $panel['area'] > 0.18) $tags[] = 'espacio para texto';
    if ($split) $tags[] = 'composición dividida';
    if (count($segments) >= 2) $tags[] = 'varias fases';
    return ['version' => 2, 'width' => $W, 'height' => $H, 'orientation' => $W > $H * 1.15 ? 'landscape' : ($H > $W * 1.15 ? 'portrait' : 'square'),
        'palette' => $palette, 'luminance' => (int)round($meanL), 'transparent' => round($transparentShare, 3), 'cutout' => $isCutout, 'content_box' => $content,
        'text_zones' => $zones, 'panel' => $panel, 'split' => $split, 'segments' => $segments, 'matte' => $matte, 'plain_background' => $plainBackground, 'tags' => $tags];
}

function library_background_is_plain(array $rgb, array $alpha, int $w, int $h): bool {
    $corners = [$rgb[0], $rgb[$w - 1], $rgb[($h - 1) * $w], $rgb[$h * $w - 1]];
    foreach ($corners as $c) if (library_color_distance_rgb($c, $corners[0]) > 30 || array_sum($c) / 3 < 200) return false;
    return true;
}

/** Largest all-ones rectangle: [x,y,w,h] in grid units, or null. */
function library_max_rectangle(array $m, int $w, int $h): ?array {
    $heights = array_fill(0, $w, 0); $best = null; $bestArea = 0;
    for ($y = 0; $y < $h; $y++) {
        for ($x = 0; $x < $w; $x++) $heights[$x] = $m[$y * $w + $x] ? $heights[$x] + 1 : 0;
        $stack = [];
        for ($x = 0; $x <= $w; $x++) {
            $cur = $x < $w ? $heights[$x] : 0;
            while ($stack && $heights[end($stack)] >= $cur) {
                $top = array_pop($stack); $height = $heights[$top];
                $left = $stack ? end($stack) + 1 : 0; $width = $x - $left;
                if ($height * $width > $bestArea) { $bestArea = $height * $width; $best = [$left, $y - $height + 1, $width, $height]; }
            }
            $stack[] = $x;
        }
    }
    return $bestArea > 0 ? $best : null;
}

/** Connected components (8-neighbourhood) with at least 4 % of the visible area, ordered left→right, top→bottom. */
function library_components(array $mask, int $w, int $h): array {
    $seen = []; $parts = []; $visible = array_sum($mask);
    if ($visible === 0) return [];
    for ($i = 0; $i < $w * $h; $i++) {
        if (!$mask[$i] || isset($seen[$i])) continue;
        $queue = [$i]; $seen[$i] = true; $minX = $w; $minY = $h; $maxX = 0; $maxY = 0; $count = 0;
        while ($queue) {
            $j = array_pop($queue); $x = $j % $w; $y = intdiv($j, $w); $count++;
            $minX = min($minX, $x); $maxX = max($maxX, $x); $minY = min($minY, $y); $maxY = max($maxY, $y);
            for ($dy = -1; $dy <= 1; $dy++) for ($dx = -1; $dx <= 1; $dx++) {
                $nx = $x + $dx; $ny = $y + $dy;
                if ($nx < 0 || $ny < 0 || $nx >= $w || $ny >= $h) continue;
                $k = $ny * $w + $nx;
                if ($mask[$k] && !isset($seen[$k])) { $seen[$k] = true; $queue[] = $k; }
            }
        }
        if ($count >= $visible * 0.04 && $count >= 12) $parts[] = ['x' => round($minX / $w, 3), 'y' => round($minY / $h, 3), 'w' => round(($maxX - $minX + 1) / $w, 3), 'h' => round(($maxY - $minY + 1) / $h, 3), 'share' => round($count / $visible, 3)];
    }
    if (count($parts) < 2) return [];
    // Reading order: rows first when parts are stacked, otherwise columns.
    $horizontal = (max(array_column($parts, 'x')) - min(array_column($parts, 'x'))) >= (max(array_column($parts, 'y')) - min(array_column($parts, 'y')));
    usort($parts, static fn($a, $b) => $horizontal ? [$a['x'], $a['y']] <=> [$b['x'], $b['y']] : [$a['y'], $a['x']] <=> [$b['y'], $b['x']]);
    return array_slice($parts, 0, 8);
}

function library_hex_rgb(string $hex): array { return [hexdec(substr($hex, 1, 2)), hexdec(substr($hex, 3, 2)), hexdec(substr($hex, 5, 2))]; }
function library_color_distance_rgb(array $a, array $b): float { return sqrt(($a[0] - $b[0]) ** 2 + ($a[1] - $b[1]) ** 2 + ($a[2] - $b[2]) ** 2); }
function library_color_distance(string $a, string $b): float { return library_color_distance_rgb(library_hex_rgb($a), library_hex_rgb($b)); }

// ---------------------------------------------------------------- derived cut-outs and phases

/**
 * Remove a plain light background connected to the borders (or to existing transparency),
 * with a soft edge. Works in place on a true-colour image with alpha; returns removed share.
 */
function library_matte_remove(GdImage $im): float {
    $w = imagesx($im); $h = imagesy($im); $n = $w * $h;
    imagealphablending($im, false); imagesavealpha($im, true);
    $bg = [0, 0, 0]; $cnt = 0; $px = [];
    for ($y = 0; $y < $h; $y++) for ($x = 0; $x < $w; $x++) { $c = imagecolorat($im, $x, $y); $px[$y * $w + $x] = $c; }
    $isBg = static function (int $c) use (&$bg): bool { if ((($c >> 24) & 0x7f) > 100) return true; $r = ($c >> 16) & 0xff; $g = ($c >> 8) & 0xff; $b = $c & 0xff; return abs($r - $bg[0]) + abs($g - $bg[1]) + abs($b - $bg[2]) < 48; };
    // Background colour: light visible pixels on the outer ring of the image or next to transparency.
    for ($i = 0; $i < $n; $i += 7) { $c = $px[$i]; if ((($c >> 24) & 0x7f) > 100) continue; $x = $i % $w; $y = intdiv($i, $w);
        $near = $x < 3 || $y < 3 || $x >= $w - 3 || $y >= $h - 3 || ($x > 0 && ((($px[$i - 1] >> 24) & 0x7f) > 100));
        $r = ($c >> 16) & 0xff; $g = ($c >> 8) & 0xff; $b = $c & 0xff;
        if ($near && min($r, $g, $b) > 200) { $bg[0] += $r; $bg[1] += $g; $bg[2] += $b; $cnt++; } }
    if ($cnt < 10) return 0.0;
    $bg = [$bg[0] / $cnt, $bg[1] / $cnt, $bg[2] / $cnt];
    $mark = str_repeat("\0", $n); $stack = [];
    for ($x = 0; $x < $w; $x++) { $stack[] = $x; $stack[] = ($h - 1) * $w + $x; }
    for ($y = 0; $y < $h; $y++) { $stack[] = $y * $w; $stack[] = $y * $w + $w - 1; }
    for ($i = 0; $i < $n; $i++) if ((($px[$i] >> 24) & 0x7f) > 100) $stack[] = $i;
    $removed = 0;
    while ($stack) {
        $i = array_pop($stack);
        if ($mark[$i] !== "\0" || !$isBg($px[$i])) continue;
        $mark[$i] = "\1"; $removed++;
        $x = $i % $w;
        if ($x > 0) $stack[] = $i - 1; if ($x < $w - 1) $stack[] = $i + 1;
        if ($i >= $w) $stack[] = $i - $w; if ($i < $n - $w) $stack[] = $i + $w;
    }
    $clear = imagecolorallocatealpha($im, 0, 0, 0, 127);
    for ($i = 0; $i < $n; $i++) {
        $x = $i % $w; $y = intdiv($i, $w);
        if ($mark[$i] === "\1") { imagesetpixel($im, $x, $y, $clear); continue; }
        // Soft edge: pixels touching removed background become partly transparent when light.
        $touch = ($x > 0 && $mark[$i - 1] === "\1") || ($x < $w - 1 && $mark[$i + 1] === "\1") || ($i >= $w && $mark[$i - $w] === "\1") || ($i < $n - $w && $mark[$i + $w] === "\1");
        if ($touch) { $c = $px[$i]; $r = ($c >> 16) & 0xff; $g = ($c >> 8) & 0xff; $b = $c & 0xff; $a = ($c >> 24) & 0x7f;
            $light = max(0, min(1, (min($r, $g, $b) - 150) / 90)); imagesetpixel($im, $x, $y, imagecolorallocatealpha($im, $r, $g, $b, max($a, (int)round(80 * $light)))); }
    }
    return $removed / $n;
}

/** Crop to visible content with a small margin. */
function library_trim(GdImage $im, float $margin = 0.03): GdImage {
    $w = imagesx($im); $h = imagesy($im); $minX = $w; $minY = $h; $maxX = -1; $maxY = -1;
    for ($y = 0; $y < $h; $y += 2) for ($x = 0; $x < $w; $x += 2) if (((imagecolorat($im, $x, $y) >> 24) & 0x7f) < 100) { $minX = min($minX, $x); $maxX = max($maxX, $x); $minY = min($minY, $y); $maxY = max($maxY, $y); }
    if ($maxX < 0) return $im;
    $mx = (int)round(($maxX - $minX) * $margin) + 2; $my = (int)round(($maxY - $minY) * $margin) + 2;
    $x0 = max(0, $minX - $mx); $y0 = max(0, $minY - $my); $x1 = min($w, $maxX + $mx); $y1 = min($h, $maxY + $my);
    $out = imagecreatetruecolor($x1 - $x0, $y1 - $y0); imagealphablending($out, false); imagesavealpha($out, true);
    imagecopy($out, $im, 0, 0, $x0, $y0, $x1 - $x0, $y1 - $y0);
    return $out;
}

/**
 * Derived images of an original, never replacing it:
 *  - one clean cut-out when the "transparent" PNG carries a white box or the object sits on a plain background;
 *  - one image per phase when a single picture contains several separable phases.
 * Returns [['kind' => 'cutout'|'segment', 'index' => n, 'png' => bytes]].
 */
function library_derive_parts(string $path, array $visual, int $maxSide = 1200): array {
    $src = library_decode($path, 'image/png');
    if (!$src) return [];
    $W = imagesx($src); $H = imagesy($src); $k = min(1, $maxSide / max($W, $H));
    $im = imagecreatetruecolor(max(1, (int)round($W * $k)), max(1, (int)round($H * $k)));
    imagealphablending($im, false); imagesavealpha($im, true); imagefill($im, 0, 0, imagecolorallocatealpha($im, 0, 0, 0, 127));
    imagecopyresampled($im, $src, 0, 0, 0, 0, imagesx($im), imagesy($im), $W, $H); imagedestroy($src);
    $out = []; $png = static function (GdImage $g): string { ob_start(); imagepng($g, null, 7); return (string)ob_get_clean(); };
    $segments = $visual['segments'] ?? [];
    if (count($segments) >= 2) {
        foreach ($segments as $i => $sg) {
            $w = imagesx($im); $h = imagesy($im); $pad = 0.02;
            $x0 = (int)max(0, floor(($sg['x'] - $pad) * $w)); $y0 = (int)max(0, floor(($sg['y'] - $pad) * $h));
            $x1 = (int)min($w, ceil(($sg['x'] + $sg['w'] + $pad) * $w)); $y1 = (int)min($h, ceil(($sg['y'] + $sg['h'] + $pad) * $h));
            if ($x1 - $x0 < 64 || $y1 - $y0 < 64) continue;
            $crop = imagecreatetruecolor($x1 - $x0, $y1 - $y0); imagealphablending($crop, false); imagesavealpha($crop, true);
            imagecopy($crop, $im, 0, 0, $x0, $y0, $x1 - $x0, $y1 - $y0);
            if (!empty($visual['matte']) || !($visual['cutout'] ?? false)) library_matte_remove($crop);
            $t = library_trim($crop); $out[] = ['kind' => 'segment', 'index' => $i + 1, 'png' => $png($t)];
            if ($t !== $crop) imagedestroy($t); imagedestroy($crop);
        }
    } elseif (!empty($visual['matte'])) {
        $share = library_matte_remove($im);
        if ($share > 0.03) { $t = library_trim($im); $out[] = ['kind' => 'cutout', 'index' => 0, 'png' => $png($t)]; if ($t !== $im) imagedestroy($t); }
    }
    imagedestroy($im);
    return $out;
}

// ---------------------------------------------------------------- combined profile

/** Words of the file name and folders, minus noise. Complementary evidence only. */
function library_name_words(array $p, string $fallback = ''): array {
    $text = implode(' ', array_filter([(string)($p['display_title'] ?? ''), (string)($p['source_path'] ?? ''), $fallback]));
    return array_values(array_unique(array_filter(explode(' ', library_fold($text)), static fn($w) => !library_noise_word($w))));
}

/**
 * Combined profile of a resource: concepts with the evidence that supports them,
 * the visual archetype and whether the agent has looked at it.
 */
function library_profile(array $row): array {
    $p = is_array($row['provenance'] ?? null) ? $row['provenance'] : (json_decode((string)($row['provenance'] ?? ''), true) ?: []);
    $semantic = is_array($p['semantic'] ?? null) ? $p['semantic'] : [];
    $visual = is_array($p['visual'] ?? null) ? $p['visual'] : (is_array($semantic['visual'] ?? null) ? $semantic['visual'] : []);
    $concepts = [];
    $add = static function (array $list, string $source) use (&$concepts) { foreach ($list as $c) $concepts[$c][$source] = true; };
    $ready = ($semantic['status'] ?? '') === 'ready';
    if ($ready) {
        $add(library_concepts_in(implode(' ', array_merge([(string)($semantic['description'] ?? '')], (array)($semantic['tags'] ?? []), (array)($semantic['objects'] ?? []), (array)($semantic['themes'] ?? []), (array)($semantic['setting'] ?? []), (array)($semantic['tags_en'] ?? []), (array)($semantic['tags_ca'] ?? []), (array)($semantic['actions'] ?? []), (array)($semantic['motion'] ?? [])))), 'vision');
        $add(array_values(array_intersect((array)($semantic['concepts'] ?? []), array_keys(library_lexicon()))), 'vision');
    }
    $add(library_concepts_in(implode(' ', array_merge(library_name_words($p, (string)($row['original_name'] ?? '')), (array)($p['tags'] ?? [])))), 'name');
    $add(library_concepts_in((string)($p['description'] ?? '')), 'editor');
    $add(array_values(array_intersect((array)($p['concepts'] ?? []), array_keys(library_lexicon()))), 'editor');
    $category = (string)($p['category'] ?? '');
    if ($category === 'sequence') $add(['growth'], 'folder');
    if ($category === 'seasonal_campains') $add(['christmas'], 'folder');
    if (!empty($visual['panel']) && ($visual['cutout'] ?? false)) $add(['sign'], 'visual');
    if (!empty($visual['split'])) $add(['duality'], 'visual');
    // A name is weak evidence: when the agent has looked and disagrees, keep only its concepts plus editor ones.
    if ($ready && ($semantic['version'] ?? 1) >= 2) {
        foreach ($concepts as $c => $src) if (array_keys($src) === ['name'] && !in_array($c, ['sign', 'growth', 'kings', 'christmas'], true) && count(array_filter($concepts, static fn($s) => isset($s['vision']))) >= 2) unset($concepts[$c]);
    }
    $mime = (string)($row['mime'] ?? '');
    $archetype = library_archetype($mime, $visual, array_keys($concepts), !empty($p['transparent']));
    $index = implode(' ', array_unique(array_merge(library_name_words($p, (string)($row['original_name'] ?? '')), array_map('library_fold', array_merge((array)($p['tags'] ?? []), (array)($semantic['tags'] ?? []), (array)($semantic['tags_en'] ?? []), (array)($semantic['tags_ca'] ?? []), (array)($semantic['objects'] ?? []), (array)($semantic['themes'] ?? []), (array)($semantic['mood'] ?? []), (array)($semantic['setting'] ?? []), (array)($semantic['uses'] ?? []), (array)($semantic['actions'] ?? []), (array)($semantic['motion'] ?? []), [(string)($semantic['shot'] ?? '')], (array)($visual['tags'] ?? []))), explode(' ', library_fold((string)($semantic['description'] ?? '').' '.(string)($p['description'] ?? ''))), library_concept_terms(array_keys($concepts)))));
    return ['concepts' => $concepts, 'archetype' => $archetype, 'analyzed' => $ready, 'visual' => $visual, 'semantic' => $semantic, 'index' => $index,
        'title' => (string)($p['display_title'] ?? ($row['original_name'] ?? '')), 'category' => $category, 'ideas' => $ready ? (array)($semantic['ideas'] ?? []) : []];
}

/** How a resource can be composed: photo, cutout, sign, surface, split, sequence-stage, video. */
function library_archetype(string $mime, array $visual, array $concepts, bool $transparent): string {
    if ($mime === 'video/mp4') return 'video';
    $panel = $visual['panel'] ?? null;
    if (($visual['cutout'] ?? $transparent) && $panel && $panel['area'] >= 0.06 && ($panel['luminance'] ?? 0) > 120) return 'sign';
    if ($visual['cutout'] ?? $transparent) return 'cutout';
    // A genuinely blank dark chalkboard is a writable surface as well as a white page.
    if ($panel && $panel['area'] >= 0.2 && in_array('board',$concepts,true)) return 'surface';
    if ($panel && $panel['area'] >= 0.2 && ($panel['luminance'] ?? 0) > 150 && (in_array('notebook', $concepts, true) || in_array('kings', $concepts, true) || in_array('sign', $concepts, true) || in_array('board', $concepts, true) || $panel['area'] >= 0.32)) return 'surface';
    if (!empty($visual['split']) && in_array('duality', $concepts, true)) return 'split';
    if (in_array('wall', $concepts, true) && (($panel && $panel['area'] >= 0.15) || (($visual['text_zones'][0]['calm'] ?? 0) >= 60))) return 'surface';
    return 'photo';
}

// ---------------------------------------------------------------- search

/**
 * Multilingual semantic search over profiles. A query term is expanded to its
 * concept, so "pilota", "pelota" and "ball" find the same resources; free words
 * match the descriptive index. Returns [index => score] for matches, best first.
 */
function library_search_scores(array $profiles, string $query): array {
    $q = library_fold($query);
    if ($q === '') return array_fill_keys(array_keys($profiles), 0.0);
    $qConcepts = library_concepts_in($q);
    $words = array_values(array_filter(explode(' ', $q), static fn($w) => strlen($w) >= 3 && !in_array($w, ['con', 'para', 'por', 'del', 'les', 'los', 'las', 'una', 'and', 'with', 'amb'], true)));
    $scores = [];
    foreach ($profiles as $i => $p) {
        $s = 0.0;
        foreach ($qConcepts as $c) if (isset($p['concepts'][$c])) $s += isset($p['concepts'][$c]['vision']) || isset($p['concepts'][$c]['editor']) ? 4 : 3;
        $index = ' '.$p['index'].' ';
        foreach ($words as $w) if (str_contains($index, ' '.$w)) $s += 1.5;
        if ($s > 0) $scores[$i] = $s;
    }
    arsort($scores);
    return $scores;
}

// ---------------------------------------------------------------- activity of the library agent

/** Record what the agent did; visible in the office. Never throws. */
function library_agent_log(PDO $db, int $tenant, string $action, string $target, string $status, string $detail = '', string $engine = ''): void {
    try {
        $db->prepare('INSERT INTO library_agent_activity(tenant_id,action,target,status,detail,engine) VALUES(?,?,?,?,?,?)')
            ->execute([$tenant, mb_substr($action, 0, 40), mb_substr($target, 0, 190), mb_substr($status, 0, 20), mb_substr($detail, 0, 500), mb_substr($engine, 0, 120)]);
    } catch (Throwable $e) { error_log('library agent log: '.get_class($e)); }
}

/** Recent activity: shared work (tenant 0) plus the tenant's own private analyses. */
function library_agent_recent(PDO $db, ?int $tenant, int $limit = 20): array {
    try {
        if ($tenant === null) { $q = $db->prepare('SELECT * FROM library_agent_activity ORDER BY id DESC LIMIT '.max(1, min(200, $limit))); $q->execute(); }
        else { $q = $db->prepare('SELECT * FROM library_agent_activity WHERE tenant_id IN (0,?) ORDER BY id DESC LIMIT '.max(1, min(200, $limit))); $q->execute([$tenant]); }
        return $q->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException) { return []; }
}

/** Counts for the library header: total, analysed, pending, retrying, with proposals. */
function library_stats(array $rows): array {
    $out = ['total' => count($rows), 'analyzed' => 0, 'pending' => 0, 'retrying' => 0, 'visual' => 0, 'images' => 0, 'transparent' => 0, 'videos' => 0, 'sequences' => 0, 'bytes' => 0];
    foreach ($rows as $r) {
        $p = json_decode((string)($r['provenance'] ?? ''), true) ?: [];
        $st = (string)($p['semantic']['status'] ?? '');
        if ($st === 'ready') $out['analyzed']++; elseif ($st === 'deferred') $out['retrying']++; else $out['pending']++;
        if (!empty($p['visual'])&&!isset($p['visual']['error'])) $out['visual']++;
        $out['bytes'] += (int)($r['bytes'] ?? 0);
        if (($r['mime'] ?? '') === 'video/mp4') $out['videos']++; elseif (($p['category'] ?? '') === 'sequence') $out['sequences']++; elseif (!empty($p['transparent'])) $out['transparent']++; else $out['images']++;
    }
    return $out;
}

// ---------------------------------------------------------------- thumbnails

/**
 * Cached thumbnail (WebP keeps transparency; videos get a poster frame).
 * Returns [path, mime] or null when it cannot be produced (callers fall back to the original).
 */
function library_thumbnail(string $path, string $sha, string $mime, int $size): ?array {
    $size = in_array($size, [240, 360, 480, 720], true) ? $size : 480;
    if (!preg_match('/^[a-f0-9]{64}$/D', $sha) || !is_file($path)) return null;
    $dir = asset_root().'/thumbs';
    if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) return null;
    $webp = function_exists('imagewebp');
    $out = $dir.'/'.$sha.'-'.$size.($webp ? '.webp' : '.jpg');
    if (is_file($out) && filesize($out) > 0) return [$out, $webp ? 'image/webp' : 'image/jpeg'];
    $src = library_decode($path, $mime);
    if (!$src) return null;
    $w = imagesx($src); $h = imagesy($src); $k = min(1, $size / max($w, $h));
    $t = imagecreatetruecolor(max(1, (int)round($w * $k)), max(1, (int)round($h * $k)));
    imagealphablending($t, false); imagesavealpha($t, true); imagefill($t, 0, 0, imagecolorallocatealpha($t, 0, 0, 0, 127));
    imagecopyresampled($t, $src, 0, 0, 0, 0, imagesx($t), imagesy($t), $w, $h);
    $tmp = $out.'.tmp'.bin2hex(random_bytes(3));
    $ok = $webp ? imagewebp($t, $tmp, 78) : imagejpeg($t, $tmp, 80);
    imagedestroy($t); imagedestroy($src);
    if (!$ok || !@rename($tmp, $out)) { @unlink($tmp); return null; }
    @chmod($out, 0600);
    return [$out, $webp ? 'image/webp' : 'image/jpeg'];
}

/** Send a cached thumbnail with long private caching. Returns false if not possible. */
function library_send_thumbnail(string $path, string $sha, string $mime, int $size): bool {
    $t = library_thumbnail($path, $sha, $mime, $size);
    if (!$t) return false;
    $etag = '"'.$sha.'-'.$size.'"';
    header('Content-Type: '.$t[1]); header('X-Content-Type-Options: nosniff'); header('Cache-Control: private, max-age=604800, immutable'); header('ETag: '.$etag);
    if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) { http_response_code(304); return true; }
    header('Content-Length: '.filesize($t[0])); readfile($t[0]);
    return true;
}

/** Search text for a private resource: its own analysis plus the concept terms in Catalan, Spanish and English. */
function library_private_search_text(array $prov): string {
    $sem = is_array($prov['semantic'] ?? null) ? $prov['semantic'] : [];
    $parts = [(string)($sem['description'] ?? '')];
    foreach (['tags', 'tags_ca', 'tags_en', 'objects', 'themes', 'mood', 'uses', 'actions', 'motion', 'setting', 'shot'] as $k) foreach ((array)($sem[$k] ?? []) as $t) if (is_string($t)) $parts[] = $t;
    $lex = library_lexicon(); $concepts = array_filter((array)($sem['concepts'] ?? []), static fn($c) => is_string($c) && isset($lex[$c]));
    foreach (library_concepts_in(implode(' ', $parts)) as $c) $concepts[] = $c;
    foreach (array_unique($concepts) as $c) $parts[] = implode(' ', $lex[$c]);
    return mb_substr(implode(' ', $parts), 0, 2000);
}

// ---------------------------------------------------------------- video

function library_ffmpeg(): string { return function_exists('studio_setting') ? (string)studio_setting('ffmpeg_binary', '/usr/bin/ffmpeg') : '/usr/bin/ffmpeg'; }

/** Duration in seconds (0 when unknown), read from ffmpeg's own probe output. */
function library_video_duration(string $path): float {
    exec(escapeshellarg(library_ffmpeg()).' -nostdin -hide_banner -i '.escapeshellarg($path).' 2>&1', $o);
    foreach ($o as $line) if (preg_match('/Duration:\s*(\d+):(\d+):(\d+(?:\.\d+)?)/', $line, $m)) return $m[1] * 3600 + $m[2] * 60 + (float)$m[3];
    return 0.0;
}

/** Reference frame of a video (JPEG, at most 1080 wide) for layout and contrast checks. */
function library_video_poster(string $path): array {
    $d = library_video_duration($path); $at = $d > 0 ? min(1.0, $d * 0.3) : 0.0;
    $tmp = tempnam(sys_get_temp_dir(), 'lib-poster-');
    try {
        exec(escapeshellarg(library_ffmpeg()).' -nostdin -loglevel error -y -ss '.sprintf('%.2F', $at).' -i '.escapeshellarg($path).' -frames:v 1 -vf "scale=\'min(1080,iw)\':-2" -q:v 3 -f image2 -vcodec mjpeg '.escapeshellarg($tmp), $o, $code);
        $bytes = $code === 0 ? (string)@file_get_contents($tmp) : '';
        return strlen($bytes) > 1000 ? [['kind' => 'poster', 'index' => 0, 'png' => $bytes]] : [];
    } finally { @unlink($tmp); }
}
