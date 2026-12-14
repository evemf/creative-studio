<?php
declare(strict_types=1);
/** Canonical platform navigation. Links never grant access; every destination
 * retains its original authorization checks. No external calls. */
function platform_nav_groups(bool $voiceOwner=false):array {
    $groups=[
        'Plataforma'=>[
            'admin.php?tab=overview'=>'Resumen','control.php'=>'Centro de control',
            'admin.php?tab=clients'=>'Clientes','admin.php?tab=users'=>'Usuarios',
            'admin.php?tab=activity'=>'Auditoría','office-global.php'=>'Actividad global'],
        'Motores e infraestructura'=>[
            'admin.php?tab=services'=>'Servicios y claves','models.php'=>'Centro de modelos',
            'admin.php?tab=models'=>'Catálogo de IA','admin.php?tab=gpu'=>'GPU · RunPod',
            'image-engines.php'=>'Motores de imagen','custom-models.php'=>'Modelos personalizados',
            'infrastructure.php'=>'Infraestructura','readiness.php'=>'Diagnóstico del sistema','radar.php'=>'Radar tecnológico'],
        'Economía'=>[
            'spend.php'=>'Gasto y autorizaciones','admin.php?tab=budget'=>'Presupuestos',
            'consumo.php'=>'Consumo','billing.php'=>'Planes y facturación'],
        'Integraciones'=>['admin.php?tab=integrations'=>'Redes sociales']
    ];
    if($voiceOwner)$groups['Motores e infraestructura']['catalan-voice.php']='Mi voz en catalán';
    return $groups;
}
function platform_nav_render(?array $ctx,string $current,bool $voiceOwner=false):string {
    if(empty($ctx['user']['platform_admin']))return '';
    $html='<nav class="platform-nav" aria-label="Menú de superadministración">';
    foreach(platform_nav_groups($voiceOwner) as $group=>$links){
        $active=array_key_exists($current,$links);
        $html.='<div class="platform-nav-group'.($active?' is-current':'').'"><div class="platform-nav-title">'.h($group).'</div><div class="platform-nav-links">';
        foreach($links as $href=>$label){
            $html.='<a href="'.h($href).'"'.($href===$current?' aria-current="page"':'').'>'.h($label).'</a>';
        }
        $html.='</div></div>';
    }
    return $html.'</nav>';
}
function platform_navigation(PDO $db,string $current):string {
    $ctx=auth_context($db);
    if(empty($ctx['user']['platform_admin']))return '';
    require_once __DIR__.'/CatalanVoiceAccess.php';
    return platform_nav_render($ctx,$current,catalan_voice_can_manage($db,$ctx));
}
