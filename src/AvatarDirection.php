<?php
declare(strict_types=1);
function avatar_direction_styles():array{return [
 'photo'=>['label'=>'Fotografía realista','prompt'=>'Photorealistic commercial photograph with natural anatomy and lighting.'],
 'cinema'=>['label'=>'Retrato cinematográfico','prompt'=>'Cinematic portrait, carefully controlled lighting, realistic skin texture and anatomy.'],
 'illustration'=>['label'=>'Ilustración editorial','prompt'=>'Sophisticated editorial character illustration with recognizable facial identity.'],
 'animation'=>['label'=>'Personaje 3D de animación','prompt'=>'High quality stylized 3D animated character, retaining recognizable identity through facial proportions.'],
 'fantasy'=>['label'=>'Transformación fantástica','prompt'=>'Fantasy character transformation as described by the user; preserve recognizable personal cues where compatible with the requested transformation.'],
 'custom'=>['label'=>'Estilo libre','prompt'=>'Follow the requested art direction and preserve the recognizable identity where compatible with it.']
];}
function avatar_direction_eyes():array{return ['blue'=>'Azul','green'=>'Verde','hazel'=>'Avellana','brown'=>'Marrón','gray'=>'Gris','amber'=>'Ámbar','violet'=>'Violeta'];}
function avatar_direction_hair():array{return ['blonde'=>'Rubio','brown'=>'Castaño','black'=>'Negro','red'=>'Pelirrojo','silver'=>'Plateado','pink'=>'Rosa','blue'=>'Azul','green'=>'Verde','purple'=>'Morado'];}
function avatar_direction_prompt(array $p,string $scene):string{
 $styles=avatar_direction_styles();$style=$p['direction']??'photo';
 if(!is_string($style)||!isset($styles[$style]))throw new InvalidArgumentException('Estilo no válido');
 if(!preg_match('//u',$scene)||mb_strlen($scene)<3||mb_strlen($scene)>1400)throw new InvalidArgumentException('Describe la escena.');
 $changes=[];foreach(['eyes'=>avatar_direction_eyes(),'hair_color'=>avatar_direction_hair(),'framing'=>['close'=>'close-up portrait','half'=>'waist-up portrait','full'=>'full body portrait']] as $key=>$allowed){
  $v=$p[$key]??'';if(!is_string($v)||($v!==''&&!isset($allowed[$v])))throw new InvalidArgumentException('Personalización no válida');if($v!=='')$changes[]=match($key){'eyes'=>'Eye color: '.$v,'hair_color'=>'Hair color: '.$v,default=>'Framing: '.$allowed[$v]};
 }
 $hair=$p['hair_style']??'';if(!is_string($hair)||mb_strlen($hair)>80||!preg_match('//u',$hair))throw new InvalidArgumentException('Peinado no válido');if(trim($hair)!=='')$changes[]='Hairstyle: '.trim($hair);
 $prompt=$styles[$style]['prompt'].' Preserve the same adult person from the references. Keep unchanged facial geometry, eye spacing, nose, jawline, age cues and hair attributes unless explicitly requested otherwise. Maintain natural anatomy, plausible hands, consistent proportions, no duplicate person, no artificial skin smoothing or unintended changes in identity. Requested changes: '.($changes?implode('; ',$changes):'none specified').'. Scene and custom direction: '.$scene;
 if(mb_strlen($prompt)>2000)throw new InvalidArgumentException('Reduce la descripción de la escena.');return $prompt;
}
function avatar_direction_seed(array $p):array{
 $seed=$p['seed']??'';if($seed==='')return [];
 $v=filter_var($seed,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>2147483646]]);
 if($v===false)throw new InvalidArgumentException('Semilla no válida');return ['seed'=>$v];
}
