<?php
/** @var string $uiLocale Explicit page locale, not the content/brand language. */
$heroText = static fn(string $key): string => h(studio_translate($key, $uiLocale));
$slogan = studio_translate('home.hero.slogan', $uiLocale);
?>
<div class="studio-rain" aria-hidden="true">
 <svg class="studio-rain-pattern" width="100%" height="100%" aria-hidden="true" focusable="false">
  <defs>
   <pattern id="studio-brand-pattern" width="590" height="88" patternUnits="userSpaceOnUse">
    <text id="studio-brand-pattern-line" x="14" y="24" textLength="500" lengthAdjust="spacingAndGlyphs">EveliaX · <?=h($slogan)?></text>
    <use href="#studio-brand-pattern-line" x="44" y="44"/>
   </pattern>
  </defs>
  <rect width="100%" height="100%" fill="url(#studio-brand-pattern)"/>
 </svg>
</div>
<div class="studio-hero-copy">
 <span class="studio-eyebrow"><?=$heroText('home.hero.eyebrow')?></span>
 <h1>Evelia<span class="studio-x">X</span></h1>
 <p class="studio-hero-slogan"><?=h($slogan)?></p>
 <p class="studio-hero-caption"><?=$heroText('home.hero.caption')?></p>
 <div class="studio-hero-links">
  <a href="proposals.php"><?=$heroText('home.hero.proposals')?> ↗</a>
  <button type="button" class="studio-rain-toggle" data-pause-label="<?=$heroText('motion.pause')?>" data-resume-label="<?=$heroText('motion.resume')?>" hidden><?=$heroText('motion.pause')?></button>
 </div>
</div>
