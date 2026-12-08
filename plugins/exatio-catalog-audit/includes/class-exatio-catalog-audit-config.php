<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Runtime configuration and helper methods.
 */
class Exatio_Catalog_Audit_Config {

	/**
	 * Returns fully qualified table name for runs.
	 *
	 * @return string
	 */
	public function get_runs_table() {
		global $wpdb;

		return $wpdb->prefix . EXATIO_CATALOG_AUDIT_RUNS_TABLE;
	}

	/**
	 * Returns fully qualified table name for issues.
	 *
	 * @return string
	 */
	public function get_issues_table() {
		global $wpdb;

		return $wpdb->prefix . EXATIO_CATALOG_AUDIT_ISSUES_TABLE;
	}

	/**
	 * Returns fully qualified table name for issue items.
	 *
	 * @return string
	 */
	public function get_issue_items_table() {
		global $wpdb;

		return $wpdb->prefix . EXATIO_CATALOG_AUDIT_ISSUE_ITEMS_TABLE;
	}

	/**
	 * Returns scan batch size.
	 *
	 * @return int
	 */
	public function get_batch_size() {
		$batch_size = (int) apply_filters( 'exatio_catalog_audit_batch_size', EXATIO_CATALOG_AUDIT_DEFAULT_BATCH_SIZE );

		if ( $batch_size < 10 ) {
			$batch_size = 10;
		}

		if ( $batch_size > 1000 ) {
			$batch_size = 1000;
		}

		return $batch_size;
	}

	/**
	 * Returns product statuses included in audit scans.
	 *
	 * @return array<int,string>
	 */
	public function get_scan_post_statuses() {
		$statuses = apply_filters(
			'exatio_catalog_audit_scan_post_statuses',
			array( 'publish', 'private', 'draft', 'pending' )
		);

		if ( ! is_array( $statuses ) || empty( $statuses ) ) {
			return array( 'publish' );
		}

		$statuses = array_map( 'sanitize_key', $statuses );
		$statuses = array_values( array_filter( $statuses ) );

		if ( empty( $statuses ) ) {
			$statuses = array( 'publish' );
		}

		return $statuses;
	}

	/**
	 * Returns capability required to use scan UI.
	 *
	 * @return string
	 */
	public function get_manage_capability() {
		$capability = apply_filters( 'exatio_catalog_audit_manage_capability', 'manage_woocommerce' );

		if ( ! is_string( $capability ) || '' === trim( $capability ) ) {
			$capability = 'manage_options';
		}

		return $capability;
	}

	/**
	 * Returns fallback option page parent slug.
	 *
	 * @return string
	 */
	public function get_admin_parent_slug() {
		$parent = apply_filters( 'exatio_catalog_audit_admin_parent_slug', 'woocommerce' );

		if ( ! is_string( $parent ) || '' === trim( $parent ) ) {
			$parent = 'options-general.php';
		}

		return $parent;
	}

