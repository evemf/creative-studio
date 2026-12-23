<?php
/** How this brand composes, why, and three samples drawn by the engine that makes its proposals. */
require_once __DIR__.'/../../src/CompositionEngine.php';
$vk=brand_visual_kit($db,$tenant,(int)$b['id']);$vs=$vk['visual'];$axis=static fn(float $v,string $low,string $mid,string $high):string=>$v>.2?$high:($v<-.2?$low:$mid);
$fam=$vs['families'];arsort($fam);$top=array_slice(array_keys(array_filter($fam)),0,4);$out=array_keys(array_filter($fam,static fn($w)=>$w<=0));
$names=['instagram'=>'Instagram','linkedin'=>'LinkedIn','tiktok'=>'TikTok'];?>
<section class="brand-visual-system" aria-labelledby="visual-system-title"><h3 id="visual-system-title">Cómo compone tu marca</h3>
<p>Las propuestas parten de estas decisiones, que salen de tu perfil y de lo que tu equipo guarda, descarta o cambia.</p>
<div class="brand-style-samples"><?php foreach(BRAND_STYLE_SAMPLES as $i=>[$net,$fmt]):?><figure data-format="<?=h($fmt)?>"><img loading="lazy" src="brand-style-preview.php?brand=<?=(int)$b['id']?>&amp;n=<?=$i?>" alt="Muestra de composición de <?=h($b['name'])?> para <?=h($names[$net])?>"><figcaption><?=h($names[$net])?></figcaption></figure><?php endforeach;?></div>
<dl><div><dt>Carácter</dt><dd><?=h(implode(', ',[$axis($vs['axes']['energy'],'sereno','equilibrado','enérgico'),$axis($vs['axes']['organic'],'geométrico','neutro','orgánico'),$axis($vs['axes']['formal'],'informal','cercano','formal')]))?></dd></div>
<div><dt>Estructuras preferentes</dt><dd><?=h(implode(', ',array_map(static fn($f)=>COMPOSITION_FAMILIES[$f],$top)))?></dd></div>
<?php if($out):?><div><dt>No se utilizan</dt><dd><?=h(implode(', ',array_map(static fn($f)=>COMPOSITION_FAMILIES[$f],$out)))?></dd></div><?php endif;?>
<div><dt>Aprendizaje</dt><dd><?=$vs['learned']?(int)$vs['learned'].($vs['learned']===1?' decisión':' decisiones').' de tu equipo tenidas en cuenta':'Todavía no hay decisiones de tu equipo sobre propuestas'?></dd></div></dl>
<?php if($vs['reasons']):?><details><summary>Por qué</summary><ul><?php foreach($vs['reasons'] as $reason):?><li><?=h($reason)?></li><?php endforeach;?></ul></details><?php else:?><p>Tu perfil todavía no describe tono, personalidad ni estilo. <a href="brand.php?brand=<?=(int)$b['id']?>&amp;section=semantic">Completa el perfil</a> para que las composiciones sean más tuyas.</p><?php endif;?>
</section>
