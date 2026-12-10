<?php
declare(strict_types=1);
require_once __DIR__.'/../src/StarterProposals.php';
try{$svg=starter_svg(is_string($_GET['id']??null)?$_GET['id']:'');}
catch(InvalidArgumentException $e){http_response_code(404);exit;}
header('Content-Type: image/svg+xml; charset=utf-8');
header("Content-Security-Policy: default-src 'none'; sandbox");
header('X-Content-Type-Options: nosniff');
header('Cache-Control: public, max-age=3600');
echo $svg;
