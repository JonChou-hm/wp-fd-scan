<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Purely read-only against WooCommerce. Never touches FluentCart tables.
 * Gives an honest preview of what each step will do, plus flags for
 * data that's likely to need attention (unsupported types, $0 prices,
 * missing emails) before the person commits to a real run.
 */
class PXWFCM_Preflight {

	public static function run() {
		return array(
			'customers'     => self::safe( 'customers' ),
			'products'      => self::safe( 'products' ),
			'orders'        => self::safe( 'orders' ),
			'coupons'       => self::safe( 'coupons' ),
			'subscriptions' => self::safe( 'subscriptions' ),
			'downloads'     => self::safe( 'downloads' ),
		);
	}

	/**
	 * Runs one report section and falls back to a section-shaped empty
	 * result if it throws, so a problem in one section (e.g. a very
	 * large catalog making the downloads scan slow) can't take down the
	 * whole pre-flight response — the AJAX call still returns
	 * successfully, just with that one section flagged instead of
	 * failing outright. Each fallback matches the shape the JS renderer
	 * expects for that specific section, so it doesn't blow up trying
	 * to read e.g. by_type off a generic empty result.
	 */
	protected static function safe( $section ) {
		try {
			return self::$section();
		} catch ( Throwable $e ) {
			PXWFCM_Helper::log( 'preflight', ucfirst( $section ) . ' report failed: ' . $e->getMessage(), 'error' );
			$fallback = array(
				'customers'     => array( 'total' => 0, 'warnings' => array() ),
				'products'      => array( 'total' => 0, 'by_type' => array( 'simple' => 0, 'variable' => 0, 'external' => 0, 'grouped' => 0, 'other' => 0 ), 'warnings' => array() ),
				'orders'        => array( 'total' => 0, 'by_status' => array(), 'warnings' => array() ),
				'coupons'       => array( 'total' => 0, 'warnings' => array() ),
				'subscriptions' => array( 'available' => false, 'total' => 0, 'warnings' => array() ),
				'downloads'     => array( 'total' => 0, 'files' => 0, 'rows' => array(), 'warnings' => array() ),
			);
			$result = $fallback[ $section ];
			$result['warnings'][] = 'Could not complete this check — see the Activity Log tab for details.';
			$result['error']      = true;
			return $result;
		}
	}

	protected static function customers() {
		$migrator = new PXWFCM_Customer_Migrator();
		delete_option( PXWFCM_Customer_Migrator::CACHE_KEY ); // don't trust a stale cache for a report
		$list = $migrator->get_source_list();
		delete_option( PXWFCM_Customer_Migrator::CACHE_KEY ); // don't leave it cached just from viewing a report

		$missing_name = 0;
		foreach ( $list as $c ) {
			if ( empty( $c['first_name'] ) && empty( $c['last_name'] ) ) {
				$missing_name++;
			}
		}

		return array(
			'total'         => count( $list ),
			'warnings'      => $missing_name ? array( "{$missing_name} customer(s) have no name on file — will migrate with a blank name." ) : array(),
		);
	}

	protected static function products() {
		global $wpdb;
		$counts = array( 'simple' => 0, 'variable' => 0, 'external' => 0, 'grouped' => 0, 'other' => 0 );

		$terms = get_terms( array( 'taxonomy' => 'product_type', 'hide_empty' => false ) );
		if ( ! is_wp_error( $terms ) ) {
			foreach ( $terms as $term ) {
				if ( isset( $counts[ $term->name ] ) ) {
					$counts[ $term->name ] = (int) $term->count;
				}
			}
		}
		$total = array_sum( $counts );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Read-only preflight report query against core tables; no user input, static string, one-off count for a report screen.
		$zero_price = (int) $wpdb->get_var(
			"SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p
			 INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = '_price'
			 WHERE p.post_type = 'product' AND p.post_status IN ('publish','draft','private')
			 AND (pm.meta_value = '' OR pm.meta_value = '0' OR pm.meta_value IS NULL)"
		);

		$warnings = array();
		if ( $counts['grouped'] > 0 ) {
			$warnings[] = "{$counts['grouped']} Grouped product(s) found — this type isn't specially handled yet and will likely migrate with a \$0 price. Flag this if you have any before running Step 2.";
		}
		if ( $zero_price > 0 ) {
			$warnings[] = "{$zero_price} product(s) currently have no price set in WooCommerce (will migrate as \$0 — not a migrator bug, just reflects the source data).";
		}
		if ( $counts['external'] > 0 ) {
			$warnings[] = "{$counts['external']} External/Affiliate product(s) — these migrate as catalog-only entries (inactive, Digital), with the outbound URL stored as product meta.";
		}

		return array(
			'total'    => $total,
			'by_type'  => $counts,
			'warnings' => $warnings,
		);
	}

