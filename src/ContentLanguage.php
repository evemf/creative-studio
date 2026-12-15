<?php
declare(strict_types=1);
/** Content locale is independent from the workspace UI locale. */
require_once __DIR__.'/HumanCreativePractice.php';
const STUDIO_CONTENT_DEFAULT_LOCALE = 'es';
const STUDIO_CONTENT_LANGUAGES = ['es'=>'Castellano','ca'=>'Català','en'=>'English','fr'=>'Français'];
function content_language_validate(mixed $value): string {
    if (!is_string($value) || ($value !== '' && !isset(STUDIO_CONTENT_LANGUAGES[$value]))) throw new InvalidArgumentException('Idioma de contenido no válido');
    return $value;
}
/** An explicit brand setting wins; never infer a preference from a display name,
 * prior translation, UI locale or the language of supplied reference documents.
 * Legacy arguments remain accepted while older integrations migrate.
 */
function content_language_resolve(array $profile, string $brandName='', string $previous='', string $detected='es'): string {
    $explicit=$profile['content_language']??'';
    if (is_string($explicit)&&isset(STUDIO_CONTENT_LANGUAGES[$explicit])) return $explicit;
    // The personal social account is distinct from the Creative Studio product.
    foreach(($profile['accounts']??[]) as $account){
        if(!is_array($account)||($account['platform']??'')!=='instagram'||!is_string($account['name']??null))continue;
        if(strcasecmp(ltrim(trim($account['name']),'@'),'evelia__x')===0)return 'ca';
    }
    return STUDIO_CONTENT_DEFAULT_LOCALE;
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
 return 'Creative production: plan a distinct visual hook, coherent establishing/detail/payoff shots, motivated cuts, consistent subject identity, screen direction, lighting and palette. Compose for the actual aspect ratio and safe areas; keep typography and crops editable. Prefer rights-cleared brand resources and verified clips; do not claim a clip, image, licence or export exists unless a tool confirms it. Describe camera animation over stills as editorial motion, not neural footage. Avoid invented metrics, fake testimonials, repetitive slogans and unnecessary effects. '.human_creative_rule();
}

/** A stored editorial locale is authoritative. Detection is only a fallback for legacy material. */
function content_language_identify(mixed $declared,string $text):?string {
 if(is_string($declared)&&isset(STUDIO_CONTENT_LANGUAGES[$declared]))return $declared;
 require_once __DIR__.'/LanguageDetect.php';
 return studio_detect_language($text);
}
function content_language_batch(array $batch,string $fallback):string {
 return content_language_identify($batch['content_language']??null,'')??$fallback;
}
