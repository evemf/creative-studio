<?php
/** @var array $overview  from spend_overview_runpod(); read-only summary, nothing here spends. */
$o = $overview;
$m = static fn(?int $v): string => $v === null ? '—' : money($v, 'USD');
$poolNames = ['AMPERE_24' => 'GPU de 24 GB (A5000, A10, 3090, L4…)', 'ADA_24' => 'GPU de 24 GB Ada (4090)', 'AMPERE_16' => 'GPU de 16 GB', 'AMPERE_48' => 'GPU de 48 GB'];
?>
<section class="card spend-overview" aria-labelledby="ov-title">
<header class="ov-heading"><div><small class="spend-eyebrow">INFRAESTRUCTURA GPU</small><h2 id="ov-title">Saldo y actividad de RunPod</h2></div><div class="spend-actions"><button type="button" class="secondary" id="runpod-refresh">Actualizar saldo</button><a class="spend-link" href="models.php">Probar conexiones</a><a class="spend-link" href="admin.php?tab=gpu">Configurar GPU</a></div></header>
<p class="muted" id="runpod-live-status" role="status">Saldo consultado al abrir esta página y cada 45 segundos mientras esté visible.</p>
<?php if ($o['error']): ?><div class="spend-warning"><strong>Saldo del proveedor no disponible</strong><p><?=h($o['error'])?>. Si recibes HTTP 401/403, revisa los permisos de lectura de GraphQL de la clave; prueba los endpoints por separado. El registro interno no equivale al saldo de RunPod.</p></div><?php endif ?>
<?php if($o['free_only']):?><p class="spend-warning"><strong>Generación de pago bloqueada.</strong> Modo gratuito activo; las pruebas de conexión no envían trabajos.</p><?php endif;?>
<div class="ov-kpis">
<article class="ov-balance"><small>Saldo actual de RunPod</small><strong data-runpod-live="balance"><?=h($m($o['balance']))?></strong><span>Ritmo de gasto informado: <span data-runpod-live="rate"><?=h($m($o['spend_per_hour']))?></span>/h</span></article>
<article><small>Presupuesto mensual disponible</small><strong data-runpod-live="cap_left"><?=h($m($o['cap_left']))?></strong><span>de <?=h($m($o['cap']))?> comprometibles este mes</span></article>
<article><small>Consumo del periodo · registro interno</small><strong data-runpod-live="ledger"><?=h($m($o['ledger_spent']))?></strong><span>Estimación conservadora; incluye espera en cola y liquidación máxima de trabajos caducados.</span></article>
<article><small>Reservado ahora</small><strong data-runpod-live="reserved"><?=h($m($o['reserved']))?></strong><span>Reservas y operaciones sin liquidar; no equivale a consumo</span></article>
<article><small>Presupuesto restante de autorizaciones</small><strong><?=h($m($o['grant_budget_left']))?></strong><span>Suma de autorizaciones aprobadas y vigentes</span></article>
<article><small>Variación del saldo</small><strong data-runpod-live="balance_delta"><?=h($m($o['confirmed_since_verification']))?></strong><span>No es una factura. Saldo verificado el <?=h((string)$o['verified_at'])?> UTC</span></article>
</div>
<?php if ($o['difference'] !== null): ?>
<p class="ov-diff">Diferencia entre registro interno y variación del saldo: <strong><?=h($m($o['difference']))?></strong>.
<?= $o['difference'] > 0 ? 'El registro interno supera la reducción observada del saldo. ' : 'La reducción observada del saldo iguala o supera el registro; revisa los movimientos del proveedor. ' ?>
La variación del saldo puede incluir otros cargos o abonos. Contrástala con los extractos del proveedor; no equivale a una factura por trabajo.</p>
<?php endif ?>

<h3>Autorizaciones vigentes</h3>
<?php if(!$o['grants']):?><div class="spend-empty"><strong>Sin presupuesto aprobado</strong><p>Los motores pueden estar registrados, pero no se enviarán trabajos facturables hasta aprobar su presupuesto.</p><a class="spend-link" href="#solicitar">Configurar autorización</a></div><?php endif;?>
<div class="table-scroll"><table class="spend-quote"><thead><tr><th>#</th><th>Alcance</th><th>Pagador</th><th>Máximo</th><th>Registrado</th><th>Reservado</th><th>Restante</th><th>Caduca</th></tr></thead><tbody>
<?php foreach ($o['grants'] as $g): ?><tr><td><?= $g['id'] ?></td><td><?=h($g['scope'])?></td><td><?= $g['payer'] === 'platform' ? 'Plataforma' : 'Cliente' ?></td><td><?=h($m($g['max']))?></td><td><?=h($m($g['spent']))?></td><td><?=h($m($g['reserved']))?></td><td><strong><?=h($m($g['left']))?></strong></td><td><?=h(substr((string)$g['expires_at'], 0, 10))?></td></tr><?php endforeach ?>
<?php if (!$o['grants']): ?><tr><td colspan="8">Ninguna autorización aprobada: no se puede ejecutar nada facturable.</td></tr><?php endif ?>
</tbody></table></div>

