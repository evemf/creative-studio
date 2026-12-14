<?php
declare(strict_types=1);
/** Content locale is independent from the workspace UI locale. */
const STUDIO_CONTENT_LANGUAGES = ['ca'=>'Català','es'=>'Castellano','en'=>'English','fr'=>'Français'];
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
    foreach (['ca'=>'catal[aàá]n?|catalan','es'=>'castellano|castellà|español|espanyol|spanish','en'=>'ingl[eé]s|anglès|english','fr'=>'franc[eé]s|francès|français|french'] as $lang=>$pattern) {
        if(preg_match('/\\b(?:en|in)\\s+(?:'.$pattern.')\\b/u',$lower))return $lang;
    }
    return null;
}

/** Shared delivery contract, distinct from the language of internal planning and model prompts. */
function content_language_delivery_rule(?string $locale): string {
 if($locale===null||!isset(STUDIO_CONTENT_LANGUAGES[$locale]))return '';
 return 'Audience-facing copy, headlines, on-screen text, subtitles, narration and calls to action must be in '.STUDIO_CONTENT_LANGUAGES[$locale].' ('.$locale.'). Internal technical prompts may use English when needed. Never mix audience-facing languages unless explicitly requested.';
}
function content_creative_delivery_rule(): string {
 return 'Creative production: plan a distinct visual hook, coherent establishing/detail/payoff shots, motivated cuts, consistent subject identity, screen direction, lighting and palette. Compose for the actual aspect ratio and safe areas; keep typography and crops editable. Prefer rights-cleared brand resources and verified clips; do not claim a clip, image, licence or export exists unless a tool confirms it. Describe camera animation over stills as editorial motion, not neural footage. Avoid invented metrics, fake testimonials, repetitive slogans and unnecessary effects.';
}
