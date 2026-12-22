<?php
// $mediaSlides: ordered list of trusted, local URLs with mime and alt fields.
$slideCount=count($mediaSlides);
?>
<?php if($slideCount):?>
<div class="content-media" <?=$slideCount>1?'data-content-carousel role="group" aria-label="Archivos de contenido"':''?>>
<div class="content-media-slides"><?php foreach($mediaSlides as $i=>$slide):?>
<div class="content-media-slide" data-content-slide>
<?php if(str_starts_with($slide['mime'],'image/')):?><img loading="lazy" decoding="async" src="<?=h($slide['url'])?>" alt="<?=h($slide['alt'])?>">
<?php elseif(str_starts_with($slide['mime'],'video/')):?><video controls playsinline preload="none" src="<?=h($slide['url'])?>" aria-label="<?=h($slide['alt'])?>"></video>
<?php elseif(str_starts_with($slide['mime'],'audio/')):?><audio controls preload="none" src="<?=h($slide['url'])?>" aria-label="<?=h($slide['alt'])?>"></audio>
<?php else:?><a href="<?=h($slide['url'])?>">Abrir archivo <?=$i+1?></a><?php endif;?>
</div><?php endforeach;?></div>
<?php if($slideCount>1):?><div class="content-carousel-controls" data-carousel-controls hidden>
<button type="button" data-carousel-prev aria-label="Archivo anterior">‹</button>
<span data-carousel-count role="status" aria-live="polite">1 / <?=$slideCount?></span>
<button type="button" data-carousel-next aria-label="Archivo siguiente">›</button>
</div><?php endif;?>
</div>
<?php else:?><div class="content-no-preview"><?=h($mediaEmpty??'Sin archivo generado')?></div><?php endif;?>