<h3>Conexiones GPU registradas</h3><p class="muted">El registro y la habilitación no demuestran disponibilidad, ejecución ni facturación. Actividad histórica del registro interno por motor y operación.</p>
<?php if(!$o['registered']):?><div class="spend-empty">No hay motores GPU registrados. <a href="admin.php?tab=gpu">Configurar GPU</a></div><?php else:?><div class="spend-endpoints"><?php foreach($o['registered'] as $ep):?><article class="spend-endpoint"><header><strong><?=h($ep['label']?:$ep['model'])?></strong><span class="pill"><?=$ep['enabled']?'Habilitado':'Deshabilitado'?></span></header><small><?=h($ep['capability'])?> · <?=h((string)$ep['endpoint_ref'])?></small><?php $a=$o['activity'][$ep['model'].'|'.$ep['capability']]??null;?><p><?= $a ? 'Operaciones registradas: '.(int)$a['operations'].' · reservadas: '.(int)$a['reservations'].' · enviadas sin liquidar: '.(int)$a['submitted'].' · inciertas: '.(int)$a['uncertain'].' · liquidadas: '.(int)$a['settled'].' · liberadas: '.(int)$a['released'] : 'Sin operaciones registradas en Studio' ?></p><?php if($a):?><p>Liquidación interna histórica: <?=h($m((int)$a['ledger']))?> (no factura del proveedor).</p><?php endif;?><div class="spend-endpoint-price">Tarifa de referencia: <?=$ep['price_micros_per_second']===null?'Tarifa pendiente':h($m((int)$ep['price_micros_per_second']*3600)).'/h'?></div><a href="admin.php?tab=gpu">Configurar y comprobar</a></article><?php endforeach;?></div><?php endif;?>
<h3>Tarifas verificadas</h3>
<?php if(!$o['endpoints']):?><div class="spend-empty">Todavía no hay perfiles de precio verificados. <a href="#tarifas">Registrar tarifa</a></div><?php endif;?>
<div class="table-scroll"><table class="spend-quote"><thead><tr><th>Uso</th><th>Endpoint</th><th>GPU</th><th>Workers (mín. / máx.)</th><th>Inactividad</th><th>Tarifa</th><th>Arranque máx. presupuestado</th></tr></thead><tbody>
<?php foreach ($o['endpoints'] as $e): ?><tr><td><?=h($e['operation'])?></td><td><?=h($e['name'] ?: (string)$e['endpoint'])?><br><small><?=h((string)$e['endpoint'])?></small></td>
<td><?=h(implode(', ', array_map(fn($p) => $poolNames[$p] ?? $p, $e['pools'])))?><?php if ($e['excluded']): ?><br><small>Excluidas: <?=h(implode(', ', $e['excluded']))?></small><?php endif ?></td>
<td><?= $e['workers_min'] === null ? '—' : (int)$e['workers_min'].' / '.(int)$e['workers_max'] ?></td><td><?= $e['idle_timeout'] === null ? '—' : (int)$e['idle_timeout'].' s' ?></td>
<td><?=h($m($e['rate_per_hour']))?>/h<br><small><?= number_format($e['rate_per_second'] / 1e6, 6, ',', '') ?> $/s</small></td><td><?= (int)$e['startup'] ?> s</td></tr>
<?php foreach ($e['warnings'] as $w): ?><tr class="ov-warn"><td colspan="7">⚠ <?=h($w)?></td></tr><?php endforeach ?>
<?php endforeach ?>
</tbody></table></div>
<p class="ov-note">Los perfiles deben contrastarse con el proveedor: almacenamiento, inactividad, arranque en frío, reintentos e impuestos dependen del endpoint y de la tarifa contratada. Con 0 workers mínimos se evita la GPU permanentemente activa; almacenamiento, inicialización u otros cargos pueden seguir aplicándose.</p>

<h3>Simulaciones de coste y estimaciones de cola</h3><p class="muted">No constituyen trabajos enviados, reservas ni cargos. Los clips de ejemplo no son tareas pendientes.</p><?php if(!$o['next']):?><div class="spend-empty">No hay presupuestos de ejemplo disponibles. Configura primero las tarifas de los motores.</div><?php endif;?>
<div class="table-scroll"><table class="spend-quote"><thead><tr><th>Trabajo</th><th>Uso máx.</th><th>Arranque</th><th>Inactividad</th><th>Impuestos</th><th>Coste máximo</th><th>Máximo acumulado hipotético</th></tr></thead><tbody>
<?php foreach ($o['next'] as $n): $c = $n['quote']['components']; ?><tr><td><?=h($n['label'])?></td><td><?=h($m($c['usage']))?> <small>(<?= (int)$n['quote']['units'] ?> s)</small></td><td><?=h($m($c['startup']))?></td><td><?=h($m($c['idle']))?></td><td><?=h($m($n['quote']['tax']))?></td><td><strong><?=h($m($n['quote']['max_total']))?></strong></td><td><?=h($m($n['cumulative_max']))?></td></tr><?php endforeach ?>
</tbody></table></div>
<?php if($o['balance']!==null&&($o['next'][0]['operation']??null)==='video'):?><p><a class="spend-link" href="spend.php?pre=video#solicitar">Preparar una autorización de ejemplo para 2 clips de vídeo</a> <small>Abre el formulario relleno; no aprueba nada.</small></p><?php endif;?>
</section>
