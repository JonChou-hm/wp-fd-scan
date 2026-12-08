<?php
/**
 * Translation creation and sync workflow.
 *
 * @package SiteLangWC
 */

namespace SiteLangWC;

defined( 'ABSPATH' ) || exit;

/**
 * Creates linked editable translations from original posts/products.
 */
final class Translation_Service {
	/**
	 * Languages service.
	 *
	 * @var Languages
	 */
	private $languages;

	/**
	 * Mapping repository.
	 *
	 * @var Mapping_Repository
	 */
	private $mapping;

	/**
	 * Product meta keys that should not be copied as shared product data.
	 *
	 * @var array<int,string>
	 */
	private $excluded_meta_keys = array(
		'_edit_lock',
		'_edit_last',
		'_wp_old_slug',
		'_sitelang_is_translation',
		'_sitelang_original_id',
		'_sitelang_language',
		'_sitelang_translation_status',
		'_sitelang_inherit_product_data',
		'_sitelang_original_variation_id',
		'_sku',
		'_elementor_css',
		'_elementor_element_cache',
	);

	/**
	 * Translation-owned meta that product data inheritance must not overwrite.
	 *
	 * @var array<int,string>
	 */
	private $translation_owned_product_meta_keys = array(
		'_elementor_data',
		'_elementor_edit_mode',
		'_elementor_page_settings',
		'_yoast_wpseo_title',
		'_yoast_wpseo_metadesc',
		'_yoast_wpseo_focuskw',
		'rank_math_title',
		'rank_math_description',
		'rank_math_focus_keyword',
		'_aioseo_title',
		'_aioseo_description',
		'_aioseo_keywords',
		'_sitelang_ai_translated_at',
		'_sitelang_ai_polished_at',
		'_sitelang_ai_model',
		'_sitelang_ai_usage',
	);

	/**
	 * Product inventory fields owned only by the original commerce product.
	 *
	 * @var array<int,string>
	 */
	private $translated_product_inventory_meta_keys = array(
		'_sku',
		'_global_unique_id',
		'_manage_stock',
		'_stock',
		'_low_stock_amount',
		'_backorders',
	);

	/**
	 * Constructor.
	 *
	 * @param Languages          $languages Languages service.
	 * @param Mapping_Repository $mapping Mapping repository.
	 */
	public function __construct( Languages $languages, Mapping_Repository $mapping ) {
		$this->languages = $languages;
		$this->mapping   = $mapping;
	}

