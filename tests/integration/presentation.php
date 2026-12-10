<?php
declare(strict_types=1);
/**
 * Presentations on a real MySQL/MariaDB: grounded outline validation, brand-styled document,
 * real rendering with the editor's renderer, PDF and PPTX exports (structure checked),
 * edit and re-render, isolation. The model is a declared local fake.
 */
require __DIR__.'/bootstrap.php';
require_once TEST_ROOT.'/src/Presentation.php';
$db = test_db_fresh();
$A = test_tenant($db, 'Sakura'); $B = test_tenant($db, 'Otra');
$db->prepare('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)')->execute([$A, 'Sakura Ramen', '']); $b = (int)$db->lastInsertId();
$db->exec("UPDATE ai_models SET enabled=1 WHERE provider='ollama' AND model='qwen3.5:9b'");
$config = ['ollama_url' => 'http://127.0.0.1:11434', 'ollama_owned_hardware_confirmed' => true];
knowledge_add($db, $A, $b, null, 'manual', 'El caldo', "El caldo\n\nNuestro caldo tonkotsu hierve durante doce horas con huesos de cerdo. Abrimos en 2019 en Gràcia.");
$reply = null;
$engine = new IntelligenceEngine($db, new CostEngine($db), $config, function (array $e, array $payload) use (&$reply) {
    $ctx = json_decode($payload['messages'][1]['content'], true);
    preg_match('/\[(S\d+#\d+)\]/', $ctx['documents'], $m);
    return ['status' => 200, 'body' => ['message' => ['content' => json_encode($reply($m[1] ?? 'S0#0'), JSON_UNESCAPED_UNICODE)], 'prompt_eval_count' => 10, 'eval_count' => 10]];
});
expect(InvalidArgumentException::class, fn() => presentation_create($db, $B, $b, 1, 'El nostre caldo', 'ca', 6), 'tenant B cannot use A brand');
expect(InvalidArgumentException::class, fn() => presentation_create($db, $A, $b, 1, 'El nostre caldo', 'ca', 30), 'slide count bounded');
$deck = fn($c) => ['title' => 'El caldo de Sakura', 'slides' => [
    ['layout' => 'cover', 'title' => 'El caldo de Sakura', 'subtitle' => 'Dotze hores de paciència', 'notes' => 'Benvinguda.'],
    ['layout' => 'section', 'title' => 'La nostra història', 'subtitle' => 'Des de Gràcia', 'notes' => ''],
    ['layout' => 'bullets', 'title' => 'Com el fem', 'bullets' => ["Bull durant dotze hores [$c]", 'Ossos de porc seleccionats', 'Cada dia a la cuina'], 'notes' => 'Explicar el procés.'],
    ['layout' => 'two_column', 'title' => 'Abans i ara', 'left' => ['Obrim el 2019', 'Un sol local'], 'right' => ['Clients fidels', 'El mateix caldo'], 'notes' => ''],
    ['layout' => 'quote', 'title' => 'El que diuen', 'quote' => 'El millor ramen del barri', 'author' => 'Un client', 'notes' => ''],
    ['layout' => 'closing', 'title' => 'Gràcies', 'subtitle' => 'Us esperem a Sakura', 'notes' => '']]];
