<?php
declare(strict_types=1);
require __DIR__.'/../src/ContentLanguage.php';
require __DIR__.'/../src/LanguageDetect.php';
foreach(['ca'=>'Avui podem fer una feina amb més cura perquè els detalls són importants.','es'=>'Hoy podemos hacer un trabajo con más cuidado porque los detalles son importantes.','en'=>'Today we can do our work with more care because the details are important.','fr'=>'Découvrez comment faire votre travail avec plus de soin. Nous vous donnons des conseils pour mieux choisir.'] as $lang=>$sample){
 if(studio_detect_language($sample)!==$lang)throw new RuntimeException('Locale detection: '.$lang);
 if(content_language_validate($lang)!==$lang)throw new RuntimeException('Locale validation: '.$lang);
}
if(content_language_explicit_request('Crea un post en francés')!=='fr')throw new RuntimeException('French explicit request');
echo "Content locales OK\n";
