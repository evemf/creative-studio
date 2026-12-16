<?php
declare(strict_types=1);
require_once __DIR__.'/../src/OllamaRuntime.php';
foreach(['qwen3.5:2b','qwen3.5:0.8b'] as $tag){
    $key=OLLAMA_MODEL_KEYS[$tag]??null;
    if(!$key || ollama_model_allowed($tag,[],true) || ollama_model_allowed($tag,[$key=>['passed'=>0]],true) || !ollama_model_allowed($tag,[$key=>['passed'=>1]],true)){
        fwrite(STDERR,"FAIL lightweight acceptance gate: ".$tag.PHP_EOL);exit(1);
    }
}
echo "PASS lightweight acceptance gate (no inference)".PHP_EOL;
