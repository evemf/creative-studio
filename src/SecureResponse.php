<?php
declare(strict_types=1);
/** Encode responses at the HTTP trust boundary, including JSON embedded by clients. */
function studio_json_encode(mixed $value,int $flags=0):string {
 return json_encode($value,$flags|JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);
}
function studio_json_response(mixed $value,int $flags=0):void {
 $body=studio_json_encode($value,$flags);
 header('Content-Type: application/json; charset=utf-8');
 header('X-Content-Type-Options: nosniff');
 header('Cache-Control: no-store');
 header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
 echo $body;
}
function studio_local_location(string $page,array $params=[],string $fragment=''):string {
 if(!preg_match('/^[a-z][a-z0-9-]*\.php$/D',$page)||($fragment!==''&&!preg_match('/^[a-zA-Z0-9_-]+$/D',$fragment)))throw new InvalidArgumentException('Destino no válido');
 return $page.($params?'?'.http_build_query($params,'','&',PHP_QUERY_RFC3986):'').($fragment!==''?'#'.$fragment:'');
}
function studio_local_redirect(string $page,array $params=[],string $fragment=''):never {
 header('Location: '.studio_local_location($page,$params,$fragment),true,303);exit;
}
function studio_safe_svg(string $svg):string {
 if(strlen($svg)>12*1024*1024||preg_match('/<!|<\?/i',$svg))throw new InvalidArgumentException('SVG no válido');
 $doc=new DOMDocument();if(!$doc->loadXML($svg,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING)||$doc->doctype||$doc->documentElement?->localName!=='svg')throw new InvalidArgumentException('SVG no válido');
 $elements=['svg','g','rect','circle','ellipse','path','text','image','line','polygon','polyline','tspan'];
 $attrs=['width','height','viewBox','x','y','x1','y1','x2','y2','cx','cy','r','rx','ry','d','points','fill','stroke','stroke-width','opacity','fill-opacity','stroke-opacity','stroke-linecap','stroke-linejoin','font-family','font-size','font-weight','letter-spacing','text-anchor','transform','preserveAspectRatio','href','xmlns'];
 foreach($doc->getElementsByTagName('*') as $el){
  if($el->namespaceURI!=='http://www.w3.org/2000/svg'||!in_array($el->localName,$elements,true))throw new InvalidArgumentException('Elemento SVG no permitido');
  foreach($el->attributes as $attr){$name=$attr->name;$v=$attr->value;
   if(!in_array($name,$attrs,true)||($attr->namespaceURI!==null&&$attr->namespaceURI!==''&&$attr->namespaceURI!=='http://www.w3.org/2000/xmlns/'))throw new InvalidArgumentException('Atributo SVG no permitido');
   if($name==='href'){if($el->localName!=='image'||!preg_match('~^data:image/(?:png|jpeg|webp);base64,[A-Za-z0-9+/]+={0,2}$~D',$v))throw new InvalidArgumentException('Referencia SVG no permitida');}
   elseif(preg_match('/url\s*\(|javascript:|data:|@import/i',$v))throw new InvalidArgumentException('Valor SVG no permitido');
  }
 }
 return $doc->saveXML($doc->documentElement);
}
function studio_svg_response(string $svg):void {
 $body=studio_safe_svg($svg);
 header('Content-Type: image/svg+xml; charset=utf-8');
 header('X-Content-Type-Options: nosniff');
 header("Content-Security-Policy: default-src 'none'; img-src data:; sandbox");
 echo $body;
}
function studio_raster_response(string $bytes,string $mime):void {
 if(strlen($bytes)>32*1024*1024||!in_array($mime,['image/png','image/jpeg'],true))throw new InvalidArgumentException('Imagen inválida');
 $size=@getimagesizefromstring($bytes);
 if(!$size||$size['mime']!==$mime||$size[0]*$size[1]>20000000)throw new InvalidArgumentException('Imagen inválida');
 header('Content-Type: '.$mime);
 header('X-Content-Type-Options: nosniff');
 header("Content-Security-Policy: default-src 'none'; sandbox");
 echo $bytes;
}
function studio_caption_response(string $text,string $format):void {
 if(!in_array($format,['vtt','srt'],true)||strlen($text)>2*1024*1024||!preg_match('//u',$text)||str_contains($text,"\0")||($format==='vtt'&&!str_starts_with($text,"WEBVTT\n")))throw new InvalidArgumentException('Subtítulos inválidos');
 header('Content-Type: '.($format==='vtt'?'text/vtt':'application/x-subrip').'; charset=utf-8');
 header('X-Content-Type-Options: nosniff');header("Content-Security-Policy: default-src 'none'; sandbox");
 echo $text;
}
function studio_existing_file(string $root,string $name,string $pattern):string {
 if(!preg_match($pattern,$name)||basename($name)!==$name||is_link($root))throw new InvalidArgumentException('Archivo no válido');
 $base=realpath($root);$file=$root.DIRECTORY_SEPARATOR.$name;
 if($base===false||is_link($file)||!is_file($file)||($path=realpath($file))===false||dirname($path)!==$base)throw new InvalidArgumentException('Archivo no disponible');
 return $path;
}

