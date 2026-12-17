<?php
declare(strict_types=1);

/**
 * Brand kit shared by Design Studio and Video Studio: palette, fonts, logo and
 * social handle. Fonts are keys mapped to system font stacks (no external font
 * downloads, so the strict CSP stays intact and exports render identically).
 */
const STUDIO_FONTS = [
    'modern' => ['Moderna · Inter', '"S-modern", system-ui, -apple-system, "Segoe UI", Roboto, sans-serif'],
    'editorial' => ['Editorial · Fraunces', '"S-editorial", Georgia, "Times New Roman", serif'],
    'impact' => ['Impacto · Archivo Black', '"S-impact", "Arial Black", "Helvetica Neue", Arial, sans-serif'],
    'rounded' => ['Redondeada · Nunito', '"S-rounded", "Trebuchet MS", "Segoe UI", sans-serif'],
    'classic' => ['Clásica · Playfair Display', '"S-classic", "Palatino Linotype", Palatino, "Book Antiqua", serif'],
    'condensed' => ['Condensada · Oswald', '"S-condensed", "Arial Narrow", "Roboto Condensed", "Helvetica Neue", sans-serif'],
    'mono' => ['Máquina · Space Mono', '"S-mono", "Courier New", ui-monospace, monospace'],
    'script' => ['Manuscrita · Caveat', '"S-script", "Segoe Script", cursive'],
    'grotesk' => ['Grotesca · Space Grotesk', '"S-grotesk", system-ui, sans-serif'],
    'display' => ['Titular serif · DM Serif Display', '"S-display", Georgia, serif'],
    'expressive' => ['Expresiva · Bricolage Grotesque', '"S-expressive", system-ui, sans-serif'],
];
/** Self-hosted OFL files (public/fonts/*.woff2 for browsers, fonts/*.ttf for the server renderer). */
function studio_font_file(string $key, int $weight): string {
    $key = isset(STUDIO_FONTS[$key]) ? $key : 'modern';
    $weight = $weight >= 700 ? 800 : ($weight >= 500 ? 600 : 400);
    return dirname(__DIR__).'/fonts/'.$key.'-'.$weight.'.ttf';
}
const LEGACY_FONTS = ['system-ui' => 'modern', 'Georgia' => 'editorial', 'monospace' => 'mono'];
const DEFAULT_PALETTE = ['#233c35', '#c69b61', '#f4efe5', '#111111', '#ffffff', '#e99a32'];

function brand_kit(PDO $db, int $tenant, int $brand): array {
    $s = $db->prepare('SELECT k.* FROM brand_kits k JOIN brands b ON b.id=k.brand_id AND b.tenant_id=k.tenant_id WHERE k.brand_id=? AND k.tenant_id=?');
    $s->execute([$brand, $tenant]);
    $k = $s->fetch();
    return [
        'colors' => $k ? (json_decode($k['colors'], true) ?: DEFAULT_PALETTE) : DEFAULT_PALETTE,
        'heading_font' => $k['heading_font'] ?? 'impact',
        'body_font' => $k['body_font'] ?? 'modern',
        'logo' => $k && $k['logo_resource_id'] ? (int)$k['logo_resource_id'] : null,
        'handle' => $k['handle'] ?? '',
        'configured' => (bool)$k,
        'logo_aspect' => $k && $k['logo_resource_id'] ? brand_logo_aspect($db, $tenant, $brand, (int)$k['logo_resource_id']) : null,
    ];
}

/** Width/height of the logo file, so layouts size its box and backing chip to the real mark. */
function brand_logo_aspect(PDO $db, int $tenant, int $brand, int $resource): ?float {
    require_once __DIR__.'/Assets.php';
    $s = $db->prepare("SELECT filename FROM brand_resources WHERE id=? AND tenant_id=? AND brand_id=? AND mime IN ('image/png','image/jpeg','image/webp')");
    $s->execute([$resource, $tenant, $brand]);
    $f = $s->fetchColumn();
    if (!is_string($f) || !preg_match('/^[a-f0-9]{48}$/D', $f)) return null;
    $dim = @getimagesize(asset_root().'/'.$f);
    return $dim && $dim[0] > 0 && $dim[1] > 0 ? max(0.3, min(6.0, $dim[0] / $dim[1])) : null;
}

