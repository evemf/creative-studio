<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/DesignProposals.php';
require_once __DIR__.'/../src/DesignSvg.php';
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
    // Preview the same recomposition as the editable publication draft, without persisting it.
    $brief = json_decode($p['brief'], true) ?: [];
    $carousel = in_array($brief['format'] ?? '', ['carousel','vertical_carousel'], true);
    $aspect = is_string($_GET['aspect'] ?? null) ? $_GET['aspect'] : '';
    $target = studio_preview_format_for_aspect($aspect, $carousel);
    $adapt = $target !== null && cd_frame($target)['format'] !== ($doc['format'] ?? '');
    if(($_GET['svg']??'')==='1'){
        if($adapt)$doc=design_adapt($db,studio_config(),$tenant,$p,$target);
        if(!design_svg_supported($doc)){http_response_code(422);exit;}
        design_svg_response(design_svg_page($doc,$page),($_GET['download']??'')==='1');exit;
    }
    $requested=(int)($_GET['w']??540);
    $w=match($requested){180=>180,360=>360,1080=>1080,default=>540};
    $dir = asset_root().'/previews';
    if (!is_dir($dir)) mkdir($dir, 0700, true);
    $file = $dir.'/'.hash('sha256', $tenant.'|'.$p['id'].'|'.$p['revision'].'|'.$page.'|'.$w.'|'.($adapt?$target:'original').'|'.$p['document']).'.png';
// nosemgrep: php.lang.security.injection.tainted-filename.tainted-filename -- cache file name is a SHA-256 of tenant-scoped document data inside asset_root(); no request text reaches the path.
    if (!is_file($file)) {
        if ($adapt) {
            $doc = design_adapt($db, studio_config(), $tenant, $p, $target);
            if (!isset($doc['pages'][$page])) throw new InvalidArgumentException('Página inexistente en el formato de destino');
        }
        $r = new DesignRenderer(design_media_resolver($db, $tenant, (int)$p['brand_id']));
        $im = $r->page($doc, $page, $w, 2);
        $tmp=tempnam($dir,'preview-');if(!$tmp)throw new RuntimeException('Vista previa no disponible');
        try{if(file_put_contents($tmp,$r->encode($im,'png'))===false||!rename($tmp,$file))throw new RuntimeException('Vista previa no disponible');}finally{if(is_file($tmp))unlink($tmp);}
    }
    header('Content-Type: image/png');
    header('Cache-Control: private, max-age=86400');
    header('X-Content-Type-Options: nosniff');
// nosemgrep: php.lang.security.injection.tainted-filename.tainted-filename -- cache file name is a SHA-256 of tenant-scoped document data inside asset_root(); no request text reaches the path.
    readfile($file);
} catch (Throwable $e) {
    http_response_code(404);
}
