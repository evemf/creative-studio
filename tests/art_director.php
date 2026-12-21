<?php
declare(strict_types=1);
// Art director: treatments chosen by editorial criteria, real availability and history; no fixed quotas.
require_once __DIR__.'/../src/ArtDirector.php';
$n = 0;
function ad_check(bool $v, string $label): void { global $n; $n++; if (!$v) throw new RuntimeException('Art director: '.$label); }
function ad_pick(array $a, array $b): array { return art_director_choose(array_replace($a, $b)); }
$all = ['brand_media' => true, 'stock' => true, 'library' => true, 'image_engine' => true];
$base = ['kind' => 'post', 'platform' => 'instagram', 'capabilities' => $all, 'seed' => 's'];

$product = ad_pick($base, ['content_type' => 'product', 'text' => 'El nostre pa de massa mare al forn', 'brand_text' => 'forn artesà, restaurant']);
ad_check(in_array($product['treatment'], ['photographic', 'mixed'], true), 'product in a tangible niche is photographic: '.$product['treatment']);
ad_check(!in_array('library', $product['sources'], true), 'abstract backgrounds never replace a photograph');

$quote = ad_pick($base, ['content_type' => 'inspiration', 'text' => 'La constància guanya al talent', 'brand_text' => 'consultoria de software']);
ad_check(in_array($quote['treatment'], ['typographic', 'geometric'], true), 'quote for a tech consultancy is type-led: '.$quote['treatment']);

$edu = ad_pick($base, ['content_type' => 'educational', 'text' => 'Com funciona la sostenibilitat digital', 'brand_text' => 'fundació educativa', 'capabilities' => ['image_engine' => false] + $all]);
ad_check($edu['treatment'] !== 'illustrated', 'no illustration without an authorised image engine');

$none = ad_pick($base, ['content_type' => 'product', 'text' => 'botiga', 'capabilities' => ['brand_media' => false, 'stock' => false, 'library' => false, 'image_engine' => false]]);
ad_check(in_array($none['treatment'], ['typographic', 'geometric'], true), 'without any image source only self-sufficient treatments remain');

$pref = ad_pick($base, ['content_type' => 'educational', 'text' => 'Idea', 'media_preference' => 'illustration']);
ad_check($pref['treatment'] === 'illustrated', 'declared brand preference is respected');

// History and batch: a brand saturated with geometric pieces gets other looks; a batch varies.
$hist = ad_pick($base, ['content_type' => 'inspiration', 'text' => 'Pensa en gran', 'brand_text' => 'estudi de disseny', 'history' => array_fill(0, 12, 'geometric')]);
ad_check($hist['treatment'] !== 'geometric', 'recent geometric saturation is avoided: '.$hist['treatment']);
$batch = [];
foreach (['inspiration', 'inspiration', 'inspiration', 'inspiration'] as $i => $type) {
    $c = ad_pick($base, ['content_type' => $type, 'text' => 'Missatge '.$i, 'batch' => $batch, 'seed' => 'b'.$i]);
    $batch[] = $c['treatment'];
}
ad_check(count(array_unique($batch)) >= 3, 'four similar slots still get at least three treatments: '.implode(',', $batch));

// Geometric styles are kept, not removed: they win where they fit.
$geo = ad_pick($base, ['content_type' => 'inspiration', 'text' => 'Innovació i futur', 'brand_text' => 'estudi d\'arquitectura i disseny minimal', 'media_preference' => 'illustration', 'capabilities' => ['image_engine' => false] + $all]);
ad_check($geo['treatment'] === 'geometric' || $geo['treatment'] === 'typographic', 'geometric remains a first-class choice: '.$geo['treatment']);

$video = art_director_choose(['kind' => 'reel_video', 'capabilities' => $all]);
ad_check($video['treatment'] === 'audiovisual', 'moving pieces are audiovisual');
ad_check(art_director_sources(['treatment' => 'photographic'], ['brand', 'library', 'stock', 'ai']) === ['brand', 'stock', 'ai'], 'source order follows treatment');
ad_check(art_director_sources(['treatment' => 'photographic'], ['library']) === ['library'], 'never empties the permitted sources');
ad_check(art_director_sources(null, ['brand', 'ai']) === ['brand', 'ai'], 'no direction keeps permitted sources');
$again = ad_pick($base, ['content_type' => 'product', 'text' => 'El nostre pa de massa mare al forn', 'brand_text' => 'forn artesà, restaurant']);
ad_check($again === $product, 'deterministic for the same inputs');
echo "Art director OK ($n checks)\n";
