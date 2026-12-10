<?php
declare(strict_types=1);

/** Deterministic brand artwork. No model call, no billing, no invented logo. */
const BRAND_ARTWORK_FORMATS = [
    'merch_square'=>[2400,2400], 'merch_portrait'=>[2400,3000],
    'social_square'=>[1080,1080], 'social_portrait'=>[1080,1350], 'story'=>[1080,1920],
];
function brand_artwork_render(string $source,string $destination,string $format,string $background='transparent'):array {
    if(!isset(BRAND_ARTWORK_FORMATS[$format]))throw new InvalidArgumentException('Formato de arte final no admitido');
    if($background!=='transparent'&&!preg_match('/^#[0-9a-fA-F]{6}$/D',$background))throw new InvalidArgumentException('Fondo no válido');
    if(!extension_loaded('gd'))throw new RuntimeException('GD no disponible');
    $info=@getimagesize($source);
    if(!$info||!in_array($info['mime'],['image/png','image/jpeg'],true)||$info[0]*$info[1]>16000000)throw new InvalidArgumentException('Logo PNG/JPEG no válido o demasiado grande');
    $logo=$info['mime']==='image/png'?@imagecreatefrompng($source):@imagecreatefromjpeg($source);
    if(!$logo)throw new RuntimeException('No se pudo leer el logo');
    [$w,$h]=BRAND_ARTWORK_FORMATS[$format];
    $canvas=imagecreatetruecolor($w,$h);
    if(!$canvas)throw new RuntimeException('No se pudo crear el lienzo');
    imagealphablending($canvas,false);
    imagesavealpha($canvas,true);
    $color=$background==='transparent'?imagecolorallocatealpha($canvas,0,0,0,127):imagecolorallocate($canvas,hexdec(substr($background,1,2)),hexdec(substr($background,3,2)),hexdec(substr($background,5,2)));
    imagefill($canvas,0,0,$color);
    // Preserve proportions and original resolution; do not pretend raster upscaling adds print detail.
    $scale=min(1.0,$w*.8/$info[0],$h*.8/$info[1]);
    $lw=max(1,(int)round($info[0]*$scale));$lh=max(1,(int)round($info[1]*$scale));
    if($background!=='transparent')imagealphablending($canvas,true);
    if(!imagecopyresampled($canvas,$logo,intdiv($w-$lw,2),intdiv($h-$lh,2),0,0,$lw,$lh,$info[0],$info[1])||!imagepng($canvas,$destination,6))throw new RuntimeException('No se pudo exportar el PNG');
    return ['width'=>$w,'height'=>$h,'logo_width'=>$lw,'logo_height'=>$lh,'background'=>$background,'print_review_required'=>str_starts_with($format,'merch_'),'note'=>'Composición raster sin ampliar ni redibujar el logo. Comprueba tamaño físico, resolución, color y requisitos del proveedor antes de imprimir.'];
}
function brand_artwork_create(PDO $db,int $tenant,int $brand,int $user,string $format,string $background):array {
    require_once __DIR__.'/BrandKit.php';
    require_once __DIR__.'/ImageEngine.php';
    require_once __DIR__.'/DirectProduction.php';
    $s=$db->prepare('SELECT b.id FROM brands b JOIN tenants t ON t.id=b.tenant_id AND t.active=1 WHERE b.id=? AND b.tenant_id=?');
    $s->execute([$brand,$tenant]);if(!$s->fetchColumn())throw new InvalidArgumentException('Marca no disponible');
    $kit=brand_kit($db,$tenant,$brand);
    if(!$kit['configured']||!$kit['logo'])throw new InvalidArgumentException('Configura primero el logo original de la marca');
    if($background!=='transparent'&&!in_array(strtolower($background),array_map('strtolower',$kit['colors']),true))throw new InvalidArgumentException('Selecciona un color del kit de marca o transparente');
    $source=image_resource_path($db,$tenant,$brand,(int)$kit['logo']);
    $tmp=tempnam(sys_get_temp_dir(),'studio-brand-');if($tmp===false)throw new RuntimeException('Almacenamiento temporal no disponible');
    try{
        $qa=brand_artwork_render($source,$tmp,$format,$background);
        $id=production_store($db,$tenant,$brand,$tmp,'image/png','arte-marca-'.$format.'.png',['origin'=>'brand_artwork','generated'=>false,'logo_resource_id'=>$kit['logo'],'logo_sha256'=>hash_file('sha256',$source),'format'=>$format,'qa'=>$qa]);
        audit($db,$user,$tenant,'brand.artwork','resource:'.$id,['format'=>$format,'logo'=>$kit['logo']]);
        return ['resource'=>$id,'status'=>'done','format'=>$format,'qa'=>$qa];
    }finally{@unlink($tmp);}
}
