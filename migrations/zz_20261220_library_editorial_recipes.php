<?php
declare(strict_types=1);
return static function(PDO $db):void {
    // Separate editorial intents from visual originals. Existing metadata recipes
    // are read compatibly; all new editorial writes use this table.
    $db->exec("CREATE TABLE IF NOT EXISTS library_editorial_recipes (
        signature CHAR(64) NOT NULL, batch_id BIGINT NOT NULL DEFAULT 0,
        asset_id BIGINT NOT NULL, recipe_json JSON NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY(signature,batch_id), KEY library_recipes_batch(batch_id), KEY library_recipes_asset(asset_id)
    )");
};
