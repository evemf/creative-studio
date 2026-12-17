<?php
declare(strict_types=1);
require_once __DIR__.'/../src/SecureResponse.php';
require_once __DIR__.'/../src/TeachingPresets.php';
try{$page=filter_var($_GET['page']??0,FILTER_VALIDATE_INT);if($page===false)throw new InvalidArgumentException('Página no disponible');$svg=teaching_preset_svg(is_string($_GET['id']??null)?$_GET['id']:'',is_string($_GET['language']??null)?$_GET['language']:'es',$page);}
catch(InvalidArgumentException $e){http_response_code(404);exit;}
header('Content-Type: image/svg+xml; charset=utf-8');
header("Content-Security-Policy: default-src 'none'; img-src data:; sandbox");
header('X-Content-Type-Options: nosniff');header('Cache-Control: public, max-age=3600');$etag='"'.hash('sha256',$svg).'"';header('ETag: '.$etag);if(($_SERVER['HTTP_IF_NONE_MATCH']??'')===$etag){http_response_code(304);exit;}try{studio_svg_response($svg);}catch(InvalidArgumentException $e){http_response_code(404);}
