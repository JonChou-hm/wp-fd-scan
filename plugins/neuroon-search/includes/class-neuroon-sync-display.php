<?php

if (!defined('ABSPATH')) {
	exit;
}

class Neuroon_Sync_Display {

	const SORTABLE = array('last_sent', 'name', 'status');

	public static function order_clause($orderby, $order) {
		$direction = strtolower((string) $order) === 'asc' ? 'ASC' : 'DESC';
		switch ($orderby) {
			case 'name':
				return "ORDER BY p.post_title {$direction}, p.ID DESC";
			case 'status':
				return "ORDER BY COALESCE(s.status, 'PENDING') {$direction}, p.post_title ASC, p.ID DESC";
			default:
				$nulls = $direction === 'DESC' ? 'ASC' : 'DESC';
				return "ORDER BY (s.last_synced_at IS NULL) {$nulls}, s.last_synced_at {$direction}, p.post_title ASC, p.ID DESC";
		}
	}

	public static function row_badge($status, $has_changes) {
		if ($status === 'PENDING_DELETE') {
			return array('class' => 'neuroon-badge-v2--error', 'label' => __('Pending delete', 'neuroon-search'));
		}
		if ($status === 'ERROR_DELETE') {
			return array('class' => 'neuroon-badge-v2--error', 'label' => __('Removal failed', 'neuroon-search'));
		}
		if ($has_changes) {
			return array('class' => 'neuroon-badge-v2--warning', 'label' => __('Needs update', 'neuroon-search'));
		}
		switch ($status) {
			case 'SYNCED':
				return array('class' => 'neuroon-badge-v2--success', 'label' => __('Sent', 'neuroon-search'));
			case 'ERROR':
			case 'FAILED':
				return array('class' => 'neuroon-badge-v2--error', 'label' => __('Error', 'neuroon-search'));
			case 'SYNCING':
			case 'PROCESSING':
				return array('class' => 'neuroon-badge-v2--info', 'label' => __('Sending...', 'neuroon-search'));
		}
		return array('class' => 'neuroon-badge-v2--info', 'label' => __('Pending', 'neuroon-search'));
	}

