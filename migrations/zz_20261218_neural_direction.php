<?php
declare(strict_types=1);
// Directed neural shots: profile/camera/scene-motion/duration per job, and the measured outcome kept apart
// from the technical result (technical | candidate | rejected), so a near-static clip is never counted as quality.
return static function(PDO $db):void {
 db_add_column($db,'neural_jobs','direction','VARCHAR(400) NULL');
 db_add_column($db,'neural_jobs','quality_status','VARCHAR(16) NULL');
 db_add_column($db,'neural_jobs','quality_note','VARCHAR(400) NULL');
};
