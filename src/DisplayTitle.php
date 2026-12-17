<?php
declare(strict_types=1);

/** True when a title is an internal asset or file name rather than editorial copy. */
function studio_title_is_internal(string $title): bool {
 $t = trim($title);
 if ($t === '') return true;
 if (preg_match('/\.(?:png|jpe?g|webp|gif|svg|mp4|mov|webm|wav|mp3)$/iu', $t)) return true;            // file name
 if (preg_match('/^(?:amb|bg|pers|seq|sec|cartel|img|asset|lib|dsc|pxl|screenshot|captura)[ _.-]/iu', $t)) return true; // internal prefixes
 if (preg_match('/[a-f0-9]{12,}/i', $t)) return true;                                                // hashes
 if (preg_match('/^[\p{L}\p{N}]+(?:_[\p{L}\p{N}]+)+$/u', $t)) return true;                          // snake_case name
 if (preg_match('/^[\p{Ll}\p{N}]+(?:-[\p{Ll}\p{N}]+){2,}$/u', $t)) return true;                       // lower-kebab-file-name
 if (preg_match('/^(?:img|dsc|pxl|vid)?[ _-]?\d{3,}$/iu', $t)) return true;                         // camera numbers
 return false;
}

/** Visible headline: the stored title, or the first sentence of the caption when the title is internal. */
function studio_display_title(string $title, string $caption = '', string $fallback = 'Propuesta sin título'): string {
 if (!studio_title_is_internal($title)) return $title;
 $caption = trim(preg_replace('/\s+/u', ' ', preg_replace('/(?:^|\s)#[\p{L}\p{N}_]+/u', ' ', $caption)) ?? '');
 if ($caption !== '' && preg_match('/^(.{8,110}?[.!?…])(?:\s|$)/u', $caption, $m)) return trim($m[1]);
 if (mb_strlen($caption) >= 8) return mb_strimwidth($caption, 0, 90, '…');
 return $fallback;
}
