<?php
declare(strict_types=1);
require_once __DIR__.'/LibraryEditorial.php';

/**
 * Read model for the shared library screen: search, filters, dynamic categories,
 * pagination and how each original feeds the proposal catalogue.
 */
const LIBRARY_PAGE_SIZE = 24;

function library_type_of(array $r, array $p): string {
    if (($r['mime'] ?? '') === 'video/mp4') return 'video';
    if (($p['category'] ?? '') === 'sequence') return 'sequence';
    if (!empty($p['transparent'])) return 'transparent';
    return 'image';
}

function library_type_labels(): array {
    return ['image' => 'Fondos e imágenes', 'transparent' => 'PNG transparentes', 'sequence' => 'Secuencias', 'video' => 'Vídeos'];
}

/** State of the agent's work on a resource, for badges and filters. */
function library_state_of(array $p): string {
    $s = (string)($p['semantic']['status'] ?? '');
    if ($s === 'ready') return 'analyzed';
    if ($s === 'deferred') return 'retrying';
    return 'pending';
}

/**
 * @param array{q?:string,category?:string,concept?:string,type?:string,state?:string,page?:int} $f
 */
function library_shared_view(PDO $db, array $f): array {
    $rows = reusable_background_rows($db);
    $derived = library_derived_rows($db);
    // Which originals already feed rendered proposals.
    $usage = [];
    try {
        $live = array_flip($db->query("SELECT DISTINCT concept FROM starter_assets WHERE concept LIKE 'lib-%' AND role IN ('composite','video') AND status='accepted'")->fetchAll(PDO::FETCH_COLUMN));
        $sourceOf = [];
        foreach ($derived as $src => $d) { if ($d['cutout']) $sourceOf[(int)$d['cutout']['id']] = $src; if(!empty($d['poster']))$sourceOf[(int)$d['poster']['id']]=$src; foreach ($d['segments'] as $s) $sourceOf[(int)$s['id']] = $src; }
        foreach (library_editorial_plans($rows, $derived,library_recipe_records($db)) as $key => $plan) {
            foreach ($plan['rows'] as $pr) { $id = $sourceOf[(int)$pr['id']] ?? (int)$pr['id']; $usage[$id]['planned'] = ($usage[$id]['planned'] ?? 0) + 1; if (isset($live[$key])) $usage[$id]['live'] = ($usage[$id]['live'] ?? 0) + 1; }
        }
        $proposals = count($live);
    } catch (Throwable $e) { error_log('library usage: '.get_class($e)); $proposals = 0; }
    $items = []; $profiles = [];
    foreach ($rows as $r) {
        $p = json_decode((string)$r['provenance'], true) ?: [];
        $profile = library_profile($r);
        $items[] = ['row' => $r, 'p' => $p, 'profile' => $profile, 'type' => library_type_of($r, $p), 'state' => library_state_of($p), 'derived' => $derived[(int)$r['id']] ?? null, 'usage' => $usage[(int)$r['id']] ?? []];
        $profiles[] = $profile;
    }
    $categories = []; $concepts = []; $types = array_fill_keys(array_keys(library_type_labels()), 0);
    $labels = reusable_background_categories(); $conceptLabels = library_concept_labels();
    foreach ($items as $it) {
        $c = (string)($it['p']['category'] ?? 'other'); $categories[$c] = ($categories[$c] ?? 0) + 1;
        foreach (array_keys($it['profile']['concepts']) as $k) $concepts[$k] = ($concepts[$k] ?? 0) + 1;
        $types[$it['type']]++;
    }
    arsort($concepts);
    $q = trim((string)($f['q'] ?? ''));
    $order = $q !== '' ? library_search_scores($profiles, $q) : null;
    $sel = [];
    foreach ($items as $i => $it) {
        if ($order !== null && !isset($order[$i])) continue;
        if (($f['category'] ?? '') !== '' && ($it['p']['category'] ?? 'other') !== $f['category']) continue;
        if (($f['concept'] ?? '') !== '' && !isset($it['profile']['concepts'][$f['concept']])) continue;
        if (($f['type'] ?? '') !== '' && $it['type'] !== $f['type']) continue;
        if (($f['state'] ?? '') !== '' && $it['state'] !== $f['state']) continue;
        $sel[$i] = $order[$i] ?? 0;
    }
    if ($order !== null) arsort($sel);
    $ids = array_keys($sel);
    $pages = max(1, (int)ceil(count($ids) / LIBRARY_PAGE_SIZE));
    $page = max(1, min($pages, (int)($f['page'] ?? 1)));
    $pageItems = array_map(static fn($i) => $items[$i] + ['score' => $sel[$i]], array_slice($ids, ($page - 1) * LIBRARY_PAGE_SIZE, LIBRARY_PAGE_SIZE));
    return ['items' => $pageItems, 'filtered' => count($ids), 'stats' => library_stats($rows) + ['proposals' => $proposals, 'feeding' => count(array_filter($usage, static fn($u) => !empty($u['live'])))],
        'categories' => array_map(static fn($k, $n) => ['key' => $k, 'label' => $labels[$k] ?? $k, 'count' => $n], array_keys($categories), $categories),
        'concepts' => array_slice(array_map(static fn($k, $n) => ['key' => $k, 'label' => $conceptLabels[$k] ?? $k, 'count' => $n], array_keys($concepts), $concepts), 0, 18),
        'types' => $types, 'page' => $page, 'pages' => $pages, 'query_concepts' => $q !== '' ? library_concepts_in($q) : []];
}

