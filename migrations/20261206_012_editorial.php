<?php
return function(PDO $db):void {
 $db->exec('CREATE TABLE IF NOT EXISTS editorial_events (id BIGINT AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT NOT NULL, event_date DATE NOT NULL, title VARCHAR(180) NOT NULL, INDEX(tenant_id,event_date), FOREIGN KEY(tenant_id) REFERENCES tenants(id))');
 db_add_index($db,'publications','idx_editorial_date','INDEX idx_editorial_date (tenant_id,scheduled_at)');
};
