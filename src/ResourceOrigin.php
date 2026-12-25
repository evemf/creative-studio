<?php
declare(strict_types=1);
/** Origin and collection are independent: an imported starter may itself be AI-generated. */
const RESOURCE_ORIGINS=['brand'=>'Subido por la marca','youtube'=>'Importado de YouTube','ai'=>'Generado con IA','stock'=>'Banco de recursos','starter'=>'Importado de propuestas','shared'=>'Biblioteca compartida','edited'=>'Editado / compuesto','unknown'=>'Origen no documentado'];
function resource_origin(array $r):string {
 $p=json_decode((string)($r['provenance']??''),true);if(!is_array($p))$p=[];
 $provider=strtolower((string)($r['source_provider']??''));
 if($provider==='youtube'||($p['origin']??'')==='youtube_import')return 'youtube';
 if($provider==='studio_shared'||($p['origin']??'')==='shared_library')return 'shared';
 if($provider==='starter'||!empty($p['starter_asset']))return 'starter';
 if(in_array($provider,['pexels','pixabay','commons','openverse','unsplash','wikimedia','wikimedia-commons'],true))return 'stock';
 if(in_array($p['origin']??'',['manual_upload','brand_logo_upload'],true))return 'brand';
 if(($p['origin']??'')==='studio_edit'||!empty($p['composed_with']))return 'edited';
 if(!empty($p['ai_generated'])||!empty($p['generated'])||!empty($p['model'])||!empty($p['engine']))return 'ai';
 return 'unknown';
}
function resource_origin_detail(array $r):string {
 $p=json_decode((string)($r['provenance']??''),true);if(!is_array($p))$p=[];
 $origin=resource_origin($r);
 if($origin==='shared')return 'Copia privada de un recurso compartido de Studio';
 if($origin==='starter')return !empty($p['ai_generated'])?'Importado de una propuesta de Studio · contiene IA':'Copiado a esta marca desde una propuesta compartida de Studio';
 if($origin==='youtube')return 'YouTube · requiere revisión de derechos';
 if($origin==='stock')return ucfirst((string)$r['source_provider']).' · '.((string)($r['source_author']??'')?:'Autor no registrado');
 if($origin==='ai')return trim((string)($p['engine']??'').' '.(string)($p['model']??''))?:'Motor no registrado';
 if($origin==='edited')return (!empty($p['generated'])||!empty($p['ai_generated'])?'Composición con material generado · ':'').'Revisar derechos del material original';
 if($origin==='unknown')return 'No se puede determinar por el nombre del archivo';
 return 'Archivo aportado al espacio de la marca';
}

/** A saved collection is independent of origin; working files remain accessible. */
function resource_library_kept(array $r):bool {
 if(resource_origin($r)==='brand')return true;
 $p=json_decode((string)($r['provenance']??''),true);
 return is_array($p)&&($p['library_keep']??false)===true;
}

/** Explicit user import: mark the copied resource as curated, never its global original. */
function resource_library_save_import(PDO $db,int $tenant,int $brand,int $id):void {
 $db->beginTransaction();try{
  $q=$db->prepare('SELECT provenance FROM brand_resources WHERE tenant_id=? AND brand_id=? AND id=? FOR UPDATE');$q->execute([$tenant,$brand,$id]);$row=$q->fetch(PDO::FETCH_ASSOC);if(!$row)throw new InvalidArgumentException('Recurso no disponible.');
  $p=json_decode((string)($row['provenance']??''),true);if(!is_array($p))$p=[];$p['library_keep']=true;
  $db->prepare('UPDATE brand_resources SET provenance=? WHERE tenant_id=? AND brand_id=? AND id=?')->execute([json_encode($p,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$tenant,$brand,$id]);$db->commit();
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}

/** Global source copies are working inputs, not an independently browsable client catalogue. */
function resource_library_visible(array $r,bool $platformAdmin):bool {
 $p=json_decode((string)($r['provenance']??''),true)?:[];
 // A role never changes the scope of the brand's collection. Global working copies
 // remain resolvable by the editor and publication, not by the library browser.
 return !in_array(resource_origin($r),['starter','shared'],true)&&($p['origin']??'')!=='studio_template'&&!(($p['origin']??'')==='studio_edit'&&($p['composed_with']??'')==='airport_board'&&($r['original_name']??'')==='studio-pizarra-verde-terminal.png');
}
