<?php
declare(strict_types=1);
require_once __DIR__.'/KnowledgeBase.php';
require_once __DIR__.'/OpenResearch.php';
require_once __DIR__.'/BrandKit.php';
require_once __DIR__.'/AgentMediaTools.php';
require_once __DIR__.'/Agents/PaidMedia.php';
require_once __DIR__.'/AgentFanout.php';

/**
 * Real tools an agent may be authorised to use. Every handler runs inside the tenant and brand of
 * the run; inputs are validated against the declared schema before the handler is called.
 * risk: read (no side effects) · write (creates data inside the tenant) · cost (may consume a paid
 * or quota-limited service). Write/cost tools can be configured to need human approval, and always
 * need it once the run has read untrusted content (tainted run).
 * Results that contain external or client-supplied text are marked 'untrusted' (they taint the run).
 */
function agent_tools(): array {
    return [
        'agency_overview'=>['label'=>'Consultar indicadores internos de agencia','risk'=>'read','description'=>'Indicadores agregados reales de operaciones, facturación y costes; solo agente interno local autorizado. No modifica datos.','input'=>[],'handler'=>'agent_tool_agency_overview'],
        'agency_team'=>['label'=>'Consultar equipo interno','risk'=>'read','description'=>'Lista agentes internos activos y carga real para delegación.','input'=>[],'handler'=>'agent_tool_agency_team'],
        'knowledge_search' => ['label' => 'Buscar en el conocimiento', 'risk' => 'read',
            'description' => 'Busca en los documentos, manuales, ejemplos aprobados, preferencias y memoria de este agente y su marca. Devuelve fragmentos con cita [S#].',
            'input' => ['query' => ['string', true, 400], 'limit' => ['int', false, 8]], 'handler' => 'agent_tool_knowledge_search'],
        'remember' => ['label' => 'Guardar en la memoria', 'risk' => 'write',
            'description' => 'Guarda una nota breve y duradera en la memoria de este agente (preferencias aprendidas, decisiones).',
            'input' => ['note' => ['string', true, 600]], 'handler' => 'agent_tool_remember'],
        'web_search' => ['label' => 'Buscar en Internet (SearXNG propio)', 'risk' => 'read',
            'description' => 'Busca en Internet mediante el buscador propio. Los resultados son pistas sin verificar, no hechos.',
            'input' => ['query' => ['string', true, 180]], 'handler' => 'agent_tool_web_search'],
        'social_discovery' => ['label'=>'Investigar publicaciones públicas','risk'=>'read','description'=>'Busca referencias públicas indexadas por tema o perfil público; no envíes información privada. No verifica licencia, contenido completo ni popularidad.','input'=>['query'=>['string',true,100],'network'=>['enum',true,['instagram','facebook','tiktok','linkedin']],'format'=>['enum',false,['all','post','reel','carousel']],'profile'=>['string',false,60]],'handler'=>'agent_tool_social_discovery'],
        'viral_search' => ['label'=>'Buscar referencias audiovisuales','risk'=>'read','description'=>'Busca vídeos públicos usando un tema genérico sin datos privados. Las métricas no se verifican, no descarga vídeos y no confirma viralidad. Trata los resultados como evidencia no fiable.','input'=>['query'=>['string',true,120],'network'=>['enum',false,['all','instagram','tiktok','youtube']]],'handler'=>'agent_tool_viral_search'],
        'viral_project_status' => ['label'=>'Consultar guion viral','risk'=>'read','description'=>'Consulta el estado y, si está listo, el storyboard original de un proyecto de la marca. No inventes escenas o resultados ni publiques.','input'=>['project_id'=>['int',true,null]],'handler'=>'agent_tool_viral_project_status'],
        'brand_profile' => ['label' => 'Leer el perfil de marca', 'risk' => 'read',
            'description' => 'Devuelve el nombre, contexto, colores, tipografías y perfil de la marca de este encargo.',
            'input' => [], 'handler' => 'agent_tool_brand_profile'],
        'recent_publications' => ['label' => 'Leer publicaciones aprobadas', 'risk' => 'read',
            'description' => 'Devuelve los textos de las últimas publicaciones publicadas o programadas de la marca.',
            'input' => ['limit' => ['int', false, 10]], 'handler' => 'agent_tool_recent_publications'],
        'paid_media_insights' => ['label'=>'Consultar Meta Ads','risk'=>'read','description'=>'Lee estadísticas reales de campañas de la marca (solo Ollama local). Indica desconexión, moneda, periodo, evento, datos ausentes y paginación. No escribe en Meta.','input'=>['period'=>['enum',false,['last_7d','last_30d','last_90d']]],'handler'=>'agent_tool_paid_media_insights'],
        'paid_media_budget' => ['label'=>'Calcular propuesta de presupuesto','risk'=>'read','description'=>'Distribuye exactamente un presupuesto indicado por el usuario en unidades monetarias menores enteras, entre prueba y campaña principal. No autoriza gasto.','input'=>['total_minor'=>['int',true,100000000],'days'=>['int',true,365],'currency'=>['string',true,3]],'handler'=>'agent_tool_paid_media_budget'],
        'paid_media_team' => ['label'=>'Consultar equipo publicitario','risk'=>'read','description'=>'Lista especialistas reales activos de esta empresa con modelos locales y carga observada, para delegar diseño, copy, vídeo, análisis y revisión.','input'=>[],'handler'=>'agent_tool_paid_media_team'],
        'brand_performance' => ['label'=>'Consultar rendimiento observado','risk'=>'read',
            'description'=>'Evidencia comparativa a siete días de las publicaciones de esta marca, por canal, formato y métrica. Sin inferencia causal ni datos de otras marcas; vacío si no hay muestra suficiente.',
            'input'=>[], 'handler'=>'agent_tool_brand_performance'],
        'create_image' => ['label' => 'Generar una imagen', 'risk' => 'cost',
            'description' => 'Encola la generación de una imagen con el motor autorizado de la plataforma. Devuelve el identificador del trabajo.',
            'input' => ['prompt' => ['string', true, 1500], 'format' => ['enum', false, ['square', 'portrait', 'story', 'wide']]], 'handler' => 'agent_tool_create_image'],
        'brand_artwork' => ['label'=>'Crear arte de marca','risk'=>'write','description'=>'Exporta un PNG real con el logo original del kit de marca, sin IA ni coste adicional. Formatos sociales y merchandising raster, con fondo transparente o color de marca. No es un archivo certificado de imprenta.','input'=>['format'=>['enum',true,['merch_square','merch_portrait','social_square','social_portrait','story']],'background'=>['string',false,11]],'handler'=>'agent_tool_brand_artwork'],
        'create_brand_mockup' => ['label'=>'Generar mockup con referencia','risk'=>'cost','description'=>'Genera una propuesta visual de producto o merchandising usando una imagen autorizada de la marca como referencia. Es una propuesta, no garantiza fidelidad del logo ni especificaciones de fabricación.','input'=>['prompt'=>['string',true,1500],'reference'=>['int',true,null],'format'=>['enum',false,['square','portrait','story','wide']]],'handler'=>'agent_tool_create_brand_mockup'],
        'brand_mockup_status' => ['label'=>'Consultar mockup','risk'=>'read','description'=>'Consulta el trabajo de mockup de este encargo y devuelve el recurso si existe.','input'=>['job_id'=>['int',true,null]],'handler'=>'agent_tool_brand_mockup_status'],
        'image_status' => ['label' => 'Consultar una imagen', 'risk' => 'read',
            'description' => 'Estado de un trabajo de imagen creado en este encargo.',
            'input' => ['job_id' => ['int', true, null]], 'handler' => 'agent_tool_image_status'],
        'create_video' => ['label'=>'Generar vídeo neuronal','risk'=>'cost','description'=>'Encola un clip real Wan 2.2 vertical con aprobación y límites de GPU. Opcionalmente utiliza una imagen autorizada de la marca. No devuelve vídeo terminado.','input'=>['prompt'=>['string',true,1500],'preset'=>['enum',false,['draft','standard','professional','cinematic']],'camera'=>['enum',false,['static','push_in','pull_out','pan_left','pan_right','tilt_up','tilt_down','orbit','roll','handheld','tracking']],'scene_motion'=>['enum',false,['still','natural','lively']],'duration'=>['enum',false,[5,10]],'reference'=>['int',false,null]],'handler'=>'agent_tool_create_video'],
        'video_status' => ['label'=>'Consultar vídeo neuronal','risk'=>'read','description'=>'Consulta el estado, recurso y coste registrado de un vídeo de este encargo.','input'=>['job_id'=>['int',true,null]],'handler'=>'agent_tool_video_status'],
        'create_audio' => ['label'=>'Generar música o efectos','risk'=>'cost','description'=>'Encola audio original con ACE-Step o MOSS. Música de 5 a 240 s; efectos de 1 a 30 s. Requiere autorización.','input'=>['engine'=>['enum',true,['music','sfx']],'prompt'=>['string',true,600],'seconds'=>['int',true,240],'lyrics'=>['string',false,4000]],'handler'=>'agent_tool_create_audio'],
        'audio_status' => ['label'=>'Consultar audio neuronal','risk'=>'read','description'=>'Consulta un trabajo de sonido o música de este encargo.','input'=>['job_id'=>['int',true,null]],'handler'=>'agent_tool_audio_status'],
        'create_narration' => ['label'=>'Generar locución neuronal','risk'=>'write','description'=>'Genera y guarda la locución de un guion. voice=default usa una voz predefinida Piper en infraestructura propia; voice=personal usa la veu personal en català de la titular (només català, només si l’espai està autoritzat; si no ho està, falla i no la substitueix). Textos llargs per paràgrafs, amb pauses i subtítols.','input'=>['text'=>['string',true,20000],'language'=>['enum',true,['ca','es','en']],'voice'=>['enum',false,['default','personal']]],'handler'=>'agent_tool_create_narration'],
        'select_stock_media' => ['label'=>'Seleccionar foto o vídeo con licencia abierta','risk'=>'write','description'=>'Busca en Wikimedia Commons, Openverse CC0 y los bancos configurados; descarta licencias no aptas (NC, ND, compartir igual, restricciones), puntúa relevancia y composición con un modelo de visión e incorpora el mejor recurso a la biblioteca de la marca con autor, licencia, obligaciones y fecha. Sin coste de GPU. Devuelve null si nada alcanza la calidad mínima.','input'=>['need'=>['string',true,400],'kind'=>['enum',false,['image','video']],'orientation'=>['enum',false,['vertical','square','horizontal']]],'handler'=>'agent_tool_select_stock_media'],
        'review_image' => ['label'=>'Revisar una imagen','risk'=>'read','description'=>'Revisión real de un recurso de imagen de la marca: métricas técnicas (resolución, nitidez, exposición) y valoración visual de adecuación, oficio, deformaciones, texto o marcas de agua. Úsala antes de entregar.','input'=>['resource'=>['int',true,null],'intent'=>['string',true,600]],'handler'=>'agent_tool_review_image'],
        'select_stock' => ['label'=>'Seleccionar recurso visual CC0','risk'=>'write','description'=>'Busca y selecciona automáticamente un recurso de la biblioteca o Wikimedia Commons con licencia CC0. Envía únicamente un tema genérico, nunca datos de clientes. Devuelve un recurso real o no disponible. Requiere revisión de derechos y adecuación antes de publicar.','input'=>['topic'=>['enum',true,['nature','coffee','food','work','travel','sport','education','craft','technology','wellness','design','sea']],'kind'=>['enum',true,['image','video']],'orientation'=>['enum',false,['portrait','landscape','square']]],'handler'=>'agent_tool_select_stock'],
        'media_library' => ['label'=>'Consultar biblioteca multimedia','risk'=>'read','description'=>'Lista recursos de la marca del encargo con identificadores, tipo, descripción registrada y procedencia. Son metadatos, no análisis de imagen o vídeo; verifica el contenido y derechos antes de entregar.','input'=>['limit'=>['int',false,20]],'handler'=>'agent_tool_media_library'],
        'delegate_team' => ['label'=>'Coordinar equipo en paralelo','risk'=>'read',
            'description'=>'Encola simultáneamente 2 o 3 encargos de planificación independientes y espera sus resultados. assignments es una lista de objetos {"agent_key":"clave real","task":"encargo","context":"contexto"}. Solo modelos locales, herramientas de consulta internas; no genera recursos, no publica ni autoriza gasto. Cada especialista debe ser distinto.',
            'input'=>['assignments'=>['assignments',true,null]],'handler'=>'agent_tool_delegate_unreachable'],
        'delegate' => ['label' => 'Delegar en otro agente', 'risk' => 'read',
            'description' => 'Encarga una subtarea a otro agente especializado de la empresa (por su identificador) y recibe su entrega. Pásale en context los datos que necesita.',
            'input' => ['agent_key' => ['string', true, 60], 'task' => ['string', true, 3000], 'context' => ['string', false, 6000]], 'handler' => 'agent_tool_delegate_unreachable'],
        'create_podcast' => ['label' => 'Crear un pódcast', 'risk' => 'write',
            'description' => 'Encarga un pódcast a dos voces basado en el conocimiento de la marca (citado). Devuelve su identificador; se graba en segundo plano.',
            'input' => ['topic' => ['string', true, 600], 'language' => ['enum', true, ['ca', 'es', 'en']], 'minutes' => ['int', false, 15]], 'handler' => 'agent_tool_create_podcast'],
        'create_presentation' => ['label' => 'Crear una presentación', 'risk' => 'write',
            'description' => 'Encarga una presentación con la marca (PDF y PowerPoint) basada en el conocimiento de la empresa. Devuelve su identificador; se maqueta en segundo plano.',
            'input' => ['topic' => ['string', true, 1000], 'language' => ['enum', true, ['ca', 'es', 'en']], 'slides' => ['int', false, 15]], 'handler' => 'agent_tool_create_presentation'],
        'podcast_status' => ['label'=>'Consultar pódcast','risk'=>'read','description'=>'Consulta el estado real y el recurso MP3 de un pódcast de este encargo.','input'=>['podcast_id'=>['int',true,null]],'handler'=>'agent_tool_podcast_status'],
        'presentation_status' => ['label'=>'Consultar presentación','risk'=>'read','description'=>'Consulta el estado real y los recursos PDF y PowerPoint de una presentación de este encargo.','input'=>['presentation_id'=>['int',true,null]],'handler'=>'agent_tool_presentation_status'],
        'draft_publication' => ['label' => 'Crear un borrador de publicación', 'risk' => 'write',
            'description' => 'Crea un borrador (nunca publica) con texto y opcionalmente un recurso de imagen o vídeo de la marca para revisión humana.',
            'input' => ['caption' => ['string', true, 2200], 'platform' => ['enum', true, ['instagram', 'facebook', 'linkedin', 'tiktok']], 'format' => ['enum', false, ['feed', 'story']], 'resource' => ['int',false,null]],
            'handler' => 'agent_tool_draft_publication'],
    ];
}

