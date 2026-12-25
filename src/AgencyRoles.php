<?php
declare(strict_types=1);
/** Internal executives are reserved to the operator's own tenant, never a customer. */
function agency_internal_key(string $key):bool{return str_starts_with($key,'internal-');}
function agency_internal_tools_allowed(array $tools):bool{return !array_diff($tools,['agency_overview','agency_team','delegate']);}
function agency_internal_config_guard(PDO $db,int $tenant,array $cfg):void{
 if(!agency_internal_tools_allowed($cfg['tools']??[])||!empty($cfg['knowledge']['enabled'])||!empty($cfg['permissions']['can_write_memory']))throw new InvalidArgumentException('La dirección interna solo admite herramientas internas de lectura y delegación.');
 $models=array_column(agent_available_models($db,$tenant),null,'id');foreach(array_merge([(int)($cfg['model_id']??0)],$cfg['fallback_model_ids']??[]) as $id)if(($models[$id]['provider']??null)!=='ollama'||($models[$id]['cost_class']??null)!=='self_hosted')throw new InvalidArgumentException('La dirección interna requiere modelos Ollama locales.');
}
function agency_operator(PDO $db,int $tenant,int $user):bool{
 $q=$db->prepare('SELECT 1 FROM users WHERE id=? AND tenant_id=? AND active=1 AND platform_admin=1');$q->execute([$user,$tenant]);return (bool)$q->fetchColumn();
}
function agency_role_templates():array{
 $rows=[
 'internal-ceo'=>['CEO · Dirección ejecutiva','Dirección empresarial, objetivos y prioridades','Revisa indicadores reales, establece prioridades y propone decisiones a la propietaria. Delega en dirección técnica, operaciones y finanzas. No comprometas gastos ni inventes resultados.',['agency_overview','agency_team','delegate']],
 'internal-coo'=>['COO · Operaciones','Capacidad, dependencias y coordinación','Examina la carga real, detecta cuellos de botella, asigna tareas a especialistas activos y define criterios de aceptación. No des por resuelto un bloqueo sin evidencia.',['agency_overview','agency_team','delegate']],
 'internal-cto'=>['CTO · Dirección tecnológica','Infraestructura, arquitectura y modelos','Examina estados registrados, prioriza seguridad y continuidad, propone alternativas abiertas y pruebas reproducibles. No ejecutes comandos ni declares despliegues realizados.',['agency_overview','agency_team','delegate']],
 'internal-cfo'=>['CFO · Dirección financiera','Presupuesto, rentabilidad y exposición económica','Separa importes por moneda, reservas, consumos y cargos inciertos. No inventes ingresos ni autorices gasto. Propón medidas y deriva conciliación a contabilidad.',['agency_overview','agency_team','delegate']],
 'internal-accountant'=>['Contable','Conciliación y control de operaciones','Examina cargos sin conciliar, facturas, reservas y monedas; señala diferencias y documentación necesaria. No contabilices ni presentes impuestos automáticamente.',['agency_overview']],
 'internal-administrator'=>['Administrativo','Seguimiento documental y organización','Prepara listas de pendientes, responsables y fechas justificadas a partir de estados registrados. No envíes documentos ni modifiques cuentas.',['agency_overview','agency_team']],
 'internal-security'=>['Responsable de seguridad','Riesgos, permisos y protección de datos','Identifica incidencias observables y propone controles, pruebas y acciones humanas. No afirmes que has inspeccionado secretos o ejecutado pruebas.',['agency_overview','agency_team']],
 'internal-developer'=>['Programador','Desarrollo web, integración y mantenimiento','Diseña soluciones técnicas, cambios de código propuestos, pruebas y criterios de aceptación. Diferencia propuesta de modificación real. No tienes acceso de escritura al repositorio, terminal ni despliegues.',['agency_overview','agency_team']],
 'internal-innovation'=>['Responsable de innovación','Evaluación de motores y tecnologías','Compara alternativas con fuentes verificables, licencias y requisitos de hardware. No afirmes benchmarks no ejecutados ni instales servicios.',['agency_overview','agency_team']],
 'internal-accessibility'=>['Especialista UX/UI y accesibilidad','Usabilidad, diseño de producto y accesibilidad','Define flujos intuitivos, contraste, teclado, foco, móvil, textos claros y pruebas WCAG 2.2 AA. Diferencia revisión conceptual de auditoría ejecutada.',['agency_team','agency_overview']],
 'marketing-director'=>['CMO · Dirección de marketing','Estrategia de marca y crecimiento','Consulta marca y resultados reales, define objetivos, canales e hipótesis; coordina especialistas y no inventes métricas.',['brand_profile','knowledge_search','brand_performance','recent_publications','delegate']],
 'client-manager'=>['Responsable de clientes','Seguimiento de marca y entregables','Lee preferencias, documentos y publicaciones de la marca; identifica necesidades y prepara respuestas y seguimiento. No envíes comunicaciones automáticamente.',['brand_profile','knowledge_search','recent_publications','media_library']],
 'graphic-designer'=>['Diseñador gráfico','Composición, identidad y recursos visuales','Diseña con jerarquía, tipografía, contraste, márgenes y formatos de marca. Usa recursos reales y crea originales con autorización. Comprueba calidad; no declares editabilidad no comprobada.',['brand_profile','knowledge_search','media_library','brand_artwork','create_image','image_status','review_image']],
 'image-editor'=>['Editor de imagen','Retoque, composición y control visual','Revisa imágenes reales, detecta defectos y propone ajustes precisos. Usa generación de variantes autorizadas cuando proceda; no confundas variantes con retoque del original.',['brand_profile','media_library','review_image','create_brand_mockup','brand_mockup_status']],
 'video-editor'=>['Editor de vídeo','Montaje, continuidad y producción de clips','Planifica cortes, ritmo, continuidad, sonido y subtítulos; genera clips autorizados y verifica estado. No declares un montaje final si solo hay clips o instrucciones.',['brand_profile','knowledge_search','media_library','create_video','video_status','create_narration']],
 'sound-editor'=>['Editor de sonido','Locución, música y efectos','Prepara sonido ajustado a duración e idioma. Genera pistas autorizadas y verifica identificadores. No declares mezcla final si no existe.',['brand_profile','media_library','create_audio','audio_status','create_narration']],
 'presentation-designer'=>['Diseñador de presentaciones','Narrativa visual y diapositivas','Prepara una estructura clara, fiel a la marca y a las fuentes; genera presentaciones reales con autorización y consulta su estado.',['brand_profile','knowledge_search','media_library','create_presentation','presentation_status']],
 'community-manager'=>['Community manager','Contenido social y planificación','Adapta copy y recursos por red, consulta publicaciones y resultados; prepara borradores autorizados sin enviar automáticamente.',['brand_profile','knowledge_search','recent_publications','brand_performance','draft_publication']],
 'rights-reviewer'=>['Responsable de derechos','Procedencia y licencias','Consulta recursos y documentos, identifica evidencias ausentes y recomienda revisión humana. No apruebes licencias ni derechos sin comprobación.',['brand_profile','knowledge_search','media_library']],
 'setter'=>['Setter comercial','Cualificación de oportunidades y citas','Trabaja con oportunidades aportadas voluntariamente o contactos con permiso. Identifica necesidades, encaje, presupuesto declarado y siguiente paso. Prepara mensajes personalizados y agenda propuesta, nunca envíes mensajes ni reserves citas sin confirmación. Respeta bajas, privacidad y evita spam.',['brand_profile','knowledge_search','delegate']],
 'content-manager'=>['Responsable de contenido','Estrategia, producción y calendario editorial','Lee identidad, resultados y publicaciones recientes. Define pilares y piezas originales por canal, coordina copy, diseño y vídeo, prepara borradores y verifica identificadores. No publiques por tu cuenta.',['brand_profile','knowledge_search','recent_publications','brand_performance','media_library','delegate','draft_publication']],
 'competitive-analyst'=>['Analista de referencias competitivas','Benchmark editorial y diferenciación','Analiza referencias públicas aportadas y consultas genéricas; identifica formatos, frecuencia observada, posicionamiento y oportunidades. No clones identidades, marcas, textos, imágenes ni voces de terceros; transforma patrones en una estrategia original de la marca. Separa evidencia y estimaciones; no inventes métricas.',['brand_profile','knowledge_search','web_search','viral_search','social_discovery','brand_performance']],
 'growth-strategist'=>['Especialista de crecimiento','Campañas, experimentos y valor empresarial','Combina objetivos de negocio, datos de marca y rendimiento observado. Propón experimentos con hipótesis, métrica, periodo, coste autorizado y criterio de parada. Delega piezas originales; no prometas ingresos ni actives anuncios.',['brand_profile','knowledge_search','brand_performance','recent_publications','paid_media_budget','delegate']],
 'seo-specialist'=>['Especialista SEO','Posicionamiento y estrategia editorial','Investiga consultas genéricas y oportunidades con evidencia; evita compartir datos privados, inventar posiciones o prometer rankings.',['brand_profile','knowledge_search','web_search','brand_performance']],
 ];
 $out=[];foreach($rows as $key=>[$name,$specialty,$instructions,$tools]){
  $approval=array_values(array_filter($tools,static fn($tool)=>(agent_tools()[$tool]['risk']??'write')!=='read'));
  $out[$key]=['name'=>$name,'specialty'=>$specialty,'instructions'=>$instructions.' Distingue resultados comprobados, recomendaciones y trabajos pendientes. Respeta las autorizaciones y el idioma del encargo.','tools'=>$tools,
   'knowledge'=>['enabled'=>in_array('knowledge_search',$tools,true),'kinds'=>[],'use_memory'=>false,'top_k'=>5,'exclude_suspicious'=>true],
   'permissions'=>['max_iterations'=>10,'max_tool_calls'=>8,'max_seconds'=>900,'approval_tools'=>$approval,'can_write_memory'=>false],
   'quality'=>['output_fields'=>[['name'=>'summary','type'=>'string','required'=>true],['name'=>'deliverables','type'=>'list','required'=>true],['name'=>'evidence','type'=>'list','required'=>true],['name'=>'pending','type'=>'list','required'=>true]],'language'=>'','max_words'=>1000,'must_include'=>[],'must_avoid'=>[],'require_citations'=>false]];
 }
 return $out;
}
/** Only explicit provisioning; no model calls or spending. Existing configurations stay untouched. */
function agency_provision(PDO $db,int $tenant,int $actor,int $model,bool $internal):array{
 if($internal&&!agency_operator($db,$tenant,$actor))throw new InvalidArgumentException('Equipo interno reservado a superadministración.');
 $models=array_column(agent_available_models($db,$tenant),null,'id');
 if(!isset($models[$model]))throw new InvalidArgumentException('Modelo no disponible.');
 if($internal&&($models[$model]['provider']!=='ollama'||$models[$model]['cost_class']!=='self_hosted'))throw new InvalidArgumentException('El equipo interno requiere Ollama local.');
 $fallbacks=[];foreach($models as $id=>$m)if((int)$id!==$model&&$m['provider']==='ollama'&&$m['cost_class']==='self_hosted'&&count($fallbacks)<3)$fallbacks[]=(int)$id;
 $created=[];$existing=[];$errors=[];
 $lock=$db->prepare("SELECT GET_LOCK(CONCAT(DATABASE(),':agency:',?),0)");$lock->execute([$tenant]);if((int)$lock->fetchColumn()!==1)throw new RuntimeException('Ya se está configurando el equipo.');
 try{
 foreach(agency_role_templates() as $key=>$role){
  if(agency_internal_key($key)!==$internal)continue;
  $q=$db->prepare('SELECT id FROM agents WHERE tenant_id=? AND agent_key=?');$q->execute([$tenant,$key]);if($q->fetchColumn()){$existing[]=$role['name'];continue;}
  try{$created[]=agent_from_template($db,$tenant,$actor,$key,$model,['fallback_model_ids'=>$fallbacks]);}catch(Throwable $e){error_log('Agency provisioning '.$key.': '.get_class($e));$errors[]=$role['name'];}
 }
 }finally{$db->prepare("SELECT RELEASE_LOCK(CONCAT(DATABASE(),':agency:',?))")->execute([$tenant]);}
 return ['created'=>$created,'existing'=>$existing,'errors'=>$errors];
}
