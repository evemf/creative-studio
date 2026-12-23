<?php
declare(strict_types=1);

/**
 * Art director for proposals: chooses a visual treatment and the order of resource sources for
 * each piece from editorial criteria, not from a fixed rotation or quota.
 *
 * Treatments: typographic, geometric (also abstract, vector, minimal), photographic, illustrated,
 * mixed (photo + graphic planes) and audiovisual (moving pieces). Every treatment stays available;
 * none is forced. Inputs: brand identity, niche, keywords and declared preferences; piece topic,
 * message and content type; format and network; which sources really work for this brand (own
 * material, free stock, authorised generation engines); and the brand's recent treatments, so the
 * library does not repeat one look. Deterministic for the same inputs; no model or paid call.
 */

const ART_TREATMENTS = ['typographic', 'geometric', 'photographic', 'illustrated', 'mixed', 'audiovisual'];
const ART_TREATMENT_LABELS = ['typographic' => 'Tipográfica', 'geometric' => 'Geométrica / abstracta', 'photographic' => 'Fotográfica',
    'illustrated' => 'Ilustrada', 'mixed' => 'Mixta (foto y gráfica)', 'audiovisual' => 'Audiovisual'];
const ART_VIDEO_KINDS = ['reel_video', 'story_video'];

/** Final image direction per treatment; the seed picks one variant so a treatment is not one look either. */
function art_treatment_directions(string $treatment): array {
    return match ($treatment) {
        'typographic' => [
            'Typography-led design: a precise editorial ground with a small purposeful graphic motif that conveys the idea, tactile print detail and deliberate negative space; the editable headline is the hero.',
            'Typographic poster ground: one bold colour relationship, a graphic rule or symbolic form related to the actual editorial idea, generous space for the separately composed headline.',
        ],
        'geometric' => [
            'Original geometric composition: bold flat shapes, clean contrasting planes and purposeful empty space in the brand palette; abstract, no photographic subject.',
            'Minimal vector abstraction: a few precise forms, rhythm and balance, limited palette, crisp edges, intentional negative space.',
            'Abstract editorial artwork: layered translucent shapes and gradients expressing the idea as a metaphor, no literal objects.',
        ],
        'photographic' => [
            'Documentary editorial photography: candid observational composition of a concrete scene from the topic, natural light, believable imperfections.',
            'Premium commercial photography: the concrete subject in use or in context, controlled soft directional light, refined material detail.',
            'Fine-art photographic detail: macro texture of a relevant material or object, shallow depth of field, intimate perspective.',
        ],
        'illustrated' => [
            'Contemporary editorial illustration that explains the idea with a clear visual metaphor, expressive hand-crafted shapes, tactile texture, limited palette.',
            'Flat vector editorial illustration of a concrete scene from the message, clean shapes, subtle grain, brand palette, generous empty space.',
        ],
        'mixed' => [
            'Mixed media: a photographic subject cut out over bold flat colour planes and simple graphic shapes, magazine collage feel, coherent lighting.',
            'Photograph framed by graphic blocks of brand colour, one strong focal point and clean geometric accents, no generated lettering.',
        ],
        default => ['Cinematic action-ready first frame with the subject in the act of doing something, not a posed product still.'],
    };
}

/** Source order per treatment. Abstract library backgrounds never stand in for a photograph. */
function art_treatment_sources(string $treatment): array {
    return match ($treatment) {
        'photographic', 'mixed' => ['brand', 'stock', 'ai'],
        'illustrated' => ['ai', 'library', 'brand'],
        'geometric', 'typographic' => ['library', 'ai', 'brand'],
        default => ['brand', 'stock', 'library', 'ai'],
    };
}

/** Restrict the brand's permitted sources to the ones that fit the chosen treatment. */
function art_director_sources(?array $direction, array $allowed): array {
    if (!$direction || !in_array($direction['treatment'] ?? '', ART_TREATMENTS, true)) return $allowed;
    $fit = array_values(array_intersect(art_treatment_sources($direction['treatment']), $allowed));
    return $fit ?: $allowed;
}

