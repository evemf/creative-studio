<?php
declare(strict_types=1);
/** Explicit source intent; never substitute a fresh generation for a requested transformation. */
function production_material_request(string $mode,?int $source,?string $mime,string $instruction='',bool $consent=false):array {
 if(!in_array($mode,['auto','reuse','edit','reference','original'],true))throw new InvalidArgumentException('Modalidad de recurso no válida');
 $instruction=trim($instruction);
 if($mode==='original'&&$source)throw new InvalidArgumentException('Para generar desde cero, no selecciones un recurso de partida.');
 if(in_array($mode,['reuse','edit','reference'],true)&&!$source)throw new InvalidArgumentException('Selecciona el recurso que quieres utilizar.');
 if(in_array($mode,['edit','reference'],true)){
  if(!in_array($mime,['image/png','image/jpeg'],true))throw new InvalidArgumentException('La transformación neuronal necesita una imagen JPEG o PNG. Para un vídeo, utiliza el editor de vídeo.');
  if(!$consent)throw new InvalidArgumentException('Confirma los derechos y autorización para transformar la imagen con IA.');
  if(!preg_match('//u',$instruction)||mb_strlen($instruction)<3||mb_strlen($instruction)>1000)throw new InvalidArgumentException('Describe el cambio o nueva escena (3–1000 caracteres).');
 }
 return ['mode'=>$mode,'instruction'=>in_array($mode,['edit','reference'],true)?$instruction:'','consent'=>in_array($mode,['edit','reference'],true)&&$consent];
}
function production_material_image_request(array $material,int $source,int $w,int $h,string $idem):array {
 $mode=$material['mode']??'auto';if(!in_array($mode,['edit','reference'],true)||empty($material['consent'])||$source<=0)throw new InvalidArgumentException('Transformación no autorizada.');
 $prompt=($material['instruction']??'').'. Preserve the actual referenced subject, recognizable product geometry, distinctive materials and brand identity unless the requested edit explicitly changes them. Natural light, coherent perspective, realistic details; no invented logos or text, no unnecessary alteration of the reference. Keep original untouched.';
 return ['operation'=>$mode,'prompt'=>mb_substr($prompt,0,2000),'width'=>$w,'height'=>$h,'profile'=>'quality','idem'=>$idem]+($mode==='edit'?['source'=>$source]:['references'=>[$source]]);
}