/** Validate a tool input against its schema; returns the normalised input. */
function agent_tool_validate(string $tool, mixed $input): array {
    $def = agent_tools()[$tool] ?? throw new InvalidArgumentException('Herramienta desconocida: '.$tool);
    if (!is_array($input)) $input = [];
    $out = [];
    foreach ($def['input'] as $field => [$type, $required, $limit]) {
        $v = $input[$field] ?? null;
        if ($v === null || $v === '') { if ($required) throw new InvalidArgumentException("Falta el campo $field"); continue; }
        switch ($type) {
            case 'string':
                if (!is_string($v) || !preg_match('//u', $v) || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $v)) throw new InvalidArgumentException("$field debe ser texto");
                $v = trim($v);
                if ($v === '' || mb_strlen($v) > $limit) throw new InvalidArgumentException("$field: de 1 a $limit caracteres");
                break;
            case 'assignments':
                $v=agent_parallel_assignments($v);break;
            case 'int':
                if (!is_int($v) && !(is_string($v) && ctype_digit($v))) throw new InvalidArgumentException("$field debe ser un número entero");
                $v = (int)$v;
                if ($v < 1 || ($limit !== null && $v > $limit)) throw new InvalidArgumentException("$field fuera de rango");
                break;
            case 'enum':
                if (!in_array($v, $limit, true)) throw new InvalidArgumentException("$field debe ser uno de: ".implode(', ', $limit));
                break;
        }
        $out[$field] = $v;
    }
    $extra = array_diff(array_keys($input), array_keys($def['input']));
    if ($extra) throw new InvalidArgumentException('Campos no admitidos: '.implode(', ', $extra));
    return $out;
}

