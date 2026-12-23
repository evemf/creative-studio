<?php
declare(strict_types=1);
require_once __DIR__.'/StoryComposer.php';
require_once __DIR__.'/CompositionEngine.php';
/**
 * Up to three finished stories for one message, each with a different structure of the brand's own system.
 * They are the exact documents that open in the editor: what is compared is what is obtained.
 */
function story_alternatives(array $kit, string $text, int $resource, callable $resolve, array $history = [], int $round = 0): array
{
    $text = trim($text);
    if ($text === '' || studio_text_length($text) > 180) throw new InvalidArgumentException('Escribe un mensaje de entre 1 y 180 caracteres.');
    $photo = null;
    if ($resource) { $file = $resolve(['type' => 'image', 'resource' => $resource, 'asset' => 0]); if (!is_string($file)) throw new InvalidArgumentException('Selecciona una imagen de tu marca.'); $photo = photo_focus($file); }
    // A long message reads as a headline with its supporting line, cut only between sentences.
    $title = $text; $body = '';
    if (preg_match('/^(.{8,90}?[.!?…:])\s+(\S.*)$/us', $text, $m)) { $title = rtrim($m[1], ':'); $body = $m[2]; }
    $name = trim((string)($kit['name'] ?? '')); $strategies = array_values($kit['visual']['strategies']); $out = []; $queue = [null];
    // The first choice reviews every structure; the other two follow its ranking, each in another colour strategy.
    while ($queue && count($out) < 3) {
        $only = array_shift($queue); $i = count($out);
        $in = ['title' => $title, 'body' => $body, 'kit' => $kit, 'network' => 'instagram', 'format' => 'story', 'resource' => $resource, 'photo' => $photo,
            'seed' => $text.'|'.$round.'|'.$i, 'strategy' => $strategies[($i + $round) % count($strategies)]] + ($only ? ['only' => $only] : []) + ($name !== '' ? ['kicker' => mb_substr($name, 0, 40), 'kicker_name' => 'brand-name'] : []);
        $made = composition_choose($in, $resolve, $history);
        if (!$only && $made) { $rank = array_filter($made['considered'], static fn($r) => $r['ok']); unset($rank[$made['family']]); uasort($rank, static fn($x, $y) => $y['total'] <=> $x['total']); $queue = array_keys($rank); }
        if ($made) $out[] = ['document' => studio_document($made['document']), 'label' => $made['label'], 'family' => $made['family']];
    }
    return $out;
}
