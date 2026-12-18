<?php
declare(strict_types=1);
require_once __DIR__.'/ReusableBackgrounds.php';

/** Bounded archive extraction: never trust ZIP paths or expand arbitrary entries. */
function shared_upload_zip(string $path,string $root):void {
 $z=new ZipArchive();if($z->open($path)!==true)throw new InvalidArgumentException('ZIP no válido.');
 try{
 if($z->numFiles>400)throw new InvalidArgumentException('Demasiadas entradas en el ZIP.');
 $manifest=$z->getFromName('manifest.json',1000001);
 if($manifest===false){shared_upload_raw_zip($z,$root);return;}
 if(!is_string($manifest)||strlen($manifest)>1000000)throw new InvalidArgumentException('El ZIP necesita un manifiesto válido.');
 $rows=json_decode($manifest,true,32,JSON_THROW_ON_ERROR);
 if(!is_array($rows)||!array_is_list($rows)||!$rows||count($rows)>200)throw new InvalidArgumentException('Manifiesto no válido.');
 $total=0;$seen=[];
 foreach($rows as $r){
 $rel=$r['path']??null;if(!is_string($rel)||!preg_match('~^backgrounds/[a-z0-9/_-]+\.(png|jpg|jpeg|mp4)$~D',$rel)||isset($seen[$rel]))throw new InvalidArgumentException('Ruta repetida o no válida.');
 $seen[$rel]=true;$stat=$z->statName($rel);if(!$stat||$stat['size']<1||$stat['size']>50000000||($total+=$stat['size'])>120000000)throw new InvalidArgumentException('ZIP demasiado grande.');
 $dest=$root.'/'.$rel;if(!is_dir(dirname($dest))&&!mkdir(dirname($dest),0700,true))throw new RuntimeException('No se pudo crear carpeta temporal.');
 $in=$z->getStream($rel);if(!$in)throw new InvalidArgumentException('Archivo ZIP ilegible.');
 $out=fopen($dest,'xb');if(!$out){fclose($in);throw new RuntimeException('No se pudo guardar archivo temporal.');}
 try{$n=stream_copy_to_stream($in,$out,$stat['size']+1);}finally{fclose($in);fclose($out);}
 if($n!==$stat['size'])throw new InvalidArgumentException('Tamaño ZIP incorrecto.');
 }
 file_put_contents($root.'/manifest.json',$manifest,LOCK_EX);
 }finally{$z->close();}
}

