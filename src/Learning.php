<?php
function learning_notes(PDO $db,int $tenant,int $brand,string $agent):array {$s=$db->prepare('SELECT note FROM agent_memory WHERE tenant_id=? AND brand_id=? AND agent=? ORDER BY id DESC LIMIT 12');$s->execute([$tenant,$brand,$agent]);return $s->fetchAll(PDO::FETCH_COLUMN);}

/** Observed metrics only, scoped to the current brand. No inferred causal claims. */
function learning_observations(PDO $db,int $tenant,int $brand): array {
    $s=$db->prepare("SELECT p.platform,p.format,m.metric,m.value,m.day FROM publications p JOIN metric_snapshots m ON m.publication_id=p.id WHERE p.tenant_id=? AND p.brand_id=? AND p.status='published' AND m.day>=UTC_DATE()-INTERVAL 30 DAY AND m.metric IN ('reach','views','likes','comments','shares','saved') ORDER BY m.day DESC,p.id DESC,m.metric LIMIT 60");
    $s->execute([$tenant,$brand]);
    return $s->fetchAll(PDO::FETCH_ASSOC);
}