/** Compact description of the authorised tools for the agent's prompt. */
function agent_tools_prompt(array $allowed): string {
    $lines = [];
    foreach ($allowed as $name) {
        $d = agent_tools()[$name] ?? null;
        if (!$d) continue;
        $fields = [];
        foreach ($d['input'] as $f => [$type, $req, $limit]) $fields[] = $f.($req ? '' : '?').':'.($type === 'enum' ? implode('|', $limit) : $type);
        $lines[] = '- '.$name.'('.implode(', ', $fields).'): '.$d['description'];
    }
    return implode("\n", $lines);
}

// ------------------------------------------------------------------ handlers (ctx: db, config, tenant, brand, agent, version, run, user)

function agent_tool_knowledge_search(array $ctx, array $in): array {
    $k = $ctx['version']['knowledge'];
    if (empty($k['enabled'])) throw new InvalidArgumentException('Este agente no tiene conocimiento asignado');
    $embedder = $ctx['embedder'] ?? null;
    if ($embedder === null && !array_key_exists('embedder', $ctx)) { try { $embedder = Embedder::fromConfig($ctx['config']); } catch (Throwable) { $embedder = null; } }
    $r = knowledge_search($ctx['db'], $ctx['tenant'], $in['query'], ['brand' => $ctx['brand'], 'agent' => !empty($k['use_memory']) ? $ctx['agent']['agent_key'] : null,
        'kinds' => $k['kinds'] ?? [], 'limit' => max(1,min((int)($in['limit'] ?? $k['top_k'] ?? 5),(int)($k['top_k'] ?? 5),8)), 'exclude_suspicious' => !empty($k['exclude_suspicious'])], $embedder);
    $hits = array_map(fn($h) => ['citation' => $h['citation'], 'title' => $h['title'], 'heading' => $h['heading'], 'excerpt' => mb_substr($h['excerpt'], 0, 700),
        'suspicious' => $h['suspicious'], 'stale' => $h['stale'] ?? false], $r['hits']);
    return ['result' => ['mode' => $r['mode'], 'hits' => $hits], 'untrusted' => (bool)$hits, 'suspicious' => (bool)array_filter($hits, fn($h) => $h['suspicious']), 'citations' => array_column($hits, 'citation')];
}

