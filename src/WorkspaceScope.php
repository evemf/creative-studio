<?php
declare(strict_types=1);
/** Persisted identity of the internal inspiration catalogue. */
const AUTO_CATALOGUE_NAME='Studio · catálogo editorial interno';
const AUTO_CATALOGUE_CONTEXT='studio_shared_editorial_v1: generic synthetic samples only; no client facts or assets';

function workspace_public_brand_sql(string $alias=''): string {
    if($alias!==''&&!preg_match('/^[a-z][a-z0-9_]*$/D',$alias))throw new InvalidArgumentException('Invalid SQL alias');
    $p=$alias===''?'':$alias.'.';
    // Also restricted to the brands the current user may use (per-brand permissions; '' when unrestricted).
    $access=function_exists('brand_access_sql')?brand_access_sql($alias):'';
    return "(COALESCE(" . $p . "context,'') <> '" . AUTO_CATALOGUE_CONTEXT . "' AND " . $p . "name <> '" . AUTO_CATALOGUE_NAME . "'".$access.")";
}
function workspace_is_catalogue(array $brand): bool {
    return ($brand['context']??null)===AUTO_CATALOGUE_CONTEXT||($brand['name']??null)===AUTO_CATALOGUE_NAME;
}
function workspace_private_order_sql(string $alias): string {
    if(!preg_match('/^[a-z][a-z0-9_]*$/D',$alias))throw new InvalidArgumentException('Invalid SQL alias');
    return "NOT EXISTS (SELECT 1 FROM auto_proposal_batches internal_batch WHERE internal_batch.tenant_id={$alias}.tenant_id AND internal_batch.brand_id={$alias}.brand_id AND internal_batch.order_id={$alias}.id AND internal_batch.shared=1)";
}

/** Statuses of the personal content collection: drafts, scheduled, in-flight, published and
 * attempts that need attention. Trash, archive and cancelled items stay out. */
const WORKSPACE_OWN_PUBLICATION_STATUSES=['draft','scheduled','publishing','published','failed','error','uncertain'];
function workspace_own_publication_sql(string $alias='p'):string {
 if(!preg_match('/^[a-z][a-z0-9_]*$/D',$alias))throw new InvalidArgumentException('Invalid SQL alias');
 return "$alias.status IN ('".implode("','",WORKSPACE_OWN_PUBLICATION_STATUSES)."')";
}
function workspace_manual_order_sql(string $alias='o'):string {
 if(!preg_match('/^[a-z][a-z0-9_]*$/D',$alias))throw new InvalidArgumentException('Invalid SQL alias');
 return "NOT EXISTS (SELECT 1 FROM auto_proposal_batches generated_batch WHERE generated_batch.tenant_id={$alias}.tenant_id AND generated_batch.brand_id={$alias}.brand_id AND generated_batch.order_id={$alias}.id)";
}
