<?php

namespace AC_SYNC\Includes\Classes\Sql\Version {
    if (!defined('ABSPATH'))
        exit;

    use AC_SYNC\Includes\Classes\Logger\Action_Wear_Log as Log;
    use AC_SYNC\Includes\Classes\Product\Action_Wear_Product as Product;

    /**
     * Migration 1.2.3 — Support alphanumeric string brand ids and sanitize duplicates.
     *
     * ActionWear switched brand_id from numeric integers to alphanumeric strings
     * (e.g. "1716A", "2771B"). The plugin stored them in INT columns and never
     * cleared actionwear_brands, so a re-sync left stale rows -> duplicate brands.
     *
     * This migration:
     *  1. Widens id_actionwear (brands) and recharge_entity_id (recharges) to VARCHAR.
     *  2. Rebuilds the brands table from the feed (now idempotent) to remove the
     *     duplicate/stale rows already present on updated installations.
     */
    class Action_Wear_Sql_Version_1_2_3 extends Action_Wear_Sql_Version_Abstract implements Action_Wear_Sql_Version_Interface
    {
        public static function versioningScript()
        {
            global $wpdb;

            $brands = $wpdb->prefix . 'actionwear_brands';
            $recharges = $wpdb->prefix . 'actionwear_recharges';

            // 1. Widen columns so alphanumeric string ids fit without truncation.
            $wpdb->query("ALTER TABLE {$brands} MODIFY `id_actionwear` VARCHAR(255) NOT NULL");
            $wpdb->query("ALTER TABLE {$recharges} MODIFY `recharge_entity_id` VARCHAR(255) NOT NULL");
            Log::write("Migration 1.2.3: id_actionwear (brands) and recharge_entity_id (recharges) -> VARCHAR(255)", Log::INFO, Log::CONTEXT_GENERAL);

            // 2. Rebuild brands from the feed to drop stale/duplicate rows left by
            //    the previous INSERT IGNORE behaviour. generateBrands is now idempotent
            //    (transactional replace), so this cleans the table safely.
            $apikey = get_option('_ACTIONWEAR_APIKEY');
            if (!empty($apikey)) {
                try {
                    @set_time_limit(300);
                    @ini_set('memory_limit', '512M');
                    Product::regenerateBrands();
                    Log::write("Migration 1.2.3: brands table sanitized and repopulated", Log::INFO, Log::CONTEXT_GENERAL);
                } catch (\Throwable $th) {
                    Log::write("Migration 1.2.3: Failed to repopulate brands - " . $th->getMessage(), Log::ERROR, Log::CONTEXT_GENERAL);
                }
            }
        }
    }
}
