<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/AdminOverview.php';
session_boot(); $db=db(); $ctx=auth_require_platform_admin($db);
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'; form-action 'self'");
try { $s=(new AdminOverview($db))->snapshot(); } catch(Throwable $e) { error_log('Admin overview: '.get_class($e)); http_response_code(503); exit('No se pudo consultar el estado. Comprueba las migraciones y la base de datos.'); }
$actions=AdminOverview::actions($s); $config=studio_config();
function control_table(array $rows,array $columns,array $money=[]): void {
 if(!$rows){echo '<p class="muted">Sin registros.</p>';return;}
 echo '<div class="table-wrap"><table><thead><tr>';foreach($columns as $label)echo '<th>'.h($label).'</th>';echo '</tr></thead><tbody>';
 foreach($rows as $r){echo '<tr>';foreach($columns as $key=>$label){$v=$r[$key]??'';echo '<td>'.h(in_array($key,$money,true)?money((int)$v,(string)$r['currency']):(string)$v).'</td>';}echo '</tr>';}echo '</tbody></table></div>';
}
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Centro de control · Eveliax Studio</title><link rel="stylesheet" href="control.css"><link rel="stylesheet" href="workspace-compact.css?v=1"></head><body><main>
<?=auth_banner($db)?>
<header><div><h1>Centro de control</h1><p>Estado registrado · Sin llamadas externas</p></div><a href="index.php">Volver al estudio</a></header>
<nav><a href="admin.php">Clientes, usuarios y modelos</a><a href="spend.php">Gasto y autorizaciones</a><a href="billing.php">Planes y facturación</a><a href="infrastructure.php">Infraestructura y rentabilidad</a><a href="consumo.php">Consumo</a></nav>
<section class="metrics"><article><small>Clientes activos</small><strong><?= (int)$s['clients'][0]['active']?> / <?= (int)$s['clients'][0]['total']?></strong></article><article><small>Acciones pendientes detectadas</small><strong><?=count($actions)?></strong></article><article><small>Facturación</small><strong>Sandbox</strong><small>Sin cobros reales integrados</small></article><article><small>Límites de planes</small><strong><?=!empty($config['billing_enforce'])?'Activos':'Desactivados'?></strong></article></section>
<section><h2>Requiere tu atención</h2><?php if(!$actions):?><p>No hay incidencias detectadas por estas consultas. No equivale a una certificación de funcionamiento.</p><?php endif;foreach($actions as $a):?><div class="action"><div><b><?=h($a['title'])?></b><p><?=h($a['detail'])?></p></div><a href="<?=h($a['url'])?>">Revisar</a></div><?php endforeach;?></section>
<section><h2>Paradas de emergencia</h2><p>Una parada impide nuevos gastos autorizados por SpendGuard; no garantiza cancelar trabajos remotos ya enviados.</p><?php control_table($s['stops'],['provider'=>'Proveedor','reason'=>'Motivo','changed_at'=>'Fecha']);?><a href="spend.php">Gestionar paradas</a></section>
<section><h2>Autorizaciones económicas</h2><p>Importes por pagador, moneda y estado. No sumar monedas ni interpretar los techos como cargos reales.</p><?php control_table($s['grants'],['payer'=>'Pagador','currency'=>'Moneda','status'=>'Estado','total'=>'Número','ceiling'=>'Techo autorizado','reserved'=>'Reservado','spent'=>'Registrado'],['ceiling','reserved','spent']);?></section>
<section><h2>Operaciones sin cierre</h2><?php control_table($s['operations'],['provider'=>'Proveedor','status'=>'Estado','total'=>'Número']);?></section>
<section><h2>Facturación de prueba</h2><?php control_table($s['invoices'],['mode'=>'Modo','currency'=>'Moneda','status'=>'Estado','total'=>'Facturas','amount'=>'Importe'],['amount']);?><h3>Suscripciones</h3><?php control_table($s['subscriptions'],['status'=>'Estado','total'=>'Número']);?></section>
<section><h2>Producción</h2><?php control_table($s['jobs'],['status'=>'Estado','total'=>'Campañas']);?><p>Estos estados no acreditan la disponibilidad de modelos neuronales.</p></section>
</main></body></html>
