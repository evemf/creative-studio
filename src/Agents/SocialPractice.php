<?php
declare(strict_types=1);
function social_channel_guidance(): array {return [
'instagram'=>['format'=>'Reels, carruseles y stories','method'=>'Prueba apertura visual, demostración y contenido guardable; adapta portada y zonas seguras. Mide retención, guardados y compartidos cuando estén disponibles.','source'=>'https://creators.instagram.com/'],
'tiktok'=>['format'=>'Vídeo vertical nativo','method'=>'Prueba ganchos honestos, ritmo, búsqueda por intención y narración natural. Comprueba tendencias por país, fecha y licencia musical antes de usarlas.','source'=>'https://ads.tiktok.com/business/creativecenter/'],
'facebook'=>['format'=>'Vídeo, imagen y conversación','method'=>'Adapta a comunidad y contexto local; mide interacciones útiles y clics, no solo reacciones.','source'=>'https://www.facebook.com/business/'],
'linkedin'=>['format'=>'Contenido profesional y educativo','method'=>'Prioriza evidencia, experiencia, documentos y conversación profesional; mide clics y contactos cualificados.','source'=>'https://www.linkedin.com/business/marketing/']];}
function social_practice_instruction(string $stage): string {if(!in_array($stage,['strategy','creative','copy','script'],true))return ''; $out=['Adapta cada pieza a su red, idioma y audiencia. Estas son hipótesis editoriales, no tendencias actuales verificadas. No inventes audios virales, hashtags, métricas ni fechas. Si faltan evidencias recientes, declara la limitación.'];foreach(social_channel_guidance() as $network=>$g)$out[]=$network.': '.$g['method'];return implode("\n",$out);}
