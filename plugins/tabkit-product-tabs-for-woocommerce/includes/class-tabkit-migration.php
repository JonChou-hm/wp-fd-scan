<?php
/**
 * One-click migration from "Custom Product Tabs for WooCommerce" (YIKES).
 *
 * Reads the YIKES data format (post meta and options) and copies it into the
 * TabKit format. YIKES data is never modified or deleted. Running it again
 * does not create duplicates: every imported item remembers its YIKES source.
 *
 * @package TabKit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Migration runner.
 */
class TabKit_Migration {

	const YIKES_PRODUCT_META = 'yikes_woo_products_tabs';
	const YIKES_SAVED_OPTION = 'yikes_woo_reusable_products_tabs';
	const YIKES_APPLIED      = 'yikes_woo_reusable_products_tabs_applied';
	const SAVED_SOURCE_META  = '_tabkit_yikes_saved_id';
	const REPORT_OPTION      = 'tabkit_migration_report';

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'admin_post_tabkit_migrate_yikes', array( __CLASS__, 'handle_request' ) );
	}

	/**
	 * Count YIKES data available for migration.
	 *
	 * @return array{products:int,saved:int}
	 */
	public static function detect() {
		$saved = get_option( self::YIKES_SAVED_OPTION, array() );
		$query = new WP_Query(
			array(
				'post_type'      => 'product',
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => self::YIKES_PRODUCT_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One-off admin migration.
			)
		);
		return array(
			'products' => (int) $query->found_posts,
			'saved'    => is_array( $saved ) ? count( $saved ) : 0,
		);
	}

	/**
	 * Handle the admin-post request.
	 */
	public static function handle_request() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'tabkit-product-tabs-for-woocommerce' ) );
		}
		check_admin_referer( 'tabkit_migrate_yikes' );
		$report = self::run();
		update_option( self::REPORT_OPTION, $report, false );
		wp_safe_redirect( add_query_arg( 'tabkit_migrated', '1', TabKit_Settings::page_url() ) );
		exit;
	}

	/**
	 * Run the migration.
	 *
	 * @return array Report counts.
	 */
	public static function run() {
		$report = array(
			'time'            => time(),
			'saved_created'   => 0,
			'saved_skipped'   => 0,
			'products'        => 0,
			'tabs_imported'   => 0,
			'tabs_skipped'    => 0,
			'products_errors' => 0,
		);

		// 1. Saved (reusable) tabs.
		$map   = array(); // YIKES saved tab id => TabKit post id.
		$saved = get_option( self::YIKES_SAVED_OPTION, array() );
		if ( is_array( $saved ) ) {
			foreach ( $saved as $yikes_id => $tab ) {
				if ( ! is_array( $tab ) ) {
					continue;
				}
				$yikes_id = isset( $tab['tab_id'] ) ? absint( $tab['tab_id'] ) : absint( $yikes_id );
				$existing = get_posts(
					array(
						'post_type'      => TabKit_Saved_Tabs::POST_TYPE,
						'post_status'    => 'any',
						'posts_per_page' => 1,
						'fields'         => 'ids',
						'meta_key'       => self::SAVED_SOURCE_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One-off admin migration.
						'meta_value'     => (string) $yikes_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- One-off admin migration.
					)
				);
				if ( $existing ) {
					$map[ $yikes_id ] = (int) $existing[0];
					++$report['saved_skipped'];
					continue;
				}
				$title   = ! empty( $tab['tab_title'] ) ? $tab['tab_title'] : ( isset( $tab['tab_name'] ) ? $tab['tab_name'] : '' );
				$post_id = wp_insert_post(
					array(
						'post_type'    => TabKit_Saved_Tabs::POST_TYPE,
						'post_status'  => 'publish',
						'post_title'   => sanitize_text_field( $title ),
						'post_content' => wp_kses_post( isset( $tab['tab_content'] ) ? $tab['tab_content'] : '' ),
					),
					true
				);
				if ( is_wp_error( $post_id ) ) {
					continue;
				}
				update_post_meta( $post_id, self::SAVED_SOURCE_META, (string) $yikes_id );
				$map[ $yikes_id ] = (int) $post_id;
				++$report['saved_created'];
			}
		}

		// 2. Which product tabs are linked to a saved tab.
		$links   = array(); // product id => array( yikes tab string id => yikes saved id ).
		$applied = get_option( self::YIKES_APPLIED, array() );
		if ( is_array( $applied ) ) {
			foreach ( $applied as $product_id => $items ) {
				if ( ! is_array( $items ) ) {
					continue;
				}
				foreach ( $items as $item ) {
					if ( is_array( $item ) && isset( $item['tab_id'], $item['reusable_tab_id'] ) ) {
						$links[ (int) $product_id ][ (string) $item['tab_id'] ] = absint( $item['reusable_tab_id'] );
					}
				}
			}
		}

		// 3. Product tabs, in batches.
		$page = 1;
		do {
			$ids = get_posts(
				array(
					'post_type'      => 'product',
					'post_status'    => 'any',
					'posts_per_page' => 200,
					'paged'          => $page,
					'fields'         => 'ids',
					'orderby'        => 'ID',
					'order'          => 'ASC',
					'meta_key'       => self::YIKES_PRODUCT_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One-off admin migration.
				)
			);
			foreach ( $ids as $product_id ) {
				self::migrate_product( (int) $product_id, $links, $map, $report );
			}
			++$page;
		} while ( count( $ids ) === 200 );

		return $report;
	}

	/**
	 * Migrate one product.
	 *
	 * @param int   $product_id Product ID.
	 * @param array $links      Saved tab links.
	 * @param array $map        YIKES saved id => TabKit saved post id.
	 * @param array $report     Report (by reference).
	 */
	private static function migrate_product( $product_id, $links, $map, &$report ) {
		$yikes_tabs = get_post_meta( $product_id, self::YIKES_PRODUCT_META, true );
		if ( ! is_array( $yikes_tabs ) || ! $yikes_tabs ) {
			return;
		}
		++$report['products'];

		$tabs    = tabkit_get_product_tabs( $product_id );
		$sources = wp_list_pluck( $tabs, 'source' );
		$changed = false;

		foreach ( array_values( $yikes_tabs ) as $pos => $yt ) {
			if ( ! is_array( $yt ) ) {
				continue;
			}
			$yid    = isset( $yt['id'] ) && '' !== $yt['id'] ? (string) $yt['id'] : 'pos' . $pos;
			$source = 'yikes:' . $yid;
			if ( in_array( $source, $sources, true ) ) {
				++$report['tabs_skipped'];
				continue;
			}
			$saved_yid = isset( $links[ $product_id ][ $yid ] ) ? $links[ $product_id ][ $yid ] : 0;
			if ( $saved_yid && isset( $map[ $saved_yid ] ) ) {
				$raw = array(
					'type'     => 'saved',
					'saved_id' => $map[ $saved_yid ],
					'source'   => $source,
				);
			} else {
				$raw = array(
					'type'    => 'custom',
					'title'   => isset( $yt['title'] ) ? $yt['title'] : '',
					'content' => isset( $yt['content'] ) ? $yt['content'] : '',
					'source'  => $source,
				);
			}
			$clean = tabkit_sanitize_tab( $raw );
			if ( ! $clean ) {
				continue;
			}
			$tabs[]    = $clean;
			$sources[] = $source;
			$changed   = true;
			++$report['tabs_imported'];
		}

		if ( $changed ) {
			update_post_meta( $product_id, TABKIT_META_TABS, $tabs );
		}
	}
}
