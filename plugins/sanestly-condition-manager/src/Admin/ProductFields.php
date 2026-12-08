<?php
/**
 * Classic product editor condition field.
 *
 * @package Sanestly\ConditionManager
 */

namespace Sanestly\ConditionManager\Admin;

use Sanestly\ConditionManager\Condition\ConditionMeta;
use Sanestly\ConditionManager\Condition\ConditionRegistry;
use Sanestly\ConditionManager\Support\Sanitizer;
use WC_Product;

defined( 'ABSPATH' ) || exit;

/**
 * Parent product condition UI and secure save.
 */
final class ProductFields {

	/** @var ConditionRegistry */
	private $registry;

	/** @var ConditionMeta */
	private $meta;

	/** @var Sanitizer */
	private $sanitizer;

	/**
	 * @param ConditionRegistry $registry Registry.
	 * @param ConditionMeta     $meta     Meta.
	 * @param Sanitizer         $sanitizer Sanitizer.
	 */
	public function __construct( ConditionRegistry $registry, ConditionMeta $meta, Sanitizer $sanitizer ) {
		$this->registry  = $registry;
		$this->meta      = $meta;
		$this->sanitizer = $sanitizer;
	}

	/**
	 * @return void
	 */
	public function register() {
		add_action( 'woocommerce_product_options_general_product_data', array( $this, 'render_field' ) );
		add_action( 'woocommerce_admin_process_product_object', array( $this, 'save_product' ), 10, 1 );
	}

	/**
	 * @return void
	 */
	public function render_field() {
		global $product_object;
		$product = $product_object instanceof WC_Product ? $product_object : null;
		$raw     = $product ? $this->meta->get_raw( $product ) : null;
		$current = null === $raw ? '' : $raw;

		$options = array(
			''     => __( 'Use store default', 'sanestly-condition-manager' ),
			'none' => __( 'No condition', 'sanestly-condition-manager' ),
		);
		foreach ( $this->registry->all() as $condition ) {
			$options[ $condition->key() ] = $condition->label();
		}

		echo '<div class="options_group show_if_simple show_if_external show_if_variable show_if_grouped">';
		woocommerce_wp_select(
			array(
				'id'          => 'sncm_condition',
				'name'        => 'sncm_condition',
				'label'       => __( 'Condition', 'sanestly-condition-manager' ),
				'options'     => $options,
				'value'       => ( $current && ( 'none' === $current || $this->registry->has( $current ) ) ) ? $current : '',
				'desc_tip'    => true,
				'description' => __( 'Overrides the store default for this product. “No condition” hides the condition even when a store default is set.', 'sanestly-condition-manager' ),
			)
		);
		wp_nonce_field( 'sncm_save_product_condition', 'sncm_product_condition_nonce' );
		echo '</div>';
	}

	/**
	 * @param WC_Product $product Product being saved.
	 * @return void
	 */
	public function save_product( $product ) {
		if ( ! $product instanceof WC_Product ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		$product_id = (int) $product->get_id();
		if ( $product_id <= 0 ) {
			return;
		}
		if ( $product->is_type( 'variation' ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified below.
		if ( ! isset( $_POST['sncm_product_condition_nonce'] ) ) {
			return;
		}
		$nonce = sanitize_text_field( wp_unslash( $_POST['sncm_product_condition_nonce'] ) );
		if ( ! wp_verify_nonce( $nonce, 'sncm_save_product_condition' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $product_id ) ) {
			return;
		}

		$raw_existing = $this->meta->get_raw( $product );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified above.
		$posted = isset( $_POST['sncm_condition'] ) ? sanitize_text_field( wp_unslash( $_POST['sncm_condition'] ) ) : '';
		$value  = $this->sanitizer->sanitize_parent_write( $posted );

		// If UI sent inherit/default but unknown custom stored, preserve unknown.
		if ( null === $value && $this->meta->is_unknown( $raw_existing, $this->registry ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			$posted_str = is_string( $posted ) || is_numeric( $posted ) ? (string) wp_unslash( $posted ) : '';
			if ( '' === trim( $posted_str ) || 'use_store_default' === trim( $posted_str ) ) {
				return;
			}
		}

		$this->meta->write( $product, $value );
	}
}
