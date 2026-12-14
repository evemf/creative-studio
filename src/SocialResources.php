<?php
declare(strict_types=1);
/** External discovery only: a reference never grants a media licence. */
function social_resource_sources(): array {
 return [
 'meta_sound'=>['Ambas','Meta Sound Collection','https://www.facebook.com/sound/collection/','Consultar y descargar únicamente las pistas permitidas para el uso previsto en Meta; conservar la licencia. No es un catálogo de audio integrado por API.'],
 'tiktok_music'=>['TikTok','Música comercial','https://ads.tiktok.com/business/creativecenter/music/pc/en','Seleccionar en TikTok; licencia limitada al uso autorizado.'],
 'tiktok_trends'=>['TikTok','Tendencias','https://ads.tiktok.com/business/creativecenter/','Consultar tendencias y referencias.'],
 'instagram_audio'=>['Instagram','Audio nativo','https://www.instagram.com/','Seleccionar el audio en la aplicación nativa.'],
 'giphy'=>['Ambas','GIF y stickers','https://giphy.com/search/','Buscar recursos; comprobar derechos antes de incorporar.'],
 'effect_house'=>['TikTok','Efectos','https://effecthouse.tiktok.com/','Crear y enviar efectos a revisión.'],
 'giphy_upload'=>['Instagram','Distribuir stickers','https://giphy.com/upload','Subir recursos propios; la indexación requiere aprobación.'],
 'soundon'=>['TikTok','Distribuir música','https://www.soundon.global/','Distribución de música elegible; condiciones del distribuidor.'],
 ];
}
function social_resource_url(string $source,string $query=''): string {
 $sources=social_resource_sources(); if(!isset($sources[$source]))throw new InvalidArgumentException('Fuente desconocida');
 if(strlen($query)>240 || preg_match('/[\x00-\x1f\x7f]/',$query))throw new InvalidArgumentException('Búsqueda inválida');
 return $sources[$source][2].($source==='giphy'?rawurlencode(trim($query)?:'stickers'):'');
}
