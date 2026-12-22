<?php
// The same navigation for saved proposals, independent drafts and generated work.
?>
<nav class="content-view-tabs" aria-label="Mis contenidos">
<a href="<?=h($contentLink('contents.php'))?>" <?=$contentView==='publications'?'aria-current="page"':''?>>Mis publicaciones</a>
<a href="<?=h($contentLink('saved-proposals.php'))?>" <?=$contentView==='saved'?'aria-current="page"':''?>>Guardados</a>
<?php if($canEdit):?><a href="<?=h($contentLink('contents.php?view=production'))?>" <?=$contentView==='production'?'aria-current="page"':''?>>En preparación</a><?php endif;?>
</nav>
