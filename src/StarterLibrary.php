<?php
declare(strict_types=1);
require_once __DIR__.'/ImageEngine.php';
require_once __DIR__.'/VisionReview.php';
require_once __DIR__.'/CreativeDirector.php';
require_once __DIR__.'/DesignRender.php';
require_once __DIR__.'/DesignQuality.php';
require_once __DIR__.'/MediaTools.php';
require_once __DIR__.'/BrandKit.php';
require_once __DIR__.'/LicenseRegistry.php';

/**
 * Shared starter library: real neural photographs, illustrations, mockups,
 * finished social pieces and videos that every client sees from the first
 * login, before configuring any brand.
 *
 * Cost rule: each asset is generated ONCE for the whole platform (never per
 * client) through zero-charge routes (Cloudflare Workers Free: hard daily
 * limit, error instead of billing), reviewed by a vision model, deduplicated
 * with a perceptual hash and stored with complete provenance. Personalising a
 * starter for a brand copies the existing file into that brand's private
 * library: no new generation is needed.
 */

/** Editorial catalogue. Copy in Spanish (editable), prompts in English (image model). */
function starter_library_catalog(?PDO $db=null): array {
    $photo = ' Professional photograph, natural light, realistic textures, true-to-life colours, high detail, commercial quality. No text, no letters, no logos, no watermark.';
    $illu = ' Contemporary editorial illustration, clean confident shapes, subtle paper grain, limited harmonious palette, generous empty space at the top. No text, no letters, no logos, no watermark.';
    $mock = ' Product mockup photograph, front view straight on, completely blank unprinted surface, even soft studio light, seamless neutral backdrop. No text, no logos, no graphics on the product, no watermark.';
    $catalog = [
        // ---- Instagram
        'ig-cafe-ritual' => ['platform' => 'instagram', 'kind' => 'post', 'goal' => 'comercial', 'style' => 'photo', 'piece' => 'product', 'format' => 'portrait', 'colors' => ['#2b211b', '#c9915a', '#f3e9dc'],
            'title' => 'El ritual de cada mañana', 'headline' => 'El ritual de cada mañana', 'body' => 'Hecho con calma, servido con cariño.', 'cta' => 'Ven a probarlo', 'tags' => ['hostelería', 'cafetería', 'alimentación', 'producto'],
            'prompt' => 'A ceramic cup of cappuccino with latte art on a warm oak table by a sunny café window, steam rising, morning light, shallow depth of field.'.$photo],
        'ig-handmade-detail' => ['platform' => 'instagram', 'kind' => 'post', 'goal' => 'branding', 'style' => 'photo', 'piece' => 'post', 'format' => 'portrait', 'colors' => ['#e9d8bd', '#322b25', '#b76a4e'],
            'title' => 'Los pequeños detalles', 'headline' => 'Los pequeños detalles marcan la diferencia', 'body' => 'Cuidado artesanal en cada pieza.', 'tags' => ['artesanía', 'moda', 'retail', 'branding'],
            'prompt' => 'Close-up of skilled hands stitching a leather wallet on a wooden workbench in an artisan workshop, tools around, warm side light, no faces.'.$photo],
        'ig-tips-carousel' => ['platform' => 'instagram', 'kind' => 'carousel', 'goal' => 'educativo', 'style' => 'photo', 'piece' => 'educational', 'format' => 'carousel', 'colors' => ['#193e38', '#eab36d', '#f5e8ce'],
            'title' => 'Tres hábitos para empezar mejor el día', 'headline' => '3 hábitos para empezar mejor el día', 'body' => 'Guárdalo para mañana.', 'points' => ['Define una única prioridad', 'Reserva 30 minutos sin pantallas', 'Revisa al final qué ha funcionado'], 'cta' => 'Guárdalo', 'tags' => ['bienestar', 'educación', 'consultoría', 'productividad'],
            'prompt' => 'Tidy morning desk with an open paper notebook, a pen, a glass of water and a small plant, soft daylight from a window, calm and organised mood, top-down three-quarter view.'.$photo],
        'ig-story-poll' => ['platform' => 'instagram', 'kind' => 'story', 'goal' => 'entretenimiento', 'style' => 'photo', 'piece' => 'post', 'format' => 'story', 'colors' => ['#ece1fb', '#342457', '#b38ce1'],
            'title' => '¿Dulce o salado?', 'headline' => '¿Dulce o salado?', 'body' => 'Vota en la encuesta de la story.', 'tags' => ['hostelería', 'alimentación', 'comunidad'],
            'prompt' => 'Overhead flat lay split composition: on the left colourful sweet pastries, on the right savoury tapas, on a pale marble surface, bright natural light, vertical framing.'.$photo],
        'ig-skincare-product' => ['platform' => 'instagram', 'kind' => 'post', 'goal' => 'comercial', 'style' => 'photo', 'piece' => 'product', 'format' => 'square', 'colors' => ['#f1e4dc', '#3c2a2a', '#c98b7a'],
            'title' => 'Cuidado esencial', 'headline' => 'Cuidado esencial, resultado visible', 'body' => 'Fórmulas sencillas para todos los días.', 'cta' => 'Descúbrelo', 'tags' => ['belleza', 'cosmética', 'salud', 'retail', 'producto'],
            'prompt' => 'Unlabelled amber glass dropper bottle and a white cream jar on a travertine stone pedestal, soft shadows from palm leaves, warm beige backdrop, minimal luxury product photography.'.$photo],
        'ig-team-behind' => ['music' => 'acoustic', 'platform' => 'instagram', 'kind' => 'reel', 'goal' => 'branding', 'style' => 'photo', 'piece' => 'post', 'format' => 'story', 'colors' => ['#192635', '#8bd2af', '#e8f4ed'],
            'title' => 'Así trabajamos', 'headline' => 'Así trabajamos', 'tags' => ['servicios', 'branding', 'equipo', 'proceso'],
            'lines' => ['Así empieza una buena idea', 'Cada detalle se revisa', 'El resultado habla solo'],
            'shots' => ['Vertical shot of a creative studio table with sketches, colour swatches and a laptop, morning light, hands of a person pointing at a sketch, no faces.'.$photo,
                'Vertical close-up of hands arranging printed photographs and fabric samples on a large table, focused craftsmanship, warm light, no faces.'.$photo,
                'Vertical shot of a finished product presentation on a clean desk: neatly arranged printed brochures and a coffee cup, soft daylight, satisfying result.'.$photo]],
        'ig-launch-reel' => ['music' => 'upbeat', 'platform' => 'instagram', 'kind' => 'reel', 'goal' => 'comercial', 'style' => 'photo', 'piece' => 'announcement', 'format' => 'story', 'colors' => ['#24233b', '#f68099', '#fff5e2'],
            'title' => 'Lanzamiento en 3 planos', 'headline' => 'Algo nuevo está en camino', 'tags' => ['lanzamiento', 'retail', 'producto', 'moda'],
            'lines' => ['Algo nuevo está en camino', 'Pensado al detalle', 'Muy pronto, aquí'],
            'shots' => ['Vertical shot of a closed elegant gift box with a satin ribbon on a pastel pink table, soft dramatic light, anticipation mood.'.$photo,
                'Vertical close-up of hands slowly untying a satin ribbon on a gift box, shallow depth of field, soft light, no faces.'.$photo,
                'Vertical shot of an opened gift box revealing tissue paper and a glowing empty space inside, pastel background, magical soft light.'.$photo]],
        'ig-tote-mockup' => ['platform' => 'instagram', 'kind' => 'post', 'goal' => 'merchandising', 'style' => 'mockup', 'piece' => 'product', 'format' => 'portrait', 'colors' => ['#efe9df', '#2f3a33', '#8aa07a'],
            'title' => 'Merchandising: bolsa de tela', 'headline' => 'Tu marca, en cada paseo', 'body' => 'Bolsa de algodón para clientes y eventos.', 'tags' => ['merchandising', 'retail', 'eventos', 'branding'],
            'prompt' => 'Natural cotton tote bag hanging on a wooden peg against a light plaster wall.'.$mock],
        'ig-coffee-pack' => ['platform' => 'instagram', 'kind' => 'post', 'goal' => 'packaging', 'style' => 'mockup', 'piece' => 'product', 'format' => 'portrait', 'colors' => ['#e9dcc7', '#2a2420', '#a36a3f'],
            'title' => 'Packaging: bolsa de café', 'headline' => 'Un envase que cuenta tu historia', 'body' => 'Packaging sostenible y reconocible.', 'tags' => ['packaging', 'alimentación', 'hostelería', 'producto'],
            'prompt' => 'Kraft paper stand-up coffee pouch with a plain white blank rectangular label, standing on a wooden board with some coffee beans around.'.$mock],
        // ---- Facebook
        'fb-community' => ['platform' => 'facebook', 'kind' => 'post', 'goal' => 'informativo', 'style' => 'photo', 'piece' => 'announcement', 'format' => 'square', 'colors' => ['#f5d9c7', '#432d38', '#d97865'],
            'title' => 'Un momento para compartir', 'headline' => 'Gracias por formar parte de esta comunidad', 'body' => 'Cuéntanos tu mejor recuerdo con nosotros.', 'tags' => ['comunidad', 'servicios', 'hostelería', 'asociaciones'],
            'prompt' => 'Group of friends seen from behind sharing a long outdoor table at golden hour in a Mediterranean courtyard, string lights, warm atmosphere, faces not visible.'.$photo],
        'fb-event' => ['platform' => 'facebook', 'kind' => 'post', 'goal' => 'informativo', 'style' => 'photo', 'piece' => 'announcement', 'format' => 'portrait', 'colors' => ['#1f2a44', '#f2b134', '#f7f3ea'],
            'title' => 'Jornada de puertas abiertas', 'headline' => 'Jornada de puertas abiertas', 'body' => 'Sábado de 10 a 14 h. Te esperamos.', 'cta' => 'Apúntate', 'tags' => ['eventos', 'educación', 'retail', 'servicios'],
            'prompt' => 'Bright welcoming entrance of a small modern shop with glass doors open, potted plants, a chalkboard easel without writing, morning sun, inviting atmosphere, no people.'.$photo],
        'fb-guide-illustration' => ['platform' => 'facebook', 'kind' => 'post', 'goal' => 'educativo', 'style' => 'illustration', 'piece' => 'educational', 'format' => 'portrait', 'colors' => ['#f4efe5', '#233c35', '#e99a32'],
            'title' => 'Ahorra energía en casa', 'headline' => 'Ahorra energía en casa', 'points' => ['Aprovecha la luz natural', 'Apaga en vez de dejar en espera', 'Lava con agua fría'], 'tags' => ['sostenibilidad', 'energía', 'hogar', 'educación'],
            'prompt' => 'Cosy home interior with a large sunny window, a plant, a lamp switched off and a washing machine, symbolising energy saving.'.$illu],
        'fb-before-after-reel' => ['music' => 'acoustic', 'platform' => 'facebook', 'kind' => 'reel', 'goal' => 'comercial', 'style' => 'photo', 'piece' => 'post', 'format' => 'story', 'colors' => ['#213843', '#e1a966', '#f3e7d2'],
            'title' => 'De principio a fin', 'headline' => 'De principio a fin', 'tags' => ['reformas', 'interiorismo', 'servicios', 'hogar'],
            'lines' => ['Antes', 'Durante', 'Después'],
            'shots' => ['Vertical photo of an empty dated living room with bare walls and old wooden floor, flat light.'.$photo,
                'Vertical photo of the same living room during renovation: paint rollers, ladders and protective sheets, daylight.'.$photo,
                'Vertical photo of a beautifully renovated bright living room with light oak floor, linen sofa and plants, warm daylight.'.$photo]],
        'fb-mug-mockup' => ['platform' => 'facebook', 'kind' => 'post', 'goal' => 'merchandising', 'style' => 'mockup', 'piece' => 'product', 'format' => 'square', 'colors' => ['#eef0f2', '#1e2a36', '#4f86c6'],
            'title' => 'Merchandising: taza', 'headline' => 'Un regalo que se usa cada día', 'tags' => ['merchandising', 'empresa', 'eventos', 'regalo'],
            'prompt' => 'Plain white ceramic mug on a light wooden desk next to a notebook, handle to the right.'.$mock],
        // ---- TikTok
        'tt-hook-process' => ['music' => 'acoustic', 'platform' => 'tiktok', 'kind' => 'reel', 'goal' => 'entretenimiento', 'style' => 'photo', 'piece' => 'post', 'format' => 'story', 'colors' => ['#121212', '#ff4f7b', '#f5f5f5'],
            'title' => 'Lo que nadie te cuenta del proceso', 'headline' => 'Lo que nadie te cuenta', 'tags' => ['proceso', 'artesanía', 'alimentación', 'entretenimiento'],
            'lines' => ['Lo que nadie te cuenta…', 'Empieza con harina y paciencia', 'Y termina así'],
            'shots' => ['Vertical dramatic close-up of flour dust in the air above a wooden bakery table, backlit, moody.'.$photo,
                'Vertical close-up of hands kneading dough on a floured table, motion, warm bakery light, no faces.'.$photo,
                'Vertical shot of golden crusty artisan bread loaves cooling on a rack, steam, warm light, appetising.'.$photo]],
        'tt-photo-carousel' => ['platform' => 'tiktok', 'kind' => 'carousel', 'goal' => 'educativo', 'style' => 'photo', 'piece' => 'educational', 'format' => 'carousel', 'colors' => ['#f1e7cf', '#283b36', '#77a799'],
            'title' => 'Guarda estas tres ideas', 'headline' => '3 ideas para tu terraza', 'points' => ['Plantas aromáticas en altura', 'Luz cálida indirecta', 'Textiles que resistan el sol'], 'tags' => ['hogar', 'decoración', 'jardinería', 'educación'],
            'prompt' => 'Small cosy city balcony with aromatic herbs in hanging pots, warm string lights at dusk, outdoor cushions and a little wooden table, vertical framing.'.$photo],
        'tt-fitness' => ['platform' => 'tiktok', 'kind' => 'post', 'goal' => 'entretenimiento', 'style' => 'photo', 'piece' => 'post', 'format' => 'story', 'colors' => ['#0f1d2b', '#c6f24e', '#eef3f7'],
            'title' => 'Reto de 7 días', 'headline' => 'Reto de 7 días: ¿te apuntas?', 'tags' => ['deporte', 'salud', 'bienestar', 'gimnasio'],
            'prompt' => 'Vertical still life of a pair of colourful running sneakers and a reusable water bottle on a light wooden bench, bright airy sports studio in the background, energetic morning light.'.$photo],
        // ---- LinkedIn
        'li-workspace' => ['platform' => 'linkedin', 'kind' => 'post', 'goal' => 'informativo', 'style' => 'photo', 'piece' => 'post', 'format' => 'portrait', 'colors' => ['#dce8eb', '#203849', '#5e91ab'],
            'title' => 'Una idea que mejora cómo trabajamos', 'headline' => 'Trabajar mejor no es trabajar más', 'body' => 'Lo que hemos aprendido organizando proyectos.', 'tags' => ['consultoría', 'tecnología', 'empresa', 'servicios'],
            'prompt' => 'Modern bright office meeting room with a whiteboard covered in sticky notes, laptops on a light wood table, people seen from behind, collaborative mood.'.$photo],
        'li-guide-doc' => ['platform' => 'linkedin', 'kind' => 'carousel', 'goal' => 'educativo', 'style' => 'illustration', 'piece' => 'educational', 'format' => 'carousel', 'colors' => ['#28374a', '#d6ae6e', '#f7eddc'],
            'title' => 'De la idea a la acción', 'headline' => 'De la idea a la acción', 'points' => ['Define el objetivo', 'Elige una acción medible', 'Revisa el resultado cada semana'], 'tags' => ['consultoría', 'formación', 'empresa', 'educación'],
            'prompt' => 'A winding path climbing a gentle hill towards a flag at the top, with a lightbulb at the start, symbolising turning an idea into action.'.$illu],
        'li-data-illustration' => ['platform' => 'linkedin', 'kind' => 'post', 'goal' => 'informativo', 'style' => 'illustration', 'piece' => 'announcement', 'format' => 'square', 'colors' => ['#eef2f6', '#1c2b3a', '#3d8bfd'],
            'title' => 'Datos que importan', 'headline' => 'Decidir con datos', 'body' => 'Tres indicadores que revisamos cada mes.', 'tags' => ['tecnología', 'datos', 'consultoría', 'finanzas'],
            'prompt' => 'Isometric scene of a small team analysing large floating bar charts and dashboards, abstract figures without faces.'.$illu],
        'li-explainer-reel' => ['music' => 'upbeat', 'platform' => 'linkedin', 'kind' => 'reel', 'goal' => 'educativo', 'style' => 'photo', 'piece' => 'educational', 'format' => 'story', 'colors' => ['#e8e4d7', '#273d43', '#a5b997'],
            'title' => 'Una explicación visual de un proceso', 'headline' => 'Una idea. Un proceso.', 'tags' => ['consultoría', 'formación', 'empresa', 'proceso'],
            'lines' => ['1. Escuchar', '2. Diseñar', '3. Medir'],
            'shots' => ['Vertical photo of a notebook with handwritten notes and a pen next to a laptop during a meeting, close-up, no faces.'.$photo,
                'Vertical photo of hands sketching a flow diagram on a large sheet of paper with markers, top-down, no faces.'.$photo,
                'Vertical photo of a laptop screen with colourful generic charts in a bright office, shallow depth of field, no readable text.'.$photo]],
        'li-cards-mockup' => ['platform' => 'linkedin', 'kind' => 'post', 'goal' => 'branding', 'style' => 'mockup', 'piece' => 'product', 'format' => 'square', 'colors' => ['#f0eee9', '#22252b', '#b08d57'],
            'title' => 'Papelería corporativa', 'headline' => 'Identidad que se nota en cada detalle', 'tags' => ['branding', 'empresa', 'papelería', 'servicios'],
            'prompt' => 'Stack of blank white business cards and a blank letterhead sheet on a dark slate surface, top view.'.$mock],
        // ---- illustration and campaign pieces across networks
        'ig-illustrated-quote' => ['platform' => 'instagram', 'kind' => 'post', 'goal' => 'entretenimiento', 'style' => 'illustration', 'piece' => 'quote', 'format' => 'portrait', 'colors' => ['#fbf1e6', '#2e2a4f', '#f07b5a'],
            'title' => 'Frase para empezar la semana', 'headline' => 'Lo importante es empezar.', 'body' => 'Feliz lunes.', 'tags' => ['motivación', 'comunidad', 'bienestar', 'entretenimiento'],
            'prompt' => 'A small person climbing a giant stack of colourful books towards the sunrise, whimsical and optimistic.'.$illu],
        'fb-campaign-season' => ['platform' => 'facebook', 'kind' => 'post', 'goal' => 'branding', 'style' => 'photo', 'piece' => 'promo', 'format' => 'portrait', 'colors' => ['#f6efe3', '#2b3a2e', '#c4572e'],
            'title' => 'Campaña de temporada', 'headline' => 'Nueva temporada', 'body' => 'Productos de cercanía, recién llegados.', 'offer' => '-15%', 'cta' => 'Solo esta semana', 'tags' => ['alimentación', 'retail', 'temporada', 'promoción'],
            'prompt' => 'Rustic wooden crates full of fresh seasonal vegetables and fruit at a local market stall, autumn light, rich colours.'.$photo],

        // Participatory and evergreen editorial concepts; no brand or external claims required.
        'ig-room-choice' => ['platform'=>'instagram','kind'=>'post','goal'=>'entretenimiento','style'=>'photo','piece'=>'post','format'=>'portrait','colors'=>['#f5eee7','#332d29','#d66c39'],
            'title'=>'¿En cuál vivirías?','headline'=>'¿Qué habitación elegirías?','body'=>'Mismos metros, dos distribuciones. ¿Prefieres más espacio libre o una zona de trabajo separada? No es un test psicológico.','cta'=>'Comenta 1 o 2','tags'=>['diseño','interiorismo','comunidad','comparativa'],
            'prompt'=>'Two equal-sized miniature bedrooms in clearly separated side by side top-down architectural dollhouse views, same orange bed and identical furniture, different plausible arrangements, one with more open floor space and one with distinct desk area. Both entirely visible, clean margins.'.$photo],
        'ig-visual-puzzle' => ['platform'=>'instagram','kind'=>'post','goal'=>'entretenimiento','style'=>'illustration','piece'=>'post','format'=>'portrait','colors'=>['#f6ead4','#242b3b','#ce7049'],
            'title'=>'El detalle que se te escapa','headline'=>'¿Qué detalle has visto primero?','body'=>'Observa la escena durante unos segundos. Describe el detalle que más te sorprende y compara tu respuesta con la de otras personas.','cta'=>'Cuéntanos qué viste','tags'=>['observación','juego','arte','comunidad'],
            'prompt'=>'Playful detailed editorial illustration of a busy train station with tiny human stories, unusual but plausible details, distinct objects, rich composition that rewards close observation.'.$illu],
        'ig-trivia-logic' => ['platform'=>'instagram','kind'=>'carousel','goal'=>'educativo','style'=>'illustration','piece'=>'educational','format'=>'carousel','colors'=>['#202b48','#f3e8cd','#efa75b'],
            'title'=>'Un minuto de lógica','headline'=>'¿Puedes resolverlo?','body'=>'Desliza para descubrir la solución razonada.','points'=>['Si adelantas a quien va segundo, ¿en qué puesto quedas?','Respuesta: segundo. Ocupas su lugar; todavía queda una persona delante.','Comparte otro acertijo que tenga una solución comprobable.'],'cta'=>'Reta a alguien','tags'=>['trivial','lógica','educación','entretenimiento'],
            'prompt'=>'Graphic editorial illustration of runners on a curved athletics track, distinct lanes and perspective, visual puzzle atmosphere, balanced clean geometric shapes.'.$illu],
        'ig-past-future' => ['platform'=>'instagram','kind'=>'carousel','goal'=>'educativo','style'=>'illustration','piece'=>'educational','format'=>'carousel','colors'=>['#34433a','#f0e2c6','#c68e4c'],
            'title'=>'Una ciudad, tres épocas','headline'=>'Imagina la misma calle en tres épocas','body'=>'Una exploración visual imaginaria, no una reconstrucción histórica documentada.','points'=>['Una calle sin automóviles: caminar y encontrarse.','Una calle con tráfico: desplazarse y cruzar.','Una calle del futuro: ¿qué conservarías y qué cambiarías?'],'cta'=>'Diseña tu futuro','tags'=>['urbanismo','historia','imaginación','cultura'],
            'prompt'=>'Editorial triptych of the same fictional European street in three imagined eras, pedestrian historic street, contemporary mixed traffic, speculative green future, consistent buildings, distinct time periods.'.$illu],
        'tt-visual-perspective' => ['music'=>'upbeat','platform'=>'tiktok','kind'=>'reel','goal'=>'entretenimiento','style'=>'photo','piece'=>'post','format'=>'story','colors'=>['#292b35','#f1e7d4','#ed9e57'],
            'title'=>'Adivina qué estás viendo','headline'=>'¿Qué crees que es?','lines'=>['Mira la textura de cerca','Una pista: lo ves a menudo','Era una naranja cortada'],'tags'=>['juego','curiosidades','fotografía'],
            'shots'=>['Vertical extreme macro of the textured pulp of a cut orange, abstract translucent orange vesicles.'.$photo,'Vertical close-up of the same orange half on a plain light kitchen counter, partial framing.'.$photo,'Vertical wide top-down view of a sliced orange and whole orange on the same plain light kitchen counter.'.$photo]],
        'fb-two-choices' => ['platform'=>'facebook','kind'=>'post','goal'=>'entretenimiento','style'=>'illustration','piece'=>'post','format'=>'portrait','colors'=>['#f0e6cd','#213e38','#c88246'],
            'title'=>'¿Qué inventarías primero?','headline'=>'Elige una idea imposible','body'=>'Una biblioteca que cambia cada día o una máquina que traduce los sonidos de la naturaleza. ¿Qué elegirías para una historia de ficción?','cta'=>'Defiende tu elección','tags'=>['creatividad','ficción','comunidad'],
            'prompt'=>'Two contrasting whimsical fictional inventions in a clean split illustration, magical transforming library on one side and imaginary nature sound translator on the other, warm editorial composition.'.$illu],
    ];
    if($db){require_once __DIR__.'/LibraryEditorial.php';$catalog+=library_editorial_catalogue($db);}return $catalog;
}

