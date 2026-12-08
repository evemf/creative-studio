<?php
declare(strict_types=1);
/** Read-only platform projection. No provider calls, credentials or financial mutations. */
final class AdminOverview {
    public function __construct(private PDO $db) {}
    public function snapshot(): array {
        $queries = [
            'clients' => 'SELECT COUNT(*) total, COALESCE(SUM(active=1),0) active FROM tenants',
            'grants' => "SELECT payer,currency,status,COUNT(*) total,SUM(max_total_micros) ceiling,SUM(reserved_micros) reserved,SUM(spent_micros) spent FROM spend_grants GROUP BY payer,currency,status ORDER BY payer,currency,status",
            'operations' => "SELECT provider,status,COUNT(*) total FROM spend_operations WHERE status IN ('reserved','submitted','uncertain') GROUP BY provider,status ORDER BY provider,status",
            'stops' => 'SELECT provider,reason,changed_at FROM spend_switches WHERE stopped=1 ORDER BY provider',
            'invoices' => 'SELECT mode,currency,status,COUNT(*) total,SUM(total_micros) amount FROM billing_invoices GROUP BY mode,currency,status ORDER BY mode,currency,status',
            'subscriptions' => 'SELECT status,COUNT(*) total FROM billing_subscriptions GROUP BY status ORDER BY status',
            'jobs' => 'SELECT status,COUNT(*) total FROM jobs GROUP BY status ORDER BY status',
            'rates' => 'SELECT provider,COUNT(*) total,SUM(verified_at < UTC_DATE() - INTERVAL 45 DAY) stale FROM spend_price_profiles GROUP BY provider ORDER BY provider',
            'unmatched' => 'SELECT provider,currency,COUNT(*) total,SUM(amount_micros) amount FROM provider_charges WHERE operation_id IS NULL AND acknowledged_by IS NULL GROUP BY provider,currency ORDER BY provider,currency',
        ];
        $out=[];
        foreach ($queries as $key=>$sql) $out[$key]=$this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        return $out;
    }
    public static function actions(array $snapshot): array {
        $actions=[];
        foreach ($snapshot['operations'] as $r) if ($r['status']==='uncertain') $actions[]=['title'=>'Conciliar '.$r['provider'], 'detail'=>(int)$r['total'].' operaciones inciertas; no reenviar automáticamente.', 'url'=>'spend.php'];
        foreach ($snapshot['grants'] as $r) if ($r['status']==='pending') $actions[]=['title'=>'Revisar autorizaciones', 'detail'=>(int)$r['total'].' pendientes · '.$r['payer'].' · '.$r['currency'], 'url'=>'spend.php'];
        foreach ($snapshot['rates'] as $r) if ((int)$r['stale']>0) $actions[]=['title'=>'Actualizar tarifas de '.$r['provider'], 'detail'=>(int)$r['stale'].' tarifas caducadas.', 'url'=>'spend.php'];
        foreach ($snapshot['unmatched'] as $r) $actions[]=['title'=>'Revisar cargos de '.$r['provider'], 'detail'=>(int)$r['total'].' cargos sin conciliar · '.$r['currency'], 'url'=>'spend.php'];
        return $actions;
    }
}