	/**
	 * Create a translation draft if one does not exist.
	 *
	 * @param int    $original_id Original post ID.
	 * @param string $language_code Target language.
	 * @param bool   $explicit_request Whether an authorized UI action explicitly requested creation.
	 * @return int|\WP_Error Translation ID or error.
	 */
	public function create_translation( $original_id, $language_code, $explicit_request = false ) {
		if ( true !== $explicit_request ) {
			return new \WP_Error( 'sitelang_explicit_translation_required', __( 'Create a translation only from an explicit translation action.', 'sitelang' ) );
		}

		$original_id   = absint( $original_id );
		$language_code = $this->languages->sanitize_code( $language_code );
		$original      = get_post( $original_id );
		$allowed_types = $this->get_translatable_post_types();

		if ( ! $original || ! in_array( $original->post_type, $allowed_types, true ) ) {
			return new \WP_Error( 'sitelang_invalid_original', __( 'This content type is not enabled for SiteLang translation.', 'sitelang' ) );
		}

		if ( ! $this->languages->is_enabled( $language_code ) ) {
			return new \WP_Error( 'sitelang_invalid_language', __( 'The selected language is not enabled.', 'sitelang' ) );
		}

		if ( $this->mapping->is_translation( $original_id ) ) {
			return new \WP_Error( 'sitelang_original_is_translation', __( 'Create translations from the original item, not from another translation.', 'sitelang' ) );
		}

		$existing_id = $this->mapping->get_translation_id( $original_id, $language_code );
		if ( $existing_id && get_post( $existing_id ) ) {
			$this->sync_translated_product_skus( $original_id, $existing_id, $language_code );
			return $existing_id;
		}

		$language = $this->languages->get_language( $language_code );
		$suffix   = $language && ! empty( $language['native_label'] ) ? $language['native_label'] : strtoupper( $language_code );

		$postarr = array(
			'post_author'           => get_current_user_id() ? get_current_user_id() : (int) $original->post_author,
			'post_content'          => $original->post_content,
			'post_excerpt'          => $original->post_excerpt,
			'post_status'           => 'draft',
			'post_title'            => sprintf(
				/* translators: 1: original title, 2: language label */
				__( '%1$s (%2$s)', 'sitelang' ),
				$original->post_title,
				$suffix
			),
			'post_type'             => $original->post_type,
			'post_name'             => wp_unique_post_slug( sanitize_title( $original->post_name . '-' . $language_code ), 0, 'draft', $original->post_type, 0 ),
			'post_parent'           => $this->get_translated_parent_id( $original, $language_code ),
			'menu_order'            => (int) $original->menu_order,
			'comment_status'        => $original->comment_status,
			'ping_status'           => $original->ping_status,
			'post_content_filtered' => $original->post_content_filtered,
		);

		$translation_id = wp_insert_post( wp_slash( $postarr ), true );

		if ( is_wp_error( $translation_id ) ) {
			return $translation_id;
		}

		$this->copy_meta( $original_id, $translation_id );
		$this->copy_taxonomies( $original_id, $translation_id, $original->post_type );
		$this->copy_product_children( $original_id, $translation_id, $original->post_type );
		$this->regenerate_elementor_css( $translation_id );

		$inherit_product_data = 'product' === $original->post_type ? false : true;
		$this->mapping->save( $original_id, $translation_id, $language_code, $original->post_type, 'draft', $inherit_product_data );
		$this->sync_translated_product_skus( $original_id, $translation_id, $language_code );

		/**
		 * Fires after a translation draft is created.
		 *
		 * @param int    $translation_id Translation post ID.
		 * @param int    $original_id Original post ID.
		 * @param string $language_code Target language.
		 */
		do_action( 'sitelang_translation_created', $translation_id, $original_id, $language_code );

		return $translation_id;
	}

	/**
	 * Get supported post types for translation workflows.
	 *
	 * @return array<int,string>
	 */
	public function get_translatable_post_types() {
		$types = array(
			'page',
			'post',
			'product',
		);

		$optional_types = array(
			'elementor_library',
			'cms_block',
			'woodmart_layout',
			'woodmart_slide',
			'wd_popup',
			'wd_floating_block',
			'e-floating-buttons',
			'wp_block',
			'wp_template',
			'wp_template_part',
		);

		foreach ( $optional_types as $type ) {
			if ( post_type_exists( $type ) ) {
				$types[] = $type;
			}
		}

		/**
		 * Filter supported post types for SiteLang translations.
		 *
		 * @param array<int,string> $types Post types.
		 */
		$types = apply_filters( 'sitelang_translatable_post_types', $types );

		return array_values( array_unique( array_filter( array_map( 'sanitize_key', (array) $types ) ) ) );
	}

	/**
	 * Copy product/page metadata.
	 *
	 * @param int $from Source post ID.
	 * @param int $to Destination post ID.
	 * @return void
	 */
	public function copy_meta( $from, $to, array $extra_excluded_keys = array() ) {
		$all_meta = get_post_meta( absint( $from ) );
		$excluded = array_merge( $this->excluded_meta_keys, $extra_excluded_keys );

		foreach ( $all_meta as $key => $values ) {
			if ( in_array( $key, $excluded, true ) ) {
				continue;
			}

			delete_post_meta( absint( $to ), $key );

			foreach ( $values as $value ) {
				$stored_value = maybe_unserialize( $value );

				if ( '_elementor_data' === $key && is_string( $stored_value ) ) {
					add_post_meta( absint( $to ), $key, wp_slash( $stored_value ) );
					continue;
				}

				add_post_meta( absint( $to ), $key, $stored_value );
			}
		}
	}

