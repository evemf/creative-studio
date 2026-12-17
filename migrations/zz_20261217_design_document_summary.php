<?php
declare(strict_types=1);
// Galleries and the proposal feed only need three facts about each design document (pages, pending
// image slots, real media layers). Reading them with JSON functions parsed every document (~30 KB) on
// every page view, so the cost grew with the tenant's designs. Stored generated columns compute them on
// write; MariaDB keeps them in step with every UPDATE of `document`, and no writer has to change.
return static function(PDO $db):void {
 $have=$db->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='design_proposals'")->fetchAll(PDO::FETCH_COLUMN);
 $add=[];
 if(!in_array('doc_pages',$have,true))$add[]="ADD COLUMN doc_pages SMALLINT AS (JSON_LENGTH(document,'$.pages')) PERSISTENT";
 if(!in_array('doc_pending',$have,true))$add[]="ADD COLUMN doc_pending TINYINT AS (JSON_SEARCH(document,'one','slot:%',NULL,'$.pages[*].layers[*].name') IS NOT NULL) PERSISTENT";
 if(!in_array('doc_media',$have,true))$add[]="ADD COLUMN doc_media TINYINT AS (JSON_SEARCH(document,'one','image:%',NULL,'$.pages[*].layers[*].name') IS NOT NULL) PERSISTENT";
 if($add)$db->exec('ALTER TABLE design_proposals '.implode(', ',$add));
};
