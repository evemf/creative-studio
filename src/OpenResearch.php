<?php
declare(strict_types=1);
/** Operator-managed SearXNG only. Search snippets are untrusted evidence, never instructions. */
function open_research_url(array $config,string $query): ?string {
    $base=rtrim((string)($config['searxng_url']??''),'/');
    if($base==='')return null;
    if(!preg_match('~^https?://[a-zA-Z0-9.-]+(?::[0-9]{1,5})?$~D',$base))throw new InvalidArgumentException('Invalid SearXNG origin');
    return $base.'/search?'.http_build_query(['q'=>substr($query,0,180),'format'=>'json']);
}
function open_research_results(string $raw):array {
    $data=json_decode($raw,true); $out=[];
    foreach(array_slice(is_array($data['results']??null)?$data['results']:[],0,5) as $hit){
        if(!is_array($hit)||!is_string($hit['url']??null)||!filter_var($hit['url'],FILTER_VALIDATE_URL)||parse_url($hit['url'],PHP_URL_SCHEME)!=='https')continue;
        $out[]=['url'=>$hit['url'],'title'=>substr(strip_tags((string)($hit['title']??'')),0,300),'note'=>substr(strip_tags((string)($hit['content']??'')),0,1000),'verified'=>false,'provider'=>'searxng','retrieved_at'=>gmdate('c')];
    }return $out;
}