	/**
	 * Sync inherited product data from original to translation.
	 *
	 * @param int $original_id Original product ID.
	 * @param int $translation_id Translation product ID.
	 * @return void
	 */
	public function sync_product_data( $original_id, $translation_id ) {
		if ( 'product' !== get_post_type( $original_id ) || 'product' !== get_post_type( $translation_id ) ) {
			return;
		}

		if ( ! get_post_meta( $translation_id, '_sitelang_inherit_product_data', true ) ) {
			return;
		}

		$row           = $this->mapping->get_by_translation_id( $translation_id );
		$language_code = $row && ! empty( $row->language_code ) ? $this->languages->sanitize_code( $row->language_code ) : (string) get_post_meta( $translation_id, '_sitelang_language', true );
		$excluded_meta = array_merge( $this->translation_owned_product_meta_keys, $this->translated_product_inventory_meta_keys );

		$this->copy_meta( $original_id, $translation_id, $excluded_meta );
		$this->copy_taxonomies( $original_id, $translation_id, 'product' );
		$this->sync_product_children( $original_id, $translation_id );
		$this->sync_translated_product_skus( $original_id, $translation_id, $language_code );
		$this->regenerate_elementor_css( $translation_id );

		$thumbnail_id = get_post_thumbnail_id( $original_id );
		if ( $thumbnail_id ) {
			set_post_thumbnail( $translation_id, $thumbnail_id );
		}
	}

	/**
	 * Refresh product display media during an explicit full AI translation.
	 *
	 * This intentionally copies only the featured image and WooCommerce gallery.
	 * It does not opt the translated product into ongoing product-data inheritance
	 * and is never called when the original product is merely saved.
	 *
	 * @param int $original_id Original product ID.
	 * @param int $translation_id Translated product ID.
	 * @return void
	 */
	public function sync_product_media_snapshot( $original_id, $translation_id ) {
		$original_id    = absint( $original_id );
		$translation_id = absint( $translation_id );

		if ( 'product' !== get_post_type( $original_id ) || 'product' !== get_post_type( $translation_id ) ) {
			return;
		}

		$thumbnail_id = get_post_thumbnail_id( $original_id );
		if ( $thumbnail_id ) {
			set_post_thumbnail( $translation_id, $thumbnail_id );
		} else {
			delete_post_thumbnail( $translation_id );
		}

		$gallery_ids = array_filter( array_map( 'absint', explode( ',', (string) get_post_meta( $original_id, '_product_image_gallery', true ) ) ) );
		if ( empty( $gallery_ids ) ) {
			delete_post_meta( $translation_id, '_product_image_gallery' );
		} else {
			update_post_meta( $translation_id, '_product_image_gallery', implode( ',', $gallery_ids ) );
		}

		clean_post_cache( $translation_id );
		if ( function_exists( 'wc_delete_product_transients' ) ) {
			wc_delete_product_transients( $translation_id );
		}
	}

	/**
	 * Keep translated products as language shells without SKU/stock quantity.
	 *
	 * Orders, stock, taxes, and coupons are normalized to the original product
	 * during cart/checkout, so translated products should not own inventory.
	 *
	 * @param int    $original_id Original product ID.
	 * @param int    $translation_id Translation product ID.
	 * @param string $language_code Target language.
	 * @return void
	 */
	public function sync_translated_product_skus( $original_id, $translation_id, $language_code ) {
		$original_id    = absint( $original_id );
		$translation_id = absint( $translation_id );
		$language_code  = $this->languages->sanitize_code( $language_code );

		if ( ! $original_id || ! $translation_id || '' === $language_code || 'product' !== get_post_type( $original_id ) || 'product' !== get_post_type( $translation_id ) ) {
			return;
		}

		$this->sync_single_product_sku( $original_id, $translation_id, $language_code );

		$original_variations    = $this->get_product_variation_ids( $original_id );
		$translated_variations  = $this->get_product_variation_ids( $translation_id );
		$translated_by_original = array();

		foreach ( $translated_variations as $translated_variation_id ) {
			$source_variation_id = absint( get_post_meta( $translated_variation_id, '_sitelang_original_variation_id', true ) );
			if ( $source_variation_id ) {
				$translated_by_original[ $source_variation_id ] = $translated_variation_id;
			}
		}

		foreach ( $original_variations as $index => $original_variation_id ) {
			$translated_variation_id = isset( $translated_by_original[ $original_variation_id ] )
				? $translated_by_original[ $original_variation_id ]
				: ( isset( $translated_variations[ $index ] ) ? $translated_variations[ $index ] : 0 );

			if ( $translated_variation_id ) {
				update_post_meta( $translated_variation_id, '_sitelang_original_variation_id', $original_variation_id );
				$this->sync_single_product_sku( $original_variation_id, $translated_variation_id, $language_code );
			}
		}
	}

