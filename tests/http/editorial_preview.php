<?php
declare(strict_types=1);
// Exercise the actual authenticated HTTP endpoint in an independent PHP process:
// loading the renderer from a gallery/unit test can mask missing dependencies.
require __DIR__.'/lib.php';
require_once TEST_ROOT.'/src/EditorialPresets.php';

$db = test_db_fresh();
$tenant = test_tenant($db, 'Editorial preview test');
$password = http_user($db, $tenant, 'editorial@example.test');
$env = new HttpEnv($db);
$client = new HttpClient($env);

$checkPng = static function (array $response, string $label, int $height): void {
    check($response['status'] === 200, $label.' HTTP '.$response['status']);
    check(str_contains(strtolower($response['headers']), 'content-type: image/png'), $label.' PNG content type');
    $size = @getimagesizefromstring($response['body']);
    check($size && $size['mime'] === 'image/png' && $size[0] === 360 && $size[1] === $height, $label.' valid PNG dimensions');
};

try {
    check($client->get('editorial-preview.php?id=menu')['status'] === 403, 'anonymous preview denied');
    $client->login('editorial@example.test', $password);
    $entries = editorial_template_entries();
    $presets = editorial_presets();
    $total = 0;
    $menuPng = null;
    foreach ($entries as $entry) {
        $id = $entry['id'];
        $format = $presets[$id]['format'];
        [$w, $h] = DESIGN_FORMATS[$format];
        $height = (int)round($h * 360 / $w);
        for ($page = 0; $page < $entry['pages']; $page++) {
            $url = 'editorial-preview.php?'.http_build_query(['id'=>$id, 'page'=>$page]);
            $response = $client->get($url);
            $checkPng($response, "$id page $page", $height);
            if ($id === 'menu' && $page === 0) $menuPng = $response['body'];
            $total++;
        }
        check($client->get('editorial-preview.php?'.http_build_query(['id'=>$id, 'page'=>$entry['pages']]))['status'] === 404, "$id rejects nonexistent page");
        if (!empty($entry['vector'])) {
            $response = $client->get($entry['preview']);
            check($response['status'] === 200 && str_contains(strtolower($response['headers']), 'content-type: image/svg+xml'), "$id native SVG");
            $xml = new DOMDocument();
            check($xml->loadXML($response['body'], LIBXML_NONET) && $xml->documentElement->localName === 'svg', "$id well-formed SVG");
        }
    }

    // The failed gallery cards also need to work at the destination aspect.
    foreach (['menu', 'newspaper-story', 'brand-manifesto'] as $id) {
        foreach (['1:1'=>360, '4:5'=>450, '9:16'=>640] as $aspect=>$height) {
            $url = 'editorial-preview.php?'.http_build_query(['id'=>$id, 'aspect'=>$aspect]);
            $checkPng($client->get($url), "$id at $aspect", $height);
        }
    }
    $url = 'editorial-preview.php?id=menu';
    $second = $client->get($url);
    check($menuPng !== null && $second['status'] === 200 && $menuPng === $second['body'], 'cached preview matches fresh PNG');
    check(count(glob($env->dir.'/assets/previews/*.png') ?: []) >= $total, 'preview cache populated in isolated asset root');
    check($client->get('editorial-preview.php?id=not-a-template')['status'] === 404, 'unknown preset rejected');
    echo "Editorial preview HTTP: ".count($entries)." presets, $total PNG pages, ".test_checks()." checks OK\n";
} finally {
    $env->stop();
}
