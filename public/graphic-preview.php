<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/DesignProposals.php';
// Server-rendered preview of a proposal page (same renderer as the automatic export).
session_boot();
$db = db();
$ctx = auth_context($db);
if (!$ctx) { http_response_code(403); exit; }
$tenant = (int)$ctx['tenant'];
session_write_close();
try {
    $p = design_proposal_row($db, $tenant, (int)($_GET['proposal'] ?? 0));
    $doc = json_decode($p['document'], true);
    $page = max(0, (int)($_GET['page'] ?? 0));
    if (!isset($doc['pages'][$page])) throw new InvalidArgumentException('Página inexistente');
    $requested=(int)($_GET['w']??540);
    $w=match($requested){180=>180,360=>360,1080=>1080,default=>540};
    $dir = asset_root().'/previews';
    if (!is_dir($dir)) mkdir($dir, 0700, true);
    $file = $dir.'/'.hash('sha256', $tenant.'|'.$p['id'].'|'.$p['revision'].'|'.$page.'|'.$w.'|'.$p['document']).'.png';
    if (!is_file($file)) {
        $r = new DesignRenderer(design_media_resolver($db, $tenant, (int)$p['brand_id']));
        $im = $r->page($doc, $page, $w, 2);
        $tmp=tempnam($dir,'preview-');if(!$tmp)throw new RuntimeException('Vista previa no disponible');
        try{if(file_put_contents($tmp,$r->encode($im,'png'))===false||!rename($tmp,$file))throw new RuntimeException('Vista previa no disponible');}finally{if(is_file($tmp))unlink($tmp);}
    }
    header('Content-Type: image/png');
    header('Cache-Control: private, max-age=86400');
    header('X-Content-Type-Options: nosniff');
    readfile($file);
} catch (Throwable $e) {
    http_response_code(404);
}