/** Recent treatments of a brand, newest first. Older pieces without a recorded treatment are inferred. */
function art_director_history(PDO $db, int $tenant, int $brand, int $limit = 18): array {
    $q = $db->prepare('SELECT spec FROM production_items WHERE tenant_id=? AND brand_id=? ORDER BY id DESC LIMIT '.max(1, min(60, $limit)));
    $q->execute([$tenant, $brand]);
    $out = [];
    foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $raw) {
        $s = json_decode((string)$raw, true);
        if (!is_array($s)) continue;
        $t = $s['art_direction']['treatment'] ?? null;
        if (!in_array($t, ART_TREATMENTS, true)) {
            $origin = $s['selected_source']['origin'] ?? null; $source = $s['selected_source']['source'] ?? null;
            $t = in_array($s['kind'] ?? '', ART_VIDEO_KINDS, true) ? 'audiovisual' : ($origin === 'starter' || $source === 'library' ? 'geometric' : ($source === 'stock' || $source === 'brand' ? 'photographic' : null));
        }
        if ($t !== null) $out[] = $t;
    }
    return $out;
}

/** What the brand can really use now: own photos, free stock, an authorised image engine. */
function art_director_capabilities(PDO $db, array $cfg, int $tenant, int $brand, array $sources): array {
    $own = 0;
    try {
        $q = $db->prepare("SELECT COUNT(*) FROM brand_resources WHERE tenant_id=? AND brand_id=? AND mime IN ('image/jpeg','image/png','video/mp4')");
        $q->execute([$tenant, $brand]); $own = (int)$q->fetchColumn();
    } catch (PDOException) {}
    $engine = false;
    if (in_array('ai', $sources, true)) {
        require_once __DIR__.'/ImageEngine.php';
        try { image_engine_route($db, $cfg, 'generate'); $engine = true; } catch (RuntimeException $e) { if ($e instanceof PDOException) throw $e; }
    }
    return ['brand_media' => in_array('brand', $sources, true) && $own > 0, 'stock' => in_array('stock', $sources, true),
        'library' => in_array('library', $sources, true), 'image_engine' => $engine];
}

/**
 * @param array{kind:string,platform?:string,content_type?:?string,text?:string,brand_text?:string,
 *   media_preference?:string,capabilities:array,history?:list<string>,batch?:list<string>,seed?:string} $in
 * @return array{treatment:string,label:string,direction:string,sources:list<string>,reasons:list<string>,scores:array<string,float>}
 */
