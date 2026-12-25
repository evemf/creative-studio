<?php
require_once __DIR__.'/../src/CommercialStoryboard.php';
foreach(['product','service','lifestyle'] as $type){$shots=commercial_storyboard($type,'Test',42);if(count($shots)!==4||array_column($shots,'reference')!==[42,42,42,42])throw new RuntimeException('Storyboard continuity');}
echo "Commercial storyboard OK\n";
