<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Migrates WooCommerce products (simple + variable) into FluentCart's
 * `fluent-products` CPT + fct_product_details + fct_product_variations.
 *
 * Note (out of scope, same as FluentCart's own EDD migrator): product
 * categories/tags and downloadable file attachments are not copied —
 * re-link files under Downloadable Asset(s) after migration.
 */
class PXWFCM_Product_Migrator extends PXWFCM_Migrator_Base {

	public function key() {
		return 'product';
	}

	public function total() {
		return (int) wp_count_posts( 'product' )->publish
			+ (int) wp_count_posts( 'product' )->draft
			+ (int) wp_count_posts( 'product' )->private;
	}

	public function process_batch( $offset, $batch_size ) {
		$result = array( 'processed' => 0, 'skipped' => 0, 'errors' => 0 );

		$ids = get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => array( 'publish', 'draft', 'private' ),
				'posts_per_page' => $batch_size,
				'offset'         => $offset,
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'fields'         => 'ids',
			)
		);

		foreach ( $ids as $wc_id ) {
			try {
				if ( PXWFCM_Helper::get_mapped_id( 'product', $wc_id ) ) {
					$result['skipped']++;
					continue;
				}
				$product = wc_get_product( $wc_id );
				if ( ! $product ) {
					$result['skipped']++;
					continue;
				}
				if ( $product->is_type( 'variable' ) ) {
					$fc_post_id = $this->migrate_variable_product( $product );
				} elseif ( $product->is_type( 'external' ) ) {
					$fc_post_id = $this->migrate_external_product( $product );
				} else {
					$fc_post_id = $this->migrate_simple_product( $product );
				}

				PXWFCM_Helper::set_mapped_id( 'product', $wc_id, $fc_post_id );
				PXWFCM_Writer::update_post_meta( $wc_id, '_fcart_migrated_id', $fc_post_id );
				PXWFCM_Writer::update_post_meta( $fc_post_id, '_wc_migrated_from', $wc_id );

				if ( PXWFCM_Writer::is_dry_run() ) {
					$this->log( '[DRY RUN] Would migrate product #' . $wc_id . ' "' . $product->get_name() . '" (' . $product->get_type() . ')' );
				}

				$result['processed']++;
			} catch ( Exception $e ) {
				$result['errors']++;
				$this->log( 'Product #' . $wc_id . ': ' . $e->getMessage(), 'error' );
			}
		}

		return $result;
	}

	/**
	 * FluentCart only enforces "out of stock" purchasability when
	 * manage_stock=1, and only carries over a quantity when manage_stock=1
	 * — the external-product migrator already relies on the first half
	 * (forces manage_stock=1 to keep those items un-checkout-able).
	 *
	 * Deliberately NOT using WC_Product::managing_stock() here: it's
	 * gated by the store-wide "Manage stock" option (woocommerce_manage_stock)
	 * and returns false for every product, regardless of that product's
	 * own setting or quantity, whenever that global option is off. Many
	 * stores leave it off while individual products/variations still
	 * carry a real quantity — trusting managing_stock() discarded that
	 * quantity entirely and migrated the item as unlimited stock.
	 *
	 * Instead: if WooCommerce has an actual quantity on record, trust it.
	 * If not, only force manage_stock on when the item is out of stock,
	 * so the status still sticks in FluentCart even with no quantity data.
	 */
	protected function resolve_manage_stock( $stock_qty, $stock_status ) {
		if ( null !== $stock_qty ) {
			return 1;
		}
		return ( 'out-of-stock' === $stock_status ) ? 1 : 0;
	}

	protected function create_post( $product ) {
		$status_map = array(
			'publish' => 'publish',
			'draft'   => 'draft',
			'private' => 'private',
			'pending' => 'draft',
		);
		$status = isset( $status_map[ $product->get_status() ] ) ? $status_map[ $product->get_status() ] : 'draft';

		$fc_post_id = PXWFCM_Writer::insert_post(
			array(
				'post_type'    => 'fluent-products',
				'post_title'   => $product->get_name(),
				'post_content' => $product->get_description(),
				'post_excerpt' => $product->get_short_description(),
				'post_name'    => $product->get_slug() . '-fc',
				'post_status'  => $status,
				'post_author'  => get_current_user_id() ?: 1,
				'post_date'    => $product->get_date_created() ? $product->get_date_created()->date( 'Y-m-d H:i:s' ) : current_time( 'mysql' ),
			)
		);

		if ( ! $fc_post_id ) {
			throw new Exception( esc_html( 'Failed to create the FluentCart product post.' ) );
		}

		$thumb_id = $product->get_image_id();
		if ( $thumb_id && ! PXWFCM_Writer::is_dry_run() ) {
			set_post_thumbnail( $fc_post_id, $thumb_id );
		}

		return $fc_post_id;
	}

	protected function migrate_simple_product( $product ) {

		$fc_post_id  = $this->create_post( $product );
		$fulfillment = PXWFCM_Helper::fulfillment_type_for_product( $product );
		$price       = (float) ( $product->get_price() ?: $product->get_regular_price() );
		$reg_price   = (float) $product->get_regular_price();
		$stock_qty   = $product->get_stock_quantity();
		$stock_status = $product->is_in_stock() ? 'in-stock' : 'out-of-stock';
		$manage      = $this->resolve_manage_stock( $stock_qty, $stock_status );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- FluentCart's own table, name built from PXWFCM_Helper::table() (not user input).
		PXWFCM_Writer::db_insert(
			PXWFCM_Helper::table( 'product_details' ),
			array(
				'post_id'          => $fc_post_id,
				'fulfillment_type' => $fulfillment,
				'min_price'        => PXWFCM_Helper::to_cents( $price ),
				'max_price'        => PXWFCM_Helper::to_cents( $price ),
				'manage_stock'     => $manage,
				'stock_availability' => $stock_status,
				'variation_type'   => 'simple',
				'created_at'       => current_time( 'mysql' ),
				'updated_at'       => current_time( 'mysql' ),
			)
		);

		$variation_id = $this->insert_variation(
			$fc_post_id,
			array(
				'variation_title'      => $product->get_name(),
				'variation_identifier' => $product->get_sku(),
				'manage_stock'         => $manage,
				'payment_type'         => 'onetime',
				'stock_status'         => $stock_status,
				'total_stock'          => $manage ? (int) $stock_qty : 0,
				'available'            => $manage ? (int) $stock_qty : 0,
				'fulfillment_type'     => $fulfillment,
				'item_price'           => PXWFCM_Helper::to_cents( $price ),
				'compare_price'        => ( $reg_price && $reg_price > $price ) ? PXWFCM_Helper::to_cents( $reg_price ) : 0,
				'downloadable'         => $product->is_downloadable() ? 'true' : 'false',
			)
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- FluentCart's own table, name built from PXWFCM_Helper::table() (not user input).
		PXWFCM_Writer::db_update(
			PXWFCM_Helper::table( 'product_details' ),
			array( 'default_variation_id' => $variation_id ),
			array( 'post_id' => $fc_post_id )
		);

		PXWFCM_Helper::set_mapped_id( 'product_variation', $product->get_id(), $variation_id );

		return $fc_post_id;
	}

	/**
	 * WooCommerce External/Affiliate products have no cart flow — they
	 * just link out. FluentCart has no equivalent product type, so this
	 * migrates the catalog data (title, description, image, whatever
	 * price is set) but marks the variation inactive/out-of-stock so it
	 * can't accidentally be checked out, and stashes the external URL +
	 * button text as product meta for a template/widget to read later.
	 */
	protected function migrate_external_product( $product ) {

		$fc_post_id = $this->create_post( $product );
		$price      = (float) ( $product->get_price() ?: $product->get_regular_price() ?: 0 );
		$url        = $product->get_product_url();
		$button     = $product->get_button_text();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- FluentCart's own table, name built from PXWFCM_Helper::table() (not user input).
		PXWFCM_Writer::db_insert(
			PXWFCM_Helper::table( 'product_details' ),
			array(
				'post_id'            => $fc_post_id,
				'fulfillment_type'   => PXWFCM_Helper::fulfillment_type_for_product( $product ),
				'min_price'          => PXWFCM_Helper::to_cents( $price ),
				'max_price'          => PXWFCM_Helper::to_cents( $price ),
				'manage_stock'       => 1,
				'stock_availability' => 'out-of-stock',
				'variation_type'     => 'simple',
				'created_at'         => current_time( 'mysql' ),
				'updated_at'         => current_time( 'mysql' ),
			)
		);

		$variation_id = $this->insert_variation(
			$fc_post_id,
			array(
				'variation_title'      => $product->get_name(),
				'variation_identifier' => $product->get_sku(),
				'manage_stock'         => 1,
				'payment_type'         => 'onetime',
				'stock_status'         => 'out-of-stock', // not directly purchasable — this is a catalog/link-out entry
				'item_status'          => 'inactive',
				'total_stock'          => 0,
				'available'            => 0,
				'fulfillment_type'     => PXWFCM_Helper::fulfillment_type_for_product( $product ),
				'item_price'           => PXWFCM_Helper::to_cents( $price ),
				'downloadable'         => 'false',
			)
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- FluentCart's own table, name built from PXWFCM_Helper::table() (not user input).
		PXWFCM_Writer::db_update(
			PXWFCM_Helper::table( 'product_details' ),
			array( 'default_variation_id' => $variation_id ),
			array( 'post_id' => $fc_post_id )
		);

		$meta_table = PXWFCM_Helper::table( 'product_meta' );
		$meta_rows  = array(
			'is_external_product'       => 'yes',
			'external_product_url'      => $url,
			'external_product_button'   => $button ?: __( 'Buy Now', 'pxelcode-migration-toolkit-for-fluentcart' ),
		);
		foreach ( $meta_rows as $key => $value ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- FluentCart's own custom meta table (not wp_postmeta), name built from PXWFCM_Helper::table() (not user input).
			PXWFCM_Writer::db_insert(
				$meta_table,
				array(
					'object_id'   => $fc_post_id,
					'object_type' => 'product',
					'meta_key'    => $key,
					'meta_value'  => $value,
					'created_at'  => current_time( 'mysql' ),
					'updated_at'  => current_time( 'mysql' ),
				)
			);
		}

		PXWFCM_Helper::set_mapped_id( 'product_variation', $product->get_id(), $variation_id );
		$this->log( 'External product "' . $product->get_name() . '" migrated as catalog-only (inactive, links to ' . $url . '). Needs a template/widget to render the outbound button.' );

		return $fc_post_id;
	}

	protected function migrate_variable_product( $product ) {

		$fc_post_id  = $this->create_post( $product );
		// Deliberately not using get_available_variations() — WooCommerce
		// filters that by visibility, which silently drops out-of-stock
		// variations whenever the store hides out-of-stock items from the
		// catalog. Fetch every child variation regardless of visibility so
		// out-of-stock variations still migrate with their real price and
		// stock status instead of falling through to the no-variations
		// fallback below.
		$variations = array();
		foreach ( $product->get_children() as $variation_id ) {
			$variation_obj = wc_get_product( $variation_id );
			if ( $variation_obj && $variation_obj->is_type( 'variation' ) ) {
				$variations[] = $variation_obj;
			}
		}

		$min_price = null;
		$max_price = null;
		$default_variation_id = 0;
		// FluentCart's canPurchase() only enforces the per-variation stock
		// check when BOTH fct_product_details.manage_stock and the
		// variation's own manage_stock are truthy. Track whether any
		// variation ends up managed so the parent row matches — otherwise
		// a correctly-managed variation is still ignored and the product
		// behaves as unlimited stock.
		$any_variation_managed = false;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- FluentCart's own table, name built from PXWFCM_Helper::table() (not user input).
		PXWFCM_Writer::db_insert(
			PXWFCM_Helper::table( 'product_details' ),
			array(
				'post_id'            => $fc_post_id,
				'fulfillment_type'   => 'physical', // placeholder, corrected below once variations are known
				'min_price'          => 0,
				'max_price'          => 0,
				'manage_stock'       => $product->managing_stock() ? 1 : 0,
				'stock_availability' => $product->is_in_stock() ? 'in-stock' : 'out-of-stock',
				'variation_type'     => 'simple_variations',
				'created_at'         => current_time( 'mysql' ),
				'updated_at'         => current_time( 'mysql' ),
			)
		);

		$seen_fulfillment_types = array();

		foreach ( $variations as $index => $variation ) {
			/** @var WC_Product_Variation $variation */
			$price     = (float) ( $variation->get_price() ?: $variation->get_regular_price() );
			$reg_price = (float) $variation->get_regular_price();
			$manage_stock_qty = $variation->get_stock_quantity();
			$stock_status = $variation->is_in_stock() ? 'in-stock' : 'out-of-stock';
			$manage    = $this->resolve_manage_stock( $manage_stock_qty, $stock_status );
			if ( $manage ) {
				$any_variation_managed = true;
			}
			// Virtual/Downloadable are set per-variation in WooCommerce, so fulfillment type
			// must be derived from the variation itself, not the parent product.
			$fulfillment = PXWFCM_Helper::fulfillment_type_for_product( $variation );
			$seen_fulfillment_types[ $fulfillment ] = true;

			$attr_title = wc_get_formatted_variation( $variation, true, false );
			$title      = $attr_title ? $attr_title : $product->get_name() . ' #' . ( $index + 1 );

			$variation_id = $this->insert_variation(
				$fc_post_id,
				array(
					'variation_title'      => $title,
					'variation_identifier' => $variation->get_sku(),
					'serial_index'         => $index,
					'manage_stock'         => $manage,
					'payment_type'         => 'onetime',
					'stock_status'         => $stock_status,
					'total_stock'          => $manage ? (int) $manage_stock_qty : 0,
					'available'            => $manage ? (int) $manage_stock_qty : 0,
					'fulfillment_type'     => $fulfillment,
					'item_price'           => PXWFCM_Helper::to_cents( $price ),
					'compare_price'        => ( $reg_price && $reg_price > $price ) ? PXWFCM_Helper::to_cents( $reg_price ) : 0,
					'downloadable'         => $variation->is_downloadable() ? 'true' : 'false',
				)
			);

			PXWFCM_Helper::set_mapped_id( 'product_variation', $variation->get_id(), $variation_id );

			if ( null === $min_price || $price < $min_price ) {
				$min_price = $price;
			}
			if ( null === $max_price || $price > $max_price ) {
				$max_price = $price;
			}
			if ( ! $default_variation_id ) {
				$default_variation_id = $variation_id;
			}
		}

		// Variable product with no variations at all (not even hidden/out-of-stock ones) — fall back to a single default variation.
		if ( ! $default_variation_id ) {
			$price       = (float) ( $product->get_price() ?: $product->get_regular_price() ?: 0 );
			$fulfillment = PXWFCM_Helper::fulfillment_type_for_product( $product );
			$seen_fulfillment_types[ $fulfillment ] = true;
			$default_variation_id = $this->insert_variation(
				$fc_post_id,
				array(
					'variation_title' => $product->get_name(),
					'payment_type'    => 'onetime',
					'manage_stock'    => 1, // force so 'out-of-stock' actually sticks in FluentCart — see resolve_manage_stock().
					'stock_status'    => 'out-of-stock',
					'total_stock'     => 0,
					'available'       => 0,
					'fulfillment_type' => $fulfillment,
					'item_price'      => PXWFCM_Helper::to_cents( $price ),
				)
			);
			$min_price = $max_price = $price;
			$any_variation_managed = true;
		}

		$product_fulfillment = ( count( $seen_fulfillment_types ) > 1 )
			? 'mixed'
			: ( $seen_fulfillment_types ? array_key_first( $seen_fulfillment_types ) : 'physical' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- FluentCart's own table, name built from PXWFCM_Helper::table() (not user input).
		PXWFCM_Writer::db_update(
			PXWFCM_Helper::table( 'product_details' ),
			array(
				'min_price'            => PXWFCM_Helper::to_cents( $min_price ),
				'max_price'            => PXWFCM_Helper::to_cents( $max_price ),
				'default_variation_id' => $default_variation_id,
				'fulfillment_type'     => $product_fulfillment,
				'manage_stock'         => $any_variation_managed ? 1 : 0,
			),
			array( 'post_id' => $fc_post_id )
		);

		return $fc_post_id;
	}

	protected function insert_variation( $post_id, $args ) {
		$defaults = array(
			'post_id'              => $post_id,
			'serial_index'         => 0,
			'sold_individually'    => 0,
			'variation_title'      => '',
			'variation_identifier' => '',
			'manage_stock'         => 0,
			'payment_type'         => 'onetime',
			'stock_status'         => 'out-of-stock',
			'backorders'           => 0,
			'total_stock'          => 0,
			'on_hold'              => 0,
			'committed'            => 0,
			'available'            => 0,
			'fulfillment_type'     => 'physical',
			'item_status'          => 'active',
			'manage_cost'          => 'false',
			'item_price'           => 0,
			'item_cost'            => 0,
			'compare_price'        => 0,
			'downloadable'         => 'false',
			'created_at'           => current_time( 'mysql' ),
			'updated_at'           => current_time( 'mysql' ),
		);
		$row = wp_parse_args( $args, $defaults );
		$row['post_id'] = $post_id;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- FluentCart's own table, name built from PXWFCM_Helper::table() (not user input).
		return PXWFCM_Writer::db_insert( PXWFCM_Helper::table( 'product_variations' ), $row );
	}

	/**
	 * Maintenance action: re-derives fulfillment_type for products that
	 * were already migrated, without creating or deleting anything.
	 * Iterates the product_variation id-map (source_id is the original
	 * WooCommerce product ID for a simple product, or the WooCommerce
	 * variation ID for a variable one — either way wc_get_product()
	 * on it returns the right object to re-evaluate).
	 */
	public function total_variations_mapped() {
		return PXWFCM_Helper::count_mapped( 'product_variation' );
	}

	public function fix_fulfillment_batch( $offset, $batch_size ) {
		global $wpdb;
		$map_table = $wpdb->prefix . 'pxwfcm_id_map';
		$var_table = PXWFCM_Helper::table( 'product_variations' );
		$result    = array( 'processed' => 0, 'skipped' => 0, 'errors' => 0 );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $map_table is $wpdb->prefix + a fixed suffix (not user input); identifiers can't be passed through %s placeholders; batch scan, not worth caching.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT source_id, target_id FROM {$map_table} WHERE entity = %s ORDER BY id ASC LIMIT %d OFFSET %d",
				'product_variation',
				$batch_size,
				$offset
			)
		);

		$touched_posts = array();

		foreach ( $rows as $row ) {
			try {
				$wc_obj = wc_get_product( $row->source_id );
				if ( ! $wc_obj ) {
					$result['skipped']++;
					continue;
				}
				$type = PXWFCM_Helper::fulfillment_type_for_product( $wc_obj );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- FluentCart's own table, name built from PXWFCM_Helper::table() (not user input).
				$wpdb->update( $var_table, array( 'fulfillment_type' => $type ), array( 'id' => $row->target_id ) );

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- FluentCart's own table, name built from PXWFCM_Helper::table() (not user input).
				$post_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM {$var_table} WHERE id = %d", $row->target_id ) );
				if ( $post_id ) {
					$touched_posts[ $post_id ] = true;
				}
				$result['processed']++;
			} catch ( Exception $e ) {
				$result['errors']++;
				$this->log( 'Fix fulfillment for source #' . $row->source_id . ': ' . $e->getMessage(), 'error' );
			}
		}

		// Roll the product-level fulfillment_type up from whatever its variations now say.
		foreach ( array_keys( $touched_posts ) as $post_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- FluentCart's own table, name built from PXWFCM_Helper::table() (not user input).
			$types  = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT fulfillment_type FROM {$var_table} WHERE post_id = %d", $post_id ) );
			$rolled = ( count( $types ) > 1 ) ? 'mixed' : ( isset( $types[0] ) ? $types[0] : 'physical' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- FluentCart's own table, name built from PXWFCM_Helper::table() (not user input).
			$wpdb->update( PXWFCM_Helper::table( 'product_details' ), array( 'fulfillment_type' => $rolled ), array( 'post_id' => $post_id ) );
		}

		return $result;
	}

	/**
	 * Maintenance action: corrects products that were already migrated
	 * before external/affiliate handling existed. For each already-mapped
	 * product whose WooCommerce source is type 'external', marks its
	 * variation inactive/out-of-stock and adds the external URL + button
	 * meta — without touching anything that migrated correctly already.
	 */
	public function total_products_mapped() {
		return PXWFCM_Helper::count_mapped( 'product' );
	}

	public function fix_external_batch( $offset, $batch_size ) {
		global $wpdb;
		$map_table  = $wpdb->prefix . 'pxwfcm_id_map';
		$details_tb = PXWFCM_Helper::table( 'product_details' );
		$var_table  = PXWFCM_Helper::table( 'product_variations' );
		$meta_table = PXWFCM_Helper::table( 'product_meta' );
		$result     = array( 'processed' => 0, 'skipped' => 0, 'errors' => 0 );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $map_table is $wpdb->prefix + a fixed suffix (not user input); identifiers can't be passed through %s placeholders; batch scan, not worth caching.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT source_id, target_id FROM {$map_table} WHERE entity = %s ORDER BY id ASC LIMIT %d OFFSET %d",
				'product',
				$batch_size,
				$offset
			)
		);

		foreach ( $rows as $row ) {
			try {
				$product = wc_get_product( $row->source_id );
				if ( ! $product || ! $product->is_type( 'external' ) ) {
					$result['skipped']++;
					continue;
				}

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- FluentCart's own custom meta table (not wp_postmeta), name built from PXWFCM_Helper::table() (not user input).
				$already = (int) $wpdb->get_var(
					$wpdb->prepare(
						"SELECT COUNT(*) FROM {$meta_table} WHERE object_id = %d AND object_type = 'product' AND meta_key = 'is_external_product'",
						$row->target_id
					)
				);

				$price  = (float) ( $product->get_price() ?: $product->get_regular_price() ?: 0 );
				$url    = $product->get_product_url();
				$button = $product->get_button_text();

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- FluentCart's own table, name built from PXWFCM_Helper::table() (not user input).
				$wpdb->update(
					$details_tb,
					array(
						'stock_availability' => 'out-of-stock',
						'manage_stock'       => 1,
						'min_price'          => PXWFCM_Helper::to_cents( $price ),
						'max_price'          => PXWFCM_Helper::to_cents( $price ),
						'fulfillment_type'   => 'digital',
					),
					array( 'post_id' => $row->target_id )
				);

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- FluentCart's own table, name built from PXWFCM_Helper::table() (not user input).
				$variation_id = (int) $wpdb->get_var(
					$wpdb->prepare( "SELECT default_variation_id FROM {$details_tb} WHERE post_id = %d", $row->target_id )
				);
				if ( $variation_id ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- FluentCart's own table, name built from PXWFCM_Helper::table() (not user input).
					$wpdb->update(
						$var_table,
						array(
							'item_status'      => 'inactive',
							'stock_status'     => 'out-of-stock',
							'manage_stock'     => 1,
							'total_stock'      => 0,
							'available'        => 0,
							'item_price'       => PXWFCM_Helper::to_cents( $price ),
							'fulfillment_type' => 'digital',
						),
						array( 'id' => $variation_id )
					);
				}

				// Meta rows are only inserted once — re-running this shouldn't duplicate them.
				if ( ! $already ) {
					$meta_rows = array(
						'is_external_product'     => 'yes',
						'external_product_url'    => $url,
						'external_product_button' => $button ?: __( 'Buy Now', 'pxelcode-migration-toolkit-for-fluentcart' ),
					);
					foreach ( $meta_rows as $key => $value ) {
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- FluentCart's own custom meta table (not wp_postmeta), name built from PXWFCM_Helper::table() (not user input).
						$wpdb->insert(
							$meta_table,
							array(
								'object_id'   => $row->target_id,
								'object_type' => 'product',
								'meta_key'    => $key,
								'meta_value'  => $value,
								'created_at'  => current_time( 'mysql' ),
								'updated_at'  => current_time( 'mysql' ),
							)
						);
					}
				}

				$result['processed']++;
			} catch ( Exception $e ) {
				$result['errors']++;
				$this->log( 'Fix external for product source #' . $row->source_id . ': ' . $e->getMessage(), 'error' );
			}
		}

		return $result;
	}

	/**
	 * Maintenance action: repairs products/variations already migrated
	 * before the manage_stock fix above — re-derives stock_status,
	 * manage_stock, total_stock, available, and item_price from the live
	 * WooCommerce source, so out-of-stock items that came across as
	 * unlimited stock (manage_stock=0, no quantity tracked in
	 * WooCommerce) or $0 price (variable-product "no variations"
	 * fallback) get corrected in place.
	 */
	public function fix_stock_batch( $offset, $batch_size ) {
		global $wpdb;
		$map_table  = $wpdb->prefix . 'pxwfcm_id_map';
		$var_table  = PXWFCM_Helper::table( 'product_variations' );
		$details_tb = PXWFCM_Helper::table( 'product_details' );
		$result     = array( 'processed' => 0, 'skipped' => 0, 'errors' => 0 );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $map_table is $wpdb->prefix + a fixed suffix (not user input); identifiers can't be passed through %s placeholders; batch scan, not worth caching.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT source_id, target_id FROM {$map_table} WHERE entity = %s ORDER BY id ASC LIMIT %d OFFSET %d",
				'product_variation',
				$batch_size,
				$offset
			)
		);

		$touched_posts = array();

		foreach ( $rows as $row ) {
			try {
				$wc_obj = wc_get_product( $row->source_id );
				if ( ! $wc_obj ) {
					$result['skipped']++;
					continue;
				}

				// Skip external/affiliate variations — those are deliberately
				// forced inactive/out-of-stock by the external-product fixer,
				// not by real WooCommerce stock data.
				if ( $wc_obj->is_type( 'external' ) ) {
					$result['skipped']++;
					continue;
				}

				$stock_qty    = $wc_obj->get_stock_quantity();
				$stock_status = $wc_obj->is_in_stock() ? 'in-stock' : 'out-of-stock';
				$manage       = $this->resolve_manage_stock( $stock_qty, $stock_status );
				$price        = (float) ( $wc_obj->get_price() ?: $wc_obj->get_regular_price() ?: 0 );
				$reg_price    = (float) $wc_obj->get_regular_price();

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- FluentCart's own table, name built from PXWFCM_Helper::table() (not user input).
				$wpdb->update(
					$var_table,
					array(
						'manage_stock'  => $manage,
						'stock_status'  => $stock_status,
						'total_stock'   => $manage ? (int) $stock_qty : 0,
						'available'     => $manage ? (int) $stock_qty : 0,
						'item_price'    => PXWFCM_Helper::to_cents( $price ),
						'compare_price' => ( $reg_price && $reg_price > $price ) ? PXWFCM_Helper::to_cents( $reg_price ) : 0,
					),
					array( 'id' => $row->target_id )
				);

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- FluentCart's own table, name built from PXWFCM_Helper::table() (not user input).
				$post_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM {$var_table} WHERE id = %d", $row->target_id ) );
				if ( $post_id ) {
					if ( ! isset( $touched_posts[ $post_id ] ) ) {
						$touched_posts[ $post_id ] = false;
					}
					if ( $manage ) {
						$touched_posts[ $post_id ] = true;
					}
				}

				$result['processed']++;
			} catch ( Exception $e ) {
				$result['errors']++;
				$this->log( 'Fix stock for source #' . $row->source_id . ': ' . $e->getMessage(), 'error' );
			}
		}

		// FluentCart's canPurchase() only enforces the per-variation stock
		// check when BOTH fct_product_details.manage_stock and the
		// variation's own manage_stock are truthy — fixing the variation row
		// alone (above) does nothing if the parent row is still 0. Roll the
		// managed flag up to every touched product so it actually takes
		// effect. Only ever turns this ON here — never clears it back to 0,
		// since another already-managed variation on the same product
		// (outside this batch window) could still need it.
		foreach ( $touched_posts as $post_id => $any_managed ) {
			if ( $any_managed ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- FluentCart's own table, name built from PXWFCM_Helper::table() (not user input).
				$wpdb->update( $details_tb, array( 'manage_stock' => 1 ), array( 'post_id' => $post_id ) );
			}
		}

		return $result;
	}

	/**
	 * Maintenance action: re-derives item_price/compare_price (and the
	 * product-level min/max price rollup) for products already migrated
	 * before the cents-conversion fix — corrects the stored value from
	 * a raw decimal to FluentCart's expected integer cents, in place.
	 *
	 * Note: does not clear manage_stock back to 0 on the parent when a
	 * batch's variations turn out unmanaged, because a different batch
	 * of variations on the same product might already have set it and
	 * this method processes variations in isolated pages.
	 */
	public function fix_prices_batch( $offset, $batch_size ) {
		global $wpdb;
		$map_table  = $wpdb->prefix . 'pxwfcm_id_map';
		$var_table  = PXWFCM_Helper::table( 'product_variations' );
		$details_tb = PXWFCM_Helper::table( 'product_details' );
		$result     = array( 'processed' => 0, 'skipped' => 0, 'errors' => 0 );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $map_table is $wpdb->prefix + a fixed suffix (not user input); identifiers can't be passed through %s placeholders; batch scan, not worth caching.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT source_id, target_id FROM {$map_table} WHERE entity = %s ORDER BY id ASC LIMIT %d OFFSET %d",
				'product_variation',
				$batch_size,
				$offset
			)
		);

		$touched_posts = array();

		foreach ( $rows as $row ) {
			try {
				$wc_obj = wc_get_product( $row->source_id );
				if ( ! $wc_obj ) {
					$result['skipped']++;
					continue;
				}
				$price     = (float) ( $wc_obj->get_price() ?: $wc_obj->get_regular_price() ?: 0 );
				$reg_price = (float) $wc_obj->get_regular_price();

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- FluentCart's own table, name built from PXWFCM_Helper::table() (not user input).
				$wpdb->update(
					$var_table,
					array(
						'item_price'    => PXWFCM_Helper::to_cents( $price ),
						'compare_price' => ( $reg_price && $reg_price > $price ) ? PXWFCM_Helper::to_cents( $reg_price ) : 0,
					),
					array( 'id' => $row->target_id )
				);

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- FluentCart's own table, name built from PXWFCM_Helper::table() (not user input).
				$post_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM {$var_table} WHERE id = %d", $row->target_id ) );
				if ( $post_id ) {
					$touched_posts[ $post_id ] = true;
				}
				$result['processed']++;
			} catch ( Exception $e ) {
				$result['errors']++;
				$this->log( 'Fix price for source #' . $row->source_id . ': ' . $e->getMessage(), 'error' );
			}
		}

		// Roll the product-level min/max price up from whatever its variations now say (all in cents already).
		foreach ( array_keys( $touched_posts ) as $post_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- FluentCart's own table, name built from PXWFCM_Helper::table() (not user input).
			$prices = $wpdb->get_col( $wpdb->prepare( "SELECT item_price FROM {$var_table} WHERE post_id = %d", $post_id ) );
			if ( $prices ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- FluentCart's own table, name built from PXWFCM_Helper::table() (not user input).
				$wpdb->update(
					$details_tb,
					array( 'min_price' => min( $prices ), 'max_price' => max( $prices ) ),
					array( 'post_id' => $post_id )
				);
			}
		}

		return $result;
	}
}
