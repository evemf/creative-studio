<?php
declare(strict_types=1);
require_once __DIR__.'/../src/TeachingPresets.php';
try{$svg=teaching_preset_svg(is_string($_GET['id']??null)?$_GET['id']:'',is_string($_GET['language']??null)?$_GET['language']:'es',(int)($_GET['page']??0));}
catch(InvalidArgumentException $e){http_response_code(404);exit;}
header('Content-Type: image/svg+xml; charset=utf-8');
header("Content-Security-Policy: default-src 'none'; img-src data:; sandbox");
header('X-Content-Type-Options: nosniff');header('Cache-Control: no-cache');echo $svg;