function shared_upload_metadata(string $path,string $name,string $category,array $labels):array {
 $dim=reusable_media_dimensions($path);$sha=hash_file('sha256',$path);
 $parts=explode('/',str_replace('\\','/',$name));$base=array_pop($parts);
 foreach($parts as $part){if(in_array(mb_strtolower($part),['sequencies_visuals','sequencies-visuals','sequences','sequence','secuencias'],true))$category='sequence';elseif($category!=='sequence'&&isset(reusable_background_categories()[$part]))$category=$part;}
 $title=mb_substr(trim(str_replace(['_','-'],' ',pathinfo($base,PATHINFO_FILENAME))),0,160);
 $words=preg_split('/[^\p{L}\p{N}]+/u',mb_strtolower($title),-1,PREG_SPLIT_NO_EMPTY)?:[];
 $topics=['pelotas'=>['deporte','balones','competición'],'futbol'=>['deporte','fútbol'],'maquillaje'=>['belleza','cosmética'],'navidad'=>['fiestas','invierno'],'nadal'=>['navidad','tradiciones'],'castanyada'=>['otoño','castañada','tradiciones'],'planta'=>['botánica','crecimiento','naturaleza'],'embrion'=>['embrión','desarrollo','biología'],'construccion'=>['construcción','proceso'],'ducha'=>['higiene','agua','bienestar'],'cielo'=>['naturaleza','espiritualidad'],'infierno'=>['fuego','fantasía']];
 foreach($words as $word)foreach($topics[$word]??[] as $tag)$labels[]=$tag;
 $folderWords=[];foreach($parts as $part){if(in_array(mb_strtolower($part),['backgrounds','assets','images','imagenes'],true))continue;$folderWords=array_merge($folderWords,preg_split('/[^\p{L}\p{N}]+/u',mb_strtolower($part),-1,PREG_SPLIT_NO_EMPTY)?:[]);}
 $labels=array_slice(array_values(array_unique(array_filter(array_merge($labels,$words,$folderWords),static fn($w)=>is_string($w)&&mb_strlen($w)>2&&mb_strlen($w)<=60))),0,30);
 $transparent=false;
 if($dim['mime']==='image/png'){
  $im=@imagecreatefrompng($path);if(!$im)throw new InvalidArgumentException('PNG ilegible.');
  // Alpha on a 256 px copy: same answer for real cut-outs, two orders of magnitude faster than every pixel.
  try{if(imagecolortransparent($im)>=0)$transparent=true;else{$k=min(1,256/max($dim[0],$dim[1]));$sw=max(1,(int)round($dim[0]*$k));$sh=max(1,(int)round($dim[1]*$k));$sm=imagecreatetruecolor($sw,$sh);imagealphablending($sm,false);imagesavealpha($sm,true);imagecopyresampled($sm,$im,0,0,0,0,$sw,$sh,$dim[0],$dim[1]);$clear=0;for($y=0;$y<$sh;$y++)for($x=0;$x<$sw;$x++)if(((imagecolorat($sm,$x,$y)>>24)&0x7f)>8)$clear++;imagedestroy($sm);$transparent=$clear>=max(4,(int)($sw*$sh*0.002));}}finally{imagedestroy($im);}
 }
 $ext=match($dim['mime']){'image/png'=>'png','video/mp4'=>'mp4',default=>'jpg'};
 return ['path'=>'backgrounds/'.$sha.'.'.$ext,'sha256'=>$sha,'width'=>$dim[0],'height'=>$dim[1],'title'=>$title?:'Recurso','tags'=>$labels,'category'=>$dim['mime']==='video/mp4'?'video':($category==='sequence'?'sequence':($transparent?'no_bg':$category)),'transparent'=>$transparent,'origin'=>'operator-upload','scope'=>'shared-candidate','role'=>'background'];
}
/** Server-side import progress, polled by the importer (phase, done, total). No-op unless a progress file is set. */
function shared_upload_progress(string $phase,int $done=0,int $total=0):void {
 $file=$GLOBALS['studio_upload_progress_file']??null;if(!is_string($file))return;
 static $last=0.0;$now=microtime(true);if($done>0&&$done<$total&&$now-$last<0.3)return;$last=$now;
 @file_put_contents($file.'.tmp',json_encode(['phase'=>$phase,'done'=>$done,'total'=>$total,'at'=>time()],JSON_THROW_ON_ERROR));@rename($file.'.tmp',$file);
}
function shared_upload_raw_zip(ZipArchive $z,string $root):void {
 mkdir($root.'/backgrounds',0700);$rows=[];$total=0;
 for($i=0;$i<$z->numFiles;$i++){
  shared_upload_progress('decompress',$i,$z->numFiles);
  $stat=$z->statIndex($i);$name=$stat['name']??'';
  if(!preg_match('/\.(png|jpe?g|mp4)$/iD',$name)||preg_match('~(?:^|/)(?:__MACOSX|\.[^/]*)(?:/|$)~',$name))continue;
  if($stat['size']<1||$stat['size']>50000000||($total+=$stat['size'])>120000000||count($rows)>=200)throw new InvalidArgumentException('ZIP supera los límites.');
  $temp=$root.'/raw-'.bin2hex(random_bytes(12));$in=$z->getStream($name);if(!$in)throw new InvalidArgumentException('Entrada ilegible.');
  $out=fopen($temp,'xb');if(!$out){fclose($in);throw new RuntimeException('Error temporal.');}
  try{$n=stream_copy_to_stream($in,$out,$stat['size']+1);}finally{fclose($in);fclose($out);}
  if($n!==$stat['size'])throw new InvalidArgumentException('Tamaño incorrecto.');
  $row=shared_upload_metadata($temp,$name,'other',[]);if(!isset($rows[$row['sha256']])){if(!rename($temp,$root.'/'.$row['path']))throw new RuntimeException('Error temporal.');$rows[$row['sha256']]=$row;}else unlink($temp);
 }
 if(!$rows)throw new InvalidArgumentException('No hay imágenes o vídeos compatibles.');
 file_put_contents($root.'/manifest.json',json_encode(array_values($rows),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),LOCK_EX);
}
function shared_upload_images(array $files,string $root,string $category,string $tags):void {
 if(!isset(reusable_background_categories()[$category]))throw new InvalidArgumentException('Categoría no válida.');
 $names=$files['name']??[];if(!is_array($names)||!$names||count($names)>100)throw new InvalidArgumentException('Selecciona de 1 a 100 recursos.');
 $labels=array_map('trim',explode(',',$tags));mkdir($root.'/backgrounds',0700);$rows=[];$total=0;
 foreach($names as $i=>$name){
  shared_upload_progress('validate',(int)$i,count($names));
  $tmp=$files['tmp_name'][$i]??'';$label=mb_substr(basename((string)$name),0,100);$code=(int)($files['error'][$i]??-1);if($code!==UPLOAD_ERR_OK||!is_uploaded_file($tmp))throw new InvalidArgumentException('Subida incompleta: '.$label.' (código '.$code.').');$size=filesize($tmp);if(!$size||$size>50000000||($total+=$size)>120000000)throw new InvalidArgumentException('Archivo vacío o demasiado grande: '.$label.'. Máximo 50 MB por archivo.');
  try{$row=shared_upload_metadata($tmp,$files['full_path'][$i]??$name,$category,$labels);}catch(InvalidArgumentException $e){throw new InvalidArgumentException($label.': '.$e->getMessage());}
  if(isset($rows[$row['sha256']]))continue;
  if(!move_uploaded_file($tmp,$root.'/'.$row['path']))throw new RuntimeException('No se pudo guardar temporalmente.');
  $rows[$row['sha256']]=$row;
 }
 file_put_contents($root.'/manifest.json',json_encode(array_values($rows),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),LOCK_EX);
}
function shared_upload_cleanup(string $root):void {
 if(!is_dir($root))return;
 $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
 foreach($it as $f){if($f->isDir()&&!$f->isLink())rmdir($f->getPathname());else unlink($f->getPathname());}rmdir($root);
}

/** Progress files live in a private application directory, not arbitrary paths. */
function shared_upload_progress_path(string $session,string $token):?string {
 if(!preg_match('/^[a-f0-9]{32}$/D',$token))return null;
 $dir=asset_root().'/upload-progress';
 if(is_link($dir)||(!is_dir($dir)&&!mkdir($dir,0700,true)&&!is_dir($dir)))throw new RuntimeException('Progreso no disponible');
 return $dir.'/'.hash('sha256',$session.':'.$token).'.json';
}
function shared_upload_read_progress(?string $file):string {
 if($file===null)return '';
 try{$path=studio_existing_file(asset_root().'/upload-progress',basename($file),'/^[a-f0-9]{64}\.json$/D');return (string)file_get_contents($path,false,null,0,4096);}catch(InvalidArgumentException $e){return '';}
}
function shared_upload_clear_progress(?string $file):void {
 if($file===null)return;
 try{$path=studio_existing_file(asset_root().'/upload-progress',basename($file),'/^[a-f0-9]{64}\.json$/D');unlink($path);}catch(InvalidArgumentException $e){}
}
