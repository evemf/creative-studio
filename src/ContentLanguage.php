<?php
declare(strict_types=1);
/** Content locale is independent from the workspace UI locale. */
const STUDIO_CONTENT_LANGUAGES = ['ca'=>'Català','es'=>'Castellano','en'=>'English'];
function content_language_validate(mixed $value): string {
    if (!is_string($value) || ($value !== '' && !isset(STUDIO_CONTENT_LANGUAGES[$value]))) throw new InvalidArgumentException('Idioma de contenido no válido');
    return $value;
}
function content_language_resolve(array $profile, string $brandName, string $previous='', string $detected='es'): string {
    $explicit=$profile['content_language']??'';
    if (is_string($explicit)&&isset(STUDIO_CONTENT_LANGUAGES[$explicit])) return $explicit;
    if (strcasecmp(trim($brandName),'EveliaX')===0) return 'ca';
    if (isset(STUDIO_CONTENT_LANGUAGES[$previous])) return $previous;
    return isset(STUDIO_CONTENT_LANGUAGES[$detected])?$detected:'es';
}
function content_language_explicit_request(string $request): ?string {
    $lower=mb_strtolower($request);
    $lower=preg_replace('/[«"“][^»"”]*[»"”]/u',' ',$lower)??$lower;
    foreach (['ca'=>'catal[aàá]n?|catalan','es'=>'castellano|castellà|español|espanyol|spanish','en'=>'ingl[eé]s|anglès|english'] as $lang=>$pattern) {
        if(preg_match('/\\b(?:en|in)\\s+(?:'.$pattern.')\\b/u',$lower))return $lang;
    }
    return null;
}
