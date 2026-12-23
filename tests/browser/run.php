<?php
declare(strict_types=1);
/**
 * Runs every browser suite against an isolated instance (fresh *_test database,
 * temporary storage, PHP built-in server, local simulated LLM for campaign text).
 *   STUDIO_TEST_DSN=... php tests/browser/run.php
 * Requires Node, the `playwright` package and Chrome (/usr/bin/google-chrome).
 */
require __DIR__.'/../http/lib.php';

$db = test_db_fresh();
$llmPort = 19000 + random_int(0, 900);
$llm = proc_open([PHP_BINARY, '-S', '127.0.0.1:'.$llmPort, TEST_ROOT.'/tests/http/fake_llm.php'], [1 => ['file', '/dev/null', 'a'], 2 => ['file', '/dev/null', 'a']], $p);
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $llmPort); $i++) usleep(100000);
$env = new HttpEnv($db, ['allow_api' => true, 'ollama_owned_hardware_confirmed' => true, 'ollama_url' => 'http://127.0.0.1:'.$llmPort, 'allow_media_conversion' => is_executable('/usr/local/bin/ffmpeg') || is_executable('/usr/bin/ffmpeg'),
    'ffmpeg_binary' => is_executable('/usr/local/bin/ffmpeg') ? '/usr/local/bin/ffmpeg' : '/usr/bin/ffmpeg']);
$db->exec("INSERT INTO ai_models(provider,model,label,cost_class,enabled,kind,capability) VALUES('ollama','simulado','LLM simulado de pruebas','self_hosted',1,'llm','text')");
$t = test_tenant($db, 'Estudio de pruebas');
$pw = http_user($db, $t, 'browser@example.test', 'owner', true);
$db->prepare('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)')->execute([$t, 'Cafè Gràcia', 'Cafetería de especialidad en Barcelona. Tono cercano.']);
$brand = (int)$db->lastInsertId();
$db->prepare("INSERT INTO jobs(tenant_id,brand_id,brief,results) VALUES(?,?,?,'{}')")->execute([$t, $brand, 'Campaña de lanzamiento de la carta de invierno']);
// Trivia bank fixture (as discovered from public sources): one long quote, two Catalan questions.
$tq = $db->prepare('INSERT INTO trivia_items(language,kind,concept_key,question,answer,options,explanation,sources,verification,status) VALUES(?,?,?,?,?,?,?,?,?,?)');
$tsrc = json_encode([['name' => 'Wikiquote · Joan Maragall', 'url' => 'https://ca.wikiquote.org/w/index.php?oldid=1', 'license' => 'CC BY-SA 4.0']]);
$tq->execute(['ca', 'quote', 'quote:Q1', "De qui són aquestes paraules?\n«Topant de cap en una i altra soca, avançant d’esma pel camí de l’aigua, se’n ve la vaca tota sola. És cega.»", 'Joan Maragall', json_encode(['Joan Maragall', 'Jacint Verdaguer', 'Narcís Oller']), 'Paraules de Joan Maragall (1911). «La vaca cega», 1893.', $tsrc, 'cited', 'ready']);
$tq->execute(['ca', 'proverb', 'proverb:a1', 'Completa el refrany: «De mica en mica…»', 's’omple la pica', json_encode(['s’omple la pica', 'tot l’any bogeja', 'fred al nas']), 'De mica en mica, s’omple la pica. Refrany tradicional recollit a Wikiquote · Pa.', $tsrc, 'cited', 'ready']);
exec('STUDIO_CONFIG='.escapeshellarg($env->configFile).' '.escapeshellarg(PHP_BINARY).' '.escapeshellarg(TEST_ROOT.'/bin/worker.php').' --max-tasks=7 --seconds=20 --quiet');
// Fixtures: a legacy design (job 1), a manual design project (job 2), brand images and a video, upload files.
$fx = sys_get_temp_dir().'/studio-fx-'.bin2hex(random_bytes(3));
@mkdir($fx, 0700, true);
$img = function (string $path, array $rgb, int $w = 640, int $h = 640): void { $i = imagecreatetruecolor($w, $h); imagefill($i, 0, 0, imagecolorallocate($i, ...$rgb)); imagefilledellipse($i, (int)($w / 2), (int)($h / 2), (int)($w / 2), (int)($h / 2), imagecolorallocate($i, 255, 255, 255)); imagepng($i, $path); };
$img("$fx/foto.png", [201, 162, 39]);
$wav = ''; for ($i = 0; $i < 96000; $i++) $wav .= pack('v', (int)(8000 * sin(2 * M_PI * 440 * $i / 16000)));
file_put_contents("$fx/voz.wav", 'RIFF'.pack('V', 36 + strlen($wav)).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 16000, 32000, 2, 16).'data'.pack('V', strlen($wav)).$wav);
$ffmpeg = is_executable('/usr/local/bin/ffmpeg') ? '/usr/local/bin/ffmpeg' : '/usr/bin/ffmpeg';
exec(escapeshellarg($ffmpeg).' -loglevel error -y -f lavfi -i color=c=0x7a1f3d:s=720x1280:d=2 -pix_fmt yuv420p -c:v libx264 '.escapeshellarg("$fx/clip.mp4"));
$res = $db->prepare('INSERT INTO brand_resources(tenant_id,brand_id,filename,original_name,mime,bytes) VALUES(?,?,?,?,?,?)');
foreach ([['logo.png', 'image/png', [122, 31, 61]], ['producto.png', 'image/png', [242, 177, 52]], ['clip.mp4', 'video/mp4', null]] as [$name, $mime, $rgb]) {
    $file = bin2hex(random_bytes(24)); $path = $env->dir.'/assets/'.$file;
    $rgb ? $img($path, $rgb) : copy("$fx/clip.mp4", $path);
    if (is_file($path)) $res->execute([$t, $brand, $file, $name, $mime, filesize($path)]);
}
// Two drafts with Design Studio documents in the older format (font "system-ui", no styling keys).
$legacy = ['format' => 'square', 'pages' => [['background' => '#fff8e6', 'layers' => [['type' => 'text', 'x' => 80, 'y' => 120, 'w' => 900, 'h' => 200, 'text' => 'Carta de invierno', 'color' => '#2b2620', 'font' => 'system-ui', 'size' => 96], ['type' => 'rect', 'x' => 80, 'y' => 400, 'w' => 400, 'h' => 20, 'color' => '#c9a227']]]]];
foreach ([1, 2] as $n) {
    $db->prepare("INSERT INTO publications(tenant_id,brand_id,caption,platform,status) VALUES(?,?,?,'instagram','draft')")->execute([$t, $brand, "Borrador $n"]);
    $db->prepare('INSERT INTO studio_documents(publication_id,tenant_id,document) VALUES(?,?,?)')->execute([(int)$db->lastInsertId(), $t, json_encode($legacy)]);
}

