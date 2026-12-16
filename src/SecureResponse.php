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
