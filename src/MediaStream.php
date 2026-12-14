<?php
declare(strict_types=1);

/** Single byte ranges for authenticated media. Call only after access and file checks. */
function media_byte_range(int $size, ?string $range): ?array {
    if ($size <= 0) return null;
    if ($range === null) return [0, $size - 1];
    if (!preg_match('/^bytes=(\d*)-(\d*)$/D', $range, $m) || ($m[1] === '' && $m[2] === '')) return null;
    if ($m[1] === '') {
        $suffix = (int)$m[2];
        return $suffix > 0 ? [max(0, $size - $suffix), $size - 1] : null;
    }
    $start = (int)$m[1];
    $end = $m[2] === '' ? $size - 1 : min($size - 1, (int)$m[2]);
    return $start < $size && $end >= $start ? [$start, $end] : null;
}

/** Stream bounded chunks without buffering the entire video or holding the session lock. */
function media_stream_file(string $path): void {
    $size = filesize($path);
    if (!$size) { http_response_code(404); return; }
    $range = $_SERVER['HTTP_RANGE'] ?? null;
    $bounds = media_byte_range($size, $range);
    header('Accept-Ranges: bytes');
    if ($bounds === null) {
        http_response_code(416);
        header('Content-Range: bytes */'.$size);
        header('Content-Length: 0');
        return;
    }
    [$start,$end] = $bounds;
    if ($range !== null) {
        http_response_code(206);
        header("Content-Range: bytes $start-$end/$size");
    }
    $left = $end - $start + 1;
    header('Content-Length: '.$left);
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD') return;
    $f = fopen($path, 'rb');
    if (!$f) return;
    try {
        if (fseek($f, $start) !== 0) return;
        while ($left > 0 && !feof($f) && !connection_aborted()) {
            $chunk = fread($f, min($left, 65536));
            if ($chunk === false || $chunk === '') break;
            echo $chunk;
            $left -= strlen($chunk);
        }
    } finally { fclose($f); }
}
