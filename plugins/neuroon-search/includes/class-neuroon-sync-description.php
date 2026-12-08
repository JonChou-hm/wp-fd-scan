<?php
// Exit if accessed directly
if (!defined('ABSPATH')) {
	exit;
}

class Neuroon_Sync_Description {

	public static function get_raw_neuroon_description($product_id) {
		global $wpdb;
		$table_name = $wpdb->prefix . 'neuroon_product_sync';

		// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_var($wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal admin operation, table from prefix
			"SELECT neuroon_description FROM {$wpdb->prefix}neuroon_product_sync WHERE product_id = %d",
			$product_id
		));
		// phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	public static function get_auto_description($product_id, $max_length = 2000) {
		$product = wc_get_product($product_id);
		if (!$product) {
			return '';
		}

		$description = $product->get_short_description();

		if (empty(trim($description))) {
			$description = $product->get_description();
		}

		$description = wp_strip_all_tags($description);
		$description = html_entity_decode($description, ENT_QUOTES, 'UTF-8');

		$description = preg_replace('/\s+/', ' ', $description);
		$description = trim($description);

		if (mb_strlen($description) > $max_length) {
			$description = mb_substr($description, 0, $max_length - 3) . '...';
		}

		return $description;
	}

	public static function get_neuroon_description($product_id) {
		$custom = self::get_raw_neuroon_description($product_id);

		if ($custom !== null && $custom !== '') {
			return $custom;
		}

		return self::get_auto_description($product_id);
	}

	public static function set_neuroon_description($product_id, $description) {
		global $wpdb;
		$table_name = $wpdb->prefix . 'neuroon_product_sync';

		if ($description !== null) {
			$description = mb_substr(trim($description), 0, 2000);
			if ($description === '') {
				$description = null;
			}
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$result = $wpdb->update(
			$table_name,
			array('neuroon_description' => $description),
			array('product_id' => $product_id),
			array('%s'),
			array('%d')
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

		return $result !== false;
	}

	public static function has_custom_description($product_id) {
		$custom = self::get_raw_neuroon_description($product_id);
		return $custom !== null && $custom !== '';
	}
}
