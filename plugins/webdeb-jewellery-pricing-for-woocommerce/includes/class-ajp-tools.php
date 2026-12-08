<?php
/**
 * Tools — price recalculation (background + manual), settings export / import.
 *
 * Why recalculation matters: shop sorting, price filters and the WooCommerce lookup
 * table read the *stored* price. Displayed prices are always live, but stored prices
 * must be refreshed whenever rates change. That now happens automatically in the
 * background after every rate change, and can be run manually from Tools.
 *
 * @package WDJP_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

class WDJP_Tools {

	const CRON_HOOK  = 'wdjp_recalc_batch';
	const BATCH_SIZE = 40;

	public function __construct() {
		add_action( 'wdjp_rates_changed', [ __CLASS__, 'on_rates_changed' ] );
		add_action( self::CRON_HOOK,     [ __CLASS__, 'run_cron_batch' ] );
		add_action( 'wp_ajax_wdjp_recalc_batch', [ $this, 'ajax_recalc_batch' ] );
		add_action( 'admin_post_wdjp_export_settings', [ $this, 'export_settings' ] );
		add_action( 'admin_post_wdjp_import_settings', [ $this, 'import_settings' ] );
	}

	/* ── Scheduling ─────────────────────────────────────────────────────── */

	public static function on_rates_changed(): void {
		self::schedule_recalc( 30 );
	}

	public static function schedule_recalc( int $delay = 30 ): void {
		update_option( 'wdjp_recalc_offset', 0, false );
		update_option( 'wdjp_recalc_pending', 1, false );
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_single_event( time() + $delay, self::CRON_HOOK );
		}
	}

	public static function run_cron_batch(): void {
		$offset = (int) get_option( 'wdjp_recalc_offset', 0 );
		$done   = self::process_batch( $offset, self::BATCH_SIZE );
		if ( $done['remaining'] ) {
			update_option( 'wdjp_recalc_offset', $offset + self::BATCH_SIZE, false );
			wp_schedule_single_event( time() + 10, self::CRON_HOOK );
		} else {
			update_option( 'wdjp_recalc_offset', 0, false );
			delete_option( 'wdjp_recalc_pending' );
			update_option( 'wdjp_last_recalc', time(), false );
		}
	}

	/* ── Core ───────────────────────────────────────────────────────────── */

	public static function enabled_ids( int $offset = 0, int $limit = -1 ): array {
		return array_map( 'intval', get_posts( [
			'post_type'        => [ 'product', 'product_variation' ],
			'post_status'      => [ 'publish', 'private', 'draft', 'pending', 'future' ],
			'meta_key'         => '_wdjp_enabled',
			'meta_value'       => '1',
			'fields'           => 'ids',
			'orderby'          => 'ID',
			'order'            => 'ASC',
			'offset'           => $offset,
			'posts_per_page'   => $limit,
			'no_found_rows'    => true,
			'suppress_filters' => true,
		] ) );
	}

	public static function count_enabled(): array {
		global $wpdb;
		$rows = $wpdb->get_results(
			"SELECT p.post_type, COUNT(*) AS c FROM {$wpdb->posts} p
			 INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_wdjp_enabled' AND m.meta_value = '1'
			 WHERE p.post_type IN ('product','product_variation') AND p.post_status NOT IN ('trash','auto-draft')
			 GROUP BY p.post_type",
			ARRAY_A
		);
		$out = [ 'product' => 0, 'product_variation' => 0 ];
		foreach ( (array) $rows as $r ) { $out[ $r['post_type'] ] = (int) $r['c']; }
		$out['total'] = $out['product'] + $out['product_variation'];
		return $out;
	}

	/**
	 * @return array{processed:int,updated:int,remaining:bool}
	 */
	public static function process_batch( int $offset, int $limit ): array {
		$ids     = self::enabled_ids( $offset, $limit );
		$updated = 0;
		$parents = [];
		foreach ( $ids as $id ) {
			$r = self::recalc_product( $id, false );
			if ( $r['updated'] ) { $updated++; }
			if ( $r['parent'] ) { $parents[ $r['parent'] ] = true; }
		}
		foreach ( array_keys( $parents ) as $pid ) {
			if ( class_exists( 'WC_Product_Variable' ) ) {
				WC_Product_Variable::sync( $pid );
			}
			wc_delete_product_transients( $pid );
		}
		return [ 'processed' => count( $ids ), 'updated' => $updated, 'remaining' => count( $ids ) === $limit ];
	}

	/**
	 * Write the calculated display price into the product's stored price.
	 *
	 * @return array{updated:bool,parent:int}
	 */
	public static function recalc_product( int $id, bool $sync_parent = true ): array {
		$out = [ 'updated' => false, 'parent' => 0 ];
		$b   = WDJP_Price_Calculator::calculate( $id );
		if ( empty( $b ) || empty( $b['is_valid'] ) ) { return $out; }

		$product = wc_get_product( $id );
		if ( ! $product ) { return $out; }

		$price = (float) wc_format_decimal( $b['display_price'], wc_get_price_decimals() );
		if ( $price <= 0 ) { return $out; }

		if ( $product->is_type( 'variation' ) ) { $out['parent'] = (int) $product->get_parent_id(); }

		$cur_regular = (float) $product->get_regular_price( 'edit' );
		$cur_price   = (float) $product->get_price( 'edit' );
		if ( abs( $cur_regular - $price ) < 0.005 && abs( $cur_price - $price ) < 0.005 ) {
			return $out;
		}

		$product->set_regular_price( (string) $price );
		$product->set_price( (string) $price );
		$product->save();
		$out['updated'] = true;

		if ( $sync_parent && $out['parent'] && class_exists( 'WC_Product_Variable' ) ) {
			WC_Product_Variable::sync( $out['parent'] );
			wc_delete_product_transients( $out['parent'] );
		}
		return $out;
	}

	/* ── AJAX: manual recalculation with progress ───────────────────────── */

	public function ajax_recalc_batch(): void {
		check_ajax_referer( 'wdjp_tools', 'nonce' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( [ 'message' => __( 'Unauthorized', 'webdeb-jewellery-pricing-for-woocommerce' ) ], 403 );
		}
		$offset = isset( $_POST['offset'] ) ? absint( wp_unslash( $_POST['offset'] ) ) : 0;
		$total  = self::count_enabled()['total'];
		$r      = self::process_batch( $offset, 20 );
		if ( ! $r['remaining'] ) {
			update_option( 'wdjp_last_recalc', time(), false );
			delete_option( 'wdjp_recalc_pending' );
		}
		wp_send_json_success( [
			'next'      => $offset + 20,
			'processed' => min( $total, $offset + $r['processed'] ),
			'updated'   => $r['updated'],
			'total'     => $total,
			'done'      => ! $r['remaining'],
		] );
	}

	/* ── Export / import ────────────────────────────────────────────────── */

	public static function export_keys(): array {
		$keys = [ 'wdjp_metals', 'wdjp_karat_purities', 'wdjp_stones', 'wdjp_gst_slabs', 'wdjp_table_style', 'wdjp_settings' ];
		/**
		 * Add-ons can add their own option names to the settings export.
		 */
		return array_values( array_unique( array_map( 'sanitize_key', (array) apply_filters( 'wdjp_export_keys', $keys ) ) ) );
	}

	public function export_settings(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) { wp_die( esc_html__( 'Unauthorized.', 'webdeb-jewellery-pricing-for-woocommerce' ) ); }
		check_admin_referer( 'wdjp_export' );
		$data = [ '_plugin' => WDJP_SLUG, '_version' => WDJP_VERSION, '_exported' => gmdate( 'c' ) ];
		foreach ( self::export_keys() as $k ) {
			$data[ $k ] = get_option( $k );
		}
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=ajp-settings-' . gmdate( 'Y-m-d' ) . '.json' );
		echo wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE );
		exit;
	}

	public function import_settings(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) { wp_die( esc_html__( 'Unauthorized.', 'webdeb-jewellery-pricing-for-woocommerce' ) ); }
		check_admin_referer( 'wdjp_import', 'wdjp_import_nonce' );

		$result = 'import_error';
		$tmp  = isset( $_FILES['wdjp_import_file']['tmp_name'] ) ? sanitize_text_field( $_FILES['wdjp_import_file']['tmp_name'] ) : '';
		$name = isset( $_FILES['wdjp_import_file']['name'] ) ? sanitize_file_name( wp_unslash( $_FILES['wdjp_import_file']['name'] ) ) : '';
		$size = isset( $_FILES['wdjp_import_file']['size'] ) ? absint( $_FILES['wdjp_import_file']['size'] ) : 0;
		$ext  = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
		if ( '' !== $tmp && 'json' === $ext && $size > 0 && $size <= MB_IN_BYTES && is_uploaded_file( $tmp ) ) {
			$json = json_decode( (string) file_get_contents( $tmp ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local uploaded temp file.
			$from = is_array( $json ) ? (string) ( $json['_plugin'] ?? '' ) : '';
			if ( in_array( $from, [ WDJP_SLUG, 'advanced-jewellery-pricing-for-woocommerce' ], true ) ) {
				foreach ( self::export_keys() as $k ) {
					// Exports from versions before 3.2 used "ajp_" option names.
					$src = array_key_exists( $k, $json ) ? $k : preg_replace( '/^wdjp_/', 'ajp_', $k );
					if ( array_key_exists( $src, $json ) && null !== $json[ $src ] && false !== $json[ $src ] ) {
						update_option( $k, map_deep( $json[ $src ], static function ( $v ) {
							return is_string( $v ) ? sanitize_text_field( $v ) : $v;
						} ) );
					}
				}
				$result = 'imported';
			}
		}
		wp_safe_redirect( wdjp_admin_url( 'tools', [ 'wdjp_msg' => $result ] ) );
		exit;
	}
}