	/**
	 * Repair translated product commerce shell data after plugin updates.
	 *
	 * @return int Number of translated product rows checked.
	 */
	public function repair_translated_product_skus() {
		$count = 0;

		foreach ( array_keys( $this->languages->get_enabled() ) as $language_code ) {
			$rows = $this->mapping->get_for_language( $language_code, 'product' );
			foreach ( $rows as $row ) {
				$this->sync_translated_product_skus( (int) $row->original_id, (int) $row->translation_id, (string) $row->language_code );
				$count++;
			}
		}

		return $count;
	}

	/**
	 * Make existing translated products independent from future original saves.
	 *
	 * Older plugin versions defaulted product translations to inherited product
	 * data. That was useful for the first duplicate, but it could overwrite
	 * translated tags, downloads, images, visibility, prices, stock, attributes,
	 * and other manually localized commerce data whenever the English product
	 * was updated.
	 *
	 * @return int Number of translated products updated.
	 */
	public function disable_product_data_inheritance_for_existing_translations() {
		$count = 0;

		foreach ( array_keys( $this->languages->get_enabled() ) as $language_code ) {
			$rows = $this->mapping->get_for_language( $language_code, 'product' );

			foreach ( $rows as $row ) {
				$this->mapping->update_translation_meta( (int) $row->translation_id, (string) $row->status, false );
				$count++;
			}
		}

		return $count;
	}

	/**
	 * Copy taxonomy relationships.
	 *
	 * @param int    $from Source post ID.
	 * @param int    $to Destination post ID.
	 * @param string $post_type Post type.
	 * @return void
	 */
	private function copy_taxonomies( $from, $to, $post_type ) {
		$taxonomies = get_object_taxonomies( $post_type );

		foreach ( $taxonomies as $taxonomy ) {
			$terms = wp_get_object_terms( absint( $from ), $taxonomy, array( 'fields' => 'ids' ) );
			if ( is_wp_error( $terms ) ) {
				continue;
			}

			wp_set_object_terms( absint( $to ), array_map( 'absint', $terms ), $taxonomy, false );
		}
	}

	/**
	 * Copy product child records such as variations during initial draft creation.
	 *
	 * @param int    $from Source post ID.
	 * @param int    $to Destination post ID.
	 * @param string $post_type Parent post type.
	 * @return void
	 */
	private function copy_product_children( $from, $to, $post_type ) {
		if ( 'product' !== $post_type ) {
			return;
		}

		$children = get_children(
			array(
				'post_parent'    => absint( $from ),
				'post_type'      => array( 'product_variation' ),
				'post_status'    => array( 'publish', 'private' ),
				'posts_per_page' => -1,
				'orderby'        => 'menu_order',
				'order'          => 'ASC',
			)
		);

		foreach ( $children as $child ) {
			$child_id = wp_insert_post(
				wp_slash(
					array(
						'post_author'    => (int) $child->post_author,
						'post_content'   => $child->post_content,
						'post_excerpt'   => $child->post_excerpt,
						'post_status'    => $child->post_status,
						'post_title'     => $child->post_title,
						'post_type'      => $child->post_type,
						'post_name'      => wp_unique_post_slug( $child->post_name . '-' . absint( $to ), 0, $child->post_status, $child->post_type, absint( $to ) ),
						'post_parent'    => absint( $to ),
						'menu_order'     => (int) $child->menu_order,
						'comment_status' => $child->comment_status,
						'ping_status'    => $child->ping_status,
					)
				),
				true
			);

			if ( is_wp_error( $child_id ) ) {
				continue;
			}

			$this->copy_meta( $child->ID, $child_id );
			$this->copy_taxonomies( $child->ID, $child_id, $child->post_type );
			update_post_meta( $child_id, '_sitelang_original_variation_id', absint( $child->ID ) );
		}
	}

