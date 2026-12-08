<?php
declare(strict_types=1);
require_once __DIR__.'/AgencyDoctrine.php';
require_once __DIR__.'/AgencyTeam.php';
require_once __DIR__.'/Practice.php';
/** Versioned, curated operational knowledge; no claim of neural training. */
function academy_curriculum(): array {return [
'strategy'=>['Segmentación y experimentación'=>'Define segmento, problema, propuesta, hipótesis, KPI con denominador y ventana temporal. Separa alcance de conversión; compara variantes con una sola variable.','Planificación'=>'Asigna objetivo y formato a cada pieza; comprueba capacidad y dependencias.'],
'research'=>['Evidencia'=>'Registra URL, fecha, afirmación respaldada y limitaciones. Contrasta fuentes independientes; distingue fuente primaria de opinión.'],
'script'=>['Narrativa'=>'Gancho concreto, tensión, resolución y CTA. Cada escena debe aportar información nueva.','Continuidad'=>'Especifica plano, eje, luz, movimiento, referencia de personaje y duración. Ajusta palabras a tiempo de locución.'],
'copy'=>['Redacción'=>'Prioriza claridad, beneficio demostrable y voz de marca. Elimina clichés, urgencia ficticia y promesas sin evidencia.','Experimentación'=>'Crea variantes con hipótesis explícita; conserva hechos y adapta longitud al canal.'],
'creative'=>['Identidad'=>'Extrae invariantes de marca: logotipo, paleta, tipografía, tono y restricciones. No redibujes el logotipo sin permiso.','Concepto'=>'Explora metáfora visual, síntesis geométrica y contraste semántico. Dos conceptos deben diferir en idea, no solo color.','Tipografía'=>'Establece jerarquía, retícula, alineación, interlineado y contraste. Reduce texto antes de reducir tamaño.','Dirección de arte'=>'Define encuadre, iluminación, textura, espacio negativo y referencias autorizadas. Mantén identidad de personajes entre escenas.','Producción'=>'Separa fondo, imagen, texto y marca en capas; adapta composición a cada formato. Comprueba zonas seguras y legibilidad al tamaño móvil.','Crítica'=>'Contrasta concepto con objetivo, originalidad, marca y accesibilidad. No declares revisión visual si no has recibido el render.'],
'media'=>['Montaje'=>'Define ritmo por escena, continuidad de eje, cortes motivados, mezcla y subtítulos. Comprueba duración y formato del archivo final.'],
'voice'=>['Locución'=>'Verifica consentimiento, idioma, pronunciación y ritmo. Evita saturación y música que enmascare la voz.'],
'quality'=>['Aceptación'=>'Separa errores bloqueantes de recomendaciones. Identifica evidencia y responsable; no apruebes archivos inexistentes.'],
'publisher'=>['Publicación'=>'Verifica permisos, formato, horario, aprobación y respuesta oficial; evita reenvíos inciertos.'],
'analytics'=>['Medición'=>'Registra denominador, periodo y fuente. No conviertas ausencia de datos en cero ni correlación en causalidad.'],
'social'=>['Escucha'=>'Usa información pública o autorizada; distingue tendencia de anécdota y no infieras espectadores privados.']];}
function academy_instruction(string $role): string { $lessons=(academy_curriculum()[$role]??[])+(agency_doctrine()[$role]??[]); $out=[];foreach($lessons as $name=>$rule)$out[]=$rule;return agency_stage_instruction($role)."\n".implode("\n",$out)."\n".practice_instruction($role); }
function academy_check(string $role,array $output): array {
 $checks=[]; $add=function(string $id,bool $ok,string $detail)use(&$checks){$checks[]=['id'=>$id,'pass'=>$ok,'detail'=>$detail];};
 if($role==='script'){ $scenes=$output['scenes']??[];$valid=is_array($scenes)&&count($scenes)>0;$duration=0;foreach(is_array($scenes)?$scenes:[] as $s){if(!is_array($s)||!is_numeric($s['duration_seconds']??null)||$s['duration_seconds']<1||$s['duration_seconds']>30){$valid=false;continue;}$duration+=(float)$s['duration_seconds'];}$add('scene_duration',$valid&&$duration<=180,'Escenas de 1–30 s; total máximo 180 s.'); }
 if($role==='creative'){foreach(['palette','typography','composition'] as $key){$v=$output[$key]??null;$add($key,(is_string($v)&&trim($v)!=='')||(is_array($v)&&count($v)>0),'Campo de dirección artística presente: '.$key);}}
 if($role==='copy'){foreach(['headline','caption','cta'] as $key)$add($key,is_string($output[$key]??null)&&trim($output[$key])!=='','Texto requerido: '.$key);}
 return $checks;
}