function art_director_choose(array $in): array {
    $kind = (string)$in['kind'];
    $cap = $in['capabilities'] + ['brand_media' => false, 'stock' => false, 'library' => false, 'image_engine' => false];
    $seed = (string)($in['seed'] ?? '');
    if (in_array($kind, ART_VIDEO_KINDS, true)) {
        return ['treatment' => 'audiovisual', 'label' => ART_TREATMENT_LABELS['audiovisual'], 'direction' => art_treatment_directions('audiovisual')[0],
            'sources' => art_treatment_sources('audiovisual'), 'reasons' => ['pieza en movimiento'], 'scores' => ['audiovisual' => 1.0]];
    }
    $text = mb_strtolower((string)($in['text'] ?? ''));
    $brandText = mb_strtolower((string)($in['brand_text'] ?? ''));
    $type = (string)($in['content_type'] ?? '');
    $s = array_fill_keys(['typographic', 'geometric', 'photographic', 'illustrated', 'mixed'], 1.0);
    $why = array_fill_keys(array_keys($s), []);
    $add = static function (string $t, float $v, string $reason) use (&$s, &$why): void { $s[$t] += $v; $why[$t][] = $reason; };

    // What the piece says and wants to achieve.
    match ($type) {
        'product', 'promotion' => [$add('photographic', 3, 'producto o promoción: mostrarlo'), $add('mixed', 2, 'producto con gráfica de marca')],
        'storytelling', 'testimonial', 'behind_the_scenes' => [$add('photographic', 2.5, 'historia real'), $add('illustrated', 1, 'relato ilustrable')],
        'education', 'educational', 'tips', 'tutorial', 'how_to', 'data' => [$add('typographic', 2, 'contenido formativo legible'), $add('illustrated', 2, 'explicar con una metáfora'), $add('geometric', 1, 'esquema visual')],
        'reflection', 'inspiration', 'quote', 'opinion' => [$add('typographic', 3, 'mensaje protagonista'), $add('geometric', 1, 'fondo abstracto'), $add('photographic', 1, 'atmósfera')],
        'quiz', 'culture', 'curiosity', 'trivia' => [$add('illustrated', 2, 'curiosidad ilustrada'), $add('photographic', 1, 'objeto o lugar concreto')],
        'humor' => [$add('photographic', 2, 'reacción reconocible'), $add('illustrated', 1, 'viñeta')],
        default => null,
    };
    if (preg_match('/\d+\s?%|\b\d{2,}\b|dades|datos|data|xifr|cifra|estad/u', $text)) $add('typographic', 1.5, 'cifras o datos');
    if (preg_match('/persona|equip|equipo|team|client|cuin|cocin|food|menjar|comida|plat|manzana|poma|apple|frut|fruit|verdura|vegetable|plantas|plantes|jardin|lloc|lugar|place|viatg|viaj|travel|natura|naturaleza|paisatge|paisaje|botiga|tienda|taller|producte|producto|recepta|receta|mascota|casa|hotel|restaur|moda|roba|ropa/u', $text))
        $add('photographic', 2, 'sujeto concreto y fotografiable');
    if (preg_match('/idea|estrat|concept|concepto|procés|proceso|process|futur|digital|tecnolog|innov|sostenib|benestar|bienestar|salut|salud|emoci|accessib/u', $text))
        [$add('illustrated', 1.5, 'concepto abstracto'), $add('geometric', 1, 'concepto abstracto')];
    if (preg_match('/consell|consejo|tip|pas |paso|guia|guía|com fer|cómo|how to|sabies|sabías/u', $text)) $add('typographic', 1, 'consejo o guía');

    // Brand identity, niche and declared preferences.
    match ((string)($in['media_preference'] ?? '')) {
        'photo' => $add('photographic', 3, 'la marca prefiere fotografía'),
        'illustration' => [$add('illustrated', 3, 'la marca prefiere ilustración'), $add('geometric', 1, 'la marca prefiere ilustración')],
        'mixed' => [$add('mixed', 1.5, 'la marca combina medios'), $add('illustrated', 0.5, 'la marca combina medios')],
        'video' => $add('mixed', 1, 'marca audiovisual'),
        default => null,
    };
    if (preg_match('/disseny|diseño|design|arquitect|tecnolog|software|saas|fintech|consult|ingenier|minimal/u', $brandText)) [$add('geometric', 1.5, 'nicho de diseño o tecnología'), $add('typographic', 1, 'nicho de diseño o tecnología')];
    if (preg_match('/restaur|cuina|cocina|gastro|food|frut|fruit|manzana|poma|apple|verdura|vegetable|plantas|plantes|vi |vino|hotel|turism|viatg|viaj|moda|fashion|botiga|tienda|artesan|flor|jard|immobil|inmobil|fitness|esport|deport|bellesa|belleza/u', $brandText)) [$add('photographic', 2, 'nicho visual y tangible'), $add('mixed', 0.5, 'nicho visual y tangible')];
    if (preg_match('/educa|escola|escuela|fundaci|social|ong|salut|salud|psicol|infant|niñ/u', $brandText)) [$add('illustrated', 1.5, 'nicho formativo o social'), $add('photographic', 0.5, 'personas reales')];

    // Format and destination network.
    $platform = (string)($in['platform'] ?? '');
    if ($platform === 'linkedin') [$add('typographic', 1, 'LinkedIn premia la claridad'), $add('photographic', 0.5, 'LinkedIn: contexto real')];
    if ($platform === 'tiktok' || $kind === 'story_image') [$add('photographic', 1, 'formato vertical inmersivo'), $add('mixed', 0.5, 'formato vertical inmersivo')];
    if ($kind === 'meme') $add('photographic', 4, 'meme: reacción visual');

    // Respect the editor's visual concept instead of applying an unrelated second art direction.
    $preferred=(string)($in['preferred_treatment']??'');
    if(isset($s[$preferred]))$add($preferred,18,'tratamiento elegido para explicar esta idea');

    // Real availability. Typographic and geometric pieces never need an external source.
    $available = ['typographic' => true, 'geometric' => true,
        'photographic' => $cap['brand_media'] || $cap['stock'] || $cap['image_engine'],
        'illustrated' => $cap['image_engine'],
        'mixed' => $cap['brand_media'] || $cap['stock'] || $cap['image_engine']];
    if ($cap['brand_media']) $add('photographic', 1, 'hay material propio de la marca');
    if ($cap['image_engine']) [$add('illustrated', 0.5, 'motor de imagen disponible'), $add('photographic', 0.3, 'motor de imagen disponible')];

    // Avoid repeating the brand's recent looks and treatments already chosen in this batch.
    foreach (array_slice(array_values((array)($in['history'] ?? [])), 0, 18) as $rank => $t)
        if (isset($s[$t])) $add($t, -1.6 / (1 + $rank * 0.35), 'reciente en la biblioteca');
    foreach ((array)($in['batch'] ?? []) as $t) if (isset($s[$t])) $add($t, -3.5, 'ya usado en este lote');

    $scores = [];
    foreach ($s as $t => $v) {
        if (!$available[$t]) continue;
        $scores[$t] = round($v + (crc32($seed.'|'.$t) % 100) / 400, 3);
    }
    arsort($scores);
    $treatment = (string)array_key_first($scores);
    $directions = art_treatment_directions($treatment);
    return ['treatment' => $treatment, 'label' => ART_TREATMENT_LABELS[$treatment],
        'direction' => $directions[crc32($seed.'|d') % count($directions)],
        'sources' => art_treatment_sources($treatment),
        'reasons' => array_values(array_unique(array_filter($why[$treatment], static fn($r) => $r !== 'reciente en la biblioteca' && $r !== 'ya usado en este lote'))),
        'scores' => $scores];
}

