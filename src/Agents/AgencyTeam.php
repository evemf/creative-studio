<?php
declare(strict_types=1);
/** Organizational roles are separate from persisted execution stage IDs. */
function agency_team(): array {return [
'ceo'=>['CEO y orquestador',[], 'Define objetivo, alcance, responsables, dependencias, capacidad y presupuesto; escala decisiones irreversibles.','Plan de trabajo y criterios de aceptación'],
'marketing'=>['Estratega de marketing',['strategy'],'Contrasta segmentos, posicionamiento y comportamiento; formula hipótesis medibles sin promesas falsas.','Estrategia y calendario'],
'art'=>['Director creativo',[],'Explora conceptos distintos, selecciona por adecuación al objetivo y define un sistema visual original.','Dirección de arte'],
'design'=>['Diseñador gráfico',['creative'],'Construye retículas, capas editables, jerarquía, contraste y variantes; revisa el render antes de aprobar.','Composición editable y exportación'],
'writing'=>['Copywriter y guionista',['copy','script'],'Escribe con voz de marca, evidencia, tensión narrativa y duración realista; adapta idioma y canal.','Guion y textos'],
'production'=>['Productor audiovisual',['media','voice'],'Coordina planos, continuidad, iluminación, ritmo, locución, música y mezcla; verifica archivo final y derechos.','Vídeo y audio verificables'],
'community'=>['Social Media Manager',['publisher'],'Adapta formatos y horarios, solicita aprobación y confirma publicación mediante respuesta oficial.','Publicación confirmada'],
'engineering'=>['Ingeniero tecnológico',[],'Evalúa licencias, seguridad, calidad, coste y compatibilidad; prueba versiones aisladas antes de activar.','Informe técnico y pruebas'],
'growth'=>['Analista y Growth Manager',['analytics','research','social'],'Contrasta fuentes, denominadores y periodos; distingue causalidad de correlación; prioriza experimentos.','Evidencias y análisis'],
'operations'=>['Director de operaciones y calidad',['quality'],'Controla presupuesto, tiempos, defectos y retrabajo; asigna correcciones y exige evidencia antes de aprobar.','Informe de aceptación']];}
function agency_stage_instruction(string $stage): string { $rules=[];foreach(agency_team() as $id=>$p)if(in_array($stage,$p[1],true))$rules[]=$p[2];if($stage==='creative')$rules[]=agency_team()['art'][2];return implode("\n",$rules)."\nRespeta el idioma solicitado. Para catalán, utiliza catalán natural y normativo, conserva nombres propios y adapta la pronunciación al dialecto solicitado; no declares síntesis vocal ni revisión auditiva sin evidencia. No inventes ejecución, métricas ni costes. Identifica dependencias y entregables pendientes.";}
