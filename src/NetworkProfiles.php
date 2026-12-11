<?php
declare(strict_types=1);
/** Editorial targets and current Studio routes, not a promise of API permission. */
const STUDIO_NETWORK_PROFILES=[
 'instagram'=>['name'=>'Instagram','formats'=>['portrait'=>'Post vertical · 4:5','square'=>'Post cuadrado · 1:1','carousel'=>'Carrusel · 4:5','story'=>'Story · 9:16'],'default'=>'portrait','video'=>'Reel 9:16','note'=>'Post, carrusel, reel y story sujetos a cuenta y permisos.'],
 'facebook'=>['name'=>'Facebook','formats'=>['portrait'=>'Post vertical · 4:5','square'=>'Post cuadrado · 1:1','carousel'=>'Varias imágenes · 4:5','story'=>'Story · 9:16'],'default'=>'square','video'=>'Reel 9:16','note'=>'Las stories y opciones no admitidas requieren publicación asistida.'],
 'tiktok'=>['name'=>'TikTok','formats'=>['story'=>'Foto vertical · 9:16','carousel'=>'Secuencia de fotos · 9:16'],'default'=>'story','video'=>'Vídeo vertical 9:16','note'=>'Las fotos necesitan publicación asistida en Studio; Direct Post de vídeo exige consentimiento individual.'],
 'linkedin'=>['name'=>'LinkedIn','formats'=>['portrait'=>'Post vertical · 4:5','square'=>'Post cuadrado · 1:1','carousel'=>'Varias imágenes · 4:5'],'default'=>'portrait','video'=>'Vídeo (publicación asistida)','note'=>'Imágenes mediante API según permisos. Multiimagen no equivale a documento PDF.']
];
function studio_network(string $network):array {return STUDIO_NETWORK_PROFILES[$network]??throw new InvalidArgumentException('Red de destino no válida');}
function studio_network_format(string $network,string $format):string {
 $p=studio_network($network);if(!isset($p['formats'][$format]))throw new InvalidArgumentException('Elige un formato compatible con '. $p['name']);
 return $network==='tiktok'&&$format==='carousel'?'vertical_carousel':$format;
}
function studio_network_publication_format(string $network,string $format):string {
 return $format==='story'&&in_array($network,['instagram','facebook'],true)?'story':'feed';
}
function studio_network_default(string $network,string $kind):string {
 $p=studio_network($network);return isset($p['formats'][$kind])?$kind:$p['default'];
}
function studio_network_copy_hint(string $network):string {return match($network){
 'instagram'=>'Gancho claro, texto fácil de escanear y llamada a la acción.',
 'facebook'=>'Contexto cercano, conversación y enlaces cuando aporten valor.',
 'tiktok'=>'Mensaje breve, directo y comprensible en los primeros segundos.',
 'linkedin'=>'Contexto profesional, aprendizaje útil y afirmaciones verificables.',
 default=>throw new InvalidArgumentException('Red no válida')};}
