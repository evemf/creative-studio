<?php
/** Brand semantic profile editor. Expects $b, $profile, $csrf, $canManage, $selected from brand.php. */
declare(strict_types=1);
require_once __DIR__.'/../../src/BrandSemantics.php';
$semDraft=$saveError&&isset($_POST['semantic_profile'])&&(int)($_POST['brand']??0)===$selected?$_POST:[];
$sem=brand_semantic($profile);
$fieldsSpec=brand_semantic_fields();
$fieldValue=static function(string $f) use($sem,$semDraft):string{
 if(array_key_exists($f,$semDraft)&&is_string($semDraft[$f]))return $semDraft[$f];
 $v=$sem[$f]??'';
 if(is_array($v))return implode($f==='approved_messages'?"\n":', ',$v);
 return (string)$v;
};
$groups=[
 'Lo esencial para generar contenido'=>['keywords_primary','topics_priority','products','services','audiences','tone','content_types','topics_avoid'],
 'Tu negocio (opcional)'=>['sector','niche','brand_story','product_details'],
 'Clientes y necesidades'=>['customer_needs','customer_questions','customer_objections','market_position'],
 'Información comercial verificable'=>['commercial_conditions','contact_channels','seasonal_context','factual_limits'],
 'Especialización (opcional)'=>['industry','subniches','specialties','competencies'],
 'Palabras clave adicionales (opcional)'=>['keywords_secondary','keywords_related','knowledge_areas'],
 'Objetivos (opcional)'=>['objectives_business','objectives_communication','value_proposition','differentiators','location','reach'],
 'Voz y lenguaje'=>['values','personality','languages','language_notes','approved_messages','avoid_words','emoji_style'],
 'Preferencias audiovisuales (opcional)'=>['media_preference','music_style','network_strategy','voice_direction','accessibility_preferences'],
 'Dirección creativa'=>['photo_style','video_style','editorial_style','visual_references','creative_preferences','creative_restrictions','editorial_examples'],
];
$extra=['keywords_primary'=>['list',24,'Palabras clave principales'],'topics_avoid'=>['list',24,'Temáticas que deben evitarse']];
$hints=['topics_priority'=>'Qué quieres que aparezca realmente en tus publicaciones: productos, temas, escenas o mensajes concretos. Una idea por línea.','commercial_conditions'=>'Indica moneda, condiciones y fechas de vigencia. No incluyas datos de pago ni información confidencial.','product_details'=>'Describe únicamente características y beneficios que puedas acreditar.','factual_limits'=>'Indica afirmaciones que requieren evidencia o que nunca deben publicarse.','voice_direction'=>'Describe el acento, ritmo y expresividad deseados. No autoriza clonar una voz.','customer_questions'=>'Una pregunta real por línea, sin datos personales.','network_strategy'=>'Describe diferencias de audiencia y objetivos entre tus redes.','accessibility_preferences'=>'Ej.: subtítulos, contraste, lenguaje claro, evitar destellos.','keywords_primary'=>'Separadas por comas. Intervienen en estrategias, textos, imágenes, búsquedas en la biblioteca y planificación.','topics_avoid'=>'Límite estricto: las propuestas que los mencionen se descartan.','products'=>'Solo productos reales. La IA no añadirá otros.','services'=>'Solo servicios reales. La IA no añadirá otros.','approved_messages'=>'Un mensaje por línea. Se reproducen literalmente cuando se utilizan.','languages'=>'Códigos de dos letras: ca, es, en…','photo_style'=>'Ejemplo: luz natural lateral, plano medio, fondos neutros, grano fino.','reach'=>''];
$completeness=brand_semantic_completeness($sem);
$suggestions=array_values(array_filter((array)($profile['semantic_suggestions']??[]),'is_array'));
?><section id="semantic" class="brand-section"><header class="brand-section-head"><div><h3>Qué debe saber la IA de tu negocio</h3><p>Empieza por el primer apartado. Todos los demás son opcionales: puedes completarlos más adelante o pedir sugerencias a la IA. El estudio utilizará tus datos para elegir temas, formatos, textos, imágenes y vídeos. Tus propuestas guardadas no se modificarán al actualizar esta ficha.</p></div><p class="brand-semantic-meter" aria-label="Campos principales completados"><strong><?=$completeness['filled']?>/<?=$completeness['total']?></strong> campos principales</p></header>
<?php $inference=$profile['inference']['status']??'';if($inference==='queued'):?><p role="status">El estudio está preparando sugerencias de identidad y estrategia. Actualiza esta página para consultarlas.</p><?php elseif($inference==='unavailable'):?><p role="status">No se pudo completar la inferencia con los motores gratuitos disponibles. Puedes rellenar la ficha o volver a solicitar sugerencias.</p><?php elseif($inference==='stale'):?><p role="status">La ficha cambió durante la generación. Solicita nuevas sugerencias si las necesitas.</p><?php endif;?>
<?php if($suggestions):?><form method="post" class="brand-semantic-suggestions"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="brand" value="<?=$selected?>"><input type="hidden" name="semantic_review" value="1">
<fieldset><legend>Sugerencias pendientes de tu revisión</legend><p class="muted">A partir de tu descripción y datos declarados. Puedes editar cada sugerencia antes de aceptarla. No se aplica nada automáticamente.</p>
<?php foreach($suggestions as $i=>$s):?><div class="brand-semantic-suggestion"><span><small><?=h($fieldsSpec[$s['field']][2]??(['palette'=>'Paleta de colores','slogan'=>'Eslogan','keywords_primary'=>'Palabras clave principales'][$s['field']]??$s['field']))?></small><?php if($canManage&&$s['field']!=='content_types'):?><input name="suggestion_value[<?=$i?>]" maxlength="400" aria-label="Editar sugerencia" value="<?=h((string)$s['value'])?>"><?php else:?><strong><?=h($s['field']==='content_types'?(brand_content_types()[$s['value']]??$s['value']):(string)$s['value'])?></strong><?php endif;?></span><?php if($canManage):?><label><input type="radio" name="decision[<?=$i?>]" value="accept"> Aceptar</label><label><input type="radio" name="decision[<?=$i?>]" value="reject"> Descartar</label><?php endif;?></div><?php endforeach;?>
<?php if($canManage):?><div class="brand-save-actions"><button>Aplicar decisiones</button></div><?php endif;?></fieldset></form><?php endif;?>
<form method="post" class="brand-semantic" data-brand-edit><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="brand" value="<?=$selected?>"><input type="hidden" name="semantic_profile" value="1">
<?php $first=true;foreach($groups as $legend=>$fields):?><details class="brand-semantic-group" <?=$first?'open':''?>><summary><?=h($legend)?></summary><div class="brand-semantic-fields">
<?php foreach($fields as $f):$spec=$fieldsSpec[$f]??$extra[$f];$id='sem-'.$f;$value=$fieldValue($f);?>
<label for="<?=$id?>"><?=h($spec[2])?><?php if(($hints[$f]??'')!==''):?><small><?=h($hints[$f])?></small><?php endif;?>
<?php if($f==='content_types'):?><input type="hidden" name="content_types[]" value=""><?php $types=$semDraft?array_filter((array)($semDraft['content_types']??[])):($sem['content_types']??[]);foreach(brand_content_types() as $key=>$label):?><span class="brand-check"><input type="checkbox" aria-label="<?=h($label)?>" name="content_types[]" value="<?=h($key)?>" <?=in_array($key,$types,true)?'checked':''?> <?=$canManage?'':'disabled'?>> <?=h($label)?></span><?php endforeach;?><small>Si no seleccionas ninguno, el estudio puede combinar todos los tipos pertinentes. Las promociones requieren información comercial real.</small>
<?php elseif($spec[0]==='enum'):?><select id="<?=$id?>" name="<?=$f?>" <?=$canManage?'':'disabled'?>><?php foreach($spec[1] as $opt):?><option value="<?=h($opt)?>" <?=$value===$opt?'selected':''?>><?=h(['' =>'Sin indicar','local'=>'Local','regional'=>'Regional','national'=>'Nacional','international'=>'Internacional','none'=>'Sin emojis','moderate'=>'Moderado','expressive'=>'Expresivo','photo'=>'Fotografías','video'=>'Vídeos','illustration'=>'Ilustraciones','mixed'=>'Combinado'][$opt])?></option><?php endforeach;?></select>
<?php elseif($spec[0]==='text'&&$spec[1]<=160):?><input id="<?=$id?>" name="<?=$f?>" maxlength="<?=$spec[1]?>" value="<?=h($value)?>" <?=$canManage?'':'readonly'?>>
<?php else:?><textarea id="<?=$id?>" name="<?=$f?>" rows="<?=$f==='approved_messages'||$spec[0]==='text'?4:2?>" <?= $spec[0]==='text'?'maxlength="'.(int)$spec[1].'"':'' ?> <?=$canManage?'':'readonly'?>><?=h($value)?></textarea><?php endif;?></label>
<?php endforeach;?></div></details><?php $first=false;endforeach;?>
<?php if($canManage):?><div class="brand-save-actions"><button>Guardar perfil de marca</button><button name="semantic_suggest" value="1" class="secondary">Guardar y pedir sugerencias</button></div><?php endif;?></form>
</section>