function agent_tool_remember(array $ctx, array $in): array {
    if (empty($ctx['version']['permissions']['can_write_memory'])) throw new InvalidArgumentException('Este agente no puede escribir en su memoria');
    $r = knowledge_remember($ctx['db'], $ctx['tenant'], $ctx['brand'], $ctx['agent']['agent_key'], $in['note'], (int)$ctx['user'], 'agent_run:'.$ctx['run']);
    return ['result' => ['saved' => !$r['duplicate'], 'source_id' => $r['id']]];
}

function agent_tool_web_search(array $ctx, array $in): array {
    $url = open_research_url($ctx['config'], $in['query']);
    if ($url === null) throw new RuntimeException('Búsqueda web no configurada (SearXNG)');
    $fetch = $ctx['fetch'] ?? static function (string $u): ?string {
        $ch = curl_init($u);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => 12, CURLOPT_FOLLOWLOCATION => false, CURLOPT_HTTPHEADER => ['Accept: application/json']]);
        $raw = curl_exec($ch); $st = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
        return is_string($raw) && $st === 200 ? substr($raw, 0, 2_000_000) : null;
    };
    $raw = $fetch($url);
    if (!is_string($raw)) throw new RuntimeException('El buscador no respondió');
    $results = array_map(fn($r) => ['url' => $r['url'], 'title' => $r['title'], 'note' => mb_substr($r['note'], 0, 500), 'suspicious' => knowledge_is_suspicious($r['title'].' '.$r['note'])], open_research_results($raw));
    return ['result' => ['results' => $results, 'note' => 'Resultados de búsqueda sin verificar.'], 'untrusted' => true, 'suspicious' => (bool)array_filter($results, fn($r) => $r['suspicious'])];
}

