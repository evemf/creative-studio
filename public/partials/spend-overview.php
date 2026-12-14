<?php
/** @var array $overview  from spend_overview_runpod(); read-only summary, nothing here spends. */
$o = $overview;
$m = static fn(?int $v): string => $v === null ? '—' : money($v, 'USD');
$poolNames = ['AMPERE_24' => 'GPU de 24 GB (A5000, A10, 3090, L4…)', 'ADA_24' => 'GPU de 24 GB Ada (4090)', 'AMPERE_16' => 'GPU de 16 GB', 'AMPERE_48' => 'GPU de 48 GB'];
?>
<section class="card spend-overview" aria-labelledby="ov-title">
<h2 id="ov-title">RunPod · dinero real</h2>
<p class="muted" id="runpod-live-status" role="status">Consulta al cargar la página; actualización automática cada 45 segundos mientras esté visible.</p>
<?php if ($o['error']): ?><p class="alert">No se pudo leer RunPod: <?=h($o['error'])?>. Las cifras del proveedor no están disponibles.</p><?php endif ?>
<div class="ov-kpis">
<article><small>Saldo actual (RunPod)</small><strong data-runpod-live="balance"><?=h($m($o['balance']))?></strong><span>Gasto activo informado: <span data-runpod-live="rate"><?=h($m($o['spend_per_hour']))?></span>/h</span></article>
<article><small>Variación del saldo (no factura)</small><strong data-runpod-live="balance_delta"><?=h($m($o['confirmed_since_verification']))?></strong><span>Respecto al saldo verificado el <?=h((string)$o['verified_at'])?> UTC</span></article>
<article><small>Consumo según el registro interno</small><strong data-runpod-live="ledger"><?=h($m($o['ledger_spent']))?></strong><span>Conservador: cuenta la espera en cola y liquida al máximo los trabajos caducados</span></article>
<article><small>Reservado ahora</small><strong data-runpod-live="reserved"><?=h($m($o['reserved']))?></strong><span>Trabajos enviados sin liquidar</span></article>
<article><small>Presupuesto restante de autorizaciones</small><strong><?=h($m($o['grant_budget_left']))?></strong><span>Suma de autorizaciones aprobadas y vigentes</span></article>
<article><small>Techo de la cuenta</small><strong data-runpod-live="cap_left"><?=h($m($o['cap_left']))?></strong><span>de <?=h($m($o['cap']))?> comprometibles en total</span></article>
</div>
<?php if ($o['difference'] !== null): ?>
<p class="ov-diff">Diferencia entre lo registrado y lo facturado: <strong><?=h($m($o['difference']))?></strong>.
<?= $o['difference'] > 0 ? 'El registro interno es más alto que la factura real: el control de gasto nunca subestima, pero agota antes las autorizaciones. ' : 'La factura real supera el registro: revisa cargos no conciliados. ' ?>
La variación del saldo puede incluir otros cargos o abonos. Contrástala con los extractos del proveedor; no equivale a una factura por trabajo.</p>
<?php endif ?>

<h3>Autorizaciones vigentes</h3>
<table class="spend-quote"><thead><tr><th>#</th><th>Alcance</th><th>Pagador</th><th>Máximo</th><th>Registrado</th><th>Reservado</th><th>Restante</th><th>Caduca</th></tr></thead><tbody>
<?php foreach ($o['grants'] as $g): ?><tr><td><?= $g['id'] ?></td><td><?=h($g['scope'])?></td><td><?= $g['payer'] === 'platform' ? 'Plataforma' : 'Cliente' ?></td><td><?=h($m($g['max']))?></td><td><?=h($m($g['spent']))?></td><td><?=h($m($g['reserved']))?></td><td><strong><?=h($m($g['left']))?></strong></td><td><?=h(substr((string)$g['expires_at'], 0, 10))?></td></tr><?php endforeach ?>
<?php if (!$o['grants']): ?><tr><td colspan="8">Ninguna autorización aprobada: no se puede ejecutar nada facturable.</td></tr><?php endif ?>
</tbody></table>

<h3>Endpoints y tarifa efectiva</h3>
<table class="spend-quote"><thead><tr><th>Uso</th><th>Endpoint</th><th>GPU</th><th>Workers (mín. / máx.)</th><th>Inactividad</th><th>Tarifa</th><th>Arranque máx. presupuestado</th></tr></thead><tbody>
<?php foreach ($o['endpoints'] as $e): ?><tr><td><?=h($e['operation'])?></td><td><?=h($e['name'] ?: (string)$e['endpoint'])?><br><small><?=h((string)$e['endpoint'])?></small></td>
<td><?=h(implode(', ', array_map(fn($p) => $poolNames[$p] ?? $p, $e['pools'])))?><?php if ($e['excluded']): ?><br><small>Excluidas: <?=h(implode(', ', $e['excluded']))?></small><?php endif ?></td>
<td><?= $e['workers_min'] === null ? '—' : (int)$e['workers_min'].' / '.(int)$e['workers_max'] ?></td><td><?= $e['idle_timeout'] === null ? '—' : (int)$e['idle_timeout'].' s' ?></td>
<td><?=h($m($e['rate_per_hour']))?>/h<br><small><?= number_format($e['rate_per_second'] / 1e6, 6, ',', '') ?> $/s</small></td><td><?= (int)$e['startup'] ?> s</td></tr>
<?php foreach ($e['warnings'] as $w): ?><tr class="ov-warn"><td colspan="7">⚠ <?=h($w)?></td></tr><?php endforeach ?>
<?php endforeach ?>
</tbody></table>
<p class="ov-note">Hipótesis de los perfiles registrados, pendientes de contrastar con el proveedor: <strong>almacenamiento</strong> 0 $ (los pesos van dentro de la imagen; no hay volumen de red), <strong>inactividad</strong> incluida (<?= (int)($o['endpoints'][0]['idle'] ?? 5) ?> s por trabajo a la misma tarifa), <strong>arranque en frío</strong> presupuestado al máximo de cada perfil, <strong>impuestos</strong> 0 % en el perfil: RunPod aplica el IVA, si corresponde, al recargar saldo, no a cada trabajo. Con 0 workers mínimos se evita la GPU permanentemente activa; almacenamiento, inicialización u otros cargos pueden seguir aplicándose.</p>

<h3>Siguientes generaciones pendientes</h3>
<table class="spend-quote"><thead><tr><th>Trabajo</th><th>Uso máx.</th><th>Arranque</th><th>Inactividad</th><th>Impuestos</th><th>Coste máximo</th><th>Máximo acumulado tras autorizarlo</th></tr></thead><tbody>
<?php foreach ($o['next'] as $n): $c = $n['quote']['components']; ?><tr><td><?=h($n['label'])?></td><td><?=h($m($c['usage']))?> <small>(<?= (int)$n['quote']['units'] ?> s)</small></td><td><?=h($m($c['startup']))?></td><td><?=h($m($c['idle']))?></td><td><?=h($m($n['quote']['tax']))?></td><td><strong><?=h($m($n['quote']['max_total']))?></strong></td><td><?=h($m($n['cumulative_max']))?></td></tr><?php endforeach ?>
</tbody></table>
<p><a class="button" href="spend.php?pre=video#solicitar">Preparar la autorización para los 2 clips de vídeo</a> <small>Abre el formulario relleno; no aprueba nada.</small></p>
</section>
