<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/DesignRender.php';
// Rendered page of a saved design, for the content library. Same renderer as the export.
session_boot();
$db = db();
$ctx = auth_context($db);
if (!$ctx) { http_response_code(403); exit; }
$tenant = (int)$ctx['tenant'];
session_write_close();
try {
    $q = $db->prepare('SELECT d.document,d.revision,p.id,p.brand_id FROM studio_documents d JOIN publications p ON p.id=d.publication_id AND p.tenant_id=d.tenant_id JOIN brands b ON b.id=p.brand_id AND b.tenant_id=p.tenant_id WHERE d.publication_id=? AND d.tenant_id=? AND '.workspace_public_brand_sql('b'));
    $q->execute([(int)($_GET['id'] ?? 0), $tenant]);
    $row = $q->fetch() ?: throw new InvalidArgumentException('Diseño no disponible');
    $doc = studio_document(json_decode((string)$row['document'], true));
    $page = max(0, (int)($_GET['page'] ?? 0));
    if (!isset($doc['pages'][$page])) throw new InvalidArgumentException('Página inexistente');
    $key = hash('sha256', 'design|'.$tenant.'|'.$row['id'].'|'.$row['revision'].'|'.$page.'|'.$row['document']).'.png';
    $bytes = studio_cached_png($key, static function () use ($db, $tenant, $row, $doc, $page): string {
        $r = new DesignRenderer(design_media_resolver($db, $tenant, (int)$row['brand_id']));
        $im = $r->page($doc, $page, 540, 2);
        try { return $r->encode($im, 'png'); } finally { imagedestroy($im); }
    });
    header('Cache-Control: private, max-age=86400');
    studio_raster_response($bytes, 'image/png');
} catch (Throwable $e) {
    if (!$e instanceof InvalidArgumentException) error_log('Design preview failed: '.get_class($e));
    http_response_code(404);
}