	protected static function orders() {
		$statuses = array( 'pending', 'processing', 'on-hold', 'completed', 'refunded', 'failed', 'cancelled' );
		$by_status = array();
		$total = 0;

		foreach ( $statuses as $status ) {
			$result = wc_get_orders( array( 'status' => $status, 'limit' => 1, 'paginate' => true, 'return' => 'ids' ) );
			$count  = is_object( $result ) && isset( $result->total ) ? (int) $result->total : 0;
			if ( $count > 0 ) {
				$by_status[ $status ] = $count;
				$total += $count;
			}
		}

		$missing_email = (int) 0;
		$sample = wc_get_orders( array( 'limit' => -1, 'status' => $statuses, 'return' => 'ids' ) );
		foreach ( $sample as $oid ) {
			$order = wc_get_order( $oid );
			if ( $order && ! $order->get_billing_email() ) {
				$missing_email++;
			}
		}

		$warnings = array();
		if ( isset( $by_status['cancelled'] ) ) {
			$warnings[] = "{$by_status['cancelled']} cancelled order(s) will migrate with status \"failed\" (FluentCart has no direct \"cancelled\" equivalent).";
		}
		if ( $missing_email > 0 ) {
			$warnings[] = "{$missing_email} order(s) have no billing email — these will be skipped, since customers are matched by email.";
		}

		return array(
			'total'     => $total,
			'by_status' => $by_status,
			'warnings'  => $warnings,
		);
	}

	protected static function coupons() {
		$counts = wp_count_posts( 'shop_coupon' );
		$total  = (int) ( $counts->publish + $counts->draft );

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Read-only preflight report query against core tables; no user input, static string, one-off count for a report screen.
		$fixed_product_count = (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->posts} p
			 INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = 'discount_type'
			 WHERE p.post_type = 'shop_coupon' AND pm.meta_value = 'fixed_product'"
		);

		$warnings = array();
		if ( $fixed_product_count > 0 ) {
			$warnings[] = "{$fixed_product_count} coupon(s) use WooCommerce's per-product \"fixed_product\" discount — FluentCart has one \"fixed\" type, so these will migrate as cart-wide fixed discounts. Worth reviewing after migration.";
		}

		return array(
			'total'    => $total,
			'warnings' => $warnings,
		);
	}

	/**
	 * Not migrated automatically — downloadable files stay attached to
	 * their WooCommerce product/variation meta and aren't recreated on
	 * the FluentCart side. This just inventories what exists so it can
	 * be re-attached under each product's Downloadable Asset(s) without
	 * hunting through the catalog product-by-product. The files
	 * themselves are untouched — still in the Media Library at their
	 * original URLs.
	 */
	protected static function downloads() {
		$cap = 300; // bounds worst-case execution time regardless of catalog size — a host's own proxy timeout can be shorter than PHP's, so set_time_limit() alone isn't a full guarantee.
		$product_ids = wc_get_products(
			array(
				'limit'        => $cap + 1,
				'return'       => 'ids',
				'downloadable' => true,
				'status'       => array( 'publish', 'draft', 'private' ),
			)
		);

		$truncated = count( $product_ids ) > $cap;
		if ( $truncated ) {
			$product_ids = array_slice( $product_ids, 0, $cap );
		}

		$rows       = array();
		$file_count = 0;

		foreach ( $product_ids as $pid ) {
			$product = wc_get_product( $pid );
			if ( ! $product ) {
				continue;
			}

			if ( $product->is_type( 'variable' ) ) {
				foreach ( $product->get_children() as $vid ) {
					$variation = wc_get_product( $vid );
					if ( ! $variation || ! $variation->is_downloadable() ) {
						continue;
					}
					$files = self::download_files( $variation );
					if ( ! $files ) {
						continue;
					}
					$rows[] = array(
						'product'   => $product->get_name(),
						'variation' => $variation->get_name(),
						'files'     => $files,
					);
					$file_count += count( $files );
				}
			} else {
				$files = self::download_files( $product );
				if ( ! $files ) {
					continue;
				}
				$rows[] = array(
					'product'   => $product->get_name(),
					'variation' => null,
					'files'     => $files,
				);
				$file_count += count( $files );
			}
		}

		$warnings = array();
		if ( count( $rows ) > 0 ) {
			$warnings[] = 'Not migrated automatically — re-attach these under each product\'s Downloadable Asset(s) in FluentCart after Step 2. The files themselves are untouched, still in the Media Library at their original URLs.';
		}
		if ( $truncated ) {
			$warnings[] = "Showing the first {$cap} downloadable products only — your catalog has more than that. Re-run after migrating the first batch to see the rest.";
		}

		return array(
			'total'    => count( $rows ),
			'files'    => $file_count,
			'rows'     => $rows,
			'warnings' => $warnings,
		);
	}

	protected static function download_files( $product ) {
		$out = array();
		foreach ( $product->get_downloads() as $download ) {
			$out[] = array(
				'name' => $download->get_name(),
				'url'  => $download->get_file(),
			);
		}
		return $out;
	}
}
