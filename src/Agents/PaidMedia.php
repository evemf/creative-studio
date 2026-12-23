<?php
declare(strict_types=1);
require_once __DIR__.'/../MetaConnection.php';

/** Read-only advertising connector. No remote mutation or spending capability is exposed. */
function paid_media_assert_brand(PDO $db,int $tenant,int $brand):void {
    $q=$db->prepare('SELECT 1 FROM brands b JOIN tenants t ON t.id=b.tenant_id AND t.active=1 WHERE b.tenant_id=? AND b.id=?');
    $q->execute([$tenant,$brand]);
    if(!$q->fetchColumn())throw new InvalidArgumentException('Marca no disponible');
}

/** Credentials are supplied by the operator, scoped to the exact tenant and brand. */
function paid_media_account(array $config,int $tenant,int $brand,?PDO $db=null):?array {
    if($db!==null){require_once __DIR__.'/../MetaAdsConnection.php';$saved=meta_ads_saved($db,$config,$tenant,$brand);if($saved!==null){if($saved['state']!=='stored')return null;return ['account_id'=>$saved['account_id'],'token'=>$saved['token'],'conversion_action'=>$saved['conversion_action']??''];}}
    $accounts=$config['meta_ads_accounts']??null;
    if($accounts===null){
        $raw=getenv('STUDIO_META_ADS_ACCOUNTS');
        if($raw===false||$raw==='')return null;
        $accounts=json_decode($raw,true);
        if(!is_array($accounts))throw new InvalidArgumentException('Configuración de cuentas Meta Ads no válida');
    }
    if(!is_array($accounts))throw new InvalidArgumentException('Configuración de cuentas Meta Ads no válida');
    $a=$accounts[$tenant][$brand]??null;
    if($a===null)return null;
    if(!is_array($a)||!preg_match('/^act_[0-9]{1,30}$/D',(string)($a['account_id']??''))||
       !is_string($a['token']??null)||$a['token']===''||preg_match('/[\x00-\x20\x7f]/',$a['token']))throw new InvalidArgumentException('Cuenta Meta Ads no válida; revisa la configuración privada');
    $action=(string)($a['conversion_action']??'');
    if($action!==''&&!preg_match('/^[a-zA-Z0-9_.:-]{1,100}$/D',$action))throw new InvalidArgumentException('Evento de conversión no válido');
    return ['account_id'=>$a['account_id'],'token'=>$a['token'],'conversion_action'=>$action];
}

/** No confidential ad performance is delivered to a remotely hosted LLM. */
function paid_media_local_agent(PDO $db,int $tenant,array $version):bool {
    $ids=array_values(array_unique(array_merge([(int)($version['model_id']??0)],array_map('intval',(array)($version['fallback_model_ids']??[])))));
    $s=$db->prepare("SELECT 1 FROM ai_models m WHERE m.id=? AND m.enabled=1 AND m.kind='llm' AND m.provider='ollama' AND m.cost_class='self_hosted' AND (m.owner_tenant_id IS NULL OR m.owner_tenant_id=?)");
    foreach($ids as $id){if($id<=0)return false;$s->execute([$id,$tenant]);if(!$s->fetchColumn())return false;}
    return true;
}

function paid_media_number(mixed $v):?float {
    if(!is_numeric($v))return null;
    $n=(float)$v;return is_finite($n)&&$n>=0?$n:null;
}
function paid_media_action(mixed $rows,string $type):?float {
    if($type===''||!is_array($rows))return null;
    $matches=[];
    foreach($rows as $r)if(is_array($r)&&($r['action_type']??null)===$type)$matches[]=paid_media_number($r['value']??null);
    // Duplicate or missing action rows are ambiguous, not evidence of zero.
    return count($matches)===1?$matches[0]:null;
}
function paid_media_ratio(?float $num,?float $den,float $factor=1):?float {
    if($num===null||$den===null||$den<=0)return null;
    $n=$num/$den*$factor;return is_finite($n)?round($n,4):null;
}
function paid_media_metrics(array $row,string $action):array {
    $impressions=paid_media_number($row['impressions']??null);
    $clicks=paid_media_number($row['clicks']??null);
    $spend=paid_media_number($row['spend']??null);
    $conversions=paid_media_action($row['actions']??null,$action);
    $value=paid_media_action($row['action_values']??null,$action);
    return ['campaign_id'=>(string)($row['campaign_id']??''),'campaign_name'=>mb_substr((string)($row['campaign_name']??''),0,160),
        'date_start'=>(string)($row['date_start']??''),'date_stop'=>(string)($row['date_stop']??''),
        'impressions'=>$impressions,'clicks'=>$clicks,'spend'=>$spend,'ctr_percent'=>paid_media_ratio($clicks,$impressions,100),
        'cpc'=>paid_media_ratio($spend,$clicks),'cpm'=>paid_media_ratio($spend,$impressions,1000),
        'conversion_action'=>$action?:null,'conversions'=>$conversions,'cpa'=>paid_media_ratio($spend,$conversions),
        'purchase_value'=>in_array($action,['purchase','offsite_conversion.fb_pixel_purchase','omni_purchase'],true)?$value:null,
        'roas'=>in_array($action,['purchase','offsite_conversion.fb_pixel_purchase','omni_purchase'],true)?paid_media_ratio($value,$spend):null];
}

