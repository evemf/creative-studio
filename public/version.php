<?php
declare(strict_types=1);
// Public build identity for deployment verification. No session, database or secrets.
require __DIR__.'/../src/BuildInfo.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
echo json_encode(studio_build_info(),JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES),"\n";
