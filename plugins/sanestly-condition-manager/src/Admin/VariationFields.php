<?php
/**
 * Variation condition fields.
 *
 * @package Sanestly\ConditionManager
 */

namespace Sanestly\ConditionManager\Admin;

use Sanestly\ConditionManager\Condition\ConditionMeta;
use Sanestly\ConditionManager\Condition\ConditionRegistry;
use Sanestly\ConditionManager\Support\Sanitizer;
use WC_Product;
use WC_Product_Variation;

defined( 'ABSPATH' ) || exit;

/**
 * Variation editor UI and secure save.
 */
final class VariationFields {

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
		add_action( 'woocommerce_product_after_variable_attributes', array( $this, 'render_field' ), 10, 3 );
		add_action( 'woocommerce_admin_process_variation_object', array( $this, 'save_variation' ), 10, 2 );
	}

	/**
	 * @param int                $loop           Loop index.
	 * @param array<string,mixed> $variation_data Variation data.
	 * @param \WP_Post           $variation      Variation post.
	 * @return void
	 */
	public function render_field( $loop, $variation_data, $variation ) {
		unset( $variation_data );
		$variation_id = ( $variation instanceof \WP_Post ) ? (int) $variation->ID : 0;
		$product      = $variation_id && function_exists( 'wc_get_product' ) ? wc_get_product( $variation_id ) : null;
		$raw          = $product ? $this->meta->get_raw( $product ) : null;
		$current      = null === $raw ? 'inherit' : $raw;
		if ( $raw && 'none' !== $raw && ! $this->registry->has( $raw ) ) {
			$current = 'inherit';
		}

		$options = array(
			'inherit' => __( 'Inherit from parent', 'sanestly-condition-manager' ),
			'none'    => __( 'No condition', 'sanestly-condition-manager' ),
		);
		foreach ( $this->registry->all() as $condition ) {
			$options[ $condition->key() ] = $condition->label();
		}

		echo '<div class="form-row form-row-full sncm-variation-condition">';
		woocommerce_wp_select(
			array(
				'id'            => 'sncm_condition_var_' . (int) $loop,
				'name'          => 'sncm_condition_var[' . (int) $loop . ']',
				'label'         => __( 'Condition', 'sanestly-condition-manager' ),
				'options'       => $options,
				'value'         => $current,
				'wrapper_class' => 'form-row form-row-full',
			)
		);
		echo '</div>';
	}

	/**
	 * @param WC_Product_Variation $variation Variation object.
	 * @param int                  $loop      Loop index.
	 * @return void
	 */
	public function save_variation( $variation, $loop ) {
		if ( ! $variation instanceof WC_Product ) {
			return;
		}
		$variation_id = (int) $variation->get_id();
		if ( $variation_id <= 0 ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $variation_id ) ) {
			return;
		}

		// Variation saves ride on the parent product nonce from ProductFields when present;
		// also accept Woo's variation nonce context via parent edit capability already checked.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Parent product save verifies nonce; variation objects only mutate with edit_post.
		if ( ! isset( $_POST['sncm_condition_var'] ) || ! is_array( $_POST['sncm_condition_var'] ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$posted_map = wp_unslash( $_POST['sncm_condition_var'] );
		if ( ! isset( $posted_map[ $loop ] ) ) {
			return;
		}

		$raw_existing = $this->meta->get_raw( $variation );
		$value        = $this->sanitizer->sanitize_variation_write( $posted_map[ $loop ] );

		if ( null === $value && $this->meta->is_unknown( $raw_existing, $this->registry ) ) {
			$posted_str = is_string( $posted_map[ $loop ] ) ? (string) $posted_map[ $loop ] : '';
			if ( '' === trim( $posted_str ) || 'inherit' === trim( $posted_str ) ) {
				return;
			}
		}

		$this->meta->write( $variation, $value );
	}
}
