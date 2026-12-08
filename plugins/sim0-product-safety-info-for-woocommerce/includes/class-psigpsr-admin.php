<?php
/**
 * Product editor fields.
 *
 * @package Product_Safety_Info_GPSR
 */

defined( 'ABSPATH' ) || exit;

/**
 * Adds a Product safety tab to the product data box of simple products.
 */
final class PSIGPSR_Admin {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'woocommerce_product_data_tabs', array( __CLASS__, 'add_tab' ) );
		add_action( 'woocommerce_product_data_panels', array( __CLASS__, 'render_panel' ) );
		add_action( 'woocommerce_admin_process_product_object', array( __CLASS__, 'save_product' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	/**
	 * Add the product data tab.
	 *
	 * @param array<int|string, mixed> $tabs Tabs.
	 * @return array<int|string, mixed>
	 */
	public static function add_tab( $tabs ) {
		$tabs['psigpsr'] = array(
			'label'    => __( 'Product safety', 'sim0-product-safety-info-for-woocommerce' ),
			'target'   => 'psigpsr_product_data',
			'class'    => array( 'show_if_simple' ),
			'priority' => 75,
		);
		return $tabs;
	}

	/**
	 * Render the product data panel.
	 *
	 * @return void
	 */
	public static function render_panel() {
		global $product_object;

		if ( ! $product_object instanceof WC_Product ) {
			return;
		}

		$fields = PSIGPSR_Fields::get_fields();

		echo '<div id="psigpsr_product_data" class="panel woocommerce_options_panel hidden">';
		echo '<p class="psigpsr-intro">' . esc_html__( 'Leave a field empty to use the store default from WooCommerce > Settings > Products > Product safety. Grey text shows the default that will be used.', 'sim0-product-safety-info-for-woocommerce' ) . '</p>';

		foreach ( PSIGPSR_Fields::get_groups() as $group => $group_label ) {
			echo '<div class="options_group">';
			echo '<h4 class="psigpsr-group-title">' . esc_html( $group_label ) . '</h4>';

			foreach ( $fields as $key => $field ) {
				if ( $field['group'] !== $group ) {
					continue;
				}
				$args = array(
					'id'          => 'psigpsr_' . $key,
					'label'       => isset( $field['display_label'] ) && '' !== $field['display_label'] ? $field['display_label'] : $field['label'],
					'description' => $field['description'],
					'desc_tip'    => true,
					'value'       => PSIGPSR_Data::get_own( $product_object, $key ),
					'placeholder' => PSIGPSR_Data::get_default( $key ),
				);

				if ( 'textarea' === $field['type'] ) {
					$args['rows'] = 4;
					woocommerce_wp_textarea_input( $args );
				} else {
					$args['type'] = 'text';
					if ( 'url' === $field['type'] ) {
						$args['custom_attributes'] = array( 'inputmode' => 'url' );
					}
					woocommerce_wp_text_input( $args );
				}
			}
			echo '</div>';
		}

		echo '</div>';
	}

	/**
	 * Save product fields. WooCommerce verifies the product edit nonce and capability before this hook runs.
	 *
	 * @param WC_Product $product Product being saved.
	 * @return void
	 */
	public static function save_product( $product ) {
		if ( ! PSIGPSR_Data::supports_own_values( $product ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified by WC_Admin_Meta_Boxes::save_meta_boxes().
		foreach ( array_keys( PSIGPSR_Fields::get_fields() ) as $key ) {
			$name = 'psigpsr_' . $key;
			if ( ! isset( $_POST[ $name ] ) ) {
				continue;
			}
			$value = PSIGPSR_Fields::sanitize( $key, wp_unslash( $_POST[ $name ] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized by PSIGPSR_Fields::sanitize().
			self::set_meta( $product, $key, $value );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing
	}

	/**
	 * Store or remove a field value.
	 *
	 * @param WC_Product $product Product.
	 * @param string     $key     Field id.
	 * @param string     $value   Sanitized value.
	 * @return void
	 */
	public static function set_meta( $product, $key, $value ) {
		if ( '' === $value ) {
			$product->delete_meta_data( PSIGPSR_Fields::META_PREFIX . $key );
		} else {
			$product->update_meta_data( PSIGPSR_Fields::META_PREFIX . $key, $value );
		}
	}

	/**
	 * Enqueue admin styles on product screens only.
	 *
	 * @param string $hook_suffix Current admin page.
	 * @return void
	 */
	public static function enqueue( $hook_suffix ) {
		if ( ! in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true ) || 'product' !== get_post_type() ) {
			return;
		}
		wp_enqueue_style( 'psigpsr-admin', PSIGPSR_URL . 'assets/css/admin.css', array(), PSIGPSR_VERSION );
	}
}
