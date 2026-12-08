<?php
declare(strict_types=1);
function publication_video_open(PDO $db,int $tenant,int $publication):int {
 $db->beginTransaction();try {
 $s=$db->prepare("SELECT * FROM publications WHERE id=? AND tenant_id=? AND status='draft' FOR UPDATE");$s->execute([$publication,$tenant]);$p=$s->fetch();if(!$p)throw new RuntimeException('Borrador no disponible');
 $s=$db->prepare('SELECT job_id FROM publication_video_projects WHERE publication_id=? AND tenant_id=?');$s->execute([$publication,$tenant]);$id=$s->fetchColumn();
 if(!$id){$db->prepare("INSERT INTO jobs(tenant_id,brand_id,brief,results,status,stage) VALUES(?,?,?,?,'manual',9)")->execute([$tenant,$p['brand_id'],'Vídeo de publicación #'.$publication,json_encode(['copy'=>['caption'=>$p['caption']]],JSON_THROW_ON_ERROR)]);$id=(int)$db->lastInsertId();$doc=creative_project(['aspect'=>'9:16','scenes'=>[['duration'=>5,'text'=>'']]],[]);$db->prepare('INSERT INTO creative_projects(job_id,tenant_id,document,revision) VALUES(?,?,?,1)')->execute([$id,$tenant,json_encode($doc,JSON_THROW_ON_ERROR)]);$db->prepare('INSERT INTO publication_video_projects(publication_id,job_id,tenant_id) VALUES(?,?,?)')->execute([$publication,$id,$tenant]);}
 $db->commit();return (int)$id;
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