	/**
	 * Clear translated product/variation SKU and stock-management data.
	 *
	 * @param int    $original_id Original product/variation ID.
	 * @param int    $translation_id Translation product/variation ID.
	 * @param string $language_code Target language.
	 * @return void
	 */
	private function sync_single_product_sku( $original_id, $translation_id, $language_code ) {
		$product_id = absint( $translation_id );
		if ( ! $product_id ) {
			return;
		}

		if ( function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( $product_id );
			if ( $product ) {
				try {
					$product->set_sku( '' );
					$product->set_manage_stock( false );
					$product->set_stock_quantity( null );
					$product->set_backorders( 'no' );
					$product->save();
				} catch ( \Throwable $exception ) {
					// Fall back to direct meta below.
				}
			}
		}

		delete_post_meta( $product_id, '_sku' );
		delete_post_meta( $product_id, '_global_unique_id' );
		update_post_meta( $product_id, '_manage_stock', 'no' );
		delete_post_meta( $product_id, '_stock' );
		delete_post_meta( $product_id, '_low_stock_amount' );
		update_post_meta( $product_id, '_backorders', 'no' );

		if ( function_exists( 'wc_delete_product_transients' ) ) {
			wc_delete_product_transients( $product_id );
		}

		clean_post_cache( $product_id );
	}

	/**
	 * Get variation IDs in a stable order.
	 *
	 * @param int $product_id Product ID.
	 * @return array<int,int>
	 */
	private function get_product_variation_ids( $product_id ) {
		$children = get_children(
			array(
				'post_parent'    => absint( $product_id ),
				'post_type'      => 'product_variation',
				'post_status'    => array( 'publish', 'private' ),
				'posts_per_page' => -1,
				'orderby'        => array(
					'menu_order' => 'ASC',
					'ID'         => 'ASC',
				),
				'fields'         => 'ids',
			)
		);

		return array_map( 'absint', is_array( $children ) ? $children : array() );
	}

	/**
	 * Keep variation data aligned when a translated product inherits product data.
	 *
	 * @param int $original_id Original product ID.
	 * @param int $translation_id Translation product ID.
	 * @return void
	 */
	private function sync_product_children( $original_id, $translation_id ) {
		if ( ! get_children( array( 'post_parent' => absint( $translation_id ), 'post_type' => 'product_variation', 'fields' => 'ids' ) ) ) {
			$this->copy_product_children( $original_id, $translation_id, 'product' );
		}
	}

	/**
	 * Resolve translated parent page if the parent is translated.
	 *
	 * @param \WP_Post $original Original post.
	 * @param string   $language_code Target language.
	 * @return int
	 */
	private function get_translated_parent_id( \WP_Post $original, $language_code ) {
		if ( ! $original->post_parent ) {
			return 0;
		}

		$translated_parent = $this->mapping->get_translation_id( $original->post_parent, $language_code );
		return $translated_parent ? $translated_parent : 0;
	}

	/**
	 * Remove stale Elementor CSS and rebuild it when Elementor is loaded.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	private function regenerate_elementor_css( $post_id ) {
		$post_id = absint( $post_id );
		if ( ! $post_id || ! get_post_meta( $post_id, '_elementor_data', true ) ) {
			return;
		}

		delete_post_meta( $post_id, '_elementor_css' );
		delete_post_meta( $post_id, '_elementor_element_cache' );

		if ( ! class_exists( '\Elementor\Core\Files\CSS\Post' ) ) {
			return;
		}

		try {
			$css_file = new \Elementor\Core\Files\CSS\Post( $post_id );
			$css_file->update();
		} catch ( \Throwable $exception ) {
			// Elementor will lazily rebuild the CSS on the next frontend request.
		}
	}
}