/** Bind a verified file to its opened descriptor; reject links and replaced files. */
function studio_open_regular(string $root,string $name,string $pattern) {
 $path=studio_existing_file($root,$name,$pattern);
 clearstatcache(true,$path);$before=lstat($path);
 if(!$before||($before['mode']&0170000)!==0100000||$before['nlink']!==1)throw new InvalidArgumentException('Archivo no regular');
 $handle=fopen($path,'rb');if(!$handle)throw new InvalidArgumentException('Archivo no disponible');
 $after=fstat($handle);
 if(!$after||$before['ino']!==$after['ino']||$before['dev']!==$after['dev']||($after['mode']&0170000)!==0100000){fclose($handle);throw new InvalidArgumentException('Archivo sustituido');}
 return $handle;
}
function studio_regular_bytes(string $root,string $name,string $pattern,int $limit):string {
 $handle=studio_open_regular($root,$name,$pattern);
 try{$stat=fstat($handle);if(!$stat||$stat['size']<1||$stat['size']>$limit)throw new InvalidArgumentException('Tamaño no válido');$bytes=stream_get_contents($handle,$limit+1);if($bytes===false||strlen($bytes)!==$stat['size'])throw new RuntimeException('Lectura incompleta');return $bytes;}finally{fclose($handle);}
}
function studio_verified_digest(string $root,string $name,string $pattern,string $expected):string {
 if(!preg_match('/^[a-f0-9]{64}$/D',$expected))throw new InvalidArgumentException('Hash no válido');
 $handle=studio_open_regular($root,$name,$pattern);
 try{$hash=hash_init('sha256');hash_update_stream($hash,$handle);if(!hash_equals($expected,hash_final($hash)))throw new InvalidArgumentException('Integridad inválida');}finally{fclose($handle);}
 return studio_existing_file($root,$name,$pattern);
}
function studio_send_corpus(int $version):void {
 if($version<1)throw new InvalidArgumentException('Versión no válida');
 $f=studio_open_regular(voice_finetune_dir(),'v'.$version.'.tar.gz','/^v[1-9][0-9]*\.tar\.gz$/D');
 try{$stat=fstat($f);if(!$stat||$stat['size']<1||$stat['size']>3*1024*1024*1024)throw new InvalidArgumentException('Tamaño no válido');
 $hash=hash_init('sha256');hash_update_stream($hash,$f);rewind($f);
 header('Content-Type: application/gzip');header('Content-Length: '.$stat['size']);header('X-Content-SHA256: '.hash_final($hash));
 fpassthru($f);
 }finally{fclose($f);}
}
function studio_cached_png(string $key,callable $render):string {
 if(!preg_match('/^[a-f0-9]{64}\.png$/D',$key))throw new InvalidArgumentException('Clave inválida');
 // This helper is also used by endpoints that do not load media modules.
 require_once __DIR__.'/Assets.php';
 $root=asset_root().'/previews';
 $cache=!is_link($root)&&(is_dir($root)||@mkdir($root,0700,true)||is_dir($root));
 if($cache){
  try{$cached=studio_regular_bytes($root,$key,'/^[a-f0-9]{64}\.png$/D',32*1024*1024);$info=@getimagesizefromstring($cached);if($info&&$info['mime']==='image/png'&&$info[0]*$info[1]<=20000000)return $cached;}catch(InvalidArgumentException $e){}
 }
 // Cache is an optimization, not a prerequisite for a valid preview.
 $bytes=$render();$info=@getimagesizefromstring($bytes);
 if(!$info||$info['mime']!=='image/png'||strlen($bytes)>32*1024*1024||$info[0]*$info[1]>20000000)throw new RuntimeException('Imagen de cache inválida');
 if(!$cache||is_link($root.'/'.$key)){error_log('Preview cache unavailable; serving fresh image');return $bytes;}
 $tmp=@tempnam($root,'preview-');if(!$tmp){error_log('Preview cache temporary file unavailable');return $bytes;}
 try{if(dirname($tmp)!==$root||!@chmod($tmp,0600)||@file_put_contents($tmp,$bytes)!==strlen($bytes)||!@rename($tmp,$root.'/'.$key))error_log('Preview cache write failed; serving fresh image');}finally{if(is_file($tmp))@unlink($tmp);}
 return $bytes;
}
