<?php
require_once __DIR__.'/OrchestratorRuntime.php';
/**
 * Campaign processing step. Delegates to the persistent orchestrator (DAG with
 * leases, retries, approvals and partial regeneration). Kept for callers that
 * predate it (office "tick", bin/worker.php).
 */
function worker_step(PDO $db, ?int $tenant=null):void { orch_step($db, $tenant); }

/** User-safe error text: specific enough to act on, never exposes keys or raw provider bodies. */
function worker_error_message(Throwable $e): string {
 $m=$e->getMessage();
 if($e instanceof RuntimeException && preg_match('/^(Ningún proveedor|API disabled|API quota disabled|Monthly API quota exhausted|No scenes available|Coste desconocido|Presupuesto)/u',$m)){
  return match(true){str_starts_with($m,'API disabled'),str_starts_with($m,'API quota disabled')=>'La generación con IA está desactivada en la configuración.',str_starts_with($m,'Monthly API quota')=>'Se ha agotado la cuota mensual de llamadas de este cliente.',str_starts_with($m,'No scenes')=>'No hay escenas de guion válidas para preparar el montaje.',default=>mb_substr($m,0,300)};
 }
 return 'No se pudo completar la etapa. Comprueba el proveedor, la cuota y la configuración.';
}