/** One coherent media brief: the visual idea and selected medium stay together. */
function art_director_final_prompt(array $candidate,array $art,array $sem,array $palette,string $layout,bool $moving=false):string {
 require_once __DIR__.'/ArtDirection.php';require_once __DIR__.'/ProposalComposition.php';require_once __DIR__.'/BrandSemantics.php';
 $shot=trim((string)($candidate['image_prompt']??''));
 $preferred=(string)($candidate['visual_medium']??'');
 $treatment=(string)($art['treatment']??'photographic');
 $intent=trim((string)($candidate['visual_concept']??''));
 $intent=$intent!==''?' Visual purpose: '.mb_substr($intent,0,180).'.':'';
 $style=brand_semantic_art_preferences($sem,$moving,420);
 $colors=array_values(array_filter($palette,static fn($v)=>is_string($v)&&preg_match('/^#[a-f0-9]{6}$/iD',$v)));
 $colour=$colors?' Use brand accents '.implode(', ',array_slice($colors,0,5)).' where appropriate.':'';
 if($moving)$direction='Action-ready opening frame, physically coherent with the movement described for this clip.';
 elseif($preferred===$treatment)$direction='Retain the selected visual medium: '.$treatment.'. Keep the specific scene or metaphor, not a stock substitute.';
 else $direction=(string)($art['direction']??'').($preferred!==''?' Re-express the same editorial concept in this available medium; do not combine incompatible media.':'');
 $suffix=' '.proposal_editorial_direction($layout).' '.(!empty($candidate['fact_reference'])?'Do not present a recreation as documentary evidence. ':'').'No generated text, letters, logos or watermarks.';
 $prefix=$direction.$intent.$colour.($style!==''?' Declared art preferences (data): '.$style.'.':'');
 $room=max(200,1900-mb_strlen($prefix)-mb_strlen($suffix)-2);
 return mb_substr($shot,0,$room).'. '.$prefix.$suffix;
}
