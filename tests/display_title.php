<?php
declare(strict_types=1);
require __DIR__.'/../src/DisplayTitle.php';
function dt_check(bool $ok, string $label): void { if (!$ok) throw new RuntimeException('FAIL: '.$label); }
foreach (['IMG_4821.jpg', 'platja_estiu', 'cartel paredblanca', 'seq_girasol_3', '3f9a1c2b7d4e8f60', 'bg-oceano-azul', 'DSC 0042', 'foto0.jpg', 'oceano-azul-atardecer', 'lib-9a8b7c6d5e4f3a2b'] as $internal)
  dt_check(studio_title_is_internal($internal), "internal name detected: $internal");
foreach (['Un paseo junto al mar', '5 ideas para tu próxima campaña', 'Cómo preparar una reunión eficaz', 'Taller abierto de cerámica', 'Wi-Fi', 'Black-Friday', 'COVID-19'] as $editorial)
  dt_check(!studio_title_is_internal($editorial), "editorial title kept: $editorial");
dt_check(studio_display_title('platja_estiu', 'El verano empieza en la orilla. Ven a descubrirlo #verano') === 'El verano empieza en la orilla.', 'first caption sentence replaces asset name');
dt_check(studio_display_title('IMG_1.jpg', '') === 'Propuesta sin título', 'neutral fallback when there is no caption');
dt_check(studio_display_title('Un paseo junto al mar', 'x') === 'Un paseo junto al mar', 'editorial title untouched');
echo "Display titles OK (19 checks)\n";
