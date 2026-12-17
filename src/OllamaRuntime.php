<?php
declare(strict_types=1);

/** Single mapping from deployed tags to model registry evidence; no client-supplied tags. */
const OLLAMA_MODEL_KEYS=[
    'qwen3.5:9b'=>'qwen35-9b',
    'qwen3.5:4b'=>'qwen35-4b',
    'qwen3.5:2b'=>'qwen35-2b',
    'qwen3.5:0.8b'=>'qwen35-08b',
    'qwen3-embedding:0.6b'=>'qwen3-embedding-0.6b',
    'qwen3-embedding:4b'=>'qwen3-embedding-4b',
];
const OLLAMA_DEFAULT_CHAT='qwen3.5:9b';
const OLLAMA_DEFAULT_KEEP_ALIVE='5m';
/** A failed acceptance remains excluded until explicitly retested successfully.
 * Age is displayed separately; never let a known failure silently expire into service. */
function ollama_acceptance_allowed(?array $latest,bool $requireEvidence):bool {
    return $latest===null?!$requireEvidence:!empty($latest['passed']);
}
function ollama_latest_evidence(PDO $db):array {
    $q=$db->query("SELECT e.model_key,e.passed,e.created_at FROM model_evaluations e JOIN (SELECT model_key,MAX(id) id FROM model_evaluations WHERE metric='technical_inference_v1' AND task IN ('language','embedding') GROUP BY model_key) l ON l.id=e.id");
    $out=[];foreach($q->fetchAll(PDO::FETCH_ASSOC) as $row)$out[$row['model_key']]=$row;return $out;
}
function ollama_model_allowed(string $tag,array $evidence,bool $requireEvidence):bool {
    $key=OLLAMA_MODEL_KEYS[$tag]??null;
    // Custom and other catalog models retain their existing explicit assignment and circuit breaker.
    return $key===null?true:ollama_acceptance_allowed($evidence[$key]??null,$requireEvidence);
}
/** Native duration fields are nanoseconds. Keep only numeric telemetry, never prompts or replies. */
function ollama_timing(array $body,float $wall,int $status,int $errno=0):array {
    $out=['http'=>$status,'curl_errno'=>$errno,'wall_seconds'=>round($wall,3)];
    foreach(['load_duration','prompt_eval_duration','eval_duration','total_duration'] as $k){
        if(is_numeric($body[$k]??null)&&$body[$k]>=0)$out[$k.'_seconds']=round((float)$body[$k]/1e9,3);
    }
    foreach(['prompt_eval_count','eval_count'] as $k)if(is_numeric($body[$k]??null)&&$body[$k]>=0)$out[$k]=(int)$body[$k];
    if(is_numeric($body['eval_duration']??null)&&(float)$body['eval_duration']>0&&is_numeric($body['eval_count']??null)&&(float)$body['eval_count']>0)$out['tokens_per_second']=round((float)$body['eval_count']*1e9/(float)$body['eval_duration'],2);
    return $out;
}
/** Native Ollama transport for confirmed owned routes. No redirects, retries or paid fallback. */
function ollama_native_request(string $url,string $token,array $payload,int $timeout=180):array {
    $raw='';$ch=curl_init($url);$headers=['Content-Type: application/json'];
    if($token!=='')$headers[]='Authorization: Bearer '.$token;
    curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_HTTPHEADER=>$headers,CURLOPT_POSTFIELDS=>json_encode($payload,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>max(10,min(300,$timeout)),CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTP|CURLPROTO_HTTPS,CURLOPT_WRITEFUNCTION=>static function($ch,$chunk)use(&$raw){if(strlen($raw)+strlen($chunk)>8*1024*1024)return 0;$raw.=$chunk;return strlen($chunk);}]);
    try{$ok=curl_exec($ch);$status=$ok===false?0:(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);$errno=curl_errno($ch);$wall=(float)curl_getinfo($ch,CURLINFO_TOTAL_TIME);}
    finally{curl_close($ch);}
    $body=$ok===false?[]:json_decode($raw,true);$body=is_array($body)?$body:[];
    return ['status'=>$status,'body'=>$body,'timing'=>ollama_timing($body,$wall,$status,$errno)];
}
