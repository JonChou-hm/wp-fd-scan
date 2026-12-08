<?php
defined( 'ABSPATH' ) || exit;

// GroWright Lite stores operational data in plugin-owned custom tables. Direct queries are intentional,
// request-scoped, and must reflect current inventory/order state rather than an object cache.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

final class GroWright_Lite_DB {
	private const SCHEMA_VERSION = '1.0.2.1';
	public static function table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'growright_lite_' . $name;
	}

	public static function activate(): void {
		self::install();
		add_filter( 'cron_schedules', array( __CLASS__, 'cron_schedules' ) );
		self::ensure_cart_cron();
		$roles = array( 'administrator', 'shop_manager' );
		foreach ( $roles as $role_name ) {
			$role = get_role( $role_name );
			if ( $role ) {
				$role->add_cap( 'manage_growright_lite' );
			}
		}
		flush_rewrite_rules();
	}

	public static function maybe_upgrade(): void {
		if ( get_option( 'growright_lite_db_version' ) !== self::SCHEMA_VERSION ) {
			self::install();
		}
	}

	public static function deactivate(): void {
		wp_clear_scheduled_hook( 'growright_lite_expire_carts' );
		flush_rewrite_rules();
	}

	public static function cron_schedules( array $schedules ): array {
		$schedules['growright_lite_minute'] = array( 'interval' => 60, 'display' => 'Every minute' );
		return $schedules;
	}

	public static function ensure_cart_cron(): void {
		if ( ! wp_next_scheduled( 'growright_lite_expire_carts' ) ) wp_schedule_event( time() + 60, 'growright_lite_minute', 'growright_lite_expire_carts' );
	}

	public static function ensure_frontend_pages(): void {
        $pages = array(
            'create_order' => array( 'title' => 'Create Order', 'slug' => 'growright-lite-create-order', 'content' => '<!-- wp:growright-lite/customer-portal /-->' ),
            'edit_order'   => array( 'title' => 'Edit Order', 'slug' => 'growright-lite-edit-order', 'content' => '<!-- wp:growright-lite/customer-portal {"heading":"Edit Order"} /-->' ),
        );
        foreach ( $pages as $key => $page ) {
            $option = 'growright_lite_' . $key . '_page_id';
            $id = (int) get_option( $option );
            $status = $id ? get_post_status( $id ) : false;
            if ( $status && 'trash' !== $status ) continue;

            $existing = get_page_by_path( $page['slug'] );
            if ( $existing ) {
                update_option( $option, (int) $existing->ID );
                continue;
            }

            $id = wp_insert_post( array(
                'post_title'   => $page['title'],
                'post_name'    => $page['slug'],
                'post_content' => $page['content'],
                'post_status'  => 'publish',
                'post_type'    => 'page',
            ) );
            if ( ! is_wp_error( $id ) && $id ) {
                update_post_meta( $id, '_growright_lite_managed_page', 1 );
                update_option( $option, (int) $id );
            }
        }
    }

	private static function install(): void {
		global $wpdb;
		$c = $wpdb->get_charset_collate();
		$p = $wpdb->prefix . 'growright_lite_';
		$sql = array(
			"CREATE TABLE {$p}categories (id bigint unsigned NOT NULL AUTO_INCREMENT, name varchar(100) NOT NULL, slug varchar(100) NOT NULL, sort_order int NOT NULL DEFAULT 0, active tinyint(1) NOT NULL DEFAULT 1, created_at datetime NOT NULL, updated_at datetime NOT NULL, PRIMARY KEY (id), UNIQUE KEY slug (slug), KEY active_sort (active,sort_order)) $c;",
			"CREATE TABLE {$p}sizes (id bigint unsigned NOT NULL AUTO_INCREMENT, name varchar(100) NOT NULL, slug varchar(100) NOT NULL, sort_order int NOT NULL DEFAULT 0, group_price decimal(12,2) DEFAULT NULL, base_cost decimal(12,4) NOT NULL DEFAULT 0, active tinyint(1) NOT NULL DEFAULT 1, created_at datetime NOT NULL, updated_at datetime NOT NULL, PRIMARY KEY (id), UNIQUE KEY slug (slug), KEY active_sort (active,sort_order)) $c;",
			"CREATE TABLE {$p}customers (id bigint unsigned NOT NULL AUTO_INCREMENT, name varchar(190) NOT NULL, email varchar(190) NOT NULL DEFAULT '', phone varchar(50) NOT NULL DEFAULT '', billing_address text NULL, shipping_address text NULL, route_id bigint unsigned DEFAULT NULL, credit_limit decimal(12,2) NOT NULL DEFAULT 0, active tinyint(1) NOT NULL DEFAULT 1, created_at datetime NOT NULL, updated_at datetime NOT NULL, PRIMARY KEY (id), KEY route_id (route_id), KEY active (active)) $c;",
			"CREATE TABLE {$p}customer_users (id bigint unsigned NOT NULL AUTO_INCREMENT, customer_id bigint unsigned NOT NULL, user_id bigint unsigned NOT NULL, access_role varchar(50) NOT NULL, created_at datetime NOT NULL, PRIMARY KEY (id), UNIQUE KEY customer_user_role (customer_id,user_id,access_role), KEY user_role (user_id,access_role), KEY customer_id (customer_id)) $c;",
			"CREATE TABLE {$p}routes (id bigint unsigned NOT NULL AUTO_INCREMENT, name varchar(190) NOT NULL, delivery_days varchar(30) NOT NULL DEFAULT '', frequency varchar(20) NOT NULL DEFAULT 'weekly', schedule_anchor date DEFAULT NULL, active tinyint(1) NOT NULL DEFAULT 1, PRIMARY KEY (id), KEY active (active)) $c;",
			"CREATE TABLE {$p}products (id bigint unsigned NOT NULL AUTO_INCREMENT, sku varchar(80) NOT NULL, common_name varchar(190) NOT NULL, botanical_name varchar(190) NOT NULL DEFAULT '', category varchar(100) NOT NULL DEFAULT '', size varchar(100) NOT NULL DEFAULT '', units_per_case decimal(10,2) NOT NULL DEFAULT 1, wholesale_price decimal(12,2) NOT NULL DEFAULT 0, retail_price decimal(12,2) NOT NULL DEFAULT 0, cost decimal(12,2) NOT NULL DEFAULT 0, image_id bigint unsigned DEFAULT NULL, active tinyint(1) NOT NULL DEFAULT 1, created_at datetime NOT NULL, updated_at datetime NOT NULL, PRIMARY KEY (id), UNIQUE KEY sku (sku), KEY category (category), KEY active (active)) $c;",
			"CREATE TABLE {$p}orders (id bigint unsigned NOT NULL AUTO_INCREMENT, order_number varchar(40) NOT NULL, customer_id bigint unsigned NOT NULL, status varchar(30) NOT NULL DEFAULT 'draft', requested_date date DEFAULT NULL, delivery_date date DEFAULT NULL, delivery_schedule varchar(20) NOT NULL DEFAULT 'not_set', route_id bigint unsigned DEFAULT NULL, po_number varchar(100) NOT NULL DEFAULT '', pull_number varchar(60) NOT NULL DEFAULT '', notes text NULL, subtotal decimal(12,2) NOT NULL DEFAULT 0, tax decimal(12,2) NOT NULL DEFAULT 0, total decimal(12,2) NOT NULL DEFAULT 0, created_by bigint unsigned DEFAULT NULL, created_at datetime NOT NULL, updated_at datetime NOT NULL, PRIMARY KEY (id), UNIQUE KEY order_number (order_number), KEY customer_id (customer_id), KEY status (status), KEY delivery_date (delivery_date)) $c;",
			"CREATE TABLE {$p}order_items (id bigint unsigned NOT NULL AUTO_INCREMENT, order_id bigint unsigned NOT NULL, product_id bigint unsigned NOT NULL, description varchar(255) NOT NULL DEFAULT '', line_comment text NULL, quantity decimal(12,2) NOT NULL DEFAULT 0, picked decimal(12,2) NOT NULL DEFAULT 0, unit_price decimal(12,2) NOT NULL DEFAULT 0, line_total decimal(12,2) NOT NULL DEFAULT 0, PRIMARY KEY (id), KEY order_id (order_id), KEY product_id (product_id)) $c;",
			"CREATE TABLE {$p}document_requirements (id bigint unsigned NOT NULL AUTO_INCREMENT, name varchar(190) NOT NULL, expiration_days int unsigned NOT NULL DEFAULT 0, active tinyint(1) NOT NULL DEFAULT 1, created_at datetime NOT NULL, updated_at datetime NOT NULL, PRIMARY KEY (id), KEY active (active)) $c;",
			"CREATE TABLE {$p}customer_documents (id bigint unsigned NOT NULL AUTO_INCREMENT, customer_id bigint unsigned NOT NULL, requirement_id bigint unsigned NOT NULL, attachment_id bigint unsigned NOT NULL, expires_at date DEFAULT NULL, uploaded_by bigint unsigned DEFAULT NULL, created_at datetime NOT NULL, updated_at datetime NOT NULL, PRIMARY KEY (id), UNIQUE KEY customer_requirement (customer_id,requirement_id), KEY expires_at (expires_at)) $c;",
			"CREATE TABLE {$p}inventory_log (id bigint unsigned NOT NULL AUTO_INCREMENT, product_id bigint unsigned NOT NULL, inventory_id bigint unsigned DEFAULT NULL, change_qty decimal(12,2) NOT NULL, reason varchar(60) NOT NULL, reference_type varchar(30) NOT NULL DEFAULT '', reference_id bigint unsigned DEFAULT NULL, user_id bigint unsigned DEFAULT NULL, created_at datetime NOT NULL, PRIMARY KEY (id), KEY product_id (product_id), KEY created_at (created_at)) $c;"
			,"CREATE TABLE {$p}inventory_columns (id bigint unsigned NOT NULL AUTO_INCREMENT, name varchar(100) NOT NULL, sort_order int NOT NULL DEFAULT 0, active tinyint(1) NOT NULL DEFAULT 1, PRIMARY KEY (id), KEY active_sort (active,sort_order)) $c;"
			,"CREATE TABLE {$p}inventory_bins (id bigint unsigned NOT NULL AUTO_INCREMENT, product_id bigint unsigned NOT NULL, column_id bigint unsigned NOT NULL, quantity int NOT NULL DEFAULT 0, updated_at datetime NOT NULL, PRIMARY KEY (id), UNIQUE KEY product_column (product_id,column_id), KEY column_id (column_id)) $c;"
			,"CREATE TABLE {$p}order_item_sources (id bigint unsigned NOT NULL AUTO_INCREMENT, order_item_id bigint unsigned NOT NULL, product_id bigint unsigned NOT NULL, column_id bigint unsigned NOT NULL, quantity int NOT NULL DEFAULT 0, PRIMARY KEY (id), KEY order_item_id (order_item_id), KEY product_id (product_id)) $c;"
			,"CREATE TABLE {$p}carts (id bigint unsigned NOT NULL AUTO_INCREMENT, user_id bigint unsigned NOT NULL, customer_id bigint unsigned NOT NULL, session_key varchar(64) NOT NULL DEFAULT '', status varchar(20) NOT NULL DEFAULT 'active', expires_at datetime DEFAULT NULL, created_at datetime NOT NULL, updated_at datetime NOT NULL, PRIMARY KEY (id), KEY user_customer_status (user_id,customer_id,status), KEY session_status (session_key,status), KEY expires_at (expires_at)) $c;"
			,"CREATE TABLE {$p}cart_items (id bigint unsigned NOT NULL AUTO_INCREMENT, cart_id bigint unsigned NOT NULL, product_id bigint unsigned NOT NULL, quantity int NOT NULL DEFAULT 0, unavailable int NOT NULL DEFAULT 0, PRIMARY KEY (id), UNIQUE KEY cart_product (cart_id,product_id), KEY product_id (product_id)) $c;"
			,"CREATE TABLE {$p}cart_item_sources (id bigint unsigned NOT NULL AUTO_INCREMENT, cart_item_id bigint unsigned NOT NULL, column_id bigint unsigned NOT NULL, quantity int NOT NULL DEFAULT 0, PRIMARY KEY (id), KEY cart_item_id (cart_item_id)) $c;"
		);
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );

		// Lite 1.0.1 removes product locations entirely. Clean legacy 1.0.0 data on upgrade.
		$locations_table         = self::table( 'locations' );
		$products_table          = self::table( 'products' );
		$inventory_columns_table = self::table( 'inventory_columns' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange -- Required one-time migration from Lite 1.0.0.
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $locations_table ) );
		$product_columns = $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $products_table ), 0 );
		if ( in_array( 'location_id', $product_columns, true ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange -- Required one-time migration from Lite 1.0.0.
			$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i DROP COLUMN location_id', $products_table ) );
		}
		if ( in_array( 'secondary_location', $product_columns, true ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange -- Required one-time migration from Lite 1.0.0.
			$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i DROP COLUMN secondary_location', $products_table ) );
		}

		if ( ! $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $inventory_columns_table ) ) ) {
			$wpdb->insert( $inventory_columns_table, array( 'name' => 'Main Inventory', 'sort_order' => 0, 'active' => 1 ) );
		}

		add_option( 'growright_lite_settings', array( 'company_name' => get_bloginfo( 'name' ), 'order_prefix' => 'GR', 'reserve_drafts' => false, 'customer_inventory_display' => 'sum' ) );
		update_option( 'growright_lite_db_version', self::SCHEMA_VERSION );
	}

	public static function bin_available( int $product_id ): int {
		global $wpdb;
		self::expire_carts();
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COALESCE(SUM(quantity),0) FROM %i WHERE product_id=%d',
				self::table( 'inventory_bins' ),
				$product_id
			)
		);
	}

	public static function reserve_bins( int $product_id, int $quantity, string $source_type, int $source_id ): int {
		global $wpdb;
		if ( $quantity <= 0 ) {
			return 0;
		}

		$bins    = self::table( 'inventory_bins' );
		$columns = self::table( 'inventory_columns' );
		$source  = 'cart' === $source_type ? self::table( 'cart_item_sources' ) : self::table( 'order_item_sources' );
		$rows    = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT b.id,b.column_id,b.quantity FROM %i b JOIN %i c ON c.id=b.column_id WHERE b.product_id=%d AND b.quantity>0 AND c.active=1 ORDER BY c.sort_order,c.id',
				$bins,
				$columns,
				$product_id
			)
		);
		$remaining = $quantity;
		foreach ( $rows as $row ) {
			$take = min( $remaining, (int) $row->quantity );
			if ( ! $take ) {
				continue;
			}
			$wpdb->query(
				$wpdb->prepare(
					'UPDATE %i SET quantity=quantity-%d,updated_at=%s WHERE id=%d',
					$bins,
					$take,
					current_time( 'mysql' ),
					$row->id
				)
			);
			$data = 'cart' === $source_type
				? array( 'cart_item_id' => $source_id, 'column_id' => $row->column_id, 'quantity' => $take )
				: array( 'order_item_id' => $source_id, 'product_id' => $product_id, 'column_id' => $row->column_id, 'quantity' => $take );
			$wpdb->insert( $source, $data );
			$remaining -= $take;
			if ( $remaining <= 0 ) {
				break;
			}
		}
		return $remaining;
	}

	public static function release_sources( string $source_type, int $source_id ): void {
		global $wpdb;
		$source  = 'cart' === $source_type ? self::table( 'cart_item_sources' ) : self::table( 'order_item_sources' );
		$foreign = 'cart' === $source_type ? 'cart_item_id' : 'order_item_id';
		$rows    = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT column_id,quantity FROM %i WHERE %i=%d',
				$source,
				$foreign,
				$source_id
			)
		);
		$bins = self::table( 'inventory_bins' );
		$item_table = 'cart' === $source_type ? self::table( 'cart_items' ) : self::table( 'order_items' );
		$product_id = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT product_id FROM %i WHERE id=%d',
				$item_table,
				$source_id
			)
		);
		foreach ( $rows as $row ) {
			$wpdb->query(
				$wpdb->prepare(
					'INSERT INTO %i (product_id,column_id,quantity,updated_at) VALUES (%d,%d,%d,%s) ON DUPLICATE KEY UPDATE quantity=quantity+VALUES(quantity),updated_at=VALUES(updated_at)',
					$bins,
					$product_id,
					$row->column_id,
					$row->quantity,
					current_time( 'mysql' )
				)
			);
		}
		$wpdb->delete( $source, array( $foreign => $source_id ) );
	}

	public static function expire_carts(): void {
		global $wpdb;
		$carts   = self::table( 'carts' );
		$items   = self::table( 'cart_items' );
		$expired = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT id FROM %i WHERE status='active' AND expires_at IS NOT NULL AND expires_at<UTC_TIMESTAMP()",
				$carts
			)
		);
		foreach ( $expired as $cart_id ) {
			$ids = $wpdb->get_col(
				$wpdb->prepare(
					'SELECT id FROM %i WHERE cart_id=%d',
					$items,
					$cart_id
				)
			);
			foreach ( $ids as $id ) {
				self::release_sources( 'cart', (int) $id );
			}
			$wpdb->update( $carts, array( 'status' => 'inactive' ), array( 'id' => (int) $cart_id ) );
		}
	}

	public static function requested_dates_for_customer( int $customer_id, int $limit = 12 ): array {
		global $wpdb;
		$route_id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT route_id FROM %i WHERE id=%d AND active=1', self::table( 'customers' ), $customer_id ) );
		if ( ! $route_id ) return array();
		$route = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d AND active=1', self::table( 'routes' ), $route_id ) );
		if ( ! $route ) return array();
		$raw_days = trim( (string) ( $route->delivery_days ?? '' ) );
		$day_names = array( 'sunday'=>0, 'monday'=>1, 'tuesday'=>2, 'wednesday'=>3, 'thursday'=>4, 'friday'=>5, 'saturday'=>6 );
		$days = array();
		foreach ( explode( ',', $raw_days ) as $day ) {
			$day = strtolower( trim( $day ) );
			if ( '' === $day ) continue;
			if ( isset( $day_names[ $day ] ) ) $days[] = $day_names[ $day ];
			elseif ( ctype_digit( $day ) && (int) $day >= 0 && (int) $day <= 6 ) $days[] = (int) $day;
		}
		$days = array_values( array_unique( $days ) );
		if ( ! $days ) return array();
		$today = new DateTimeImmutable( 'today', wp_timezone() );
		$anchor = ! empty( $route->schedule_anchor ) ? new DateTimeImmutable( $route->schedule_anchor, wp_timezone() ) : $today;
		$anchor_week = $anchor->modify( 'monday this week' );
		$dates = array();
		$settings = get_option( 'growright_lite_settings', array() );
		$future_weeks = max( 1, min( 104, (int) ( $settings['future_order_weeks'] ?? 8 ) ) );
		$maximum_days = $future_weeks * 7;
		for ( $offset = 0; $offset < $maximum_days; $offset++ ) {
			$date = $today->modify( '+' . $offset . ' days' );
			if ( ! in_array( (int) $date->format( 'w' ), $days, true ) ) continue;
			if ( 'biweekly' === strtolower( (string) ( $route->frequency ?? 'weekly' ) ) ) {
				$week = $date->modify( 'monday this week' );
				$weeks = intdiv( (int) $anchor_week->diff( $week )->days, 7 );
				if ( 0 !== $weeks % 2 ) continue;
			}
			$dates[] = array( 'value' => $date->format( 'Y-m-d' ), 'label' => $date->format( 'l, F j, Y' ) );
		}
		return $dates;
	}
}