	/**
	 * Returns supported issue keys with metadata.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public function get_issue_definitions() {
		$definitions = array(
			'missing_featured_image' => array(
				'label'    => __( 'Missing featured image', 'exatio-catalog-audit' ),
				'severity' => 'high',
				'bucket'   => 'images',
			),
			'missing_variation_image' => array(
				'label'    => __( 'Missing variation image', 'exatio-catalog-audit' ),
				'severity' => 'high',
				'bucket'   => 'images',
			),
			'missing_image_alt' => array(
				'label'    => __( 'Missing image alt text', 'exatio-catalog-audit' ),
				'severity' => 'medium',
				'bucket'   => 'images',
			),
			'missing_short_description' => array(
				'label'    => __( 'Missing short description', 'exatio-catalog-audit' ),
				'severity' => 'low',
				'bucket'   => 'content',
			),
			'missing_description' => array(
				'label'    => __( 'Missing full description', 'exatio-catalog-audit' ),
				'severity' => 'medium',
				'bucket'   => 'content',
			),
			'missing_sku' => array(
				'label'    => __( 'Missing SKU', 'exatio-catalog-audit' ),
				'severity' => 'medium',
				'bucket'   => 'identifiers',
			),
			'duplicate_sku' => array(
				'label'    => __( 'Duplicate SKU detected', 'exatio-catalog-audit' ),
				'severity' => 'high',
				'bucket'   => 'identifiers',
			),
			'duplicate_product_titles' => array(
				'label'    => __( 'Duplicate product title detected', 'exatio-catalog-audit' ),
				'severity' => 'medium',
				'bucket'   => 'content',
			),
			'missing_simple_price' => array(
				'label'    => __( 'Simple product without price', 'exatio-catalog-audit' ),
				'severity' => 'high',
				'bucket'   => 'pricing',
			),
			'illogical_price' => array(
				'label'    => __( 'Illogical price configuration', 'exatio-catalog-audit' ),
				'severity' => 'high',
				'bucket'   => 'pricing',
			),
			'missing_variation_price' => array(
				'label'    => __( 'Variation without price', 'exatio-catalog-audit' ),
				'severity' => 'high',
				'bucket'   => 'variants',
			),
			'missing_variation_stock' => array(
				'label'    => __( 'Variation without stock data', 'exatio-catalog-audit' ),
				'severity' => 'medium',
				'bucket'   => 'variants',
			),
			'missing_weight_dimensions' => array(
				'label'    => __( 'Missing weight or dimensions', 'exatio-catalog-audit' ),
				'severity' => 'medium',
				'bucket'   => 'catalog_data',
			),
			'variation_attribute_inconsistency' => array(
				'label'    => __( 'Variation attribute inconsistency', 'exatio-catalog-audit' ),
				'severity' => 'high',
				'bucket'   => 'variants',
			),
			'variable_parent_incomplete_configuration' => array(
				'label'    => __( 'Variable product missing attributes or variations', 'exatio-catalog-audit' ),
				'severity' => 'high',
				'bucket'   => 'variants',
			),
			'hidden_variation_purchasable_misconfigured' => array(
				'label'    => __( 'Hidden variation marked as purchasable', 'exatio-catalog-audit' ),
				'severity' => 'medium',
				'bucket'   => 'variants',
			),
			'missing_product_category' => array(
				'label'    => __( 'Product without category', 'exatio-catalog-audit' ),
				'severity' => 'medium',
				'bucket'   => 'catalog_data',
			),
			'insufficient_product_gallery' => array(
				'label'    => __( 'Product has insufficient image gallery', 'exatio-catalog-audit' ),
				'severity' => 'low',
				'bucket'   => 'images',
			),
			'broken_image_file_404' => array(
				'label'    => __( 'Broken featured image file (404)', 'exatio-catalog-audit' ),
				'severity' => 'high',
				'bucket'   => 'images',
			),
			'short_description_too_brief' => array(
				'label'    => __( 'Short description too brief', 'exatio-catalog-audit' ),
				'severity' => 'low',
				'bucket'   => 'content',
			),
			'uncategorized_only' => array(
				'label'    => __( 'Product assigned only to Uncategorized', 'exatio-catalog-audit' ),
				'severity' => 'medium',
				'bucket'   => 'catalog_data',
			),
			'out_of_stock_but_visible' => array(
				'label'    => __( 'Out of stock but still visible', 'exatio-catalog-audit' ),
				'severity' => 'medium',
				'bucket'   => 'catalog_data',
			),
			'external_product_without_url' => array(
				'label'    => __( 'External product without URL', 'exatio-catalog-audit' ),
				'severity' => 'high',
				'bucket'   => 'catalog_data',
			),
			'missing_tax_status' => array(
				'label'    => __( 'Physical product missing tax status', 'exatio-catalog-audit' ),
				'severity' => 'medium',
				'bucket'   => 'catalog_data',
			),
		);

		$definitions = apply_filters( 'exatio_catalog_audit_issue_definitions', $definitions );

		if ( ! is_array( $definitions ) ) {
			return array();
		}

		return $definitions;
	}

	/**
	 * Returns manual fix guidance text for supported issue keys.
	 *
	 * @return array<string,string>
	 */
	public function get_issue_fix_guidance_map() {
		$guidance = array(
			'missing_featured_image'           => __( 'Open the product and set a featured image in the Product image panel.', 'exatio-catalog-audit' ),
			'missing_variation_image'          => __( 'Open each affected variation and set a dedicated variation image.', 'exatio-catalog-audit' ),
			'missing_image_alt'                => __( 'Edit the image in Media Library and add descriptive ALT text.', 'exatio-catalog-audit' ),
			'missing_short_description'        => __( 'Add a concise short description for product cards and feed snippets.', 'exatio-catalog-audit' ),
			'missing_description'              => __( 'Add full product description in the main content editor.', 'exatio-catalog-audit' ),
			'missing_sku'                      => __( 'Set a unique SKU in Product data > Inventory.', 'exatio-catalog-audit' ),
			'duplicate_sku'                    => __( 'Find products sharing this SKU and assign unique SKU values.', 'exatio-catalog-audit' ),
			'duplicate_product_titles'         => __( 'Differentiate product titles to avoid duplicate listings and feed ambiguity.', 'exatio-catalog-audit' ),
			'missing_simple_price'             => __( 'Set regular price for each affected simple product.', 'exatio-catalog-audit' ),
			'illogical_price'                  => __( 'Fix pricing values (avoid negative prices and sale price higher than regular).', 'exatio-catalog-audit' ),
			'missing_variation_price'          => __( 'Set a regular (or sale) price for each affected variation.', 'exatio-catalog-audit' ),
			'missing_variation_stock'          => __( 'If stock is managed, set stock quantity for each affected variation.', 'exatio-catalog-audit' ),
			'missing_weight_dimensions'        => __( 'Fill in weight, length, width, and height in Shipping settings.', 'exatio-catalog-audit' ),
			'variation_attribute_inconsistency' => __( 'Ensure every variation has all required variation attributes filled in.', 'exatio-catalog-audit' ),
			'variable_parent_incomplete_configuration' => __( 'Ensure variable products define variation attributes and contain at least one variation.', 'exatio-catalog-audit' ),
			'hidden_variation_purchasable_misconfigured' => __( 'Review hidden/private variations that are still marked as purchasable.', 'exatio-catalog-audit' ),
			'missing_product_category'         => __( 'Assign at least one relevant product category.', 'exatio-catalog-audit' ),
			'insufficient_product_gallery'     => __( 'Add more product images so each listing has a richer gallery.', 'exatio-catalog-audit' ),
			'broken_image_file_404'            => __( 'Replace or regenerate image files that return 404 / missing-file responses.', 'exatio-catalog-audit' ),
			'short_description_too_brief'      => __( 'Expand short description with key features, size/material and use case details.', 'exatio-catalog-audit' ),
			'uncategorized_only'               => __( 'Assign a proper target category instead of keeping products in Uncategorized only.', 'exatio-catalog-audit' ),
			'out_of_stock_but_visible'         => __( 'Review visibility for out-of-stock products (hide, backorder policy, or restock plan).', 'exatio-catalog-audit' ),
			'external_product_without_url'     => __( 'Set external product URL so the Add to cart button can redirect correctly.', 'exatio-catalog-audit' ),
			'missing_tax_status'               => __( 'Set tax status for physical products (usually taxable or shipping).', 'exatio-catalog-audit' ),
		);

		$guidance = apply_filters( 'exatio_catalog_audit_issue_fix_guidance', $guidance );

		if ( ! is_array( $guidance ) ) {
			return array();
		}

		$normalized = array();

		foreach ( $guidance as $issue_key => $hint ) {
			$issue_key = sanitize_key( (string) $issue_key );
			if ( '' === $issue_key ) {
				continue;
			}

			$normalized[ $issue_key ] = sanitize_text_field( (string) $hint );
		}

		return $normalized;
	}
}