/** Apply an operator's metadata edit to one shared original (atomic JSON patch). */
function library_shared_update(PDO $db, int $id, array $changes, int $actor): void {
    $q = $db->prepare("SELECT * FROM starter_assets WHERE id=? AND concept='chatgpt-background' AND role='background' AND status='accepted' FOR UPDATE");
    $db->beginTransaction();
    try {
        $q->execute([$id]); $r = $q->fetch(PDO::FETCH_ASSOC);
        if (!$r) throw new InvalidArgumentException('Recurso no disponible.');
        $p = json_decode((string)$r['provenance'], true) ?: [];
        if (array_key_exists('title', $changes)) { $t = trim((string)$changes['title']); if ($t === '' || mb_strlen($t) > 160 || !preg_match('//u', $t)) throw new InvalidArgumentException('Revisa el nombre.'); $p['display_title'] = $t; }
        if (array_key_exists('category', $changes)) { $c = (string)$changes['category']; if (!isset(reusable_background_categories()[$c])) throw new InvalidArgumentException('Categoría no válida.'); $p['category'] = $c; }
        if (array_key_exists('description', $changes)) { $d = trim((string)$changes['description']); if (mb_strlen($d) > 600 || !preg_match('//u', $d)) throw new InvalidArgumentException('Descripción demasiado larga.'); $p['description'] = $d; }
        if (array_key_exists('tags', $changes)) $p['tags'] = library_clean_tags(is_array($changes['tags']) ? $changes['tags'] : explode(',', (string)$changes['tags']));
        if (!empty($changes['add_tags'])) $p['tags'] = library_clean_tags(array_merge((array)($p['tags'] ?? []), explode(',', (string)$changes['add_tags'])));
        if (!empty($changes['remove_tags'])) { $drop = array_map('library_fold', explode(',', (string)$changes['remove_tags'])); $p['tags'] = array_values(array_filter((array)($p['tags'] ?? []), static fn($t) => !in_array(library_fold((string)$t), $drop, true))); }
        if (!empty($changes['reanalyze'])) { unset($p['semantic'], $p['visual'], $p['derived']); }
        $p['edited_by'] = $actor; $p['edited_at'] = gmdate('c');
        $db->prepare('UPDATE starter_assets SET provenance=? WHERE id=?')->execute([json_encode($p, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $id]);
        $db->commit();
    } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
}

function library_clean_tags(array $tags): array {
    $out = [];
    foreach ($tags as $t) { $t = mb_strtolower(trim((string)$t)); if ($t === '' || mb_strlen($t) > 60 || !preg_match('//u', $t)) continue; $out[$t] = $t; }
    return array_slice(array_values($out), 0, 30);
}

/** Retire originals from the shared library (file and history are kept; proposals using them are retired by the next refresh). */
function library_shared_retire(PDO $db, array $ids): int {
    $q = $db->prepare("UPDATE starter_assets SET status='retired' WHERE id=? AND concept='chatgpt-background' AND role='background' AND status='accepted'");
    $n = 0; foreach ($ids as $id) { $q->execute([(int)$id]); $n += $q->rowCount(); }
    return $n;
}

/** Additional platform-only creative files: source frames, derived resources and rendered compositions.
 * Excludes the original import collection above and all brand_resources (tenant-private).
 */
function library_global_generated_view(PDO $db,int $page=1):array {
 $rows=$db->query("SELECT id,concept,role,status,filename,mime,bytes,width,height,duration_ms,provenance FROM starter_assets WHERE NOT (concept='chatgpt-background' AND role='background') AND mime IN ('image/png','image/jpeg','video/mp4') AND status='accepted' ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
 $items=[];$missing=0;
 foreach($rows as $r){
  try{$path=starter_library_path($r);if(is_link($path)||!is_file($path)||filesize($path)!==(int)$r['bytes']){$missing++;continue;}}catch(RuntimeException $e){$missing++;continue;}
  $items[]=$r;
 }
 $total=count($items);$pages=max(1,(int)ceil($total/LIBRARY_PAGE_SIZE));$page=max(1,min($page,$pages));
 return ['total'=>$total,'missing'=>$missing,'page'=>$page,'pages'=>$pages,'items'=>array_slice($items,($page-1)*LIBRARY_PAGE_SIZE,LIBRARY_PAGE_SIZE)];
}