function brand_kit_save(PDO $db, int $tenant, int $brand, array $p, int $userId): void {
    $s = $db->prepare('SELECT id FROM brands WHERE id=? AND tenant_id=?');
    $s->execute([$brand, $tenant]);
    if (!$s->fetchColumn()) throw new InvalidArgumentException('Marca no disponible');
    $colors = [];
    foreach ((array)($p['colors'] ?? []) as $c) {
        $c = strtolower(trim((string)$c));
        if ($c === '') continue;
        if (!preg_match('/^#[0-9a-f]{6}$/D', $c)) throw new InvalidArgumentException('Color no válido: '.$c);
        $colors[] = $c;
    }
    $colors = array_values(array_unique($colors));
    if (!$colors || count($colors) > 12) throw new InvalidArgumentException('Indica entre 1 y 12 colores');
    $hf = (string)($p['heading_font'] ?? 'impact'); $bf = (string)($p['body_font'] ?? 'modern');
    if (!isset(STUDIO_FONTS[$hf], STUDIO_FONTS[$bf])) throw new InvalidArgumentException('Tipografía no válida');
    $logo = (int)($p['logo'] ?? 0) ?: null;
    if ($logo) {
        $s = $db->prepare("SELECT id FROM brand_resources WHERE id=? AND tenant_id=? AND brand_id=? AND mime IN ('image/jpeg','image/png')");
        $s->execute([$logo, $tenant, $brand]);
        if (!$s->fetchColumn()) throw new InvalidArgumentException('El logo debe ser una imagen de los recursos de esta marca');
    }
    $handle = trim((string)($p['handle'] ?? ''));
    if ($handle !== '' && !preg_match('/^@?[A-Za-z0-9._]{1,59}$/D', $handle)) throw new InvalidArgumentException('Usuario de redes no válido');
    $db->prepare('INSERT INTO brand_kits(brand_id,tenant_id,colors,heading_font,body_font,logo_resource_id,handle) VALUES(?,?,?,?,?,?,?)
        ON DUPLICATE KEY UPDATE colors=VALUES(colors),heading_font=VALUES(heading_font),body_font=VALUES(body_font),logo_resource_id=VALUES(logo_resource_id),handle=VALUES(handle)')
        ->execute([$brand, $tenant, json_encode($colors), $hf, $bf, $logo, $handle === '' ? '' : '@'.ltrim($handle, '@')]);
    audit($db, $userId, $tenant, 'brand.kit_saved', 'brand:'.$brand);
}

/** Brand image resources usable in the editors. */
function brand_images(PDO $db, int $tenant, int $brand): array {
    $s = $db->prepare("SELECT id, original_name, mime FROM brand_resources WHERE tenant_id=? AND brand_id=? AND mime IN ('image/jpeg','image/png','image/webp') ORDER BY id DESC LIMIT 200");
    $s->execute([$tenant, $brand]);
    return $s->fetchAll();
}

function studio_fonts_for_js(): array {
    $out = [];
    foreach (STUDIO_FONTS as $k => [$label, $stack]) $out[$k] = ['label' => $label, 'stack' => $stack];
    return $out;
}

function brand_profile(PDO $db,int $tenant,int $brand):array {
 $q=$db->prepare('SELECT document FROM brand_profiles WHERE tenant_id=? AND brand_id=?');$q->execute([$tenant,$brand]);return json_decode((string)$q->fetchColumn(),true)?:[];
}
function brand_profile_validate(array $p,array $allowed):array {
 $out=['accounts'=>[],'logos'=>[],'slogans'=>[]];
 foreach(array_slice((array)($p['accounts']??[]),0,100) as $a){if(!is_array($a))continue;$name=trim((string)($a['name']??''));if($name==='')continue;$platform=$a['platform']??'';if(!in_array($platform,['instagram','facebook','tiktok','linkedin','whatsapp'],true)||strlen($name)>200)throw new InvalidArgumentException('Cuenta inválida');$out['accounts'][]=['platform'=>$platform,'name'=>$name];}
 foreach(array_slice((array)($p['logos']??[]),0,100) as $a){if(!is_array($a))continue;$id=(int)($a['id']??0);if(!$id)continue;if(!in_array($id,$allowed,true))throw new InvalidArgumentException('Logo no disponible');$out['logos'][]=['id'=>$id,'usage'=>substr(trim((string)($a['usage']??'')),0,100)];}
 foreach(array_slice((array)($p['slogans']??[]),0,100) as $a){if(!is_array($a))continue;$text=trim((string)($a['text']??''));if($text==='')continue;if(strlen($text)>500)throw new InvalidArgumentException('Eslogan demasiado largo');$out['slogans'][]=['text'=>$text,'language'=>substr((string)($a['language']??''),0,20)];}
 return $out;
}
function brand_profile_save(PDO $db,int $tenant,int $brand,array $p,int $user):void {
 $q=$db->prepare('SELECT id FROM brands WHERE tenant_id=? AND id=?');$q->execute([$tenant,$brand]);if(!$q->fetchColumn())throw new InvalidArgumentException('Marca no disponible');
 $doc=brand_profile_validate($p,array_map('intval',array_column(brand_images($db,$tenant,$brand),'id')))+brand_profile($db,$tenant,$brand);
 $db->prepare('INSERT INTO brand_profiles(tenant_id,brand_id,document) VALUES(?,?,?) ON DUPLICATE KEY UPDATE document=VALUES(document)')->execute([$tenant,$brand,json_encode($doc,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);audit($db,$user,$tenant,'brand.profile_saved','brand:'.$brand);
}
