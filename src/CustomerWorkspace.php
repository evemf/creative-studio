<?php
declare(strict_types=1);

/** Only accept a positive ID from the tenant-owned brand list already loaded by the caller. */
function customer_workspace_brand(array $brands, mixed $requested): int
{
    if (!is_int($requested) && !is_string($requested)) return 0;
    $id = filter_var($requested, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
    if ($id === false) return 0;
    foreach ($brands as $brand) {
        if ((int)$brand['id'] === $id) return $id;
    }
    return 0;
}

/** Preserve a validated brand when linking between brand-aware customer screens. */
function customer_workspace_link(string $url, int $brand): string
{
    if ($brand <= 0) return $url;
    $parts = parse_url($url);
    if ($parts === false || isset($parts['scheme']) || isset($parts['host'])) return $url;
    $page = $parts['path'] ?? '';
    if (!in_array($page, ['home.php','assistant.php','proposals.php','saved-proposals.php','contents.php',
        'calendar.php','brand.php','resources.php','index.php','series.php','graphic-create.php',
        'avatar.php','voice.php','batch-publish.php','knowledge.php','create.php','tools.php','private-voice.php','catalan-voice.php','digital-double.php','avatar-live.php','video-director.php','scene-motion.php','podcasts.php','presentations.php','reel.php','story-create.php','teaching.php','design.php','quick.php','subtitles.php','youtube-import.php','screen-capture.php','sound.php','music.php','photo.php','generate.php','image-studio.php','sticker-lab.php','stock.php','social-resources.php','overview.php','agents.php'], true)) return $url;
    parse_str($parts['query'] ?? '', $params);
    if (array_key_exists('brand', $params)) return $url;
    $params['brand'] = $brand;
    return $page.'?'.http_build_query($params).(isset($parts['fragment'])?'#'.$parts['fragment']:'');
}
