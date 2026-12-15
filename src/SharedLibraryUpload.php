<?php
declare(strict_types=1);
require_once __DIR__.'/ReusableBackgrounds.php';

/** Bounded archive extraction: never trust ZIP paths or expand arbitrary entries. */
function shared_upload_zip(string $path,string $root):void {
 $z=new ZipArchive();if($z->open($path)!==true)throw new InvalidArgumentException('ZIP no válido.');
 try{
 if($z->numFiles>400)throw new InvalidArgumentException('Demasiadas entradas en el ZIP.');
 $manifest=$z->getFromName('manifest.json',1000001);
 if(!is_string($manifest)||strlen($manifest)>1000000)throw new InvalidArgumentException('El ZIP necesita un manifiesto válido.');
 $rows=json_decode($manifest,true,32,JSON_THROW_ON_ERROR);
 if(!is_array($rows)||!array_is_list($rows)||!$rows||count($rows)>200)throw new InvalidArgumentException('Manifiesto no válido.');
 $total=0;$seen=[];
 foreach($rows as $r){
 $rel=$r['path']??null;if(!is_string($rel)||!preg_match('~^backgrounds/[a-z0-9/_-]+\.(png|jpg|jpeg)$~D',$rel)||isset($seen[$rel]))throw new InvalidArgumentException('Ruta repetida o no válida.');
 $seen[$rel]=true;$stat=$z->statName($rel);if(!$stat||$stat['size']<1||$stat['size']>15000000||($total+=$stat['size'])>120000000)throw new InvalidArgumentException('ZIP demasiado grande.');
 $dest=$root.'/'.$rel;if(!is_dir(dirname($dest))&&!mkdir(dirname($dest),0700,true))throw new RuntimeException('No se pudo crear carpeta temporal.');
 $in=$z->getStream($rel);if(!$in)throw new InvalidArgumentException('Archivo ZIP ilegible.');
 $out=fopen($dest,'xb');if(!$out){fclose($in);throw new RuntimeException('No se pudo guardar archivo temporal.');}
 try{$n=stream_copy_to_stream($in,$out,$stat['size']+1);}finally{fclose($in);fclose($out);}
 if($n!==$stat['size'])throw new InvalidArgumentException('Tamaño ZIP incorrecto.');
 }
 file_put_contents($root.'/manifest.json',$manifest,LOCK_EX);
 }finally{$z->close();}
}
function shared_upload_images(array $files,string $root,string $category,string $tags):void {
 if(!isset(reusable_background_categories()[$category]))throw new InvalidArgumentException('Categoría no válida.');
 $names=$files['name']??[];if(!is_array($names)||!$names||count($names)>20)throw new InvalidArgumentException('Selecciona de 1 a 20 imágenes.');
 $labels=array_values(array_filter(array_map('trim',explode(',',$tags))));if(count($labels)>30)throw new InvalidArgumentException('Demasiadas etiquetas.');
 mkdir($root.'/backgrounds',0700);$rows=[];
 foreach($names as $i=>$name){
 $tmp=$files['tmp_name'][$i]??'';if(($files['error'][$i]??-1)!==UPLOAD_ERR_OK||!is_uploaded_file($tmp)||filesize($tmp)>15000000)throw new InvalidArgumentException('Subida incompleta o demasiado grande.');
 $dim=@getimagesize($tmp);if(!$dim||!in_array($dim['mime'],['image/png','image/jpeg'],true))throw new InvalidArgumentException('Solo PNG y JPEG.');
 if($dim[0]<512||$dim[1]<512||$dim[0]*$dim[1]>20000000)throw new InvalidArgumentException('Dimensiones no válidas.');
 $sha=hash_file('sha256',$tmp);$rel='backgrounds/'.$sha.($dim['mime']==='image/png'?'.png':'.jpg');
 if(isset($rows[$sha]))continue;
 if(!move_uploaded_file($tmp,$root.'/'.$rel))throw new RuntimeException('No se pudo guardar temporalmente.');
 $transparent=false;
 if($dim['mime']==='image/png'){
 $im=@imagecreatefrompng($root.'/'.$rel);if(!$im)throw new InvalidArgumentException('PNG ilegible.');
 try{if(imagecolortransparent($im)>=0)$transparent=true;else for($y=0;$y<$dim[1]&&!$transparent;$y++)for($x=0;$x<$dim[0];$x++){if((imagecolorsforindex($im,imagecolorat($im,$x,$y))['alpha']??0)>0){$transparent=true;break;}}}finally{imagedestroy($im);}
 }
 $title=mb_substr(trim(str_replace(['_','-'],' ',pathinfo(basename((string)$name),PATHINFO_FILENAME))),0,160);
 $rows[$sha]=['path'=>$rel,'sha256'=>$sha,'width'=>$dim[0],'height'=>$dim[1],'title'=>$title?:'Imagen','tags'=>$labels,'category'=>$transparent?'no_bg':$category,'transparent'=>$transparent,'origin'=>'operator-upload','scope'=>'shared-candidate','role'=>'background'];
 }
 file_put_contents($root.'/manifest.json',json_encode(array_values($rows),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),LOCK_EX);
}
function shared_upload_cleanup(string $root):void {
 if(!is_dir($root))return;
 $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
 foreach($it as $f){if($f->isDir()&&!$f->isLink())rmdir($f->getPathname());else unlink($f->getPathname());}rmdir($root);
}