// A composition of the engine as the third draft, plus its server export: the editor must show the same piece.
require_once TEST_ROOT.'/src/CompositionEngine.php';
$q = $db->query("SELECT id,filename FROM brand_resources WHERE original_name='producto.png'"); $product = $q->fetch();
$resolveFx = static fn(array $l) => $env->dir.'/assets/'.$product['filename'];
$fxKit = ['name' => 'Cafè Gràcia', 'colors' => ['#7a1f3d', '#f2b134', '#fbf4e6', '#24131a'], 'heading_font' => 'editorial', 'body_font' => 'modern'];
$fxKit['visual'] = brand_visual_system(['id' => $brand, 'name' => 'Cafè Gràcia'], ['tone' => 'cercano, cálido', 'editorial_style' => 'collage artesanal'], $fxKit);
$composed = composition_candidates(['title' => 'El café no te despierta: te presta energía', 'body' => 'La cafeína bloquea la señal de cansancio; cuando se va, el sueño sigue ahí.', 'kicker' => 'Cafè Gràcia', 'kit' => $fxKit, 'network' => 'instagram', 'format' => 'portrait', 'resource' => (int)$product['id'], 'photo' => photo_focus($resolveFx([])), 'seed' => 'fx', 'only' => 'collage'])[0]['document'];
$db->prepare("INSERT INTO publications(tenant_id,brand_id,caption,platform,status) VALUES(?,?,?,'instagram','draft')")->execute([$t, $brand, "El café no crea energía: la pide prestada.\n\nLa cafeína ocupa el sitio de la adenosina, la señal que nos dice que estamos cansados. Cuando se va, el cansancio sigue ahí.\n\n¿A qué hora tomas el último? #café #curiosidades"]);
$db->prepare('INSERT INTO studio_documents(publication_id,tenant_id,document) VALUES(?,?,?)')->execute([(int)$db->lastInsertId(), $t, json_encode($composed)]);
imagepng((new DesignRenderer($resolveFx))->page($composed, 0, null, 2), "$fx/composed.png");

// Shared library pack (photo, transparent sign, three-phase sequence) imported and processed by the library agent, offline.
exec('STUDIO_CONFIG='.escapeshellarg($env->configFile).' '.escapeshellarg(PHP_BINARY).' '.escapeshellarg(__DIR__.'/library-seed.php'));

$shots = getenv('STUDIO_SHOTS') ?: sys_get_temp_dir().'/studio-shots';
@mkdir($shots, 0700, true);
$vars = 'STUDIO_URL='.escapeshellarg($env->base).' STUDIO_EMAIL=browser@example.test STUDIO_PASS='.escapeshellarg($pw).' STUDIO_SHOTS='.escapeshellarg($shots).' STUDIO_FX='.escapeshellarg($fx).' NODE_PATH='.escapeshellarg((string)(getenv('NODE_PATH') ?: trim((string)shell_exec('npm root -g'))));
$results = [];
foreach (glob(__DIR__.'/'.(getenv('STUDIO_SUITE') ?: '*').'.cjs') as $suite) {
    $out = []; exec($vars.' node '.escapeshellarg($suite).' 2>&1', $out, $code);
    $results[basename($suite)] = $code;
    echo '== ', basename($suite), ($code ? ' FAIL' : ' PASS'), "\n", implode("\n", $out), "\n";
    // Server-side cause of a failure (access lines left out): the page only shows a friendly message.
    if ($code) echo implode("\n", array_slice(array_filter(explode("\n", $env->log()), static fn($l) => $l !== '' && !preg_match('/(Accepted|Closing|\[\d{3}\]: )/', $l)), -8)), "\n";
}
$out = []; exec($vars.' sh '.escapeshellarg(__DIR__.'/all-pages.sh').' 2>&1', $out, $code);
$results['all-pages.sh'] = $code;
echo '== all-pages.sh', ($code ? ' FAIL' : ' PASS'), "\n", implode("\n", $out), "\n";
$env->stop(); proc_terminate($llm); proc_close($llm);
$failed = array_keys(array_filter($results));
echo $failed ? 'Browser FAIL: '.implode(', ', $failed)."\n" : 'Browser OK ('.count($results)." suites; capturas en $shots)\n";
exit($failed ? 1 : 0);