// Invented citation refused.
$reply = fn($c) => ['title' => 'X', 'slides' => array_map(fn($s) => $s, $deck('S99#1')['slides'])];
$p0 = presentation_create($db, $A, $b, 1, 'Presentació sobre el nostre caldo', 'ca', 6);
presentation_tick($db, $config, 1, $engine, null);
check($db->query("SELECT status FROM presentations WHERE id=$p0")->fetchColumn() === 'queued', 'invented citation refused, retried later');
$db->exec("UPDATE presentations SET status='failed' WHERE id=$p0");
// Valid deck.
$reply = $deck;
$p1 = presentation_create($db, $A, $b, 1, 'Presentació sobre el nostre caldo', 'ca', 6, true, 'deck-1');
check(presentation_create($db, $A, $b, 1, 'Presentació sobre el nostre caldo', 'ca', 6, true, 'deck-1') === $p1, 'idempotent creation');
$t = microtime(true);
presentation_tick($db, $config, 1, $engine, null);
$row = $db->query("SELECT * FROM presentations WHERE id=$p1")->fetch();
check($row['status'] === 'done', 'deck done: '.$row['status'].' '.$row['error']);
echo 'Render: '.round(microtime(true) - $t, 1)." s\n";
$doc = json_decode($row['document'], true);
check($doc['format'] === 'wide' && count($doc['pages']) === 6, 'six 16:9 pages');
$overflow = 0;
foreach ($doc['pages'] as $pg) foreach ($pg['layers'] as $l) if ($l['type'] === 'text') { $tb = DesignRenderer::textBlock($l); if ($tb['height'] > $l['h'] + 1 || $tb['widest'] > $l['w'] + 1) $overflow++; }
check($overflow === 0, 'every text fits its box');
check(!str_contains($row['document'], '[S'), 'citations not printed on slides');
$file = fn(int $id) => asset_root().'/'.$db->query("SELECT filename FROM brand_resources WHERE id=$id")->fetchColumn();
$pdf = file_get_contents($file((int)$row['pdf_resource_id']));
check(str_starts_with($pdf, '%PDF-1.4') && preg_match('/\/Count 6\b/', $pdf) && str_ends_with(rtrim($pdf), '%%EOF'), 'PDF with 6 pages');
if (is_executable('/usr/bin/pdfinfo')) { exec('pdfinfo '.escapeshellarg($file((int)$row['pdf_resource_id'])).' 2>&1', $o, $rc); check($rc === 0 && preg_grep('/Pages:\s+6/', $o), 'pdfinfo accepts the PDF'); }
if ($keep = getenv('STUDIO_TEST_KEEP')) { copy($file((int)$row['pdf_resource_id']), "$keep/deck.pdf"); copy($file((int)$row['pptx_resource_id']), "$keep/deck.pptx"); }
$z = new ZipArchive(); check($z->open($file((int)$row['pptx_resource_id'])) === true, 'PPTX is a zip');
$s3 = $z->getFromName('ppt/slides/slide3.xml');
check($z->numFiles > 20 && str_contains($s3, 'Bull durant dotze hores') && str_contains($s3, 'txBox="1"') && $z->getFromName('ppt/media/bg3.jpeg') !== false, 'PPTX with editable text and backgrounds');
foreach (['[Content_Types].xml', 'ppt/presentation.xml', 'ppt/slides/slide1.xml', 'ppt/theme/theme1.xml'] as $part) { $x = new DOMDocument(); check(@$x->loadXML((string)$z->getFromName($part)), "$part is well-formed XML"); }
$z->close();
// Edit and re-render; other tenant cannot edit.
$outline = json_decode($row['outline'], true); $outline['slides'][5]['title'] = 'Moltes gràcies';
expect(InvalidArgumentException::class, fn() => presentation_edit_outline($db, $B, $p1, $outline), 'tenant B cannot edit');
presentation_edit_outline($db, $A, $p1, $outline);
presentation_tick($db, $config, 1, $engine, null);
check(str_contains((string)$db->query("SELECT document FROM presentations WHERE id=$p1")->fetchColumn(), 'Moltes gràcies'), 'edited deck re-rendered');
// No sources: clear failure.
$p2 = presentation_create($db, $A, $b, 1, 'Història de la bicicleta a Holanda', 'ca', 6);
presentation_tick($db, $config, 1, $engine, null);
check(str_contains((string)$db->query("SELECT error FROM presentations WHERE id=$p2")->fetchColumn(), 'No hay conocimiento'), 'no sources, no invented deck');
echo 'Presentation integration OK ('.test_checks()." checks; modelo simulado con transporte local declarado; render, PDF y PPTX reales)\n";
