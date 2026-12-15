<?php
declare(strict_types=1);
/** Explicit source intent; never substitute a fresh generation for a requested transformation. */
function production_material_request(string $mode,?int $source,?string $mime,string $instruction='',bool $consent=false):array {
 if(!in_array($mode,['auto','reuse','edit','reference','original','brand_scene'],true))throw new InvalidArgumentException('Modalidad de recurso no válida');
 $instruction=trim($instruction);
 if($mode==='original'&&$source)throw new InvalidArgumentException('Para generar desde cero, no selecciones un recurso de partida.');
 if(in_array($mode,['reuse','edit','reference'],true)&&!$source)throw new InvalidArgumentException('Selecciona el recurso que quieres utilizar.');
 if(in_array($mode,['edit','reference','brand_scene'],true)){
  if(($mode!=='brand_scene'||$source)&&!in_array($mime,['image/png','image/jpeg'],true))throw new InvalidArgumentException('La transformación neuronal necesita una imagen JPEG o PNG. Para un vídeo, utiliza el editor de vídeo.');
  if(!$consent)throw new InvalidArgumentException('Confirma los derechos y autorización para transformar la imagen con IA.');
  if(!preg_match('//u',$instruction)||mb_strlen($instruction)<3||mb_strlen($instruction)>1000)throw new InvalidArgumentException('Describe el cambio o nueva escena (3–1000 caracteres).');
 }
 return ['mode'=>$mode,'instruction'=>in_array($mode,['edit','reference','brand_scene'],true)?$instruction:'','consent'=>in_array($mode,['edit','reference','brand_scene'],true)&&$consent];
}
function production_material_image_request(array $material,int $source,int $w,int $h,string $idem):array {
 $mode=$material['mode']??'auto';if(!in_array($mode,['edit','reference'],true)||empty($material['consent'])||$source<=0)throw new InvalidArgumentException('Transformación no autorizada.');
 $prompt=($material['instruction']??'').'. Preserve the actual referenced subject, recognizable product geometry, distinctive materials and brand identity unless the requested edit explicitly changes them. Natural light, coherent perspective, realistic details; no invented logos or text, no unnecessary alteration of the reference. Keep original untouched.';
 return ['operation'=>$mode,'prompt'=>mb_substr($prompt,0,2000),'width'=>$w,'height'=>$h,'profile'=>'quality','idem'=>$idem]+($mode==='edit'?['source'=>$source]:['references'=>[$source]]);
}

/** A conservative suggestion: only tangible, printable objects explicitly present in art direction. */
function production_brand_scene_surface(string $direction):?string {
 $surfaces=['cup'=>['coffee cup','espresso cup','ceramic mug','coffee mug','taza','tassa','mug'],'packaging'=>['product packaging','cardboard box','paper bag','envase','embalaje','packaging'],'apparel'=>['t-shirt','t shirt','canvas tote','camiseta','samarreta','tote bag'],'sign'=>['shop sign','storefront sign','rótulo','retol','cartel de tienda']];
 foreach($surfaces as $surface=>$terms)foreach($terms as $term)if(preg_match('/(?<![\p{L}\p{N}])'.preg_quote($term,'/').'(?![\p{L}\p{N}])/iu',$direction))return $surface;
 return null;
}
function production_brand_scene_request(array $material,int $logo,int $source,int $w,int $h,string $idem):array {
 if(($material['mode']??'')!=='brand_scene'||empty($material['consent'])||$logo<=0||$source===$logo)throw new InvalidArgumentException('Selecciona el logotipo original y autoriza el uso en la escena.');
 $description=mb_substr(trim((string)($material['instruction']??'')),0,1200);
 $prompt='Create a photorealistic commercial scene with the supplied original brand logo as a physical design on the object, not as a watermark. The first reference is the exact logo artwork. '.($source?'The second reference is the existing scene or product: preserve its identity, composition and geometry unless a change is requested. ':'').'Integrate the exact mark as realistic print, embroidery or signage on the appropriate surface: follow its perspective, curvature, material, highlights, occlusions and lighting. Keep lettering, proportions and colors as faithful as possible. Never invent or duplicate marks. No unrelated text. Scene: '.$description;
 return ['operation'=>'reference','references'=>$source?[$logo,$source]:[$logo],'prompt'=>mb_substr($prompt,0,2000),'width'=>$w,'height'=>$h,'profile'=>'quality','idem'=>$idem,'slot'=>'brand-scene'];
}