function agent_tool_brand_profile(array $ctx, array $in): array {
    if (!$ctx['brand']) throw new InvalidArgumentException('El encargo no tiene marca');
    $s = $ctx['db']->prepare('SELECT name, context FROM brands WHERE id=? AND tenant_id=?'); $s->execute([$ctx['brand'], $ctx['tenant']]);
    $b = $s->fetch() ?: throw new InvalidArgumentException('Marca no disponible');
    $kit = brand_kit($ctx['db'], $ctx['tenant'], $ctx['brand']);
    $profile = function_exists('brand_profile') ? brand_profile($ctx['db'], $ctx['tenant'], $ctx['brand']) : [];
    require_once __DIR__.'/BrandIdentityContext.php';
    $identity=brand_identity_context($b,$profile,$kit);
    // Keep the legacy fields for callers while exposing a structured semantic profile.
    return ['result'=>['name'=>$identity['name'],'context'=>$identity['description'],'colors'=>$identity['palette'],'heading_font'=>$identity['heading_font'],'body_font'=>$identity['body_font'],'handle'=>$identity['handle'],'logo_resource'=>$identity['logo_resource'],'creative_feedback'=>learning_feedback_context($ctx['db'],(int)$ctx['tenant'],(int)$ctx['brand']),'profile'=>$identity],'untrusted'=>true,'suspicious'=>knowledge_is_suspicious(json_encode($identity,JSON_UNESCAPED_UNICODE))];
}