/** Injectable transport for deterministic tests; one page only, no silent extrapolation. */
function paid_media_insights(array $config,array $account,string $period='last_30d',?callable $transport=null):array {
    if(!in_array($period,['last_7d','last_30d','last_90d'],true))throw new InvalidArgumentException('Periodo no válido');
    $get=$transport??'meta_get';$id=$account['account_id'];$token=$account['token'];
    $info=$get($config,$id,['fields'=>'currency'],$token);
    $currency=(string)($info['currency']??'');
    if(!preg_match('/^[A-Z]{3}$/D',$currency))throw new RuntimeException('Meta no confirmó la moneda de la cuenta');
    $r=$get($config,$id.'/insights',['level'=>'campaign','date_preset'=>$period,'limit'=>25,
        'fields'=>'campaign_id,campaign_name,date_start,date_stop,impressions,clicks,spend,actions,action_values'],$token);
    if(!isset($r['data'])||!is_array($r['data']))throw new RuntimeException('Meta no confirmó resultados de publicidad');
    $rows=[];foreach(array_slice($r['data'],0,25) as $row)if(is_array($row))$rows[]=paid_media_metrics($row,$account['conversion_action']);
    return ['status'=>$rows?'observed':'no_rows','period'=>$period,'currency'=>$currency,'click_basis'=>'all_clicks','conversion_action'=>$account['conversion_action']?:null,
        'rows'=>$rows,'partial'=>!empty($r['paging']['next'])||count($r['data'])>25,
        'note'=>'Datos agregados de Meta, no causalidad. Valores ausentes son null, no cero. Sin extrapolación; atribución de la cuenta y evento configurado. No se modificó ninguna campaña.'];
}

/** Money is integer minor units, not floats. This is a plan, not a spending authorization. */
function paid_media_budget(int $minor,int $days,string $currency):array {
    if($minor<1||$minor>100000000||$days<1||$days>365||!preg_match('/^[A-Z]{3}$/D',$currency))throw new InvalidArgumentException('Presupuesto, moneda o duración no válidos');
    $test=intdiv($minor,5);
    return ['status'=>'proposal_only','currency'=>$currency,'total_minor'=>$minor,'test_minor'=>$test,'main_minor'=>$minor-$test,
        'days'=>$days,'daily_base_minor'=>intdiv($minor,$days),'days_with_one_extra_minor'=>$minor%$days,
        'note'=>'Distribución orientativa 80/20; la suma no supera el presupuesto indicado. No autoriza gasto ni configura límites en Meta.'];
}

function agent_tool_paid_media_insights(array $ctx,array $in):array {
    $tenant=(int)$ctx['tenant'];$brand=(int)$ctx['brand'];
    paid_media_assert_brand($ctx['db'],$tenant,$brand);
    if(!paid_media_local_agent($ctx['db'],$tenant,$ctx['version']))throw new InvalidArgumentException('Las estadísticas publicitarias requieren modelos Ollama locales, incluidas las alternativas');
    $a=paid_media_account($ctx['config'],$tenant,$brand,$ctx['db']);
    if(!$a)return ['result'=>['status'=>'not_connected','note'=>'No hay cuenta Ads configurada para esta marca. No inventes métricas ni publicaciones.']];
    return ['result'=>paid_media_insights($ctx['config'],$a,$in['period']??'last_30d'),'untrusted'=>true];
}
function agent_tool_paid_media_budget(array $ctx,array $in):array {
    return ['result'=>paid_media_budget($in['total_minor'],$in['days'],strtoupper($in['currency']))];
}
function agent_tool_paid_media_team(array $ctx,array $in):array {
    $db=$ctx['db'];$tenant=(int)$ctx['tenant'];paid_media_assert_brand($db,$tenant,(int)$ctx['brand']);
    $q=$db->prepare("SELECT a.id,a.agent_key,a.name,w.role,
        (SELECT COUNT(*) FROM agent_runs r WHERE r.tenant_id=a.tenant_id AND r.agent_id=a.id AND r.status IN ('queued','running','waiting_approval','waiting_children')) AS load_count
        FROM agents a JOIN office_workers w ON w.id=a.office_worker_id AND w.tenant_id=a.tenant_id AND w.active=1
        WHERE a.tenant_id=? AND a.status='active' AND w.role IN ('strategy','research','copy','creative','designer','media','analytics','quality','script','voice')
        ORDER BY load_count,a.id LIMIT 40");
    $q->execute([$tenant]);$rows=[];
    foreach($q->fetchAll() as $r){$a=agent_get($db,$tenant,(int)$r['id']);if($a&&$a['version']&&paid_media_local_agent($db,$tenant,$a['version']))$rows[]=['agent_key'=>$r['agent_key'],'name'=>$r['name'],'role'=>$r['role'],'active_runs'=>(int)$r['load_count']];}
    return ['result'=>['team'=>$rows,'note'=>'Especialistas reales, no disponibilidad garantizada. Delega por agent_key y espera entregables confirmados.']];
}
