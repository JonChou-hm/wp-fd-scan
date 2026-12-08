<?php

namespace AC_SYNC\Includes\Classes\Sql\Version {
    if (!defined('ABSPATH'))
        exit;

    use AC_SYNC\Includes\Classes\Logger\Action_Wear_Log as Log;
    use AC_SYNC\Includes\Classes\Sql\Action_Wear_Sql_Manager as SqlManager;

    /**
     * Migration 1.2.4 — Align the SKU columns with the WooCommerce collation.
     *
     * The plugin tables are created with the DB default collation, while WooCommerce
     * tables may use a different one (e.g. utf8mb4_general_ci vs utf8mb4_unicode_520_ci
     * on installations whose DB was migrated or created by an older WordPress).
     * Every join "wc_product_meta_lookup.sku = actionwear_products.sku" then fails with
     * "Illegal mix of collations" (#1267) and wpdb returns null/0 without any visible
     * error: the dashboard shows 0 products, "Riallinea prodotti WooCommerce" marks
     * nothing (and resets wc_created on every row, so a later resync re-imports
     * everything) and the duplicate-SKU cleanup never finds anything.
     *
     * Aligning the columns fixes all of those at the source and keeps the indexes
     * usable, unlike forcing a COLLATE inside the queries.
     */
    class Action_Wear_Sql_Version_1_2_4 extends Action_Wear_Sql_Version_Abstract implements Action_Wear_Sql_Version_Interface
    {
        public static function versioningScript()
        {
            global $wpdb;

            $target = SqlManager::getColumnCollation($wpdb->prefix . 'wc_product_meta_lookup', 'sku');
            if (!$target) {
                Log::write("Migration 1.2.4: wc_product_meta_lookup.sku not found, nothing to align", Log::WARNING, Log::CONTEXT_GENERAL);
                return;
            }

            $columns = [
                $wpdb->prefix . 'actionwear_products' => ['sku', 'VARCHAR(64)', 'NOT NULL'],
                $wpdb->prefix . 'actionwear_images'   => ['sku', 'VARCHAR(255)', 'NOT NULL'],
            ];

            foreach ($columns as $table => $definition) {
                list($column, $type, $nullability) = $definition;
                $current = SqlManager::getColumnCollation($table, $column);

                if (!$current || $current['collation'] === $target['collation']) {
                    continue;
                }

                // CHARACTER SET / COLLATE must come before NOT NULL in a column definition
                $sql = "ALTER TABLE `{$table}` MODIFY `{$column}` {$type} CHARACTER SET {$target['charset']} COLLATE {$target['collation']} {$nullability}";
                $wpdb->query($sql);

                if ($wpdb->last_error) {
                    // Duplicate keys under the new collation, missing privileges, locked table...
                    // The runtime fallback in SqlManager::skuJoinExpr() keeps the joins working.
                    Log::write("Migration 1.2.4: could not align {$table}.{$column} to {$target['collation']} - " . $wpdb->last_error, Log::ERROR, Log::CONTEXT_GENERAL);
                    continue;
                }

                Log::write("Migration 1.2.4: {$table}.{$column} aligned from {$current['collation']} to {$target['collation']}", Log::INFO, Log::CONTEXT_GENERAL);
            }

            SqlManager::resetCollationCache();
        }
    }
}
