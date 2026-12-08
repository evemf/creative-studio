<?php
function analytics_agent(array $context):array {
 $rows=$context['metrics']??[];$out=[];foreach($rows as $r){if(!is_array($r)||!isset($r['views'],$r['interactions'])||!is_numeric($r['views'])||!is_numeric($r['interactions'])||$r['views']<0||$r['interactions']<0)continue;$out[]=['views'=>(int)$r['views'],'interactions'=>(int)$r['interactions'],'interaction_per_view'=>$r['views']>0?round($r['interactions']/$r['views']*100,2):null];}return ['status'=>$out?'manual':'unavailable','metrics'=>$out];
}
