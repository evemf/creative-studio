<?php
return static function(PDO $db):void {db_add_column($db,'publications','social_options','JSON NULL');};
