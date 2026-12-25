<?php
declare(strict_types=1);
require_once __DIR__.'/CreativeDirector.php';
require_once __DIR__.'/CarouselSequence.php';
require_once __DIR__.'/DesignQuality.php';
require_once __DIR__.'/ImageEngine.php';
require_once __DIR__.'/BrandKit.php';
require_once __DIR__.'/Campaigns.php';
require_once __DIR__.'/CreativeSources.php';
require_once __DIR__.'/NetworkProfiles.php';
require_once __DIR__.'/LicenseRegistry.php';
require_once __DIR__.'/ContentLanguage.php';
require_once __DIR__.'/LanguageDetect.php';

/**
 * Graphic department workflow, end to end:
 *   brief → three art-directed proposals (reviewed and auto-corrected)
 *         → image jobs for the generated pictures (filled in when ready)
 *         → choose / adapt to another format → Design Studio draft
 *         → server export (JPEG at Instagram size) attached to the draft.
 * Everything is tenant- and brand-scoped.
 */

function design_brand_row(PDO $db, int $tenant, int $brand): array {
    $s = $db->prepare('SELECT id,name,context FROM brands WHERE id=? AND tenant_id=? AND '.workspace_public_brand_sql());
    $s->execute([$brand, $tenant]);
    return $s->fetch() ?: throw new InvalidArgumentException('Marca no disponible');
}

/** Is any engine able to generate images right now (no cost)? */
function design_engine_available(PDO $db, array $config): bool {
    try { image_engine_route($db, $config, 'generate'); return true; } catch (Throwable) { return false; }
}

