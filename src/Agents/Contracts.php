<?php
declare(strict_types=1);
function agent_contracts():array{return [
'strategy'=>['inputs'=>'Marca, objetivos, historial','output'=>'Campaña y calendario','tool'=>'LLM','next'=>'research'],
'research'=>['inputs'=>'Campaña y fuentes aportadas','output'=>'Evidencias con procedencia','tool'=>'Fuentes manuales','next'=>'script'],
'script'=>['inputs'=>'Brief y evidencias','output'=>'Escenas y narración','tool'=>'LLM','next'=>'copy'],
'copy'=>['inputs'=>'Guion y tono','output'=>'Textos y CTA','tool'=>'LLM','next'=>'creative'],
'creative'=>['inputs'=>'Marca, guion y textos','output'=>'Dirección artística','tool'=>'LLM','next'=>'media'],
'media'=>['inputs'=>'Recursos y dirección artística','output'=>'Plan de montaje editable','tool'=>'Editor navegador','next'=>'quality'],
'quality'=>['inputs'=>'Resultados anteriores','output'=>'Validación y revisión humana','tool'=>'Reglas','next'=>'review'],
'publisher'=>['inputs'=>'Publicación aprobada y fecha UTC','output'=>'Identificador remoto o incidencia','tool'=>'Facebook API','next'=>'analytics'],
'analytics'=>['inputs'=>'Métricas aportadas','output'=>'Indicadores','tool'=>'Cálculo local','next'=>'strategy']];}