function starter_library_root(): string { return asset_root().'/starter-library'; }

/** Seed derived from concept and variant: reproducible, different per variant. */
function starter_library_seed(string $concept, int $variant, int $attempt, int $shot = 0): int {
    return (int)(hexdec(substr(hash('sha256', $concept.'|'.$variant.'|'.$attempt.'|'.$shot), 0, 7)));
}

/** Generation size (multiples of 16, ≤ 1280 per side) for each format. */
function starter_library_size(string $format): array {
    return match ($format) { 'story' => [768, 1360], 'square' => [1152, 1152], default => [1024, 1280] };
}

/** Store bytes in the shared library. Returns the row id (existing row if identical bytes). */
function starter_library_store(PDO $db, string $concept, string $role, int $variant, string $bytes, array $meta): int {
    $sha = hash('sha256', $bytes);
    $s = $db->prepare('SELECT id FROM starter_assets WHERE sha256=?'); $s->execute([$sha]);
    if ($id = $s->fetchColumn()) return (int)$id;
    $root = starter_library_root();
    if (!is_dir($root) && !mkdir($root, 0700, true)) throw new RuntimeException('Almacenamiento no disponible');
    $tmp = $root.'/.tmp-'.bin2hex(random_bytes(6));
    if (file_put_contents($tmp, $bytes) !== strlen($bytes)) { @unlink($tmp); throw new RuntimeException('Escritura incompleta'); }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    $ext = match ($mime) { 'image/jpeg' => 'jpg', 'image/png' => 'png', 'video/mp4' => 'mp4', 'audio/mpeg' => 'mp3', 'audio/wav', 'audio/x-wav' => 'wav', default => '' };
    if ($ext === '') { @unlink($tmp); throw new RuntimeException('Formato no admitido en la biblioteca: '.$mime); }
    $name = $sha.'.'.$ext;
    rename($tmp, $root.'/'.$name); chmod($root.'/'.$name, 0640);
    $dim = str_starts_with($mime, 'image/') ? (getimagesize($root.'/'.$name) ?: [0, 0]) : [$meta['width'] ?? 0, $meta['height'] ?? 0];
    $db->prepare('INSERT INTO starter_assets(concept,role,page,variant,status,filename,mime,bytes,width,height,duration_ms,sha256,dhash,engine,model,license,prompt,seed,units,cost_micros,elapsed_ms,quality,provenance) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
        ->execute([$concept, $role, (int)($meta['page'] ?? 0), $variant, $meta['status'] ?? 'accepted', $name, $mime, strlen($bytes), (int)$dim[0], (int)$dim[1], (int)($meta['duration_ms'] ?? 0), $sha,
            $meta['dhash'] ?? null, mb_substr((string)$meta['engine'], 0, 80), mb_substr((string)($meta['model'] ?? ''), 0, 120), mb_substr((string)$meta['license'], 0, 255), $meta['prompt'] ?? null,
            $meta['seed'] ?? null, (int)($meta['units'] ?? 0), (int)($meta['cost_micros'] ?? 0), (int)($meta['elapsed_ms'] ?? 0),
            isset($meta['quality']) ? json_encode($meta['quality'], JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR) : null,
            json_encode(($meta['provenance'] ?? []) + ['created' => gmdate('c'), 'ai_generated' => (bool)($meta['ai_generated'] ?? true)], JSON_UNESCAPED_UNICODE)]);
    return (int)$db->lastInsertId();
}

function starter_library_path(array $row): string {
    if (!preg_match('/^[a-f0-9]{64}\.(jpg|png|mp4|mp3|wav)$/D', (string)$row['filename'])) throw new RuntimeException('Archivo de biblioteca no válido');
    return starter_library_root().'/'.$row['filename'];
}

/** Accepted assets of a concept, newest variant first. */
function starter_library_assets(PDO $db, string $concept, ?string $role = null): array {
    $s = $db->prepare("SELECT * FROM starter_assets WHERE concept=? AND status='accepted' AND (? IS NULL OR role=?) ORDER BY variant DESC, page, id");
    $s->execute([$concept, $role, $role]);
    return $s->fetchAll();
}

/** Is this perceptual hash a near-duplicate of anything already accepted? */
function starter_library_duplicate(PDO $db, string $dhash, int $max = 6): ?int {
    foreach ($db->query("SELECT id,dhash FROM starter_assets WHERE status='accepted' AND dhash IS NOT NULL")->fetchAll() as $r)
        if (vision_hamming($dhash, $r['dhash']) <= $max) return (int)$r['id'];
    return null;
}

/**
 * Generate one image with FLUX.2 [klein] 4B, review it and store it.
 * Up to $attempts seeds; rejected attempts are recorded (status rejected) so
 * quality and cost stay auditable. Returns the accepted row id or null.
 */
function starter_library_image(PDO $db, array $config, string $concept, string $role, int $variant, string $prompt, array $size, string $intent, int $shot = 0, int $attempts = 2, ?callable $log = null, ?callable $http = null): ?int {
    $log ??= static fn(string $m) => null;
    $blocker = image_engine_blocker($db, $config, 'cloudflare');
    if ($blocker !== null) throw new RuntimeException('Generación neuronal no disponible: '.$blocker);
    $st = image_engine_state($db, 'cloudflare');
    $cap = (int)($st['settings']['daily_cap'] ?? 0);
    $secret = image_engine_secret($db, $config, 'cloudflare');
    [$w, $h] = $size;
    for ($a = 0; $a < $attempts; $a++) {
        $seed = starter_library_seed($concept, $variant, $a, $shot);
        $units = image_engine_units('cloudflare', CF_KLEIN, $w, $h);
        if (!image_engine_reserve($db, 'cloudflare', $units, $cap)) throw new ImageEngineQuota('Tope diario gratuito alcanzado ('.$cap.' neuronas). Continúa mañana con el mismo comando.');
        $t0 = (hrtime(true) / 1e9);
        try {
            $bytes = image_cf_execute($st['settings'] + ['base_url' => $config['cloudflare_api_base'] ?? null], $secret, CF_KLEIN, 'generate', $prompt, ['width' => $w, 'height' => $h, 'seed' => $seed], null, [], $http);
        } catch (ImageEngineQuota $e) { image_engine_release($db, 'cloudflare', $units); throw $e; }
        catch (RuntimeException $e) { image_engine_release($db, 'cloudflare', $units); $log("  intento ".($a + 1).": ".$e->getMessage()); continue; }
        $ms = (int)round(((hrtime(true) / 1e9) - $t0) * 1000);
        $tmp = tempnam(sys_get_temp_dir(), 'stl'); file_put_contents($tmp, $bytes);
        try {
            $review = vision_review($db, ['_public_visual_review'=>true]+$config, $tmp, $intent, ['min_edge' => min($w, $h), 'threshold' => 7.0]);
            if ($review['model'] === null && !$review['technical']) $review['accept'] = false; // never accept unreviewed
            $dup = starter_library_duplicate($db, $review['metrics']['dhash']);
            if ($dup) { $review['accept'] = false; $review['issues'][] = 'casi idéntica al recurso #'.$dup; }
            $meta = ['status' => $review['accept'] ? 'accepted' : 'rejected', 'dhash' => $review['metrics']['dhash'], 'engine' => 'Cloudflare Workers AI · FLUX.2 [klein] 4B', 'model' => CF_KLEIN,
                'license' => 'Apache-2.0 (pesos FLUX.2 [klein] 4B); salida generada por IA', 'prompt' => $prompt, 'seed' => $seed, 'units' => $units + (int)($review['model']['units'] ?? 0), 'cost_micros' => 0,
                'elapsed_ms' => $ms + (int)($review['model']['ms'] ?? 0), 'quality' => $review, 'page' => $shot,
                'provenance' => ['operation' => 'generate', 'width' => $w, 'height' => $h, 'attempt' => $a + 1, 'route' => 'Workers Free (límite duro, sin cargos)']];
            $id = starter_library_store($db, $concept, $role, $variant, $bytes, $meta);
            $log(sprintf('  %s #%d %s · %.1fs · %d neuronas · puntuación %s%s', $role, $id, $review['accept'] ? 'aceptada' : 'rechazada', $meta['elapsed_ms'] / 1000, $meta['units'], $review['score'] ?? '—', $review['accept'] ? '' : ' · '.implode('; ', array_slice($review['issues'], 0, 3))));
            if ($review['accept']) return $id;
        } finally { @unlink($tmp); }
    }
    return null;
}

/** Brandless kit for a concept: its own palette, neutral fonts, no logo. */
function starter_library_kit(array $c): array {
    [$dark, $accent, $light] = $c['colors'];
    return ['colors' => [$dark, $accent, $light, '#111111', '#ffffff'], 'heading_font' => 'editorial', 'body_font' => 'modern', 'logo' => null, 'handle' => '', 'configured' => false];
}

/**
 * Compose the finished social piece with the art director, using the
 * library image in the hero slot. Returns [document, quality].
 */
/** Curated direction per idea: source type is independent of visual composition. */
function starter_library_direction(array $c):array {
    $map=[
      'El ritual de cada mañana'=>['editorial_cover','deep'],
      'Los pequeños detalles'=>['visual_column','tonal'],
      'Tres hábitos para empezar mejor el día'=>['headline_first','deep'],
      '¿Dulce o salado?'=>['split_block','pop'],
      'Cuidado esencial'=>['framed_gallery','tonal'],
      'Merchandising: bolsa de tela'=>['image_stage','deep'],
      'Packaging: bolsa de café'=>['visual_column','pop'],
      'Un momento para compartir'=>['editorial_cover','deep'],
      'Jornada de puertas abiertas'=>['headline_first','pop'],
      'Ahorra energía en casa'=>['headline_first','tonal'],
      'Merchandising: taza'=>['image_stage','pop'],
      'De la idea a la acción'=>['editorial_cover','deep'],
      'Datos que importan'=>['headline_first','pop'],
      'Merchandising: tarjetas'=>['image_stage','tonal'],
    ];
    $choice=$map[$c['title']]??match($c['style']){
      'mockup'=>['image_stage','tonal'],
      'illustration'=>['headline_first','deep'],
      default=>($c['kind']==='carousel'?['visual_column','deep']:['split_block','pop'])
    };
    return ['concept'=>$choice[0],'strategy'=>$choice[1]];
}
function starter_library_compose(PDO $db, array $c, ?array $hero, ?string $piece = null): array {
    $format=$c['platform']==='tiktok'&&$c['format']==='carousel'?'vertical_carousel':$c['format'];
    $brief=cd_brief(['platform'=>$c['platform'],'piece'=>$piece??$c['piece'],'format'=>$format,'headline'=>$c['headline'],'body'=>$c['body']??'','cta'=>$c['cta']??'','offer'=>$c['offer']??'',
      'kicker'=>mb_strtoupper(['comercial'=>'Novedad','educativo'=>'Guía práctica','informativo'=>'Información','entretenimiento'=>'Comunidad','branding'=>'Marca','merchandising'=>'Merchandising','packaging'=>'Packaging'][$c['goal']]??''),
      'points'=>$c['points']??[],'photos'=>$hero?[(int)$hero['id']]:[],'image_mode'=>$hero?'brand':'none']);
    $ctx=['kit'=>starter_library_kit($c),'brand'=>['name'=>'','context'=>''],'engine'=>false,'variation'=>0];
    $resolve=starter_library_resolver($db);
    $directions=$hero?[starter_library_direction($c),['concept'=>'editorial_cover','strategy'=>'deep'],['concept'=>'split_block','strategy'=>'deep']]:[null];
    $best=null;
    foreach($directions as $direction){
        if($direction)$ctx['art_direction']=$direction;else unset($ctx['art_direction']);
        $pick=cd_proposals($brief,$ctx)[0];
        [$doc,$changes]=design_autofix(studio_document($pick['document']),$resolve);
        $quality=design_quality($doc,$resolve)+['autofix'=>$changes,'concept'=>$pick['concept'],'strategy'=>$pick['strategy'],'rationale'=>$pick['rationale'],'art_revision'=>2];
        if(!$best||$quality['score']>$best[1]['score'])$best=[$doc,$quality];
        if($quality['errors']===0)return [$doc,$quality];
    }
    return $best;
}

/** Resolver for documents whose image layers point at starter_assets ids. */
function starter_library_resolver(PDO $db): callable {
    return static function (array $l) use ($db): ?string {
        $s = $db->prepare("SELECT filename FROM starter_assets WHERE id=? AND mime IN ('image/jpeg','image/png')");
        $s->execute([(int)$l['resource']]);
        $f = $s->fetchColumn();
        return is_string($f) ? starter_library_path(['filename' => $f]) : null;
    };
}

/** Render every page of a composed document and store it as composite JPEGs. */
function starter_library_render(PDO $db, string $concept, int $variant, array $doc, array $quality, int $source): array {
    $r = new DesignRenderer(starter_library_resolver($db));
    if(!empty($quality['errors']))throw new RuntimeException('La composición tiene errores de calidad; se conserva la versión anterior.');
    $ids=[];$db->beginTransaction();
    try{
      $q=$db->prepare("SELECT id FROM starter_assets WHERE concept=? AND variant=? AND role='composite' FOR UPDATE");$q->execute([$concept,$variant]);$q->fetchAll();
      foreach(array_keys($doc['pages']) as $i){
        $t0=hrtime(true)/1e9;
        $jpg=$r->encode($r->page($doc,$i,null,2),'jpeg',90);
        $id=starter_library_store($db,$concept,'composite',$variant,$jpg,['page'=>$i,'engine'=>'Studio · director de arte y renderizador propio','model'=>'DesignRenderer (GD)',
          'license'=>'Composición propia de Studio sobre recurso de la biblioteca','units'=>0,'elapsed_ms'=>(int)round((hrtime(true)/1e9-$t0)*1000),'quality'=>$quality,'ai_generated'=>true,'provenance'=>['source_asset'=>$source,'document'=>$doc]]);
        $check=$db->prepare("SELECT concept,role,variant,page,filename FROM starter_assets WHERE id=?");$check->execute([$id]);$row=$check->fetch();
        if(!$row||$row['concept']!==$concept||$row['role']!=='composite'||(int)$row['variant']!==$variant||(int)$row['page']!==$i||!is_file(starter_library_path($row)))throw new RuntimeException('Conflicto de archivo compartido; se conserva la versión anterior.');
        $ids[]=$id;
      }
      $db->prepare("UPDATE starter_assets SET status='retired' WHERE concept=? AND variant=? AND role='composite' AND status='accepted'")->execute([$concept,$variant]);
      $q=$db->prepare("UPDATE starter_assets SET status='accepted',quality=?,provenance=? WHERE id=?");
      foreach($ids as $id)$q->execute([json_encode($quality,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),json_encode(['source_asset'=>$source,'document'=>$doc,'ai_generated'=>true],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$id]);
      $db->commit();
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}

    return $ids;
}

/**
 * Real MP4 montage from library stills: 1080×1920, H.264, 30 fps, slow camera
 * moves, crossfades and burned-in subtitles with our OFL fonts. Optional music.
 */
function starter_library_montage(array $stills, array $lines, string $out, ?string $music = null, float $shot = 4.6): array {
    $ff = '/usr/bin/ffmpeg';
    $n = count($stills); if ($n < 2) throw new InvalidArgumentException('Se necesitan al menos 2 planos');
    $fade = 0.6; $total = $n * $shot - ($n - 1) * $fade;
    $font = media_font_file('modern', 800);
    $dir = sys_get_temp_dir().'/stl-'.bin2hex(random_bytes(5)); mkdir($dir, 0700);
    try {
        $in = []; $f = [];
        foreach ($stills as $i => $p) {
            $in = array_merge($in, ['-loop', '1', '-framerate', '30', '-t', (string)$shot, '-i', $p]);
            $txt = $dir.'/t'.$i.'.txt'; file_put_contents($txt, (string)($lines[$i] ?? ''));
            $zoom = $i % 2 ? "zoompan=z='1.12-0.0008*on':x='iw/2-iw/zoom/2':y='ih/2-ih/zoom/2'" : "zoompan=z='1+0.0008*on':x='iw/2-iw/zoom/2':y='ih/2-ih/zoom/2'";
            $f[] = "[$i:v]scale=1080:1920:force_original_aspect_ratio=increase,crop=1080:1920,scale=1620:2880,$zoom:d=".(int)round($shot * 30).":s=1080x1920:fps=30,setsar=1,"
                ."drawtext=fontfile='$font':textfile='$txt':fontsize=66:fontcolor=white:box=1:boxcolor=black@0.45:boxborderw=26:x=(w-text_w)/2:y=h*0.72:alpha='if(lt(t,0.4),t/0.4,1)',format=yuv420p[v$i]";
        }
        $prev = 'v0'; $off = 0.0;
        for ($i = 1; $i < $n; $i++) { $off += $shot - $fade; $f[] = "[$prev][v$i]xfade=transition=fade:duration=$fade:offset=".round($off, 2)."[x$i]"; $prev = "x$i"; }
        $args = array_merge($in, $music ? ['-i', $music] : [], ['-filter_complex', implode(';', $f), '-map', "[$prev]"]);
        if ($music) $args = array_merge($args, ['-map', $n.':a', '-af', 'afade=t=in:d=0.3,afade=t=out:st='.round($total - 0.8, 2).':d=0.8', '-c:a', 'aac', '-b:a', '160k']);
        $args = array_merge($args, ['-t', (string)round($total, 2), '-c:v', 'libx264', '-preset', 'medium', '-crf', '20', '-pix_fmt', 'yuv420p', '-r', '30', '-movflags', '+faststart', '-threads', '2', $out]);
        $t0 = (hrtime(true) / 1e9);
        media_ffmpeg($ff, $args, 600);
        $q = media_streams('/usr/bin/ffprobe', $out);
        if (($q['video']['codec'] ?? '') !== 'h264' || $q['video']['width'] !== 1080 || $q['video']['height'] !== 1920 || abs($q['duration'] - $total) > 0.5) throw new RuntimeException('Control del vídeo fallido');
        return ['duration' => $q['duration'], 'audio' => (bool)$q['audio'], 'elapsed_ms' => (int)round(((hrtime(true) / 1e9) - $t0) * 1000)];
    } finally { foreach (glob($dir.'/*') ?: [] as $x) @unlink($x); @rmdir($dir); }
}

/**
 * Locate the blank printable area of a mockup with the vision model.
 * Returns normalised [x,y,w,h] or null. Stored so brand logos can be
 * composited later WITHOUT altering the original logo pixels.
 */
function starter_library_print_area(PDO $db, array $config, string $path): ?array {
    $prompt = 'This is a product mockup with a blank printable surface (label, bag front, mug side, card). Return ONLY JSON {"box":[x,y,w,h]} with the largest flat blank printable rectangle, as fractions 0-1 of image width/height. Be conservative: keep the box fully inside the blank area.';
    try { $v = vision_chat($db, ['_public_visual_review'=>true]+$config, $prompt, [vision_thumb($path, 768)], 80); } catch (Throwable) { return null; }
    $b = vision_json($v['text'])['box'] ?? null;
    if (!is_array($b) || count($b) !== 4) return null;
    $b = array_map(fn($x) => max(0.0, min(1.0, (float)$x)), array_values($b));
    if ($b[2] < 0.08 || $b[3] < 0.05 || $b[0] + $b[2] > 1.001 || $b[1] + $b[3] > 1.001) return null;
    return $b;
}

/**
 * Build (or complete) the library. Idempotent: concepts that already have an
 * accepted variant ≥ $variant are skipped, so it can be resumed after the daily
 * free quota is exhausted. $only: list of concept ids.
 */
function starter_library_build(PDO $db, array $config, array $opt = [], ?callable $log = null): array {
    $log ??= static fn(string $m) => print($m."\n");
    $variant = max(1, (int)($opt['variant'] ?? 1));
    $only = $opt['only'] ?? null;
    $report = ['generated' => 0, 'rejected' => 0, 'composites' => 0, 'videos' => 0, 'skipped' => 0, 'units' => 0, 'errors' => []];
    $before = (int)$db->query("SELECT COALESCE(SUM(units),0) FROM starter_assets")->fetchColumn();
    foreach (starter_library_catalog() as $id => $c) {
        if ($only && !in_array($id, $only, true)) continue;
        $have = $db->prepare("SELECT COUNT(*) FROM starter_assets WHERE concept=? AND variant=? AND status='accepted' AND role=?");
        $final = $c['kind'] === 'reel' ? 'video' : 'composite';
        $have->execute([$id, $variant, $final]);
        if ($have->fetchColumn() > 0 && empty($opt['force'])) { $report['skipped']++; continue; }
        $log("· $id ({$c['platform']} · {$c['kind']} · {$c['style']})");
        try {
            if ($c['kind'] === 'reel') {
                $stills = [];
                foreach ($c['shots'] as $i => $prompt) {
                    $q = $db->prepare("SELECT * FROM starter_assets WHERE concept=? AND variant=? AND role='shot' AND page=? AND status='accepted' LIMIT 1"); $q->execute([$id, $variant, $i]);
                    $row = $q->fetch();
                    if (!$row) {
                        $sid = starter_library_image($db, $config, $id, 'shot', $variant, $prompt, [768, 1360], $c['lines'][$i].' — '.$prompt, $i, 2, $log);
                        if (!$sid) throw new RuntimeException('plano '.($i + 1).' sin calidad suficiente');
                        $q->execute([$id, $variant, $i]); $row = $q->fetch();
                    }
                    $stills[] = starter_library_path($row);
                }
                $music = null;
                $m = starter_library_assets($db, 'music:'.($c['music'] ?? 'default'), 'music');
                if ($m) $music = starter_library_path($m[0]);
                $db->prepare("UPDATE starter_assets SET status='retired' WHERE concept=? AND variant=? AND role='video' AND status='accepted'")->execute([$id, $variant]);
                $out = tempnam(sys_get_temp_dir(), 'stv').'.mp4';
                try {
                    $info = starter_library_montage($stills, $c['lines'], $out, $music);
                    starter_library_store($db, $id, 'video', $variant, (string)file_get_contents($out), ['engine' => 'FFmpeg (montaje propio en CPU)', 'model' => 'libx264 1080×1920 30 fps',
                        'license' => 'Montaje propio sobre imágenes generadas con FLUX.2 [klein] 4B (Apache-2.0)', 'width' => 1080, 'height' => 1920, 'duration_ms' => (int)round($info['duration'] * 1000),
                        'elapsed_ms' => $info['elapsed_ms'], 'quality' => ['duration' => $info['duration'], 'audio' => $info['audio']], 'provenance' => ['stills' => $stills ? array_map('basename', $stills) : [], 'music' => $music ? basename($music) : null, 'neural_motion' => false]]);
                } finally { @unlink($out); }
                $report['videos']++;
                continue;
            }
            $hero = starter_library_assets($db, $id, 'hero')[0] ?? null;
            if (!$hero || (int)$hero['variant'] !== $variant) {
                $size = starter_library_size($c['format'] === 'carousel' ? 'portrait' : $c['format']);
                $prompt = $c['style'] === 'photo' ? str_replace('Professional photograph,', 'Professional photograph, main subject in the upper two thirds, calm uncluttered lower third,', $c['prompt']) : $c['prompt'];
                $hid = starter_library_image($db, $config, $id, 'hero', $variant, $prompt, $size, $c['title'].' — '.$c['prompt'], 0, 2, $log);
                if (!$hid) throw new RuntimeException('sin imagen con calidad suficiente');
                $q = $db->prepare('SELECT * FROM starter_assets WHERE id=?'); $q->execute([$hid]); $hero = $q->fetch();
                $report['generated']++;
            }
            if ($c['style'] === 'mockup') {
                $prov = json_decode((string)$hero['provenance'], true) ?: [];
                if (!isset($prov['print_area'])) {
                    $prov['print_area'] = starter_library_print_area($db, $config, starter_library_path($hero));
                    $db->prepare('UPDATE starter_assets SET provenance=? WHERE id=?')->execute([json_encode($prov, JSON_UNESCAPED_UNICODE), $hero['id']]);
                }
            }
            [$doc, $quality] = starter_library_compose($db, $c, $hero);
            $ids = starter_library_render($db, $id, $variant, $doc, $quality, (int)$hero['id']);
            $log('  composición '.count($ids).' página(s) · revisión '.$quality['score'].'/100 · '.$quality['concept']);
            $report['composites'] += count($ids);
        } catch (ImageEngineQuota $e) { $report['errors'][] = $id.': '.$e->getMessage(); $log('  '.$e->getMessage()); break; }
        catch (Throwable $e) { $report['errors'][] = $id.': '.$e->getMessage(); $log('  error: '.$e->getMessage()); }
    }
    $report['rejected'] = (int)$db->query("SELECT COUNT(*) FROM starter_assets WHERE status='rejected'")->fetchColumn();
    $report['units'] = (int)$db->query("SELECT COALESCE(SUM(units),0) FROM starter_assets")->fetchColumn() - $before;
    return $report;
}

/**
 * Gallery entries from the library. The variant shown to a tenant rotates
 * deterministically (tenant + ISO week) among accepted variants, so clients
 * see diversity without any new generation.
 */
function starter_library_entries(PDO $db, int $tenant = 0): array {
    try {
        $rows = $db->query("SELECT id,concept,role,page,variant,mime,width,height,quality,provenance,filename,bytes FROM starter_assets WHERE status='accepted' AND role IN ('composite','video','hero','shot') ORDER BY concept,variant,page")->fetchAll();
    } catch (PDOException) { return []; }
    $by = [];
    foreach ($rows as $r) {
        try{$path=starter_library_path($r);if(!is_file($path)||filesize($path)!==(int)$r['bytes'])continue;}catch(RuntimeException $e){continue;}
        $by[$r['concept']][(int)$r['variant']][$r['role']][]=$r;
    }
    $out = []; $cat = starter_library_catalog($db);
    foreach ($by as $concept => $variants) {
        if (!isset($cat[$concept])) continue;
        if(str_starts_with($concept,'lib-')&&preg_match('/^(?:amb|bg|pers|seq|cartel)[ _-]/iu',(string)($cat[$concept]['title']??'')))continue;
        if(str_starts_with($concept,'lib-')&&str_contains((string)($cat[$concept]['body']??''),'¿Qué detalle te llama más la atención?'))continue;
        $c = $cat[$concept];
        $final = $c['kind'] === 'reel' ? 'video' : 'composite';
        $ready = array_values(array_filter(array_keys($variants), static function($v)use($variants,$final,$c){
            $rows=$variants[$v][$final]??[];$n=count($rows);if(!$n||$n>10||($c['kind']==='carousel'?$n<2:$n!==1))return false;
            foreach($rows as $i=>$row)if((int)$row['page']!==$i||($final==='video'?$row['mime']!=='video/mp4':!in_array($row['mime'],['image/png','image/jpeg'],true)))return false;
            if (str_starts_with((string)($rows[0]['concept']??''),'lib-')) foreach($rows as $row) if(!library_editorial_render_current($row)) return false;
            return true;
        }));
        if (!$ready) continue;
        $v = $ready[crc32($tenant.'|'.gmdate('o-W').'|'.$concept) % count($ready)];
        $main = $variants[$v][$final][0];
        $poster = $c['kind'] === 'reel' ? ($variants[$v]['shot'][0]['id'] ?? null) : null;
        $out[] = ['source' => 'starter', 'content_language'=>$c['language']??'es', 'id' => $concept, 'kind' => $c['kind'], 'platform' => $c['platform'], 'title' => $c['title'], 'caption' => $c['body'] ?? ($c['lines'][0] ?? ''),
            'brand' => 'Biblioteca inicial', 'brand_id' => 0, 'updated' => str_starts_with($concept,'lib-')?gmdate('Y-m-d').' 00:00:00':'2000-01-02 00:00:00', 'preview' => 'starter-asset.php?id='.(int)$main['id'], 'poster' => $poster ? 'starter-asset.php?id='.(int)$poster : null,
            'visual_format'=>$c['format']??'portrait','mime' => $main['mime'], 'pages' => count($variants[$v][$final]), 'preview_pages'=>array_map(static fn($r)=>'starter-asset.php?id='.(int)$r['id'],$variants[$v][$final]), 'pending' => 0, 'publication' => 0, 'edit' => 'starter.php?id='.$concept,
            'has_media' => true, 'library' => true, 'editorial_origin' => $c['editorial_origin'] ?? 'legacy_example', 'status' => $c['kind'] === 'reel' ? (!empty(json_decode((string)($main['provenance']??''),true)['neural_motion'])?'Vídeo con animación IA':'Montaje · imágenes IA') : (str_starts_with($concept,'lib-')?'Composición editorial':(['photo' => 'Fotografía IA', 'illustration' => 'Ilustración IA', 'mockup' => 'Mockup IA'][$c['style']]??'Diseño')), 'goal' => $c['goal'], 'style' => $c['style'], 'art_concept'=>(json_decode((string)($main['quality']??''),true)['concept']??null), 'tags' => $c['tags']];
    }
    return $out;
}

/** Rank starter entries for a brand by overlap between brand context and concept tags (no model call). */
function starter_library_rank_for_brand(array $entries, string $context): array {
    $words = array_filter(preg_split('/[^\p{L}]+/u', mb_strtolower($context)) ?: [], fn($w) => mb_strlen($w) > 3);
    if (!$words) return $entries;
    foreach ($entries as $i => &$e) {
        $score = 0;
        foreach ((array)($e['tags'] ?? []) as $t) foreach ($words as $w) if (str_starts_with(mb_strtolower($t), mb_substr($w, 0, 5))) $score++;
        $e['_rank'] = $score * 1000 - $i;
    }
    unset($e);
    usort($entries, fn($a, $b) => ($b['_rank'] ?? 0) <=> ($a['_rank'] ?? 0));
    return $entries;
}

/**
 * Copy a library image into a brand's private library (personalisation
 * without regenerating). Idempotent per brand and asset.
 */
function starter_library_import(PDO $db, int $tenant, int $brand, int $assetId, int $actor): int {
    $q = $db->prepare('SELECT b.id FROM brands b JOIN tenants t ON t.id=b.tenant_id AND t.active=1 WHERE b.id=? AND b.tenant_id=?'); $q->execute([$brand, $tenant]);
    if (!$q->fetchColumn()) throw new InvalidArgumentException('Marca no disponible');
    $q = $db->prepare("SELECT * FROM starter_assets WHERE id=? AND status='accepted' AND mime IN ('image/jpeg','image/png','video/mp4')"); $q->execute([$assetId]);
    $a = $q->fetch() ?: throw new InvalidArgumentException('Recurso de biblioteca no disponible');
    if(studio_license_state($a['license']??null)==='blocked')throw new InvalidArgumentException('Licencia del recurso restringida.');
    $ref = 'starter:'.$a['id'];
    $d = $db->prepare("SELECT id,filename FROM brand_resources WHERE tenant_id=? AND brand_id=? AND source_provider='starter' AND source_ref=?"); $d->execute([$tenant, $brand, $ref]);
    if ($old=$d->fetch(PDO::FETCH_ASSOC)) {
        $file=asset_root().'/'.$old['filename'];if(!preg_match('/^[a-f0-9]{48}$/D',$old['filename'])||!is_file($file)||!hash_equals($a['sha256'],hash_file('sha256',$file)))throw new RuntimeException('Copia de biblioteca ausente o dañada.');
        return (int)$old['id'];
    }
    $bytes = (string)file_get_contents(starter_library_path($a));
    if (hash('sha256', $bytes) !== $a['sha256']) throw new RuntimeException('Integridad del recurso no verificada');
    asset_require_space(strlen($bytes));
    $name = bin2hex(random_bytes(24)); $path = asset_root().'/'.$name;
    if (file_put_contents($path, $bytes) !== strlen($bytes)) { @unlink($path); throw new RuntimeException('Escritura incompleta'); }
    chmod($path, 0600);
    $prov = json_decode((string)$a['provenance'], true) ?: [];
    try {
        $db->prepare('INSERT INTO brand_resources(tenant_id,brand_id,filename,original_name,mime,bytes,provenance,source_provider,source_ref,source_url,source_author,source_license,source_imported_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,UTC_TIMESTAMP())')
            ->execute([$tenant, $brand, $name, mb_substr($prov['display_title'] ?? starter_library_catalog()[$a['concept']]['title'] ?? 'Biblioteca inicial', 0, 170).(match($a['mime']){'video/mp4'=>'.mp4','image/png'=>'.png',default=>'.jpg'}), $a['mime'], strlen($bytes),
                json_encode(['engine' => $a['engine'], 'model' => $a['model'], 'license' => $a['license'], 'prompt' => $a['prompt'], 'seed' => $a['seed'], 'starter_asset' => (int)$a['id'], 'ai_generated' => (bool)($prov['ai_generated'] ?? true), 'print_area' => $prov['print_area'] ?? null,'display_title'=>$prov['display_title']??null,'tags'=>$prov['tags']??[],'description'=>$prov['description']??null,'semantic'=>$prov['semantic']??null,'visual'=>$prov['visual']??null,'scope'=>'private-copy','category'=>$prov['category']??null,'transparent'=>!empty($prov['transparent']),'usage'=>$prov['usage']??[],'rights_review_required'=>!empty($prov['rights_review_required']),'original_sha256'=>$a['sha256']], JSON_UNESCAPED_UNICODE),
                'starter', $ref, null, 'Eveliax Studio (biblioteca inicial)', $a['license']]);
        $id = (int)$db->lastInsertId();
    } catch (Throwable $e) { @unlink($path); throw $e; }
    audit($db, $actor, $tenant, 'starter.imported', 'resource:'.$id, ['asset' => (int)$a['id'], 'concept' => $a['concept']]);
    return $id;
}

/**
 * Mockup personalisation: the ORIGINAL logo pixels are placed (scaled, never
 * redrawn) into the printable area located at generation time. The result is
 * a presentation mockup, not a print file.
 */
function starter_library_mockup_with_logo(string $mockupPath, array $box, string $logoPath): string {
    $m = @imagecreatefromstring((string)file_get_contents($mockupPath));
    $logo = @imagecreatefromstring((string)file_get_contents($logoPath));
    if (!$m || !$logo) throw new InvalidArgumentException('Imagen de mockup o logotipo ilegible');
    imagealphablending($m, true); imagesavealpha($logo, true);
    $W = imagesx($m); $H = imagesy($m);
    $bx = $box[0] * $W; $by = $box[1] * $H; $bw = $box[2] * $W; $bh = $box[3] * $H;
    $lw = imagesx($logo); $lh = imagesy($logo);
    $s = min($bw * 0.7 / $lw, $bh * 0.7 / $lh); // keep proportions, 15 % margin
    $dw = (int)round($lw * $s); $dh = (int)round($lh * $s);
    imagecopyresampled($m, $logo, (int)round($bx + ($bw - $dw) / 2), (int)round($by + ($bh - $dh) / 2), 0, 0, $dw, $dh, $lw, $lh);
    ob_start(); imagejpeg($m, null, 92); return (string)ob_get_clean();
}

/** Recompose existing images only. No external calls, no new model jobs or publishing. */
function starter_library_recompose(PDO $db,array $opt=[],?callable $log=null):array {
 $log??=static fn($m)=>print($m.PHP_EOL);
 $out=['updated'=>0,'skipped'=>0,'errors'=>[]];
 if(!$db->query("SELECT GET_LOCK('studio_starter_recompose',0)")->fetchColumn())throw new RuntimeException('Ya hay una renovación del catálogo activa.');
 try{
  foreach(starter_library_catalog() as $id=>$c){
   if($c['kind']==='reel'||(!empty($opt['only'])&&!in_array($id,$opt['only'],true)))continue;
   $heroes=starter_library_assets($db,$id,'hero');
   foreach($heroes as $hero){
    $variant=(int)$hero['variant'];if(isset($opt['variant'])&&(int)$opt['variant']!==$variant)continue;
    try{
     if(!is_file(starter_library_path($hero)))throw new RuntimeException('Falta el recurso original');
     $q=$db->prepare("SELECT quality FROM starter_assets WHERE concept=? AND variant=? AND role='composite' AND status='accepted'");$q->execute([$id,$variant]);$old=$q->fetchAll(PDO::FETCH_COLUMN);
     if(empty($opt['force'])&&$old&&count(array_filter($old,fn($v)=>(json_decode((string)$v,true)['art_revision']??0)===2))===count($old)){$out['skipped']++;continue;}
     [$doc,$quality]=starter_library_compose($db,$c,$hero);
     $ids=starter_library_render($db,$id,$variant,$doc,$quality,(int)$hero['id']);
     $out['updated']++;$log($id.' · '.$quality['concept'].' · '.count($ids).' páginas · '.$quality['score'].'/100');
    }catch(Throwable $e){$out['errors'][]=$id.' #'.$variant.': '.$e->getMessage();$log(end($out['errors']));}
   }
   if(!$heroes){$out['skipped']++;$log($id.' · sin imagen original disponible');}
  }
 }finally{$db->query("SELECT RELEASE_LOCK('studio_starter_recompose')");}
 return $out;
}
