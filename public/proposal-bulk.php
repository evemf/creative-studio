<?php
declare(strict_types=1);
// Bulk actions from the proposals gallery. JSON only; same permissions as the card actions.
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/ProposalActions.php';
session_boot();$db=db();$ctx=auth_context($db);
header('Content-Type: application/json; charset=utf-8');header('X-Content-Type-Options: nosniff');header('Cache-Control: no-store');
try{
 if(!$ctx){http_response_code(401);throw new InvalidArgumentException('Inicia sesión');}
 if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){http_response_code(405);throw new InvalidArgumentException('Método no permitido');}
 $canEdit=!empty($ctx['user']['platform_admin'])||(ROLES[$ctx['user']['role']]??0)>=ROLES['editor'];
 if(!$canEdit||empty($_SESSION['csrf'])||!is_string($_POST['csrf']??null)||!hash_equals((string)$_SESSION['csrf'],$_POST['csrf'])){http_response_code(403);throw new InvalidArgumentException('Sesión o permisos inválidos');}
 $items=$_POST['items']??[];if(!is_array($items))throw new InvalidArgumentException('Selección inválida');
 $results=proposal_bulk($db,(int)$ctx['tenant'],(int)$ctx['user']['id'],(string)($_POST['action']??''),$items,(int)($_POST['brand']??0),is_string($_POST['network']??null)?$_POST['network']:'');
 audit($db,(int)$ctx['user']['id'],(int)$ctx['tenant'],'proposal.bulk_'.(string)$_POST['action'],count($results).' items');
 studio_json_response(['results'=>$results,'ok'=>count(array_filter($results,fn($r)=>$r['ok']))],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);
}catch(InvalidArgumentException $e){if(http_response_code()===200)http_response_code(422);studio_json_response(['error'=>$e->getMessage()],JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);}
catch(Throwable $e){error_log('proposal-bulk: '.$e->getMessage());http_response_code(500);studio_json_response(['error'=>'No se pudo completar la acción'],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);}