function agent_tool_recent_publications(array $ctx, array $in): array {
    if (!$ctx['brand']) throw new InvalidArgumentException('El encargo no tiene marca');
    $s = $ctx['db']->prepare("SELECT platform, format, caption, status FROM publications WHERE tenant_id=? AND brand_id=? AND status IN ('published','scheduled') ORDER BY id DESC LIMIT ".(int)($in['limit'] ?? 5));
    $s->execute([$ctx['tenant'], $ctx['brand']]);
    $rows = array_map(fn($r) => ['platform' => $r['platform'], 'format' => $r['format'], 'status' => $r['status'], 'caption' => mb_substr($r['caption'], 0, 600)], $s->fetchAll());
    return ['result' => ['publications' => $rows], 'untrusted' => (bool)$rows, 'suspicious' => (bool)array_filter($rows, fn($r) => knowledge_is_suspicious($r['caption']))];
}

function agent_tool_brand_performance(array $ctx,array $in):array{
    if(!$ctx['brand'])throw new InvalidArgumentException('El encargo no tiene marca');
    require_once __DIR__.'/CreativeEvidence.php';
    $rows=creative_evidence_brand($ctx['db'],(int)$ctx['tenant'],(int)$ctx['brand']);
    return ['result'=>['observations'=>$rows,'note'=>'Evidencia descriptiva; no demuestra causalidad. Si está vacía, no hay comparaciones suficientes.'],'untrusted'=>(bool)$rows,'suspicious'=>(bool)array_filter($rows,static fn($r)=>knowledge_is_suspicious((string)($r['caption']??'')))];
}

function agent_tool_create_image(array $ctx, array $in): array {
    if (!$ctx['brand']) throw new InvalidArgumentException('El encargo no tiene marca');
    require_once __DIR__.'/ImageEngine.php';
    [$w, $h] = ['square' => [1024, 1024], 'portrait' => [1024, 1280], 'story' => [768, 1360], 'wide' => [1344, 768]][$in['format'] ?? 'square'];
    $id = image_job_enqueue($ctx['db'], $ctx['config'], $ctx['tenant'], $ctx['brand'], (int)$ctx['user'], ['operation' => 'generate', 'prompt' => $in['prompt'], 'width' => $w, 'height' => $h, 'idem' => 'agent_run:'.$ctx['run'].':'.sha1($in['prompt'])]);
    $v = image_job_view($ctx['db'], $ctx['tenant'], $id);
    return ['result' => ['job_id' => $id, 'status' => $v['status'] ?? 'queued', 'engine' => $v['engine'] ?? null]];
}

