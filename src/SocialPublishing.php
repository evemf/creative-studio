<?php
declare(strict_types=1);
function social_options(array $input): array {
 $out=[]; foreach(['location_id','collaborators','external_link','poll_question','poll_a','poll_b'] as $k){$v=trim((string)($input[$k]??''));if(strlen($v)>500)throw new InvalidArgumentException('Metadato demasiado largo');$out[$k]=$v;}
 if($out['location_id']!==''&&!preg_match('/^\d{1,30}$/D',$out['location_id']))throw new InvalidArgumentException('La ubicación requiere un ID numérico de Meta');
 if($out['external_link']!==''&&(!filter_var($out['external_link'],FILTER_VALIDATE_URL)||parse_url($out['external_link'],PHP_URL_SCHEME)!=='https'))throw new InvalidArgumentException('Introduce un enlace HTTPS válido');
 if($out['collaborators']!==''){ $names=array_map(fn($v)=>ltrim(trim($v),'@'),explode(',',$out['collaborators']));if(count($names)>3)throw new InvalidArgumentException('Máximo tres colaboradores');foreach($names as $n)if(!preg_match('/^[a-zA-Z0-9._]{1,30}$/D',$n))throw new InvalidArgumentException('Colaborador inválido');$out['collaborators']=implode(',',$names); }
 if(array_filter([$out['poll_question'],$out['poll_a'],$out['poll_b']])&&(!$out['poll_question']||!$out['poll_a']||!$out['poll_b']))throw new InvalidArgumentException('Completa pregunta y dos respuestas');
 return $out;
}
function social_saved(array $post):array {return social_options(json_decode($post['social_options']??'{}',true,512,JSON_THROW_ON_ERROR)??[]);}
function social_manual_reasons(array $post):array {
 $o=social_saved($post);$r=[];$ig=($post['platform']??'instagram')==='instagram';$story=($post['format']??'feed')==='story';
 if($story&&!$ig)$r[]='Este formato de story requiere publicación asistida en esta red';
 if($o['poll_question'])$r[]='Añadir encuesta en la red social';
 if($o['external_link']&&!social_native_link($post))$r[]='Añadir enlace en la red social';
 if($o['location_id']&&(!$ig||$story))$r[]='Añadir ubicación manualmente';
 if($o['collaborators']&&(!$ig||$story))$r[]='Añadir colaboradores manualmente';
 return $r;
}
function social_assert_auto(array $post):void {if($r=social_manual_reasons($post))throw new InvalidArgumentException('Publicación asistida necesaria: '.implode('; ',$r));}
function social_instagram_fields(array $post):array {social_assert_auto($post);$o=social_saved($post);$f=[];if($o['location_id'])$f['location_id']=$o['location_id'];if($o['collaborators'])$f['collaborators']=json_encode(explode(',',$o['collaborators']),JSON_THROW_ON_ERROR);return $f;}

/** Only the currently implemented native link route, never silently drop metadata. */
function social_native_link(array $post): bool {
 return ($post['platform']??'')==='facebook' && ($post['format']??'feed')==='feed';
}
function social_facebook_link(array $post,array $assets=[]): array {
 $o=social_saved($post); if(!$o['external_link'])return [];
 if(!social_native_link($post)||$assets)throw new InvalidArgumentException('El enlace nativo de Facebook requiere una publicación de enlace sin archivos adjuntos.');
 return ['link'=>$o['external_link']];
}
