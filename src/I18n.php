<?php
declare(strict_types=1);

/** UI translation only: never infer a brand's content language from this value. */
const STUDIO_UI_DEFAULT_LOCALE = 'es';
const STUDIO_UI_LOCALES = ['es', 'ca', 'en'];

function studio_ui_locale(string $locale): string {
    $language = strtolower(explode('-', str_replace('_', '-', trim($locale)), 2)[0]);
    return in_array($language, STUDIO_UI_LOCALES, true) ? $language : STUDIO_UI_DEFAULT_LOCALE;
}

function studio_ui_catalogue(string $locale): array {
    static $catalogues = [];
    $locale = studio_ui_locale($locale);
    return $catalogues[$locale] ??= require __DIR__.'/locales/'.$locale.'.php';
}

/** Return unescaped text; escape at the HTML/attribute output boundary. */
function studio_translate(string $key, string $locale = STUDIO_UI_DEFAULT_LOCALE): string {
    $catalogue = studio_ui_catalogue($locale);
    $fallback = studio_ui_catalogue(STUDIO_UI_DEFAULT_LOCALE);
    return $catalogue[$key] ?? $fallback[$key] ?? $key;
}