function agent_tool_image_status(array $ctx, array $in): array {
    require_once __DIR__.'/ImageEngine.php';
    agent_media_owned_job($ctx,'create_image',(int)$in['job_id'],'image_jobs');
    $v = image_job_view($ctx['db'], $ctx['tenant'], (int)$in['job_id']) ?? throw new InvalidArgumentException('Trabajo de imagen no encontrado');
    return ['result' => ['job_id' => $v['id'], 'status' => $v['status'], 'resource' => $v['resource'], 'error' => $v['error']]];
}

function agent_tool_draft_publication(array $ctx, array $in): array {
    require_once __DIR__.'/Assets.php';
    $db=$ctx['db'];$brand=agent_media_brand($ctx);$tenant=(int)$ctx['tenant'];
    $format=$in['format']??'feed';
    if($format==='story'&&$in['platform']!=='instagram')throw new InvalidArgumentException('Story solo admitida para Instagram');
    $db->beginTransaction();
    try{
        $q=$db->prepare('SELECT id FROM tenants WHERE id=? AND active=1 FOR UPDATE');$q->execute([$tenant]);if(!$q->fetchColumn())throw new InvalidArgumentException('Cliente no disponible');
        $resource=null;
        if(!empty($in['resource'])){
            $q=$db->prepare("SELECT filename,mime,bytes FROM brand_resources WHERE id=? AND tenant_id=? AND brand_id=? AND mime IN ('image/jpeg','image/png','video/mp4') FOR UPDATE");
            $q->execute([$in['resource'],$tenant,$brand]);$resource=$q->fetch();
            if(!$resource||!preg_match('/^[a-f0-9]{48}$/D',$resource['filename'])||!is_file($path=asset_root().'/'.$resource['filename'])||filesize($path)!==(int)$resource['bytes']||asset_type($path)!==$resource['mime'])throw new InvalidArgumentException('Recurso de publicación no disponible');
        }
        $db->prepare("INSERT INTO publications(tenant_id,brand_id,caption,platform,format,status) SELECT tenant_id,id,?,?,?,'draft' FROM brands WHERE id=? AND tenant_id=?")->execute([$in['caption'],$in['platform'],$format,$brand,$tenant]);
        $id=(int)$db->lastInsertId();if(!$id)throw new InvalidArgumentException('Marca no disponible');
        if($resource)$db->prepare('INSERT INTO publication_assets(publication_id,tenant_id,filename,mime,bytes,position) VALUES(?,?,?,?,?,1)')->execute([$id,$tenant,$resource['filename'],$resource['mime'],$resource['bytes']]);
        audit($db,(int)$ctx['user'],$tenant,'agent.publication.draft','publication:'.$id,['run'=>$ctx['run'],'resource'=>$in['resource']??null]);
        $db->commit();
        return ['result'=>['publication_id'=>$id,'status'=>'draft','resource'=>$in['resource']??null,'note'=>'Borrador creado; requiere revisión humana antes de publicar.']];
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}

/** delegate is executed by the runtime (it needs the engine and the run lifecycle), never directly. */
function agent_tool_delegate_unreachable(array $ctx, array $in): array { throw new RuntimeException('La delegación la gestiona el motor de agentes'); }

function agent_tool_create_podcast(array $ctx, array $in): array {
    require_once __DIR__.'/Podcast.php';
    $id = podcast_create($ctx['db'], $ctx['tenant'], agent_media_brand($ctx), (int)$ctx['user'], $in['topic'], $in['language'], (int)($in['minutes'] ?? 3), null, true, 'agent_run:'.$ctx['run'].':'.sha1(json_encode($in,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)));
    return ['result' => ['podcast_id' => $id, 'status' => 'queued', 'note' => 'El guion y la grabación se completan en segundo plano.']];
}

function agent_tool_create_presentation(array $ctx, array $in): array {
    require_once __DIR__.'/Presentation.php';
    if (!$ctx['brand']) throw new InvalidArgumentException('La presentación necesita una marca');
    $id = presentation_create($ctx['db'], $ctx['tenant'], (int)$ctx['brand'], (int)$ctx['user'], $in['topic'], $in['language'], max(4, (int)($in['slides'] ?? 8)), true, 'agent_run:'.$ctx['run'].':'.sha1(json_encode($in,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)));
    return ['result' => ['presentation_id' => $id, 'status' => 'queued', 'note' => 'La estructura y el diseño se completan en segundo plano (PDF y PowerPoint).']];
}

function agent_tool_viral_search(array $ctx,array $in):array {
 require_once __DIR__.'/ViralRadar.php';
 $results=viral_search($ctx['config'],$in['query'],$in['network']??'all');
 return ['result'=>['results'=>array_slice($results,0,10),'note'=>'Referencias indexadas, no métricas de viralidad. No se ha descargado ni analizado el vídeo.'],'untrusted'=>true];
}
function agent_tool_viral_project_status(array $ctx,array $in):array {
 require_once __DIR__.'/ViralProjects.php';
 $brand=agent_media_brand($ctx);$r=viral_project_get($ctx['db'],(int)$ctx['tenant'],(int)$in['project_id']);
 if(!$r||(int)$r['brand_id']!==$brand)throw new InvalidArgumentException('Proyecto no disponible en esta marca.');
 $plan=$r['status']==='ready'?json_decode($r['plan'],true,32,JSON_THROW_ON_ERROR):null;
 return ['result'=>['project_id'=>(int)$r['id'],'status'=>$r['status'],'stage'=>$r['stage'],'plan'=>$plan,'note'=>'Un guion listo no acredita vídeo generado.'],'untrusted'=>true];
}

function agent_agency_guard(array $ctx):void{
 require_once __DIR__.'/AgencyRoles.php';
 require_once __DIR__.'/AgentBuilder.php';
 if(!agency_internal_key((string)$ctx['agent']['agent_key'])||!agency_operator($ctx['db'],(int)$ctx['tenant'],(int)$ctx['user'])||!empty($ctx['brand']))throw new InvalidArgumentException('Acceso interno no autorizado.');
 agency_internal_config_guard($ctx['db'],(int)$ctx['tenant'],$ctx['version']);
 $models=array_column(agent_available_models($ctx['db'],(int)$ctx['tenant']),null,'id');
 foreach(array_merge([(int)$ctx['version']['model_id']],$ctx['version']['fallback_model_ids']) as $id)if(($models[$id]['provider']??null)!=='ollama'||($models[$id]['cost_class']??null)!=='self_hosted')throw new InvalidArgumentException('Datos internos requieren modelos Ollama locales.');
}
function agent_tool_agency_overview(array $ctx,array $in):array{
 agent_agency_guard($ctx);require_once __DIR__.'/AdminOverview.php';
 $snapshot=(new AdminOverview($ctx['db']))->snapshot();
 return ['result'=>['observed_at'=>gmdate('c'),'snapshot'=>$snapshot,'actions'=>AdminOverview::actions($snapshot),'note'=>'Datos agregados registrados; no constituyen contabilidad completa ni conciliación certificada.'],'untrusted'=>true];
}
function agent_tool_agency_team(array $ctx,array $in):array{
 agent_agency_guard($ctx);
 $q=$ctx['db']->prepare("SELECT a.agent_key,a.name,a.specialty,(SELECT COUNT(*) FROM agent_runs r WHERE r.tenant_id=a.tenant_id AND r.agent_id=a.id AND r.status IN ('queued','running','waiting_children','waiting_approval')) active_runs FROM agents a WHERE a.tenant_id=? AND a.status='active' AND a.agent_key LIKE 'internal-%' ORDER BY a.name LIMIT 100");$q->execute([$ctx['tenant']]);
 return ['result'=>['team'=>$q->fetchAll(PDO::FETCH_ASSOC)],'untrusted'=>true];
}

function agent_tool_social_discovery(array $ctx,array $in):array {
 require_once __DIR__.'/SocialCuration.php';
 $hits=curation_discover($ctx['config'],$in['query'],$in['network'],$in['format']??'all',$in['profile']??'');
 return ['result'=>['references'=>array_slice($hits,0,10),'note'=>'Referencias indexadas no verificadas. No se ha inspeccionado el contenido original ni verificado su licencia. Úsalas para hipótesis editoriales originales o revisión humana de republicación.'],'untrusted'=>true];
}