function design_brief_create(PDO $db, array $config, int $tenant, int $brand, int $user, array $input, int $variation = 0): int {
    if(!brand_access_allows($brand,'editor'))throw new InvalidArgumentException('Marca no disponible');
    $row = design_brand_row($db, $tenant, $brand);
    $brief = cd_brief($input);
    if(!empty($input['campaign_origin'])){if(!is_array($input['campaign_origin']))throw new InvalidArgumentException('Origen inválido');$origin=$input['campaign_origin'];$p=campaign_origin($db,$tenant,$brand,(int)($origin['job']??0),(int)($origin['piece']??-1));$brief['campaign_origin']=['job'=>(int)$origin['job'],'piece'=>(int)$origin['piece']];if(empty($input['starter_keep_caption'])||empty($brief['social_caption']))$brief['social_caption']=mb_substr(trim($p['caption']),0,2200);}
    $allowed = array_map('intval', array_column(brand_images($db, $tenant, $brand), 'id'));
    if (array_diff($brief['photos'], $allowed)) throw new InvalidArgumentException('Una de las fotografías no pertenece a esta marca');
    $sources=creative_sources($db,$tenant,$brand);
    if(!$brief['photos']&&$brief['image_mode']==='auto'){
        $piece=['title'=>$brief['headline'],'visuals'=>$brief['visual'].' '.$brief['body']];
        $eligible=$sources;
        if(!($config['stock_auto']??true)||!empty($config['image_engine_secrets'])||in_array($brief['piece'],['infographic','quote'],true))$eligible=array_values(array_diff($eligible,['stock']));
        try{$pick=creative_pick_resource($db,$config,$tenant,$brand,$user,$piece,'image',1080,$brief['format']==='story'?1920:1350,$eligible);
          if($pick){$brief['photos'][]=(int)$pick['resource'];$brief['selected_source']=$pick;}
        }catch(Throwable $e){error_log('Design creative selection: '.get_class($e));}
    }
    if($brief['image_mode']==='generate'&&!in_array('ai',$sources,true))throw new InvalidArgumentException('La generación con IA está desactivada para esta marca. Revisa sus fuentes creativas.');
    $kit = brand_kit($db, $tenant, $brand);
    require_once __DIR__.'/BrandSemantics.php';
    $semantic=brand_semantic(brand_profile($db,$tenant,$brand));
    $engine = (empty($brief['pack_style'])||in_array($brief['pack_style'],['newspaper','editorial_series'],true))&&empty($input['reuse_only'])&&in_array('ai',$sources,true)&&design_engine_available($db, $config);
    $sequence=[];try{$sequence=carousel_sequence_resources($db,$tenant,$brand,$user,$brief);}catch(Throwable $e){error_log('Design sequence: '.get_class($e));}
    $proposals = cd_proposals($brief, ['kit' => $kit, 'brand' => $row, 'semantic' => $semantic, 'engine' => $engine, 'variation' => $variation]);
    $resolve = design_media_resolver($db, $tenant, $brand);
    $db->beginTransaction();
    try {
        $db->prepare('INSERT INTO design_briefs(tenant_id,brand_id,user_id,brief,variation) VALUES(?,?,?,?,?)')
            ->execute([$tenant, $brand, $user, json_encode($brief + ['engine' => $engine], JSON_UNESCAPED_UNICODE), $variation]);
        $briefId = (int)$db->lastInsertId();
        foreach ($proposals as $p) {
            [$doc, $changes] = design_autofix(carousel_sequence_decorate($p['document'],cd_pages_copy($brief),$sequence), $resolve);
            $quality = design_quality($doc, $resolve);
            $meta = ['name' => $p['name'], 'family' => $p['family'], 'strategy' => $p['strategy'], 'palette' => $p['palette'], 'fonts' => $p['fonts'],
                'sequence_resources'=>$sequence,'creative_concept'=>$p['creative_concept']??null,'rationale' => $p['rationale'], 'autofix' => $changes, 'quality' => $quality, 'slots' => $p['slots'], 'jobs' => [], 'diversity' => design_diversity($proposals)];
            $db->prepare('INSERT INTO design_proposals(brief_id,tenant_id,position,concept,document,meta) VALUES(?,?,?,?,?,?)')
                ->execute([$briefId, $tenant, $p['position'], $p['concept'], json_encode($doc, JSON_UNESCAPED_UNICODE), json_encode($meta, JSON_UNESCAPED_UNICODE)]);
        }
        $db->commit();
    } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
    // Image jobs after commit: a refused job must not undo the proposals; the refusal is shown on the card.
    foreach ($db->query('SELECT id,meta FROM design_proposals WHERE brief_id='.$briefId)->fetchAll() as $prow) {
        $meta = json_decode($prow['meta'], true);
        foreach ($meta['slots'] as $slot) {
            try {
                $job = image_job_enqueue($db, $config, $tenant, $brand, $user, ['operation' => $slot['operation'], 'prompt' => $slot['prompt'], 'references' => $slot['references'],
                    'width' => $slot['width'], 'height' => $slot['height'], 'proposal' => (int)$prow['id'], 'slot' => $slot['slot']]);
                $meta['jobs'][$slot['slot']] = $job;
            } catch (Throwable $e) { $meta['job_errors'][$slot['slot']] = $e->getMessage(); }
        }
        $db->prepare('UPDATE design_proposals SET meta=? WHERE id=?')->execute([json_encode($meta, JSON_UNESCAPED_UNICODE), $prow['id']]);
    }
    audit($db, $user, $tenant, 'design.brief', 'brief:'.$briefId, ['piece' => $brief['piece'], 'format' => $brief['format'], 'variation' => $variation]);
    return $briefId;
}

