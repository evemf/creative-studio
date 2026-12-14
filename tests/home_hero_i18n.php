<?php
declare(strict_types=1);
require __DIR__.'/../src/I18n.php';
function h(string $s): string {return htmlspecialchars($s, ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8');}
function verify(bool $ok, string $message): void {if(!$ok)throw new RuntimeException($message);}
$keys = array_keys(studio_ui_catalogue('es'));
foreach(STUDIO_UI_LOCALES as $uiLocale) {
    $catalogue = studio_ui_catalogue($uiLocale);
    verify(array_keys($catalogue)===$keys, 'Catalogue key mismatch: '.$uiLocale);
    foreach($catalogue as $value) verify(is_string($value)&&trim($value)!=='', 'Empty translation');
    ob_start();require __DIR__.'/../public/partials/home-hero-brand.php';$html=ob_get_clean();
    $slogan=h(studio_translate('home.hero.slogan',$uiLocale));
    verify(substr_count($html,$slogan)===2,'Foreground and pattern must share a slogan');
    verify(str_contains($html,'EveliaX · '.$slogan),'Missing brand pattern');
    verify(!preg_match('~<text[^>]*>\s*[01]\s*</text>~',$html),'Numeric rain returned');
    verify(str_contains($html,'data-resume-label="'.h(studio_translate('motion.resume',$uiLocale)).'"'),'Motion label missing');
}
verify(studio_ui_locale('ca-ES')==='ca','Regional locale normalization');
verify(studio_ui_locale('../../invalid')==='es','Unsupported locale fallback');
verify(studio_translate('home.hero.caption','es')==='De una pequeña idea a una campaña completa. Mi equipo creativo se encarga de darle vida.','Brand ownership copy');
$css=file_get_contents(__DIR__.'/../public/studio-home-beta.css');
verify(!str_contains($css,'binary-rain.svg'),'Legacy numeric background still referenced');
echo "Home hero i18n OK\n";