	public static function get_products_paginated($page = 1, $per_page = 50, $status_filter = null, $search = '', $category_id = 0, $orderby = 'last_sent', $order = 'desc') {
		Neuroon_Product_Sync_DB::ensure_table_exists();
		global $wpdb;
		$table_name = $wpdb->prefix . 'neuroon_product_sync';
		$posts_table = $wpdb->prefix . 'posts';

		$offset = ($page - 1) * $per_page;

		$where_clauses = array(
			"p.post_type = 'product'",
			"(p.post_status = 'publish' OR (p.post_status <> 'publish' AND s.status IN ('PENDING_DELETE', 'ERROR_DELETE')))"
		);
		$join = "LEFT JOIN {$wpdb->prefix}neuroon_product_sync s ON p.ID = s.product_id";

		if ($status_filter) {
			if ($status_filter === 'HAS_CHANGES') {
				$where_clauses[] = "(
					s.has_changes = 1
					OR EXISTS (
						SELECT 1 FROM {$wpdb->prefix}neuroon_product_sync vc
						WHERE vc.parent_product_id = p.ID AND vc.is_variation = 1 AND vc.has_changes = 1
					)
				)";
			} else if ($status_filter === 'ERROR') {
				$where_clauses[] = "(
					s.status IN ('ERROR', 'FAILED', 'ERROR_DELETE')
					OR EXISTS (
						SELECT 1 FROM {$wpdb->prefix}neuroon_product_sync vc
						WHERE vc.parent_product_id = p.ID AND vc.is_variation = 1 AND vc.status IN ('ERROR', 'FAILED', 'ERROR_DELETE')
					)
				)";
			} else if ($status_filter === 'NOT_SYNCED' || $status_filter === 'PENDING') {
				$where_clauses[] = "(
					s.product_id IS NULL
					OR s.status IN ('PENDING', 'SYNCING', 'PROCESSING', 'NOT_SYNCED')
					OR EXISTS (
						SELECT 1 FROM {$wpdb->prefix}posts v
						LEFT JOIN {$wpdb->prefix}neuroon_product_sync vs ON v.ID = vs.product_id
						WHERE v.post_type = 'product_variation' AND v.post_status = 'publish'
						AND v.post_parent = p.ID
						AND (vs.product_id IS NULL OR vs.status IN ('PENDING', 'SYNCING', 'PROCESSING', 'NOT_SYNCED'))
					)
				)";
			} else {
				// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$where_clauses[] = $wpdb->prepare(
					"(
						s.status = %s
						OR EXISTS (
							SELECT 1 FROM {$wpdb->prefix}neuroon_product_sync vc
							WHERE vc.parent_product_id = p.ID AND vc.is_variation = 1 AND vc.status = %s
						)
					)",
					$status_filter,
					$status_filter
				);
				// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			}
		}

		if (!empty($search)) {
			$search_like = '%' . $wpdb->esc_like($search) . '%';
			$join .= " LEFT JOIN {$wpdb->postmeta} pm_sku ON p.ID = pm_sku.post_id AND pm_sku.meta_key = '_sku'";
			$join .= " LEFT JOIN {$wpdb->posts} pv ON pv.post_parent = p.ID AND pv.post_type = 'product_variation' AND pv.post_status = 'publish'";
			$join .= " LEFT JOIN {$wpdb->postmeta} pmv_sku ON pv.ID = pmv_sku.post_id AND pmv_sku.meta_key = '_sku'";
			$where_clauses[] = $wpdb->prepare(
				"(p.post_title LIKE %s OR pm_sku.meta_value LIKE %s OR pv.post_title LIKE %s OR pmv_sku.meta_value LIKE %s)",
				$search_like,
				$search_like,
				$search_like,
				$search_like
			);
		}

		if (!empty($category_id)) {
			$where_clauses[] = $wpdb->prepare(
				"p.ID IN (
					SELECT object_id FROM {$wpdb->term_relationships}
					WHERE term_taxonomy_id IN (
						SELECT term_taxonomy_id FROM {$wpdb->term_taxonomy}
						WHERE term_id = %d AND taxonomy = 'product_cat'
					)
				)",
				$category_id
			);
		}

		$where = 'WHERE ' . implode(' AND ', $where_clauses);

		// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared
		$total = $wpdb->get_var("SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->prefix}posts p $join $where");
		// phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared

		$query = "
			SELECT
				p.ID as product_id,
				p.post_title,
				COALESCE(s.status, 'NOT_SYNCED') as status,
				COALESCE(s.has_changes, 0) as has_changes,
				COALESCE(s.retry_count, 0) as retry_count,
				s.last_synced_at,
				s.last_retry_at,
				s.error_message,
				s.sync_attempts,
				COALESCE(s.is_variation, 0) as is_variation,
				COALESCE(s.parent_product_id, 0) as parent_product_id,
				COALESCE(var_stats.variation_count, 0) as variation_count,
				COALESCE(var_stats.variations_with_errors, 0) as variations_with_errors,
				COALESCE(var_stats.variations_with_changes, 0) as variations_with_changes,
				COALESCE(var_stats.variations_pending, 0) as variations_pending,
				(
					SELECT t.slug
					FROM {$wpdb->term_relationships} tr
					INNER JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
					INNER JOIN {$wpdb->terms} t ON tt.term_id = t.term_id
					WHERE tr.object_id = p.ID AND tt.taxonomy = 'product_type'
					LIMIT 1
				) as product_type
			FROM {$wpdb->prefix}posts p
			$join
			LEFT JOIN (
				SELECT
					parent_product_id,
					COUNT(*) as variation_count,
					SUM(CASE WHEN status = 'ERROR' THEN 1 ELSE 0 END) as variations_with_errors,
					SUM(CASE WHEN has_changes = 1 THEN 1 ELSE 0 END) as variations_with_changes,
					SUM(CASE WHEN status NOT IN ('SYNCED', 'NOT_SYNCED') THEN 1 ELSE 0 END) as variations_pending
				FROM {$wpdb->prefix}neuroon_product_sync
				WHERE is_variation = 1 AND parent_product_id IS NOT NULL
				GROUP BY parent_product_id
			) var_stats ON var_stats.parent_product_id = p.ID
			$where
			GROUP BY p.ID
			" . self::order_clause(in_array($orderby, self::SORTABLE, true) ? $orderby : 'last_sent', $order) . "
			LIMIT %d OFFSET %d
		";

		// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
		$products = $wpdb->get_results($wpdb->prepare($query, $per_page, $offset));
		// phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared

		return array(
			'products' => $products,
			'total' => $total,
			'pages' => ceil($total / $per_page),
			'current_page' => $page
		);
	}

	public static function get_variations_for_display($parent_id) {
		global $wpdb;
		$table_name = $wpdb->prefix . 'neuroon_product_sync';
		$posts_table = $wpdb->prefix . 'posts';

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$query = $wpdb->prepare(
			"SELECT
				p.ID as product_id,
				p.post_title,
				p.post_parent as parent_product_id,
				COALESCE(s.status, 'NOT_SYNCED') as status,
				COALESCE(s.has_changes, 0) as has_changes,
				COALESCE(s.retry_count, 0) as retry_count,
				s.last_synced_at,
				s.last_retry_at,
				s.error_message,
				s.sync_attempts,
				1 as is_variation
			FROM {$wpdb->prefix}posts p
			LEFT JOIN {$wpdb->prefix}neuroon_product_sync s ON p.ID = s.product_id
			WHERE p.post_type = 'product_variation'
			AND p.post_parent = %d
			AND p.post_status = 'publish'
			ORDER BY p.menu_order ASC, p.ID ASC",
			$parent_id
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
		return $wpdb->get_results($query);
		// phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
	}

	public static function count_variations_for_product($parent_id) {
		if (!$parent_id || $parent_id <= 0) {
			return 0;
		}

		global $wpdb;
		$posts_table = $wpdb->prefix . 'posts';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var($wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal admin operation, table from prefix
			"SELECT COUNT(*) FROM {$wpdb->prefix}posts
			 WHERE post_type = 'product_variation'
			 AND post_parent = %d
			 AND post_status = 'publish'",
			$parent_id
		));
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	}
}