/** Replace slot:<name> placeholders by the generated image, in the proposal and in its draft if already chosen. */
function design_proposal_fill_slot(PDO $db, int $tenant, int $proposal, string $slot, int $resource): void {
    $focusPath = null;
    $replace = function (array $doc) use ($slot, $resource, &$focusPath): array {
        $hit = false;
        foreach ($doc['pages'] as &$pg) foreach ($pg['layers'] as &$l) if ($l['type'] === 'rect' && $l['name'] === 'slot:'.$slot) {
            $l = array_merge($l, ['type' => 'image', 'name' => 'image:'.$slot, 'resource' => $resource, 'asset' => 0, 'color' => '#ffffff']);
            if ($focusPath && ($l['fit'] ?? 'cover') === 'cover') {
                $l = array_merge($l, image_auto_focus($focusPath, (float)$l['w'], (float)$l['h']));
            }
            $hit = true;
        }
        unset($pg, $l);
        return [$doc, $hit];
    };
    $db->beginTransaction();
    try {
        $s = $db->prepare('SELECT p.*, b.brand_id FROM design_proposals p JOIN design_briefs b ON b.id=p.brief_id AND b.tenant_id=p.tenant_id WHERE p.id=? AND p.tenant_id=? FOR UPDATE');
        $s->execute([$proposal, $tenant]);
        $p = $s->fetch();
        if (!$p) { $db->commit(); return; }
        $asset = $db->prepare("SELECT filename FROM brand_resources WHERE id=? AND tenant_id=? AND brand_id=? AND mime IN ('image/jpeg','image/png')");
        $asset->execute([$resource,$tenant,(int)$p['brand_id']]);
        $filename=$asset->fetchColumn();
        if (!$filename) throw new InvalidArgumentException('La imagen no pertenece a la marca de la propuesta');
        if (is_string($filename) && preg_match('/^[a-f0-9]{48}$/D',$filename)) $focusPath=asset_root().'/'.$filename;
        [$doc, $hit] = $replace(json_decode($p['document'], true));
        $resolve = design_media_resolver($db, $tenant, (int)$p['brand_id']);
        if ($hit) {
            [$doc, $changes] = design_autofix(studio_document($doc), $resolve);
            $meta = json_decode($p['meta'], true);
            $meta['quality'] = design_quality($doc, $resolve);
            $meta['autofix'] = array_values(array_unique(array_merge($meta['autofix'] ?? [], $changes)));
            $db->prepare('UPDATE design_proposals SET document=?, meta=?, revision=revision+1 WHERE id=?')->execute([json_encode($doc, JSON_UNESCAPED_UNICODE), json_encode($meta, JSON_UNESCAPED_UNICODE), $proposal]);
        }
        // A generated asset must follow the proposal into every editable adaptation,
        // never modify a scheduled or published document.
        $q=$db->prepare("SELECT DISTINCT pub.id FROM publications pub JOIN studio_documents sd ON sd.publication_id=pub.id AND sd.tenant_id=pub.tenant_id
            WHERE pub.tenant_id=? AND pub.brand_id=? AND pub.status='draft' AND (pub.id=? OR EXISTS
            (SELECT 1 FROM audit_log a WHERE a.tenant_id=pub.tenant_id AND a.target=CONCAT('publication:',pub.id) AND a.action='design.choose'
             AND JSON_UNQUOTE(JSON_EXTRACT(a.detail,'$.proposal'))=?)) ORDER BY pub.id");
        $q->execute([$tenant,(int)$p['brand_id'],(int)($p['publication_id']??0),(string)$proposal]);
        $drafts=$q->fetchAll(PDO::FETCH_COLUMN);
        foreach($drafts as $draft){
            $q=$db->prepare("SELECT sd.document FROM studio_documents sd JOIN publications pub ON pub.id=sd.publication_id AND pub.tenant_id=sd.tenant_id WHERE sd.publication_id=? AND sd.tenant_id=? AND pub.status='draft' FOR UPDATE");
            $q->execute([$draft,$tenant]);
            if($cur=$q->fetchColumn()){
                [$d2,$hit2]=$replace(json_decode($cur,true));
                if($hit2)$db->prepare('UPDATE studio_documents SET document=?,revision=revision+1 WHERE publication_id=? AND tenant_id=?')->execute([json_encode(studio_document($d2),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$draft,$tenant]);
            }
        }
        $db->commit();
    } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
}

function design_proposal_row(PDO $db, int $tenant, int $id): array {
    $s = $db->prepare('SELECT p.*, b.brand_id, b.brief, b.variation FROM design_proposals p JOIN design_briefs b ON b.id=p.brief_id AND b.tenant_id=p.tenant_id WHERE p.id=? AND p.tenant_id=?');
    $s->execute([$id, $tenant]);
    $p=$s->fetch();if(!$p||!brand_access_allows((int)$p['brand_id']))throw new InvalidArgumentException('Propuesta no disponible');return $p;
}

/** Caption for the draft: headline, body and CTA in the client's words. */
function design_caption(array $brief): string {
    if(isset($brief['social_caption'])&&is_string($brief['social_caption'])&&trim($brief['social_caption'])!=='')return mb_substr($brief['social_caption'],0,2200);
    $parts = array_filter([$brief['headline'], $brief['body'], $brief['points'] ? '· '.implode("\n· ", $brief['points']) : '', $brief['cta'],
        !empty($brief['stock']['required']) ? 'Foto: '.$brief['stock']['attribution'] : '']); // licence obligation (CC BY)
    return mb_substr(implode("\n\n", $parts), 0, 2200);
}

/** Create (once) the Design Studio draft of a proposal, optionally adapted to another format. Returns publication id. */
function design_proposal_choose(PDO $db, array $config, int $tenant, int $user, int $proposal, ?string $format = null, ?string $network = null, ?string $caption = null, bool $editableOnly=false): int {
    $p = design_proposal_row($db, $tenant, $proposal);
    if(!brand_access_allows((int)$p['brand_id'],'editor'))throw new InvalidArgumentException('Sin permiso de edición');
    $brief = json_decode($p['brief'], true);
    $doc = json_decode($p['document'], true);
    $originalNetwork=$brief['platform']??'instagram';$changedNetwork=$network!==null&&$network!==$originalNetwork;
    if($network!==null){$format=studio_network_format($network,$format??studio_network_default($network,$brief['format']));$brief['platform']=$network;}
    if($caption!==null&&mb_strlen($caption)>2200)throw new InvalidArgumentException('Texto demasiado largo');
    $adapted=$changedNetwork||($format!==null&&$format!==$brief['format'])||$caption!==null;
    if ($format !== null && ($format !== $brief['format'] || ($changedNetwork && $p['concept'] === 'composition'))) {
        if (!isset(CD_FORMATS[$format])) throw new InvalidArgumentException('Formato no válido');
        $doc = design_adapt($db, $config, $tenant, $p, $format, $brief['platform']);
        $brief['format'] = $format;
    }
    $pubFormat = studio_network_publication_format($brief['platform']??'instagram',$brief['format']);
    $db->beginTransaction();
    try {
        $lock=$db->prepare('SELECT id FROM tenants WHERE id=? AND active=1 FOR UPDATE');$lock->execute([$tenant]);if(!$lock->fetchColumn())throw new InvalidArgumentException('Cliente no disponible.');
        if(!$adapted){
            $fresh=$db->prepare('SELECT document FROM design_proposals WHERE id=? AND tenant_id=? FOR UPDATE');$fresh->execute([$proposal,$tenant]);
            $currentDocument=$fresh->fetchColumn();if(!is_string($currentDocument))throw new InvalidArgumentException('Propuesta no disponible.');
            $doc=json_decode($currentDocument,true,512,JSON_THROW_ON_ERROR);
            $q=$db->prepare('SELECT p.publication_id, pub.status FROM design_proposals p LEFT JOIN publications pub ON pub.id=p.publication_id AND pub.tenant_id=p.tenant_id WHERE p.id=? AND p.tenant_id=? FOR UPDATE');
            $q->execute([$proposal,$tenant]);$current=$q->fetch();if(!$current)throw new InvalidArgumentException('Propuesta no disponible.');
            if(!empty($current['publication_id'])){
                if($editableOnly){
                    if($current['status']==='draft'){$db->commit();return (int)$current['publication_id'];}
                    // Preserve the published/scheduled original and its campaign association.
                    $adapted=true;
                }else{
                    if(!in_array($current['status'],[null,'purged','cancelled'],true)){$db->commit();return (int)$current['publication_id'];}
                    $db->prepare('UPDATE design_proposals SET publication_id=NULL WHERE id=? AND tenant_id=?')->execute([$proposal,$tenant]);
                }
            }
        }
        if($editableOnly&&$adapted&&$caption===null){
            $q=$db->prepare("SELECT p.id FROM audit_log a JOIN publications p ON a.target=CONCAT('publication:',p.id) AND p.tenant_id=a.tenant_id JOIN studio_documents d ON d.publication_id=p.id AND d.tenant_id=p.tenant_id WHERE a.tenant_id=? AND p.brand_id=? AND p.status='draft' AND p.platform=? AND a.action='design.choose' AND JSON_UNQUOTE(JSON_EXTRACT(a.detail,'$.proposal'))=? AND JSON_UNQUOTE(JSON_EXTRACT(a.detail,'$.format'))=? AND JSON_UNQUOTE(JSON_EXTRACT(a.detail,'$.gallery_editable'))='true' ORDER BY p.id DESC LIMIT 1");
            $q->execute([$tenant,$p['brand_id'],$brief['platform']??'instagram',(string)$proposal,$brief['format']]);
            if($existing=$q->fetchColumn()){$db->commit();return (int)$existing;}
        }
        $db->prepare("INSERT INTO publications(tenant_id,brand_id,caption,platform,format,status,content_language) VALUES(?,?,?,?,?,'draft',?)")->execute([$tenant, $p['brand_id'], $caption??design_caption($brief), $brief['platform']??'instagram', $pubFormat, $caption===null?($brief['content_language']??studio_detect_language(design_caption($brief))):studio_detect_language($caption)]);
        $pub = (int)$db->lastInsertId();
        $db->prepare('INSERT INTO studio_documents(publication_id,tenant_id,document,revision) VALUES(?,?,?,1)')->execute([$pub, $tenant, json_encode($doc, JSON_UNESCAPED_UNICODE)]);
        if(!$adapted&&isset($brief['campaign_origin']))campaign_bind_publication($db,$tenant,(int)$p['brand_id'],(int)$brief['campaign_origin']['job'],(int)$brief['campaign_origin']['piece'],$pub);
        if (!$adapted) $db->prepare('UPDATE design_proposals SET publication_id=? WHERE id=? AND publication_id IS NULL')->execute([$pub, $proposal]);
        audit($db, $user, $tenant, 'design.choose', 'publication:'.$pub, ['proposal' => $proposal, 'format' => $brief['format'],'platform'=>$brief['platform']??'instagram','adapted'=>$adapted,'gallery_editable'=>$editableOnly]);
        $db->commit();
    } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
    return $pub;
}

/** Rebuild the same concept, palette and pictures for another format (re-composed, never stretched). */
function design_adapt(PDO $db, array $config, int $tenant, array $p, string $format, ?string $network = null): array {
    $brief = json_decode($p['brief'], true);
    $editorialContext=array_intersect_key($brief,array_flip(['editorial_play','creative_concept']));
    $brief['format'] = $format;
    if($network!==null){studio_network($network);$brief['platform']=$network;}
    if (in_array($format,['carousel','vertical_carousel'],true) && !$brief['points'] && $brief['body'] === '') $brief['body'] = $brief['headline'];
    $brief = cd_brief($brief) + $editorialContext;
    if ($p['concept'] === 'composition') {
        // Composed again for the new frame with the same picture and message, not stretched.
        require_once __DIR__.'/CompositionEngine.php';
        $made = composition_proposal($brief, brand_visual_kit($db, $tenant, (int)$p['brand_id']), design_media_resolver($db, $tenant, (int)$p['brand_id']), 'design:'.(int)$p['id'].':'.$format.':'.$brief['platform']);
        if (!$made) throw new InvalidArgumentException('No hay una composición con suficiente calidad para este formato. Edita el diseño o acorta el texto.');
        return $made['document'];
    }
    $meta = json_decode($p['meta'], true);
    $row = design_brand_row($db, $tenant, (int)$p['brand_id']);
    $kit = brand_kit($db, $tenant, (int)$p['brand_id']);
    $images = [];
    foreach (json_decode($p['document'], true)['pages'][0]['layers'] as $l) if ($l['type'] === 'image' && str_starts_with($l['name'], 'image:')) $images[substr($l['name'], 6)] = ['mode' => 'resource', 'resource' => $l['resource']];
    $c = ['frame' => cd_frame($format), 'piece' => $brief['piece'], 'images' => $images, 'logo' => $kit['logo'] ?? null, 'logo_aspect'=>(float)($kit['logo_aspect']??2.4), 'handle' => (string)($kit['handle'] ?? ''), 'brand_name'=>(string)$row['name'],
        'points' => $brief['points'], 'stats' => $brief['stats'], 'variation' => (int)$p['variation'], 'fonts' => $meta['fonts'], 'pal' => $meta['palette']];
    $pages = [];
    $copies = cd_pages_copy($brief);
    foreach ($copies as $i => $pc) { $c['copy'] = $pc; $pages[] = cd_build_page($p['concept'], $c, $i, count($copies)); }
    $base=studio_document(['format' => cd_frame($format)['format'], 'pages' => $pages]);
    $ids=[];foreach(json_decode($p['document'],true)['pages'] as $pg)foreach($pg['layers'] as $l)if($l['type']==='image'&&str_starts_with($l['name'],'sequence:'))$ids[(int)substr($l['name'],9)]=(int)$l['resource'];ksort($ids);
    if($ids)$base=carousel_sequence_decorate($base,$copies,array_values($ids));
    [$doc] = design_autofix($base, design_media_resolver($db, $tenant, (int)$p['brand_id']));
    // A picture not generated yet stays a placeholder: generation for the new crop is requested explicitly by the user.
    return $doc;
}

/** Store image bytes as a publication asset (same storage as uploads). */
function design_attach_bytes(PDO $db, int $tenant, int $publication, array $files, ?int $revision=null, ?int $actor=null): array {
    $root=asset_root();if(!is_dir($root)&&!mkdir($root,0700,true))throw new RuntimeException('Almacenamiento no disponible');
    if(!$files||count($files)>10)throw new InvalidArgumentException('La publicación admite entre 1 y 10 imágenes.');
    $written=[];$ids=[];$db->beginTransaction();
    try{
        $q=$db->prepare('SELECT id FROM tenants WHERE id=? AND active=1 FOR UPDATE');$q->execute([$tenant]);if(!$q->fetchColumn())throw new InvalidArgumentException('Cliente no disponible.');
        $q=$db->prepare("SELECT brand_id FROM publications WHERE id=? AND tenant_id=? AND status='draft' FOR UPDATE");$q->execute([$publication,$tenant]);$brand=(int)$q->fetchColumn();if(!$brand)throw new InvalidArgumentException('Solo se pueden preparar borradores propios');
        $q=$db->prepare('SELECT document,revision FROM studio_documents WHERE publication_id=? AND tenant_id=? FOR UPDATE');$q->execute([$publication,$tenant]);$saved=$q->fetch();
        if($revision!==null&&(!$saved||(int)$saved['revision']!==$revision))throw new InvalidArgumentException('El diseño cambió durante la exportación. Guarda y vuelve a exportar.');
        $doc=$saved?studio_document(json_decode($saved['document'],true,512,JSON_THROW_ON_ERROR)):null;
        $sources=studio_publication_sources($db,$tenant,$publication);studio_license_assert_sources($sources);
        $q=$db->prepare('SELECT id,filename,mime,bytes FROM publication_assets WHERE publication_id=? AND tenant_id=? FOR UPDATE');$q->execute([$publication,$tenant]);$previous=$q->fetchAll();$map=[];
        $q=$db->prepare("SELECT detail FROM audit_log WHERE tenant_id=? AND target=? AND action='design.export_assets' ORDER BY id DESC LIMIT 1");$q->execute([$tenant,'publication:'.$publication]);$prior=json_decode((string)$q->fetchColumn(),true)?:[];
        $used=$doc?studio_document_media($doc)[0]:[];$obsolete=[];
        foreach($previous as $old){
            if(!in_array($old['mime'],['image/jpeg','image/png'],true))throw new InvalidArgumentException('Este borrador tiene un vídeo u otro adjunto. Usa su editor correspondiente.');
            $name=$old['filename'];if(!preg_match('/^[a-f0-9]{48}$/D',$name)||!is_file($root.'/'.$name))throw new InvalidArgumentException('Falta una imagen del borrador. Recupera el recurso antes de exportar.');
            // Keep uploaded originals and any images referenced by the editable document.
            if(in_array($name,$prior['files']??[],true)&&!in_array((int)$old['id'],$used,true)){$obsolete[]=$name;continue;}
            $q=$db->prepare('SELECT id FROM brand_resources WHERE tenant_id=? AND brand_id=? AND filename=?');$q->execute([$tenant,$brand,$name]);$rid=(int)$q->fetchColumn();
            if(!$rid){$db->prepare('INSERT INTO brand_resources(tenant_id,brand_id,filename,original_name,mime,bytes,provenance) VALUES(?,?,?,?,?,?,?)')->execute([$tenant,$brand,$name,'Original de diseño #'.$publication.' · '.$old['id'],$old['mime'],$old['bytes'],json_encode(['origin'=>'studio_edit','source_publication'=>$publication,'rights_review_required'=>true],JSON_THROW_ON_ERROR)]);$rid=(int)$db->lastInsertId();}
            $map[(int)$old['id']]=$rid;
        }
        if($doc&&$map){$changed=false;foreach($doc['pages'] as &$page){foreach($page['layers'] as &$layer){if($layer['type']==='image'&&!empty($layer['asset'])&&isset($map[$layer['asset']])){$layer['resource']=$map[$layer['asset']];$layer['asset']=0;$changed=true;}}unset($layer);}unset($page);
            if($changed)$db->prepare('UPDATE studio_documents SET document=?,revision=revision+1 WHERE publication_id=? AND tenant_id=?')->execute([json_encode(studio_document($doc),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$publication,$tenant]);
        }
        $db->prepare('DELETE FROM publication_assets WHERE publication_id=? AND tenant_id=?')->execute([$publication,$tenant]);
        $names=[];foreach($files as $i=>$bytes){
            asset_require_space(strlen($bytes));$name=bin2hex(random_bytes(24));$path=$root.'/'.$name;$written[]=$path;
            if(file_put_contents($path,$bytes)!==strlen($bytes)||!chmod($path,0600))throw new RuntimeException('Escritura incompleta');
            $db->prepare('INSERT INTO publication_assets(publication_id,tenant_id,filename,mime,bytes,position) VALUES(?,?,?,?,?,?)')->execute([$publication,$tenant,$name,'image/jpeg',strlen($bytes),$i+1]);$ids[]=(int)$db->lastInsertId();$names[]=$name;
        }
        $db->prepare("UPDATE publication_variants v JOIN studio_documents d ON d.publication_id=v.publication_id AND d.tenant_id=v.tenant_id SET v.export_revision=d.revision WHERE v.tenant_id=? AND v.publication_id=?")->execute([$tenant,$publication]);
        if($actor!==null){audit($db,$actor,$tenant,'design.export_assets','publication:'.$publication,['files'=>$names]);audit($db,$actor,$tenant,'publication.delivery_origin','publication:'.$publication,['sources'=>$sources,'design_export'=>true]);}
        $db->commit();
        // Only discard previously recorded exports, and never shared library or publication files.
        foreach($obsolete as $name){$q=$db->prepare('SELECT (SELECT COUNT(*) FROM brand_resources WHERE filename=?)+(SELECT COUNT(*) FROM publication_assets WHERE filename=?)');$q->execute([$name,$name]);if(!(int)$q->fetchColumn())@unlink($root.'/'.$name);}
        return $ids;
    }catch(Throwable $e){if($db->inTransaction()){$db->rollBack();foreach($written as $path)@unlink($path);}throw $e;}
}

/**
 * Render every page on the server (JPEG, exact Instagram size, sRGB) and attach
 * them to the draft in order. Refuses when the review finds blocking errors,
 * unless $force (the user saw the issues and decided to continue).
 */
function design_publication_export(PDO $db, int $tenant, int $user, int $publication, bool $force = false): array {
    $s = $db->prepare("SELECT p.brand_id, d.document, d.revision FROM publications p JOIN studio_documents d ON d.publication_id=p.id AND d.tenant_id=p.tenant_id WHERE p.id=? AND p.tenant_id=? AND p.status='draft'");
    $s->execute([$publication, $tenant]);
    $row = $s->fetch() ?: throw new InvalidArgumentException('Borrador sin diseño');
    if(!brand_access_allows((int)$row['brand_id'],'editor'))throw new InvalidArgumentException('Sin permiso de edición');
    $doc = studio_document(json_decode($row['document'], true));
    $resolve = design_media_resolver($db, $tenant, (int)$row['brand_id']);
    $q = design_quality($doc, $resolve);
    $pending = array_filter($q['issues'], fn($i) => $i['code'] === 'pending_image');
    if ($pending) throw new InvalidArgumentException('Hay imágenes pendientes de generar: espera a que terminen o sustitúyelas en el editor.');
    if(array_filter($q['issues'],fn($i)=>$i['code']==='missing_image'))throw new InvalidArgumentException('Una o más imágenes originales no están disponibles. Sustitúyelas en el editor antes de exportar.');
    if ($q['errors'] && !$force) throw new DomainException(json_encode($q, JSON_UNESCAPED_UNICODE));
    $r = new DesignRenderer($resolve);
    $files = [];
    foreach ($doc['pages'] as $i => $_) { $im = $r->page($doc, $i, null, 2); $files[] = $r->encode($im, 'jpeg', 92); imagedestroy($im); }
    $ids = design_attach_bytes($db, $tenant, $publication, $files,(int)$row['revision'],$user);
    audit($db, $user, $tenant, 'design.export', 'publication:'.$publication, ['pages' => count($files), 'score' => $q['score'], 'forced' => $force && $q['errors'] > 0]);
    return ['assets' => $ids, 'quality' => $q];
}

/** Instagram readiness checklist of a draft (what the official API will accept). */
function design_instagram_ready(PDO $db, int $tenant, int $publication): array {
    $s = $db->prepare('SELECT format, caption FROM publications WHERE id=? AND tenant_id=?');
    $s->execute([$publication, $tenant]);
    $p = $s->fetch() ?: throw new InvalidArgumentException('Publicación no disponible');
    $a = $db->prepare('SELECT filename, mime, bytes FROM publication_assets WHERE publication_id=? AND tenant_id=? ORDER BY position');
    $a->execute([$publication, $tenant]);
    $assets = $a->fetchAll();
    $checks = [];
    $checks[] = ['ok' => count($assets) >= 1 && count($assets) <= ($p['format'] === 'story' ? 1 : 10), 'label' => count($assets).' imagen(es) adjunta(s)'.($p['format'] === 'story' ? ' (story: 1)' : ' (feed/carrusel: 1–10)')];
    $dimsOk = true; $sizeOk = true;
    foreach ($assets as $x) {
        $d = @getimagesize(asset_root().'/'.$x['filename']);
        $ratio = $d ? $d[0] / $d[1] : 0;
        if (!$d || $x['mime'] !== 'image/jpeg' || $d[0] < 320 || $d[0] > 1440 || ($p['format'] === 'story' ? abs($ratio - 9 / 16) > 0.01 : ($ratio < 0.8 - 0.005 || $ratio > 1.91))) $dimsOk = false;
        if ($x['bytes'] > 8 * 1024 * 1024) $sizeOk = false;
    }
    $checks[] = ['ok' => $dimsOk && $assets, 'label' => 'JPEG con proporción admitida por Instagram ('.($p['format'] === 'story' ? '9:16' : '4:5 a 1,91:1').')'];
    $checks[] = ['ok' => $sizeOk, 'label' => 'Cada imagen ocupa menos de 8 MB'];
    $tags = preg_match_all('/#[\p{L}\p{N}_]+/u', (string)$p['caption']);
    $checks[] = ['ok' => mb_strlen((string)$p['caption']) <= 2200 && $tags <= 30, 'label' => 'Texto de hasta 2.200 caracteres y 30 hashtags'];
    return ['ready' => !in_array(false, array_column($checks, 'ok'), true), 'checks' => $checks];
}
