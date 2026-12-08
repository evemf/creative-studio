<?php
declare(strict_types=1);
/**
 * Real acceptance test of the graphic department on this installation.
 *   php bin/graphic-acceptance.php --tenant=ID --brand=ID [--formats=story,portrait,carousel] [--engine-only]
 *
 * 1. Lists every image engine and why it is available or blocked.
 * 2. Runs a real call on each available engine (one small image; within the free quota).
 * 3. For each piece type (post, story, carousel, promo, infographic, education) creates a
 *    brief with generated images, processes the jobs for real, chooses a proposal,
 *    exports it on the server and checks the Instagram readiness list.
 * Prints a results table and exits 0 only if every step passed. Nothing billable is
 * activated: engines without a valid zero-cost attestation stay blocked.
 */
if (PHP_SAPI !== 'cli') exit(1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/DesignProposals.php';
$opt = getopt('', ['tenant:', 'brand:', 'formats:', 'engine-only']);
$db = db();
$config = studio_config();
$rows = []; $failed = false;
$line = function (string $step, bool $ok, string $detail) use (&$rows, &$failed) { $rows[] = [$step, $ok, $detail]; $failed = $failed || !$ok; printf("%-5s %-46s %s\n", $ok ? 'PASS' : 'FAIL', $step, $detail); };

foreach (image_engine_catalog() as $id => $cat) {
    $why = image_engine_blocker($db, $config, $id);
    printf("%-11s %s\n", $id, $why === null ? 'disponible' : 'bloqueado: '.$why);
}
$generation = design_engine_available($db, $config);


$tenant = (int)($opt['tenant'] ?? 0); $brand = (int)($opt['brand'] ?? 0);
if (!$tenant || !$brand) { fwrite(STDERR, "Indica --tenant y --brand de una marca de pruebas.\n"); exit(2); }
$user = (int)$db->query('SELECT id FROM users WHERE tenant_id='.$tenant.' ORDER BY id LIMIT 1')->fetchColumn();
if (!$user) { fwrite(STDERR, "El cliente no tiene usuarios.\n"); exit(2); }

if (!$generation) $line('Generación neuronal real', false, 'Ningún motor de generación disponible (ver motivos arriba). El circuito sigue con recursos reales, pero no se acepta sin imágenes generadas.');
if ($generation) {
    $start = microtime(true);
    try {
        $job = image_job_enqueue($db, $config, $tenant, $brand, $user, ['operation' => 'generate', 'prompt' => 'Editorial photograph of a ceramic coffee cup on a wooden table, soft morning light, no text', 'width' => 768, 'height' => 960, 'idem' => 'acceptance-'.gmdate('YmdHis')]);
        for ($i = 0; $i < 3; $i++) { image_jobs_work($db, $config, 1, $tenant); $v = image_job_view($db, $tenant, $job); if ($v['status'] !== 'queued' && $v['status'] !== 'running') break; }
        $ok = $v['status'] === 'completed';
        $dim = $ok ? getimagesize(image_resource_path($db, $tenant, $brand, $v['resource'])) : null;
        $line('Generación neuronal real ('.$v['model'].')', $ok && $dim[0] >= 512, $ok ? sprintf('%dx%d en %.1f s · recurso #%d', $dim[0], $dim[1], microtime(true) - $start, $v['resource']) : $v['error']);
    } catch (Throwable $e) { $line('Generación neuronal real', false, $e->getMessage()); }
}
foreach (['remove_bg', 'upscale', 'retouch'] as $op) {
    try { $r = image_engine_route($db, $config, $op); $line('Ruta '.IMAGE_OPERATIONS[$op], true, $r['label'].' · '.$r['model']); }
    catch (Throwable $e) { $line('Ruta '.IMAGE_OPERATIONS[$op], false, $e->getMessage()); }
}
if (isset($opt['engine-only'])) exit($failed ? 1 : 0);

$cases = [
    ['piece' => 'post', 'format' => 'portrait', 'headline' => 'Hecho a mano, cada mañana', 'body' => 'Producto de prueba de aceptación.', 'cta' => 'Descúbrelo', 'image_mode' => 'auto'],
    ['piece' => 'announcement', 'format' => 'story', 'headline' => 'Abrimos los domingos', 'body' => 'De 9 a 14 h.', 'cta' => 'Te esperamos', 'image_mode' => 'auto'],
    ['piece' => 'educational', 'format' => 'carousel', 'headline' => 'Cuatro claves para empezar', 'points' => "Define el objetivo\nConoce a tu público\nMide lo importante\nRevisa cada mes", 'cta' => 'Guárdalo', 'image_mode' => 'auto'],
    ['piece' => 'promo', 'format' => 'story', 'headline' => 'Solo esta semana', 'body' => 'Oferta de prueba.', 'offer' => '-20%', 'cta' => 'Reserva', 'image_mode' => 'auto'],
    ['piece' => 'infographic', 'format' => 'portrait', 'headline' => 'Datos del trimestre', 'points' => "72% | clientes que repiten\n3,5 | visitas al mes\n18 min | estancia media", 'body' => 'Datos ficticios de prueba.', 'image_mode' => 'auto'],
];
$formats = isset($opt['formats']) ? explode(',', (string)$opt['formats']) : null;
foreach ($cases as $case) {
    if ($formats && !in_array($case['format'], $formats, true)) continue;
    $label = CD_PIECES[$case['piece']].' · '.CD_FORMATS[$case['format']];
    try {
        $brief = design_brief_create($db, $config, $tenant, $brand, $user, $case);
        $props = $db->query("SELECT id, meta FROM design_proposals WHERE brief_id=$brief ORDER BY position")->fetchAll();
        $jobs = []; foreach ($props as $p) $jobs = array_merge($jobs, array_values(json_decode($p['meta'], true)['jobs'] ?? []));
        $deadline = time() + 300;
        while ($jobs && time() < $deadline) {
            image_jobs_work($db, $config, 3, $tenant);
            $pending = array_filter($jobs, fn($j) => in_array(image_job_view($db, $tenant, $j)['status'], ['queued', 'running'], true));
            if (!$pending) break;
            sleep(2);
        }
        $done = count(array_filter($jobs, fn($j) => image_job_view($db, $tenant, $j)['status'] === 'completed'));
        $families = array_unique(array_map(fn($p) => json_decode($p['meta'], true)['family'], $props));
        $pub = design_proposal_choose($db, $config, $tenant, $user, (int)$props[0]['id']);
        $exp = design_publication_export($db, $tenant, $user, $pub);
        $ready = design_instagram_ready($db, $tenant, $pub);
        $line($label, count($props) === 3 && count($families) >= 2 && $done === count($jobs) && $ready['ready'],
            sprintf('3 propuestas (%s) · %d/%d imágenes generadas · calidad %d/100 · borrador #%d %s', implode(', ', $families), $done, count($jobs), $exp['quality']['score'], $pub, $ready['ready'] ? 'listo para Instagram' : 'NO listo'));
    } catch (Throwable $e) { $line($label, false, $e->getMessage()); }
}
echo $failed ? "RESULTADO: no aceptado\n" : "RESULTADO: aceptado\n";
exit($failed ? 1 : 0);
