<?php
return static function(PDO $db):void { $q=$db->query("SHOW COLUMNS FROM office_workers LIKE 'shirt_color'"); if(!$q->fetch())$db->exec("ALTER TABLE office_workers ADD shirt_color CHAR(7) NULL"); };
