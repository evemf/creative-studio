<?php
declare(strict_types=1);
/** Editorial targets and current Studio routes, not a promise of API permission. */
const STUDIO_NETWORK_PROFILES=[
 'instagram'=>['name'=>'Instagram','formats'=>['portrait'=>'Post vertical · 4:5','square'=>'Post cuadrado · 1:1','carousel'=>'Carrusel · 4:5','story'=>'Story · 9:16'],'default'=>'portrait','video'=>'Reel 9:16','note'=>'Post, carrusel, reel y story sujetos a cuenta y permisos.'],
 'facebook'=>['name'=>'Facebook','formats'=>['portrait'=>'Post vertical · 4:5','square'=>'Post cuadrado · 1:1','carousel'=>'Varias imágenes · 4:5','story'=>'Story · 9:16'],'default'=>'square','video'=>'Reel 9:16','note'=>'Las stories y opciones no admitidas requieren publicación asistida.'],
 'tiktok'=>['name'=>'TikTok','formats'=>['story'=>'Foto vertical · 9:16','carousel'=>'Secuencia de fotos · 9:16'],'default'=>'story','video'=>'Vídeo vertical 9:16','note'=>'Direct Post de foto y vídeo exige consentimiento individual, cuenta autorizada y permisos de TikTok.'],
 'linkedin'=>['name'=>'LinkedIn','formats'=>['portrait'=>'Post vertical · 4:5','square'=>'Post cuadrado · 1:1','carousel'=>'Varias imágenes · 4:5'],'default'=>'portrait','video'=>'Vídeo MP4 mediante API según permisos','note'=>'Imágenes y vídeo mediante API según permisos. Multiimagen no equivale a documento PDF.']
];
function studio_network(string $network):array {return STUDIO_NETWORK_PROFILES[$network]??throw new InvalidArgumentException('Red de destino no válida');}
function studio_network_format(string $network,string $format):string {
 $p=studio_network($network);if($format==='vertical_carousel'&&$network==='tiktok')return $format;if(!isset($p['formats'][$format]))throw new InvalidArgumentException('Elige un formato compatible con '. $p['name']);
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

/** Editorial capability is separate from the live publishing route. The catalogue
 * lists only destinations for which Studio has a preparation workflow. */
function studio_proposal_networks(string $kind):array {
 return match($kind){
  'post','reel','carousel'=>array_keys(STUDIO_NETWORK_PROFILES),
  'story'=>['instagram','facebook'],
  default=>[]};
}
function studio_proposal_target(string $kind,string $network):void {
 studio_network($network);
 if(!in_array($network,studio_proposal_networks($kind),true))throw new InvalidArgumentException('El formato no es compatible con '.studio_network($network)['name'].'. Elige otro formato o destino.');
}
/** Conservative current Studio limits, not the maximum of every account tier. */
function studio_network_caption_limit(string $network):int {studio_network($network);return $network==='linkedin'?3000:2200;}
/** An editable suggestion only; never silently truncate a text submitted for publication. */
function studio_network_caption_suggestion(string $network,string $text):string { $limit=studio_network_caption_limit($network);if(mb_strlen($text)<=$limit)return $text;$short=mb_substr($text,0,$limit-1);$word=preg_replace('/\s+\S*$/u','',$short);if(is_string($word)&&mb_strlen($word)>$limit*.8)$short=$word;return rtrim($short).'…'; }
function studio_proposal_route(string $network,string $kind):string {
 studio_proposal_target($kind,$network);
 return match(true){
  $network==='tiktok'&&$kind!=='reel'=>'Fotos · API según permisos y consentimiento',
  $network==='linkedin'&&$kind==='reel'=>'Vídeo · API según permisos',
  $network==='linkedin'&&$kind==='carousel'=>'Varias imágenes · no equivale a un documento PDF',
  $network==='facebook'&&$kind==='story'=>'Story · publicación asistida',
  default=>'Revisión y publicación según cuenta, formato y permisos'};
}
/** Native destination semantics shared by catalogue and preview. */
function studio_proposal_presentation(string $network,string $kind,string $original='portrait'):array {
 studio_proposal_target($kind,$network);
 $vertical=$kind==='story'||$network==='tiktok'||($kind==='reel'&&in_array($network,['instagram','facebook'],true));
 $surface=match(true){
  $kind==='story'=>'story',
  $network==='tiktok'&&$kind==='reel'=>'short_video',
  $network==='tiktok'=>'photo_feed',
  $network==='linkedin'&&$kind==='reel'=>'feed_video',
  $kind==='reel'=>'reel',
  $kind==='carousel'&&in_array($network,['facebook','linkedin'],true)=>'multi_image',
  $kind==='carousel'=>'carousel',
  default=>'feed'};
 $label=match($surface){'story'=>'Story','short_video'=>'Vídeo TikTok','photo_feed'=>$kind==='carousel'?'Secuencia de fotos':'Foto TikTok','feed_video'=>'Vídeo en el feed','reel'=>'Reel','multi_image'=>'Publicación multiimagen','carousel'=>'Carrusel',default=>'Post'};
 $aspect=$vertical?'9:16':($kind==='reel'?'original':($kind==='carousel'?'4:5':(studio_proposal_format($kind,$network,$original)==='square'?'1:1':'4:5')));
 return ['surface'=>$surface,'label'=>$label,'aspect'=>$aspect,'vertical'=>$vertical,'route'=>studio_proposal_route($network,$kind)];
}
function studio_proposal_format(string $kind,string $network,string $original='portrait'):string {
 studio_proposal_target($kind,$network);
 return match($kind){
  'carousel'=>$network==='tiktok'?'vertical_carousel':'carousel',
  'story'=>'story',
  'post'=>$network==='tiktok'?'story':(in_array($original,['square','portrait'],true)?$original:studio_network($network)['default']),
  default=>throw new InvalidArgumentException('El vídeo se adapta en el editor audiovisual')};
}
/** A vertical TikTok photo is a feed post, not an ephemeral Story. */
/** Reels exist only on Instagram and Facebook; the same file on TikTok or LinkedIn is a video. */
function studio_video_label(string $network):string{return in_array($network,['instagram','facebook'],true)?'Reel':'Vídeo';}
function studio_proposal_kind(string $kind,string $network,string $mime=''):string {
 return in_array($network,['tiktok','linkedin'],true)&&$kind==='story'?($mime==='video/mp4'?'reel':'post'):$kind;
}

/** A single destination drives both the preview and draft; never rely on DOM order. */
function studio_proposal_default_target(string $kind,string $preferred='',string $original=''):string {
 $networks=studio_proposal_networks($kind);
 foreach([$preferred,$original] as $n)if(in_array($n,$networks,true))return $n;
 if(!$networks)throw new InvalidArgumentException('No hay destinos compatibles.');
 return $networks[0];
}

/** Editorial recommendations, not guaranteed ranking signals or platform API limits. */
function studio_network_hashtags(string $network,string $raw):array {
 studio_network($network);$limit=match($network){'facebook','linkedin'=>3,default=>5};
 preg_match_all('/#[\p{L}\p{N}_]{2,60}/u',$raw,$m);$seen=[];$out=[];
 foreach($m[0] as $tag){$k=mb_strtolower($tag);if(isset($seen[$k])||in_array($k,['#fyp','#viral','#followforfollow','#likeforlike'],true))continue;$seen[$k]=true;$out[]=$tag;if(count($out)>=$limit)break;}
 return $out;
}
function studio_network_editorial_caption(string $network,string $text,string $tags=''):string {
 $all=studio_network_hashtags($network,$text.' '.$tags);
 $text=trim(preg_replace('/(?<![\p{L}\p{N}])#[\p{L}\p{N}_]+/u','',$text)??$text);
 $suffix=$all?"\n\n".implode(' ',$all):'';
 return studio_network_caption_suggestion($network,$text).((mb_strlen($text.$suffix)<=studio_network_caption_limit($network))?$suffix:'');
}

/**
 * Area of a 1080×1920 screen free of the app's own interface, and the column of buttons on its right.
 * TikTok: in-feed template (240 top, 660 bottom, LTR). Reels: 14 % top, 35 % bottom. Stories: 14 % top and the
 * reply bar. Checked 2026-12-23. Legibility references: the apps move their interface, and no API enforces them.
 */
function studio_network_safe_area(string $network,bool $video=false):array {
 return match(true){
  $network==='tiktok'=>['m'=>100,'top'=>240,'bottom'=>1260,'rail'=>100,'rail_from'=>840],
  $video=>['m'=>72,'top'=>270,'bottom'=>1248,'rail'=>130,'rail_from'=>840],
  default=>['m'=>80,'top'=>270,'bottom'=>1570,'rail'=>0,'rail_from'=>1920]};
}
/** Preview-only matrix, derived from the same publishing preparation rules. */
function studio_social_preview_profiles():array {
 $out=[];foreach(['post','carousel','story','reel'] as $kind)foreach(studio_proposal_networks($kind) as $network){$out[$kind][$network]=studio_proposal_presentation($network,$kind);$out[$kind][$network]['name']=studio_network($network)['name'];$out[$kind][$network]['captionLimit']=studio_network_caption_limit($network);if($out[$kind][$network]['vertical'])$out[$kind][$network]['safe']=studio_network_safe_area($network,$kind==='reel');}
 return $out;
}

/** Map the selected presentation to the same editorial formats used for export. */
function studio_preview_format_for_aspect(string $aspect,bool $carousel=false):?string {
 return match($aspect){
  '9:16'=>$carousel?'vertical_carousel':'story',
  '4:5'=>$carousel?'carousel':'portrait',
  '1:1'=>$carousel?null:'square',
  default=>null,
 };
}


/** Blank graphic creation uses native destination semantics, not only dimensions. */
function studio_design_launch_options(string $network):array {
 studio_network($network);
 $base=['post'=>['Post cuadrado · 1:1','square',1,'feed'],'vertical'=>['Post vertical · 4:5','portrait',1,'feed'],'carousel'=>['Carrusel / multiimagen · 4:5','portrait',5,'feed']];
 if($network==='tiktok')return ['photo_vertical'=>['Foto para TikTok · 9:16','story',1,'feed'],'carousel'=>['Secuencia de fotos · 9:16','story',5,'feed']];
 if(in_array($network,['instagram','facebook'],true))$base['story']=['Story · 9:16','story',1,'story'];
 if(in_array($network,['linkedin','facebook'],true))$base['wide']=['Gráfico horizontal · 16:9','wide',1,'feed'];
 if($network==='instagram'){$base['carousel'][0]='Carrusel · 4:5';$base['cover']=['Portada de reel · 9:16','story',1,'feed'];}
 else $base['carousel'][0]='Publicación multiimagen · 4:5';
 return $base;
}
function studio_design_launch_option(string $network,string $kind):array {
 return studio_design_launch_options($network)[$kind]??throw new InvalidArgumentException('Elige un formato compatible con '.studio_network($network)['name'].'. Para vídeo utiliza el editor audiovisual.');
}

/** Creative instructions, not API limits. Keep destination, editorial genre and locale independent. */
function studio_editorial_contract(string $network,string $kind,?string $type,string $locale):array {
 // A cross-channel brief is not an Instagram brief.
 $channel=match($network){
 'all'=>'Define a portable core idea and distinct channel-specific adaptations. Preserve the same facts and brand identity; do not assume Instagram conventions apply to every platform.',
 'instagram'=>'Visual-first editorial concept, save-worthy insight or authentic emotion. Caption complements the image; strong visual hierarchy, not a wall of text.',
 'facebook'=>'Accessible conversational context, community relevance, meaningful discussion. Avoid Instagram-specific prompts and engagement bait.',
 'tiktok'=>'Open on a visible action or intriguing question within two seconds; short spoken phrases, visual progression and payoff. For photos use a self-contained visual sequence.',
 'linkedin'=>'Professional relevance, concrete insight, credible evidence and practical implications. No fabricated business outcomes, generic motivational fluff or reel-style CTAs.',
 default=>throw new InvalidArgumentException('Red no válida')};
 $format=match($kind){
 'reel','video','short_video','reel_video','story_video'=>'Describe a coherent sequence with hook, visual action, progression, payoff, voice or subtitles in the requested language. Avoid slide decks disguised as video.',
 'carousel','vertical_carousel'=>'Cover establishes a question or promise; each slide advances a distinct argument or step. Closing resolves the premise, not repeated filler.',
 'story','story_image'=>'One immediate message, readable in seconds, safe margins and optional genuine interaction.',
 default=>'One compelling visual message and supporting caption; avoid cramming multiple ideas into a static post.'};
 $genre=match($type){
 'education','tutorial','tips'=>'Teach a specific transferable technique, explain why it works, give an example and a practical next step.',
 'curiosity','quiz'=>'Lead with a concrete question and supply a correct answer supported by available evidence; distinguish unknowns.',
 'promotion','product'=>'Use only declared benefits, availability, pricing and features. Show a meaningful use case or detail; never invent an offer.',
 'seasonal'=>'Connect to the actual occasion and audience; avoid invented dates or claims.',
 'reflection'=>'Express an original, specific insight rather than a generic inspirational slogan; attribute only verified quotations.',
 'humor'=>'Use a recognizable situation, setup and unexpected payoff, idiomatic in the selected language. Avoid translating wordplay literally.',
 'news'=>'Require a dated source for factual news; if unavailable choose a non-news angle rather than inventing an event.',
 'storytelling'=>'Build a concrete beginning, change and resolution without inventing real customer stories.',
 'corporate'=>'Show a documented value, process or capability with evidence; avoid empty corporate jargon.',
 default=>'Choose a substantive angle appropriate to the declared theme and audience.'};
 $language=match($locale){'ca'=>'Write directly in natural standard Catalan; use correct apostrophes, contractions, accents, pronouns and idioms; avoid Spanish calques.','en'=>'Write directly in idiomatic English; keep register consistent with audience and brand.','es'=>'Write directly in idiomatic Spanish; use the brand register, accents and natural syntax.',default=>'Write in the explicitly selected content language.'};
 return ['channel'=>$channel,'format'=>$format,'genre'=>$genre,'language'=>$language,'network'=>$network,'kind'=>$kind,'content_type'=>$type,'locale'=>$locale];
}
