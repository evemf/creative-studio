<?php
return function(PDO $db):void {
$db->exec("CREATE TABLE IF NOT EXISTS technology_candidates(repo VARCHAR(191) NOT NULL,topic VARCHAR(40) NOT NULL,description TEXT NOT NULL,license VARCHAR(80) NOT NULL,stars INT UNSIGNED NOT NULL,pushed_at VARCHAR(32) NOT NULL,seen_at DATETIME NOT NULL,review_state VARCHAR(20) NOT NULL DEFAULT 'pending',PRIMARY KEY(repo,topic)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$db->exec("CREATE TABLE IF NOT EXISTS technology_radar_state(id INT PRIMARY KEY,attempted_at DATETIME NOT NULL,success_at DATETIME NULL,status VARCHAR(20) NOT NULL) ENGINE=InnoDB");
};
