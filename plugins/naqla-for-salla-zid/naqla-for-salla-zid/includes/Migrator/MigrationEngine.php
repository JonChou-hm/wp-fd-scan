<?php
/**
 * Chunked Salla & Zid -> WooCommerce Migration Engine (Products, Variations, Orders HPOS, Customers, Coupons & Rollback).
 *
 * @package NaqlaSallaZid\Migrator
 */

declare(strict_types=1);

namespace NaqlaSallaZid\Migrator;

use NaqlaSallaZid\Core\Database;
use NaqlaSallaZid\Core\Plugin;
use NaqlaSallaZid\Core\Settings;
use NaqlaSallaZid\Parser\FileParser;
use NaqlaSallaZid\Parser\PlatformMapper;
use NaqlaSallaZid\SEO\RedirectManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MigrationEngine {

	/**
	 * Ensure private uploads directory for temporary parsed job JSON files exists.
	 */
	public static function get_jobs_dir(): string {
		$upload = wp_upload_dir();
		$dir    = trailingslashit( (string) $upload['basedir'] ) . 'naqla-sz-jobs';

		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
			// Protect directory from direct public HTTP access.
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			file_put_contents( $dir . '/.htaccess', "Deny from all\n" );
		}

		return $dir;
	}

	/**
	 * Parse an uploaded Salla or Zid CSV/XLSX file, auto-detect platform + columns, and store a secure staging job.
	 *
	 * @param string $filepath    Uploaded temp file path.
	 * @param string $orig_name   Original filename.
	 * @param string $entity_type 'products' | 'orders' | 'customers' | 'coupons'.
	 * @param string $platform    'auto' | 'salla' | 'zid'.
	 * @return array<string, mixed>
	 */
	public static function stage_file( string $filepath, string $orig_name, string $entity_type = 'products', string $platform = 'auto' ): array {
		$ext    = strtolower( pathinfo( $orig_name, PATHINFO_EXTENSION ) );
		$parsed = FileParser::parse_file( $filepath, $ext );

		if ( ! $parsed['ok'] ) {
			return array(
				'ok'      => false,
				'message' => $parsed['message'],
			);
		}

		$detected_platform = in_array( $platform, array( 'salla', 'zid' ), true )
			? $platform
			: PlatformMapper::detect_platform( $parsed['headers'] );

		$mapping = PlatformMapper::auto_map_columns( $parsed['headers'], $entity_type );
		$job_id  = 'job_' . gmdate( 'Ymd_His' ) . '_' . wp_generate_password( 8, false, false );

		$job_payload = array(
			'job_id'         => $job_id,
			'orig_name'      => sanitize_file_name( $orig_name ),
			'platform'       => $detected_platform,
			'entity_type'    => sanitize_key( $entity_type ),
			'headers'        => $parsed['headers'],
			'mapping'        => $mapping,
			'encoding_fixed' => $parsed['encoding_fixed'],
			'rows'           => $parsed['rows'],
			'created_at'     => current_time( 'mysql', true ),
		);

		$job_file = trailingslashit( self::get_jobs_dir() ) . $job_id . '.json';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$written = file_put_contents( $job_file, (string) wp_json_encode( $job_payload, JSON_UNESCAPED_UNICODE ) );

		if ( false === $written ) {
			return array(
				'ok'      => false,
				'message' => __( 'Could not write temporary staging file to uploads directory.', 'naqla-for-salla-zid' ),
			);
		}

		return array(
			'ok'             => true,
			'job_id'         => $job_id,
			'orig_name'      => $job_payload['orig_name'],
			'platform'       => $detected_platform,
			'entity_type'    => $entity_type,
			'total_rows'     => count( $parsed['rows'] ),
			'encoding_fixed' => $parsed['encoding_fixed'],
			'headers'        => $parsed['headers'],
			'mapping'        => $mapping,
			'preview_rows'   => array_slice( $parsed['rows'], 0, 3 ),
		);
	}

	/**
	 * Load a staged JSON job file safely.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function load_job( string $job_id ): ?array {
		$clean = preg_replace( '/[^a-zA-Z0-9_]/', '', $job_id ) ?? '';
		if ( '' === $clean ) {
			return null;
		}
		$file = trailingslashit( self::get_jobs_dir() ) . $clean . '.json';
		if ( ! is_readable( $file ) ) {
			return null;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$raw     = file_get_contents( $file );
		$decoded = is_string( $raw ) ? json_decode( $raw, true ) : null;
		return is_array( $decoded ) ? $decoded : null;
	}

	/**
	 * Start an import batch from a staged job (with optional user-edited column mapping).
	 *
	 * @param array<string, string> $custom_mapping Optional mapping overrides.
	 * @return array<string, mixed>
	 */
	public static function start_batch_from_job( string $job_id, string $platform, array $custom_mapping = array(), bool $dry_run = false ): array {
		if ( ! Plugin::is_woocommerce_active() ) {
			return array(
				'ok'      => false,
				'message' => __( 'WooCommerce must be installed and active before importing.', 'naqla-for-salla-zid' ),
			);
		}

		$job = self::load_job( $job_id );
		if ( ! $job ) {
			return array(
				'ok'      => false,
				'message' => __( 'Staging file expired or not found. Please upload the file again.', 'naqla-for-salla-zid' ),
			);
		}

		$platform = in_array( $platform, array( 'salla', 'zid' ), true ) ? $platform : (string) $job['platform'];
		$entity   = (string) $job['entity_type'];
		$mapping  = array_merge( $job['mapping'], self::validate_custom_mapping( $custom_mapping, (array) $job['mapping'], (array) $job['headers'] ) );

		// Prepare normalized items array once and save alongside job so chunked requests are instant!
		if ( 'products' === $entity ) {
			$items = PlatformMapper::normalize_products( $job['rows'], $mapping, $platform );
		} else {
			$items = self::apply_mapping_to_rows( $job['rows'], $mapping );
		}

		if ( $dry_run ) {
			$limit = (int) Settings::get( 'import.dry_run_limit', 10 );
			$items = array_slice( $items, 0, $limit );
		}

		$job['platform']         = $platform;
		$job['mapping']          = $mapping;
		$job['normalized_items'] = $items;

		$file = trailingslashit( self::get_jobs_dir() ) . preg_replace( '/[^a-zA-Z0-9_]/', '', $job_id ) . '.json';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		file_put_contents( $file, (string) wp_json_encode( $job, JSON_UNESCAPED_UNICODE ) );

		global $wpdb;
		$batch_key = $platform . '_' . gmdate( 'Ymd_His' ) . '_' . wp_generate_password( 6, false, false );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			Database::table( 'batches' ),
			array(
				'batch_key'       => $batch_key,
				'platform'        => $platform,
				'entity_type'     => $entity,
				'source_file'     => (string) ( $job['orig_name'] ?? '' ),
				'is_dry_run'      => $dry_run ? 1 : 0,
				'status'          => 'running',
				'total_items'     => count( $items ),
				'processed_items' => 0,
				'created_count'   => 0,
				'updated_count'   => 0,
				'skipped_count'   => 0,
				'failed_count'    => 0,
				'started_at'      => current_time( 'mysql', true ),
			),
			array( '%s', '%s', '%s', '%s', '%d', '%s', '%d', '%d', '%d', '%d', '%d', '%d', '%s' )
		);

		$batch_id = (int) $wpdb->insert_id;

		Database::log(
			sprintf( 'Started %s %s import (%d items) from "%s"%s', strtoupper( $platform ), $entity, count( $items ), (string) $job['orig_name'], $dry_run ? ' [Dry Run]' : '' ),
			'info',
			$batch_id,
			$platform,
			$entity
		);

		return array(
			'ok'          => true,
			'batch_id'    => $batch_id,
			'job_id'      => $job_id,
			'platform'    => $platform,
			'entity_type' => $entity,
			'total'       => count( $items ),
		);
	}

	/**
	 * Process a single chunk of normalized items from a staged job (timeout-safe).
	 *
	 * @return array<string, mixed>
	 */
	public static function process_chunk( int $batch_id, string $job_id, int $offset = 0 ): array {
		$job = self::load_job( $job_id );
		if ( ! $job || ! isset( $job['normalized_items'] ) || ! is_array( $job['normalized_items'] ) ) {
			return array(
				'ok'      => false,
				'message' => __( 'Import job data not found.', 'naqla-for-salla-zid' ),
			);
		}

		$items      = $job['normalized_items'];
		$total      = count( $items );
		$batch_size = (int) Settings::get( 'import.batch_size', 15 );
		$slice      = array_slice( $items, $offset, $batch_size );
		$platform   = (string) $job['platform'];
		$entity     = (string) $job['entity_type'];

		$created = 0;
		$updated = 0;
		$skipped = 0;
		$failed  = 0;

		foreach ( $slice as $item ) {
			try {
				if ( 'products' === $entity ) {
					$out = self::import_product( $item, $platform, $batch_id );
				} elseif ( 'orders' === $entity ) {
					$out = self::import_order( $item, $platform, $batch_id );
				} elseif ( 'customers' === $entity ) {
					$out = self::import_customer( $item, $platform, $batch_id );
				} elseif ( 'coupons' === $entity ) {
					$out = self::import_coupon( $item, $platform, $batch_id );
				} else {
					$out = array( 'status' => 'skipped', 'wc_id' => 0 );
				}

				if ( 'created' === $out['status'] ) {
					++$created;
				} elseif ( 'updated' === $out['status'] ) {
					++$updated;
				} elseif ( 'skipped' === $out['status'] ) {
					++$skipped;
				} else {
					++$failed;
				}
			} catch ( \Throwable $e ) {
				++$failed;
				Database::log( $e->getMessage(), 'error', $batch_id, $platform, $entity );
			}
		}

		$processed_now = count( $slice );
		$next_offset   = $offset + $processed_now;
		$has_more      = $next_offset < $total && $processed_now > 0;

		self::increment_batch_counters( $batch_id, $processed_now, $created, $updated, $skipped, $failed );

		if ( ! $has_more ) {
			self::finish_batch( $batch_id, 'completed' );
			// Clean up temporary staging file upon completion.
			$file = trailingslashit( self::get_jobs_dir() ) . preg_replace( '/[^a-zA-Z0-9_]/', '', $job_id ) . '.json';
			if ( file_exists( $file ) ) {
				wp_delete_file( $file );
			}
		}

		return array(
			'ok'          => true,
			'batch_id'    => $batch_id,
			'processed'   => $processed_now,
			'next_offset' => $has_more ? $next_offset : $total,
			'total'       => $total,
			'has_more'    => $has_more,
			'created'     => $created,
			'updated'     => $updated,
			'skipped'     => $skipped,
			'failed'      => $failed,
		);
	}

	/**
	 * Import a single normalized Salla or Zid product (Simple or Variable + SEO Meta + WebP Images + 301 Redirects).
	 *
	 * @param array<string, mixed> $item     Normalized product.
	 * @param string               $platform 'salla' | 'zid'.
	 * @param int                  $batch_id Batch ID.
	 * @return array{status: string, wc_id: int}
	 */
	public static function import_product( array $item, string $platform, int $batch_id = 0 ): array {
		$name = sanitize_text_field( (string) ( $item['name'] ?? '' ) );
		if ( '' === $name ) {
			return array( 'status' => 'skipped', 'wc_id' => 0 );
		}

		$remote_key  = (string) ( $item['remote_id'] ?? $item['sku'] ?? md5( $name ) );
		$sku         = sanitize_text_field( (string) ( $item['sku'] ?? '' ) );
		$existing_id = Database::find_mapped_wc_id( $platform, 'product', $remote_key );

		if ( 0 === $existing_id && '' !== $sku ) {
			$by_sku = wc_get_product_id_by_sku( $sku );
			if ( $by_sku > 0 ) {
				$existing_id = (int) $by_sku;
			}
		}

		if ( $existing_id > 0 && ! Settings::get( 'import.update_existing', true ) ) {
			return array( 'status' => 'skipped', 'wc_id' => $existing_id );
		}

		$has_variants = ! empty( $item['variants'] ) && is_array( $item['variants'] );

		if ( $existing_id > 0 ) {
			$product = wc_get_product( $existing_id );
			if ( ! $product ) {
				$product = $has_variants ? new \WC_Product_Variable() : new \WC_Product_Simple();
			}
			$status = 'updated';
		} else {
			$product = $has_variants ? new \WC_Product_Variable() : new \WC_Product_Simple();
			$status  = 'created';
		}

		$product->set_name( $name );
		if ( ! empty( $item['slug'] ) ) {
			$product->set_slug( sanitize_title( (string) $item['slug'] ) );
		}
		$product->set_description( wp_kses_post( (string) ( $item['description'] ?? '' ) ) );
		$product->set_short_description( wp_kses_post( (string) ( $item['short_description'] ?? '' ) ) );
		$product->set_status( (string) Settings::get( 'import.product_status', 'publish' ) );

		if ( '' !== $sku ) {
			try {
				$product->set_sku( $sku );
			} catch ( \WC_Data_Exception $e ) {
				Database::log( 'Duplicate SKU skipped: ' . $sku, 'warning', $batch_id, $platform, 'product' );
			}
		}

		if ( ! empty( $item['weight'] ) ) {
			$product->set_weight( (string) $item['weight'] );
		}

		if ( ! $has_variants ) {
			$reg  = (string) ( $item['regular_price'] ?? '0' );
			$sale = (string) ( $item['sale_price'] ?? '' );
			$product->set_regular_price( $reg );
			if ( '' !== $sale && (float) $sale > 0 && (float) $sale < (float) $reg ) {
				$product->set_sale_price( $sale );
			} else {
				$product->set_sale_price( '' );
			}

			if ( null !== ( $item['quantity'] ?? null ) ) {
				$qty = max( 0, (int) $item['quantity'] );
				$product->set_manage_stock( true );
				$product->set_stock_quantity( $qty );
				$product->set_stock_status( $qty > 0 ? 'instock' : 'outofstock' );
			} else {
				$product->set_manage_stock( false );
				$product->set_stock_status( 'instock' );
			}
		}

		// Hierarchical Categories (supports "ملابس > رجالي > تيشيرتات").
		if ( ! empty( $item['categories'] ) && is_array( $item['categories'] ) ) {
			$cat_ids = array();
			$sep     = (string) Settings::get( 'import.category_separator', '>' );
			foreach ( $item['categories'] as $cat_path ) {
				$term_id = self::ensure_category_hierarchy( (string) $cat_path, $sep, $platform, $batch_id );
				if ( $term_id > 0 ) {
					$cat_ids[] = $term_id;
				}
			}
			if ( ! empty( $cat_ids ) ) {
				$product->set_category_ids( array_values( array_unique( $cat_ids ) ) );
			}
		}

		// Variable Product Attributes.
		if ( $has_variants && ! empty( $item['attributes'] ) && is_array( $item['attributes'] ) ) {
			$wc_attrs = array();
			$pos      = 0;
			foreach ( $item['attributes'] as $attr_name => $vals ) {
				$attr = new \WC_Product_Attribute();
				$attr->set_name( sanitize_text_field( (string) $attr_name ) );
				$attr->set_options( array_values( array_unique( array_map( 'sanitize_text_field', (array) $vals ) ) ) );
				$attr->set_position( $pos++ );
				$attr->set_visible( true );
				$attr->set_variation( true );
				$wc_attrs[] = $attr;
			}
			$product->set_attributes( $wc_attrs );
		}

		$wc_id = (int) $product->save();
		if ( $wc_id <= 0 ) {
			return array( 'status' => 'failed', 'wc_id' => 0 );
		}

		// Local Image Sideloader + WebP.
		if ( Settings::get( 'import.download_images', true ) && ! empty( $item['images'] ) && is_array( $item['images'] ) ) {
			$img_ids = array();
			foreach ( $item['images'] as $img_url ) {
				$aid = MediaHandler::import_image( (string) $img_url, $wc_id, $name, $batch_id );
				if ( $aid > 0 ) {
					$img_ids[] = $aid;
				}
			}
			if ( ! empty( $img_ids ) ) {
				$product->set_image_id( $img_ids[0] );
				if ( count( $img_ids ) > 1 ) {
					$product->set_gallery_image_ids( array_slice( $img_ids, 1 ) );
				}
				$product->save();
			}
		}

		// Create Variations.
		if ( $has_variants && $product instanceof \WC_Product_Variable ) {
			foreach ( $item['variants'] as $idx => $v ) {
				$var = new \WC_Product_Variation();
				$var->set_parent_id( $wc_id );
				$var->set_status( 'publish' );
				$var->set_regular_price( (string) ( $v['regular_price'] ?? $item['regular_price'] ) );
				if ( ! empty( $v['sale_price'] ) && (float) $v['sale_price'] < (float) $var->get_regular_price() ) {
					$var->set_sale_price( (string) $v['sale_price'] );
				}
				if ( ! empty( $v['sku'] ) ) {
					try {
						$var->set_sku( sanitize_text_field( (string) $v['sku'] ) );
					} catch ( \WC_Data_Exception $e ) {
						// Ignore duplicate SKU on variation.
					}
				}
				if ( null !== ( $v['quantity'] ?? null ) ) {
					$var->set_manage_stock( true );
					$var->set_stock_quantity( max( 0, (int) $v['quantity'] ) );
					$var->set_stock_status( (int) $v['quantity'] > 0 ? 'instock' : 'outofstock' );
				}
				$v_attrs = array();
				foreach ( (array) ( $v['attributes'] ?? array() ) as $ak => $av ) {
					$v_attrs[ sanitize_title( (string) $ak ) ] = sanitize_text_field( (string) $av );
				}
				$var->set_attributes( $v_attrs );
				$vid = (int) $var->save();
				if ( $vid > 0 ) {
					Database::upsert_mapping( $platform, 'variation', $remote_key . '_v' . $idx, $vid, $batch_id );
				}
			}
			\WC_Product_Variable::sync( $wc_id );
		}

		// Import SEO Title & Description into Rank Math and Yoast SEO meta keys.
		if ( Settings::get( 'import.import_seo_meta', true ) ) {
			if ( ! empty( $item['seo_title'] ) ) {
				$st = sanitize_text_field( (string) $item['seo_title'] );
				update_post_meta( $wc_id, 'rank_math_title', $st );
				update_post_meta( $wc_id, '_yoast_wpseo_title', $st );
			}
			if ( ! empty( $item['seo_description'] ) ) {
				$sd = sanitize_textarea_field( (string) $item['seo_description'] );
				update_post_meta( $wc_id, 'rank_math_description', $sd );
				update_post_meta( $wc_id, '_yoast_wpseo_metadesc', $sd );
			}
		}

		update_post_meta( $wc_id, '_naqla_sz_platform', $platform );
		update_post_meta( $wc_id, '_naqla_sz_remote_id', $remote_key );
		update_post_meta( $wc_id, '_naqla_sz_batch_id', $batch_id );
		Database::upsert_mapping( $platform, 'product', $remote_key, $wc_id, $batch_id );

		// Auto-register 301 SEO Redirects (old URL, Salla /p{id}, or Zid /products/{slug}).
		if ( Settings::get( 'import.create_301_redirects', true ) ) {
			$permalink = get_permalink( $wc_id );
			if ( is_string( $permalink ) && '' !== $permalink ) {
				if ( ! empty( $item['old_url'] ) ) {
					RedirectManager::register( (string) $item['old_url'], $permalink, $platform, 'product', $wc_id, $batch_id );
				}
				if ( 'salla' === $platform && Settings::get( 'redirects.salla_id_redirects', true ) && is_numeric( $remote_key ) ) {
					RedirectManager::register( '/p' . $remote_key, $permalink, 'salla', 'product', $wc_id, $batch_id );
				}
				if ( 'zid' === $platform && ! empty( $item['slug'] ) ) {
					$prefix = (string) Settings::get( 'redirects.zid_product_prefix', '/products/' );
					RedirectManager::register( $prefix . ltrim( sanitize_title( (string) $item['slug'] ), '/' ), $permalink, 'zid', 'product', $wc_id, $batch_id );
				}
			}
		}

		Database::log( sprintf( '%s %s product "%s" (#%d)', ucfirst( $status ), strtoupper( $platform ), $name, $wc_id ), 'success', $batch_id, $platform, 'product' );

		return array( 'status' => $status, 'wc_id' => $wc_id );
	}

	/**
	 * Import a historical Salla or Zid Order into WooCommerce (100% HPOS-compatible).
	 *
	 * @param array<string, string> $row Mapped order fields.
	 * @return array{status: string, wc_id: int}
	 */
	public static function import_order( array $row, string $platform, int $batch_id = 0 ): array {
		$remote_id = trim( (string) ( $row['order_id'] ?? '' ) );
		if ( '' === $remote_id ) {
			$remote_id = md5( (string) wp_json_encode( $row ) );
		}

		$existing = Database::find_mapped_wc_id( $platform, 'order', $remote_id );
		if ( $existing > 0 ) {
			return array( 'status' => 'skipped', 'wc_id' => $existing );
		}

		$order = wc_create_order();
		if ( is_wp_error( $order ) || ! $order instanceof \WC_Order ) {
			return array( 'status' => 'failed', 'wc_id' => 0 );
		}

		$full_name = sanitize_text_field( (string) ( $row['customer_name'] ?? 'عميل ' . strtoupper( $platform ) ) );
		$parts     = preg_split( '/\s+/', trim( $full_name ), 2 );

		$billing = array(
			'first_name' => $parts[0] ?? $full_name,
			'last_name'  => $parts[1] ?? '',
			'email'      => sanitize_email( (string) ( $row['email'] ?? '' ) ),
			'phone'      => sanitize_text_field( (string) ( $row['phone'] ?? '' ) ),
			'city'       => sanitize_text_field( (string) ( $row['city'] ?? '' ) ),
			'address_1'  => sanitize_text_field( (string) ( $row['address'] ?? '' ) ),
			'country'    => (string) ( ! empty( $row['country'] ) ? strtoupper( substr( $row['country'], 0, 2 ) ) : Settings::get( 'general.default_country', 'SA' ) ),
		);
		$order->set_address( $billing, 'billing' );
		$order->set_address( $billing, 'shipping' );

		$total    = (float) PlatformMapper::clean_price( (string) ( $row['total'] ?? '0' ) );
		$shipping = (float) PlatformMapper::clean_price( (string) ( $row['shipping_cost'] ?? '0' ) );
		$sub      = max( 0.0, $total - $shipping );

		$line = new \WC_Order_Item_Product();
		$line->set_name( sanitize_text_field( ! empty( $row['items'] ) ? (string) $row['items'] : sprintf( '%s Order #%s', strtoupper( $platform ), $remote_id ) ) );
		$line->set_quantity( 1 );
		$line->set_subtotal( (string) $sub );
		$line->set_total( (string) $sub );
		$order->add_item( $line );

		if ( $shipping > 0 ) {
			$ship = new \WC_Order_Item_Shipping();
			$ship->set_method_title( __( 'Shipping', 'naqla-for-salla-zid' ) );
			$ship->set_total( (string) $shipping );
			$order->add_item( $ship );
		}

		$order->set_payment_method_title( sanitize_text_field( (string) ( $row['payment_method'] ?? strtoupper( $platform ) ) ) );
		$order->set_currency( (string) Settings::get( 'general.default_currency', get_woocommerce_currency() ) );

		if ( ! empty( $row['created_at'] ) ) {
			$ts = strtotime( (string) $row['created_at'] );
			if ( false !== $ts ) {
				$order->set_date_created( $ts );
			}
		}

		$order->calculate_totals( false );
		$order->set_status( PlatformMapper::map_order_status( (string) ( $row['status'] ?? '' ) ) );
		$order->update_meta_data( '_naqla_sz_platform', $platform );
		$order->update_meta_data( '_naqla_sz_order_id', $remote_id );
		$order->update_meta_data( '_naqla_sz_batch_id', $batch_id );
		$order->add_order_note( sprintf( 'Imported from %s (Order #%s) via Naqla.', strtoupper( $platform ), $remote_id ) );

		$wc_id = (int) $order->save();
		Database::upsert_mapping( $platform, 'order', $remote_id, $wc_id, $batch_id );

		return array( 'status' => 'created', 'wc_id' => $wc_id );
	}

	/**
	 * Import a Salla or Zid Customer into WordPress/WooCommerce customer role.
	 *
	 * @param array<string, string> $row Mapped customer fields.
	 * @return array{status: string, wc_id: int}
	 */
	public static function import_customer( array $row, string $platform, int $batch_id = 0 ): array {
		$email = sanitize_email( (string) ( $row['email'] ?? '' ) );
		$phone = sanitize_text_field( (string) ( $row['phone'] ?? '' ) );

		if ( '' === $email ) {
			return array( 'status' => 'skipped', 'wc_id' => 0 );
		}

		$existing = email_exists( $email );
		if ( $existing ) {
			return array( 'status' => 'skipped', 'wc_id' => (int) $existing );
		}

		$first = sanitize_text_field( (string) ( $row['first_name'] ?? '' ) );
		$last  = sanitize_text_field( (string) ( $row['last_name'] ?? '' ) );
		if ( '' === $last && str_contains( $first, ' ' ) ) {
			$parts = explode( ' ', $first, 2 );
			$first = $parts[0];
			$last  = $parts[1];
		}

		$username = sanitize_user( current( explode( '@', $email ) ), true );
		if ( username_exists( $username ) || '' === $username ) {
			$username .= '_' . wp_rand( 1000, 9999 );
		}

		$user_id = wc_create_new_customer( $email, $username, wp_generate_password( 16, true ) );
		if ( is_wp_error( $user_id ) ) {
			return array( 'status' => 'failed', 'wc_id' => 0 );
		}

		$uid = (int) $user_id;
		update_user_meta( $uid, 'first_name', $first );
		update_user_meta( $uid, 'last_name', $last );
		update_user_meta( $uid, 'billing_first_name', $first );
		update_user_meta( $uid, 'billing_last_name', $last );
		update_user_meta( $uid, 'billing_phone', $phone );
		update_user_meta( $uid, 'billing_city', sanitize_text_field( (string) ( $row['city'] ?? '' ) ) );
		update_user_meta( $uid, 'billing_country', (string) ( ! empty( $row['country'] ) ? strtoupper( substr( $row['country'], 0, 2 ) ) : Settings::get( 'general.default_country', 'SA' ) ) );
		update_user_meta( $uid, '_naqla_sz_batch_id', $batch_id );

		Database::upsert_mapping( $platform, 'customer', $email, $uid, $batch_id );
		return array( 'status' => 'created', 'wc_id' => $uid );
	}

	/**
	 * Import a Salla or Zid Discount Coupon into WooCommerce.
	 *
	 * @param array<string, string> $row Mapped coupon fields.
	 * @return array{status: string, wc_id: int}
	 */
	public static function import_coupon( array $row, string $platform, int $batch_id = 0 ): array {
		$code = wc_format_coupon_code( (string) ( $row['code'] ?? '' ) );
		if ( '' === $code ) {
			return array( 'status' => 'skipped', 'wc_id' => 0 );
		}

		$existing = wc_get_coupon_id_by_code( $code );
		if ( $existing > 0 ) {
			return array( 'status' => 'skipped', 'wc_id' => (int) $existing );
		}

		$coupon = new \WC_Coupon();
		$coupon->set_code( $code );

		$raw_type = mb_strtolower( (string) ( $row['type'] ?? '' ) );
		$is_pct   = str_contains( $raw_type, 'percent' ) || str_contains( $raw_type, 'نسبة' ) || str_contains( $raw_type, '%' );
		$coupon->set_discount_type( $is_pct ? 'percent' : 'fixed_cart' );
		$coupon->set_amount( (float) PlatformMapper::clean_price( (string) ( $row['amount'] ?? '0' ) ) );

		if ( ! empty( $row['min_spend'] ) ) {
			$coupon->set_minimum_amount( PlatformMapper::clean_price( (string) $row['min_spend'] ) );
		}
		if ( ! empty( $row['usage_limit'] ) && is_numeric( $row['usage_limit'] ) ) {
			$coupon->set_usage_limit( (int) $row['usage_limit'] );
		}
		if ( ! empty( $row['expiry_date'] ) ) {
			$ts = strtotime( (string) $row['expiry_date'] );
			if ( false !== $ts ) {
				$coupon->set_date_expires( $ts );
			}
		}

		$cid = (int) $coupon->save();
		if ( $cid > 0 ) {
			update_post_meta( $cid, '_naqla_sz_batch_id', $batch_id );
			Database::upsert_mapping( $platform, 'coupon', $code, $cid, $batch_id );
			return array( 'status' => 'created', 'wc_id' => $cid );
		}

		return array( 'status' => 'failed', 'wc_id' => 0 );
	}

	/**
	 * Safely roll back all WooCommerce products, variations, categories, orders, coupons, images & redirects in a batch.
	 *
	 * @return array<string, mixed>
	 */
	public static function rollback_batch( int $batch_id ): array {
		global $wpdb;

		if ( $batch_id <= 0 ) {
			return array( 'ok' => false );
		}

		$t_map = Database::table( 'entity_map' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare( 'SELECT entity_type, wc_id FROM %i WHERE batch_id = %d', $t_map, $batch_id ),
			ARRAY_A
		);

		$counts = array(
			'products'   => 0,
			'categories' => 0,
			'orders'     => 0,
			'coupons'    => 0,
			'images'     => 0,
			'redirects'  => 0,
		);

		if ( is_array( $rows ) ) {
			foreach ( $rows as $r ) {
				$t  = (string) $r['entity_type'];
				$id = (int) $r['wc_id'];
				if ( 'variation' === $t || 'product' === $t ) {
					$obj = function_exists( 'wc_get_product' ) ? wc_get_product( $id ) : null;
					if ( $obj ) {
						$obj->delete( true );
						if ( 'product' === $t ) {
							++$counts['products'];
						}
					}
				} elseif ( 'order' === $t ) {
					$ord = function_exists( 'wc_get_order' ) ? wc_get_order( $id ) : null;
					if ( $ord ) {
						$ord->delete( true );
						++$counts['orders'];
					}
				} elseif ( 'coupon' === $t ) {
					if ( 'shop_coupon' === get_post_type( $id ) ) {
						wp_delete_post( $id, true );
						++$counts['coupons'];
					}
				} elseif ( 'category' === $t ) {
					if ( term_exists( $id, 'product_cat' ) ) {
						wp_delete_term( $id, 'product_cat' );
						++$counts['categories'];
					}
				}
			}
		}

		// Delete sideloaded images from this batch.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$att_ids = $wpdb->get_col(
			$wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s", '_naqla_sz_batch_id', (string) $batch_id )
		);
		if ( is_array( $att_ids ) ) {
			foreach ( $att_ids as $aid ) {
				if ( 'attachment' === get_post_type( (int) $aid ) ) {
					wp_delete_attachment( (int) $aid, true );
					++$counts['images'];
				}
			}
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$counts['redirects'] = (int) $wpdb->delete( Database::table( 'redirects' ), array( 'batch_id' => $batch_id ), array( '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( $t_map, array( 'batch_id' => $batch_id ), array( '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			Database::table( 'batches' ),
			array( 'status' => 'rolled_back', 'finished_at' => current_time( 'mysql', true ) ),
			array( 'id' => $batch_id ),
			array( '%s', '%s' ),
			array( '%d' )
		);

		Database::log( sprintf( 'Rolled back batch #%d cleanly.', $batch_id ), 'warning', $batch_id );

		return array_merge( array( 'ok' => true ), $counts );
	}

	/**
	 * Stream a ready-to-test Salla or Zid sample UTF-8 CSV template.
	 */
	public static function stream_sample_csv( string $platform = 'salla' ): void {
		$platform = 'zid' === $platform ? 'zid' : 'salla';

		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="naqla-sample-' . $platform . '-products.csv"' );
		echo "\xEF\xBB\xBF";

		$out = fopen( 'php://output', 'w' );
		if ( ! $out ) {
			return;
		}

		if ( 'salla' === $platform ) {
			fputcsv( $out, array( 'رقم المنتج', 'اسم المنتج', 'سعر المنتج', 'سعر التخفيض', 'الكمية', 'رمز المنتج SKU', 'التصنيف', 'الوصف', 'خيارات المنتج', 'صورة المنتج', 'العنوان التعريفي', 'الوصف التعريفي', 'رابط المنتج' ) );
			fputcsv( $out, array( '105421', 'عباية لينن فاخرة تطريز يدوي', '390', '320', '25', 'ABY-101', 'عبايات > عبايات يومية', 'عباية فاخرة من قماش اللينن الطبيعي مع طرحة مطابقة.', 'المقاس: 52, 54, 56 | اللون: أسود, كحلي', '', 'عباية لينن فاخرة | متجري', 'أفضل عباية لينن يومية بتصميم سعودي أنيق', 'https://mystore.com/p105421' ) );
			fputcsv( $out, array( '105422', 'عطر عود ملكي 100 مل', '280', '', '40', 'PRF-202', 'عطور > عطور شرقية', 'مزيج فاخر من دهن العود الكمبودي والعنبر.', '', '', 'عطر عود ملكي أصلي', 'تسوق عطر عود ملكي بثبات يدوم 24 ساعة', 'https://mystore.com/p105422' ) );
		} else {
			fputcsv( $out, array( 'sku', 'parent_sku', 'product_name', 'price', 'sale_price', 'quantity', 'categories', 'description', 'option1_name', 'option1_value', 'option2_name', 'option2_value', 'images', 'seo_title', 'slug' ) );
			fputcsv( $out, array( 'THB-500', '', 'ثوب سعودي صيفي قماش ياباني', '240', '199', '30', 'ثياب رجالية > صيفي', 'ثوب سعودي فاخر بخياطة متقنة وقماش ياباني بارد.', 'المقاس', '56', 'اللون', 'أبيض', '', 'ثوب سعودي قماش ياباني', 'saudi-summer-thobe' ) );
			fputcsv( $out, array( 'THB-500-58', 'THB-500', '', '240', '199', '18', '', '', 'المقاس', '58', 'اللون', 'سكري', '', '', '' ) );
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		fclose( $out );
	}

	/**
	 * Ensure nested WooCommerce product category hierarchy exists (e.g. "عبايات > يومية").
	 */
	private static function ensure_category_hierarchy( string $cat_path, string $separator, string $platform, int $batch_id ): int {
		$parts = array_values( array_filter( array_map( 'trim', explode( $separator, $cat_path ) ) ) );
		if ( empty( $parts ) ) {
			return 0;
		}

		$parent_id = 0;
		foreach ( $parts as $name ) {
			$existing = get_terms(
				array(
					'taxonomy'   => 'product_cat',
					'name'       => $name,
					'parent'     => $parent_id,
					'hide_empty' => false,
					'fields'     => 'ids',
					'number'     => 1,
				)
			);

			if ( is_array( $existing ) && ! empty( $existing[0] ) ) {
				$parent_id = (int) $existing[0];
			} else {
				$ins = wp_insert_term( $name, 'product_cat', array( 'parent' => $parent_id ) );
				if ( is_wp_error( $ins ) ) {
					return $parent_id;
				}
				$parent_id = (int) $ins['term_id'];
				Database::upsert_mapping( $platform, 'category', md5( $parent_id . '_' . $name ), $parent_id, $batch_id );
			}
		}

		return $parent_id;
	}

	/**
	 * Keep only mapping overrides for known fields that point to a real column of the staged file.
	 *
	 * @param array<string, string> $custom  Sanitized user overrides.
	 * @param array<string, string> $known   Auto-detected mapping (defines the allowed fields).
	 * @param array<int, string>    $headers Column headers of the staged file.
	 * @return array<string, string>
	 */
	private static function validate_custom_mapping( array $custom, array $known, array $headers ): array {
		// Index original headers by their sanitized form, since overrides arrive sanitized.
		$by_clean = array();
		foreach ( $headers as $header ) {
			$by_clean[ sanitize_text_field( (string) $header ) ] = (string) $header;
		}

		$valid = array();
		foreach ( $custom as $field => $column ) {
			if ( ! array_key_exists( $field, $known ) ) {
				continue;
			}
			if ( '' === $column ) {
				$valid[ $field ] = '';
			} elseif ( isset( $by_clean[ $column ] ) ) {
				$valid[ $field ] = $by_clean[ $column ];
			}
		}
		return $valid;
	}

	/**
	 * Apply column mapping to non-product rows (orders, customers, coupons).
	 *
	 * @param array<int, array<string, string>> $rows    Raw rows.
	 * @param array<string, string>             $mapping Column map.
	 * @return array<int, array<string, string>>
	 */
	private static function apply_mapping_to_rows( array $rows, array $mapping ): array {
		$out = array();
		foreach ( $rows as $r ) {
			$item = array();
			foreach ( $mapping as $field => $col ) {
				$item[ $field ] = ( '' !== $col && isset( $r[ $col ] ) ) ? trim( (string) $r[ $col ] ) : '';
			}
			$out[] = $item;
		}
		return $out;
	}

	private static function increment_batch_counters( int $batch_id, int $processed, int $created, int $updated, int $skipped, int $failed ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET processed_items = processed_items + %d, created_count = created_count + %d, updated_count = updated_count + %d, skipped_count = skipped_count + %d, failed_count = failed_count + %d WHERE id = %d',
				Database::table( 'batches' ),
				$processed,
				$created,
				$updated,
				$skipped,
				$failed,
				$batch_id
			)
		);
	}

	public static function finish_batch( int $batch_id, string $status = 'completed' ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			Database::table( 'batches' ),
			array(
				'status'      => sanitize_key( $status ),
				'finished_at' => current_time( 'mysql', true ),
			),
			array( 'id' => $batch_id ),
			array( '%s', '%s' ),
			array( '%d' )
		);
	}
}
