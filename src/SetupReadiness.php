<?php
declare(strict_types=1);
require_once __DIR__.'/Billing.php';
/** Local-only configuration inspection. Never contacts providers or exposes secrets. */
function setup_readiness(array $c, array $applied, array $expected): array {
    $key=base64_decode((string)($c['oauth_encryption_key']??''),true);
    $url=parse_url((string)($c['public_url']??''));
    $pending=array_values(array_diff($expected,$applied));
    return [
        ['Base de datos y migraciones', !$pending?'ready':'blocked', !$pending?'Esquema actualizado':count($pending).' migraciones pendientes',''],
        ['Cifrado de credenciales', is_string($key)&&strlen($key)===32?'ready':'blocked','Clave de cifrado de 32 bytes requerida',''],
        ['Firma de recursos', preg_match('/^[a-f0-9]{64}$/iD',(string)($c['media_signing_key']??''))?'ready':'blocked','Clave hexadecimal de 32 bytes requerida',''],
        ['Dominio público', is_array($url)&&($url['scheme']??'')==='https'&&!empty($url['host'])?'ready':'review','HTTPS requerido para producción',''],
        ['Procesamiento de pago', ($c['generation_free_only']??true)!==false?'protected':'review','Las autorizaciones económicas siguen siendo obligatorias','spend.php'],
        ['Publicación social', !empty($c['allow_publish'])?'review':'protected','Permisos y publicación real requieren prueba independiente','connections.php'],
        ['Facturación', ($c['billing_mode']??'sandbox')==='sandbox'?'protected':(($c['billing_mode']??'')==='transfer'&&billing_transfer_configured($c)?'review':'blocked'),($c['billing_mode']??'sandbox')==='sandbox'?'Entorno de pruebas, sin cobros reales':(($c['billing_mode']??'')==='transfer'&&billing_transfer_configured($c)?'Transferencia habilitable; conciliación y validación fiscal independientes':'Faltan datos confirmados de cobro o el modo no está soportado'),'billing.php'],
        ['Motores neuronales','review','Configuración no equivale a generación verificada','image-engines.php'],
    ];
}
