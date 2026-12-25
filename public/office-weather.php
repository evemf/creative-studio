<?php require __DIR__.'/../src/core.php';require __DIR__.'/../src/OfficeWeather.php';session_boot();header('Content-Type: application/json');header('Cache-Control: private, max-age=300');
$s=auth_tenant_statement(db());if(!$s->fetchColumn()){http_response_code(403);echo '{}';exit;}session_write_close();
try{echo json_encode(['weather'=>office_weather()],JSON_THROW_ON_ERROR);}catch(Throwable $e){error_log('Office weather: '.$e->getMessage());echo '{"weather":null}';}
