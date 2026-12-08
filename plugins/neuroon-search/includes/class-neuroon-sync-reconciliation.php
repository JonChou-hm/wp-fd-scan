<?php
// Exit if accessed directly
if (!defined('ABSPATH')) {
	exit;
}

class Neuroon_Sync_Reconciliation {

	public static function is_reconciliation_pending() {
		if (get_option('neuroon_reconciliation_done', false)) {
			return false;
		}

		if (get_option('neuroon_reconciliation_discarded', false)) {
			return false;
		}

		$local_count = Neuroon_Product_Sync_DB::get_total_synced_count();
		if ($local_count > 0) {
			return false;
		}

		if (!class_exists('Neuroon_Product_Sync_Manager')) {
			require_once NEUROON_PLUGIN_DIR . 'includes/product-sync-manager.php';
		}

		$shop_info = Neuroon_Product_Sync_Manager::get_shop_info();
		if (!$shop_info || is_wp_error($shop_info)) {
			return false;
		}

		$neuroon_count = isset($shop_info['productsCount']) ? intval($shop_info['productsCount']) : 0;

		if ($neuroon_count === 0) {
			return false;
		}

		$first_detected = get_option('neuroon_reconciliation_first_detected', 0);

		if ($first_detected === 0) {
			update_option('neuroon_reconciliation_first_detected', time());
		} else {
			$hours_elapsed = (time() - $first_detected) / 3600;

			if ($hours_elapsed >= 24) {
				update_option('neuroon_reconciliation_discarded', true);
				delete_option('neuroon_reconciliation_first_detected');

				neuroon_log('Neuroon C.5: Reconciliation auto-discarded after 24 hours of inactivity. Auto-sync is now enabled.');

				return false;
			}
		}

		return true;
	}

	public static function insert_as_synced($product_id, $last_synced_at = null, $parent_product_id = null, $is_variation = false, $product_type = null) {
		global $wpdb;
		$table_name = $wpdb->prefix . 'neuroon_product_sync';

		if ($last_synced_at === null) {
			$last_synced_at = gmdate('Y-m-d H:i:s');
		}

		$data = array(
			'product_id'       => $product_id,
			'status'           => 'SYNCED',
			'has_changes'      => 0,
			'last_synced_at'   => $last_synced_at,
			'last_modified_at' => gmdate('Y-m-d H:i:s'),
			'is_variation'     => $is_variation ? 1 : 0,
		);
		$formats = array('%d', '%s', '%d', '%s', '%s', '%d');

		if ($parent_product_id !== null) {
			$data['parent_product_id'] = $parent_product_id;
			$formats[] = '%d';
		}

		if ($product_type !== null) {
			$data['product_type'] = $product_type;
			$formats[] = '%s';
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$result = $wpdb->insert($table_name, $data, $formats);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

		return $result !== false;
	}

	public static function get_ghost_product_ids($limit = 500) {
		global $wpdb;
		$table_name = $wpdb->prefix . 'neuroon_product_sync';

		// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_col($wpdb->prepare(
			"SELECT s.product_id
			 FROM {$wpdb->prefix}neuroon_product_sync s
			 LEFT JOIN {$wpdb->posts} p
			   ON s.product_id = p.ID
			   AND p.post_type IN ('product', 'product_variation')
			   AND p.post_status = 'publish'
			 WHERE s.status IN ('SYNCED', 'SYNCING', 'PENDING', 'ERROR')
			 AND p.ID IS NULL
			 LIMIT %d",
			$limit
		));
		// phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	public static function get_untracked_product_ids($limit = 100) {
		global $wpdb;
		$table_name = $wpdb->prefix . 'neuroon_product_sync';

		// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_col($wpdb->prepare(
			"SELECT p.ID
			 FROM {$wpdb->posts} p
			 LEFT JOIN {$wpdb->prefix}neuroon_product_sync s ON p.ID = s.product_id
			 WHERE p.post_type IN ('product', 'product_variation')
			 AND p.post_status = 'publish'
			 AND p.post_password = ''
			 AND s.product_id IS NULL
			 ORDER BY p.post_date ASC
			 LIMIT %d",
			$limit
		));
		// phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	public static function get_pending_product_ids($limit = 100) {
		global $wpdb;
		$table_name = $wpdb->prefix . 'neuroon_product_sync';

		// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_col($wpdb->prepare(
			"SELECT product_id
			 FROM {$wpdb->prefix}neuroon_product_sync
			 WHERE status IN ('PENDING', 'SYNCING')
			 ORDER BY last_modified_at ASC, product_id ASC
			 LIMIT %d",
			$limit
		));
		// phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	public static function mark_all_disconnected() {
		global $wpdb;
		$table_name = $wpdb->prefix . 'neuroon_product_sync';

		if (!Neuroon_Product_Sync_DB::table_exists()) {
			return 0;
		}

		// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$updated = $wpdb->query(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal admin operation, table from prefix
			"UPDATE {$wpdb->prefix}neuroon_product_sync
			 SET error_message = CONCAT('Disconnected. Previous status: ', status),
			     status = 'DISCONNECTED',
			     has_changes = 0
			 WHERE status != 'DISCONNECTED'"
		);
		// phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		if ($updated > 0) {
			neuroon_log(sprintf(
				'Neuroon: Marked %d products as DISCONNECTED after shop unverification',
				$updated
			));
		}

		return (int) $updated;
	}

	public static function restore_from_disconnected() {
		global $wpdb;
		$table_name = $wpdb->prefix . 'neuroon_product_sync';

		if (!Neuroon_Product_Sync_DB::table_exists()) {
			return 0;
		}

		// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$updated = $wpdb->query(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal admin operation, table from prefix
			"UPDATE {$wpdb->prefix}neuroon_product_sync
			 SET status = 'SYNCED',
			     has_changes = 1,
			     error_message = NULL
			 WHERE status = 'DISCONNECTED'"
		);
		// phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		if ($updated > 0) {
			neuroon_log(sprintf(
				'Neuroon: Restored %d products from DISCONNECTED state after reconnection',
				$updated
			));
		}

		return (int) $updated;
	}
}
