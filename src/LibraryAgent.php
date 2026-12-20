<?php
declare(strict_types=1);
require_once __DIR__.'/ResourceTagger.php';
require_once __DIR__.'/LibraryEditorial.php';

/**
 * Library agent orchestration: derive clean cut-outs and phases, catalogue with
 * the vision model and keep editorial proposals in step with the library.
 * Every step is bounded, idempotent and safe to run from several workers.
 */

/** Which originals deserve derived images: sequences and cut-outs only, never photographs. */
function library_derive_eligible(array $r, array $p, array $v): bool {
    if (($r['mime'] ?? '') === 'video/mp4') return true; // poster frame for layout and quality checks
    if (($r['mime'] ?? '') !== 'image/png' && ($r['mime'] ?? '') !== 'image/jpeg') return false;
    $sequence = ($p['category'] ?? '') === 'sequence' || in_array('growth', library_concepts_in((string)($p['display_title'] ?? '')), true);
    if (count($v['segments'] ?? []) >= 2 && $sequence) return true;
    return !empty($v['matte']) && (($v['cutout'] ?? false) || $sequence);
}

/** Create derived images for up to $limit originals. Returns the number of originals processed. */
function library_derive_batch(PDO $db, int $limit = 3): int {
    if (!$db->query("SELECT GET_LOCK('studio_library_derive',0)")->fetchColumn()) return 0;
    try {
        $done = 0;
        foreach (reusable_background_rows($db) as $r) {
            if ($done >= $limit) break;
            $p = json_decode((string)$r['provenance'], true) ?: [];
            $v = $p['visual'] ?? null;
            if (!is_array($v) || isset($v['error']) || isset($p['derived'])) continue;
            $mark = ['version' => 1, 'cutout' => null, 'segments' => [], 'at' => gmdate('c')];
            if (library_derive_eligible($r, $p, $v)) {
                $done++;
                try {
                    $title = (string)($p['display_title'] ?? 'Recurso');
                    $parts = $r['mime'] === 'video/mp4' ? library_video_poster(starter_library_path($r)) : library_derive_parts(starter_library_path($r), $v);
                    foreach ($parts as $part) {
                        $tmp = tempnam(sys_get_temp_dir(), 'lib-derived-'); file_put_contents($tmp, $part['png']);
                        try { $visual = library_visual_analysis($tmp, $part['kind'] === 'poster' ? 'image/jpeg' : 'image/png'); } finally { @unlink($tmp); }
                        $id = starter_library_store($db, 'library-derived', $part['kind'], (int)$r['id'], $part['png'], ['page' => $part['index'], 'engine' => 'Studio · agente de biblioteca', 'model' => 'GD (recorte y segmentación)',
                            'license' => (string)$r['license'], 'ai_generated' => (bool)($p['ai_generated'] ?? false),
                            'provenance' => ['derived_from' => (int)$r['id'], 'source_sha256' => $r['sha256'], 'kind' => $part['kind'], 'index' => $part['index'], 'origin' => $p['origin'] ?? 'operator-upload', 'scope' => 'shared-approved',
                                'display_title' => $title.match ($part['kind']) { 'segment' => ' · fase '.$part['index'], 'poster' => ' · fotograma', default => ' · recorte limpio' }, 'category' => $p['category'] ?? 'other', 'transparent' => $part['kind'] !== 'poster', 'semantic' => $part['kind'] === 'poster' ? ($p['semantic'] ?? null) : null, 'tags' => $p['tags'] ?? [], 'visual' => $visual, 'rights_review_required' => true]]);
                        if ($part['kind'] === 'cutout') $mark['cutout'] = $id; elseif ($part['kind'] === 'poster') $mark['poster'] = $id; else $mark['segments'][] = $id;
                    }
                    library_agent_log($db, 0, 'derive', 'shared:'.$r['id'], 'done', $title.': '.(!empty($mark['poster']) ? 'fotograma de referencia para el reel' : ($mark['segments'] ? count($mark['segments']).' fases separadas' : ($mark['cutout'] ? 'fondo blanco eliminado' : 'sin cambios necesarios'))), 'GD');
                } catch (Throwable $e) {
                    error_log('Library derive '.$r['id'].': '.get_class($e));
                    library_agent_log($db, 0, 'derive', 'shared:'.$r['id'], 'failed', (string)($p['display_title'] ?? '').': no se pudo derivar');
                    $mark['error'] = get_class($e);
                }
            }
            resource_tag_patch($db, 'starter_assets', $r, 'derived', $mark);
        }
        return $done;
    } finally { $db->query("SELECT RELEASE_LOCK('studio_library_derive')"); }
}

/** One complete bounded pass of the agent (used by workers and the operator CLI). */
function library_agent_tick(PDO $db, array $config, int $vision = 2, int $compose = 4): array {
    require_once __DIR__.'/CatalogueAdmission.php';require_once __DIR__.'/BrandInference.php';
    try{brand_inference_tick($db,$config);}catch(Throwable $e){error_log('brand inference worker: '.get_class($e));}
    try{catalogue_recover_backgrounds($db,$config,2);}catch(Throwable $e){error_log('catalogue original recovery: '.get_class($e));}
    $out = ['tagger' => resource_tag_batch($db, $config, $vision), 'derived' => 0, 'recipes' => 0, 'composed' => 0];
    try { $out['derived'] = library_derive_batch($db, 3); } catch (Throwable $e) { error_log('library derive: '.get_class($e)); }
    try { $out['recipes'] = library_recipe_tick($db, $config, 1); } catch (Throwable $e) { error_log('library recipes: '.get_class($e)); }
    try { $out['composed'] = library_editorial_refresh($db, $compose); } catch (Throwable $e) { error_log('library editorial: '.get_class($e)); }
    return $out;
}
