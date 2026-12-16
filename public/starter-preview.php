<?php
declare(strict_types=1);
require_once __DIR__.'/../src/StarterProposals.php';
try{$page=filter_var($_GET['page']??0,FILTER_VALIDATE_INT);if($page===false||$page<0||$page>9)throw new InvalidArgumentException('Página no disponible');$svg=starter_svg(is_string($_GET['id']??null)?$_GET['id']:'',$page);}
catch(InvalidArgumentException $e){http_response_code(404);exit;}
header('Content-Type: image/svg+xml; charset=utf-8');
header("Content-Security-Policy: default-src 'none'; sandbox");
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-cache');
// nosemgrep: php.lang.security.injection.echoed-request.echoed-request -- SVG built by starter_svg(), all text escaped with htmlspecialchars(ENT_XML1); CSP sandbox + nosniff.
echo $svg;
