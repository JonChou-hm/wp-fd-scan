<?php
/**
 * Admin: "Create a bundle" — a bundle discount in one step.
 *
 * @package RisaksinServiceBundlePricing
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class RISAKSIN_Admin_Quick
 */
class RISAKSIN_Admin_Quick {

	/**
	 * Error from a failed save, shown above the form.
	 *
	 * @var WP_Error|null
	 */
	protected $error = null;

	/**
	 * Values from a failed save, so the form keeps what was entered.
	 *
	 * @var array|null
	 */
	protected $posted = null;

	/**
	 * Create the bundle. Called on the page's load hook, before output.
	 */
	public function handle() {
		check_admin_referer( 'risaksin_quick_bundle' );

		$raw = array(
			'label'        => isset( $_POST['label'] ) ? sanitize_text_field( wp_unslash( $_POST['label'] ) ) : '',
			'category_ids' => isset( $_POST['category_ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['category_ids'] ) ) : array(),
			'products'     => isset( $_POST['products'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['products'] ) ) : array(),
			'percent'      => isset( $_POST['percent'] ) ? sanitize_text_field( wp_unslash( $_POST['percent'] ) ) : '',
		);

		$result = RISAKSIN_Store::create_quick_bundle( $raw );
		if ( is_wp_error( $result ) ) {
			$this->error  = $result;
			$this->posted = $raw;
			return;
		}

		RISAKSIN_Admin::redirect( 'discounts', 'bundle_created' );
	}

	/**
	 * The one-step form.
	 */
	public function render() {
		$values = null !== $this->posted ? $this->posted : array(
			'label'        => '',
			'category_ids' => array(),
			'products'     => array(),
			'percent'      => '10',
		);

		echo '<h2>' . esc_html__( 'Create a bundle', 'risaksin-service-bundle-pricing' ) . '</h2>';
		echo '<p class="risaksin-intro">' . esc_html__( 'Pick what customers buy together and how much they save. When the cart has something from every part of the bundle, each of those items gets the discount. The service groups are created for you.', 'risaksin-service-bundle-pricing' ) . '</p>';

		if ( $this->error ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $this->error->get_error_message() ) . '</p></div>';
		}

		echo '<form method="post" action="' . esc_url( RISAKSIN_Admin::page_url( array( 'action' => 'quick' ) ) ) . '">';
		wp_nonce_field( 'risaksin_quick_bundle' );
		echo '<input type="hidden" name="risaksin_action" value="save_quick">';
		echo '<table class="form-table" role="presentation"><tbody>';

		// Name.
		echo '<tr><th scope="row"><label for="risaksin-quick-label">' . esc_html__( 'Bundle name', 'risaksin-service-bundle-pricing' ) . '</label></th><td>';
		echo '<input type="text" id="risaksin-quick-label" name="label" class="regular-text" value="' . esc_attr( $values['label'] ) . '" required>';
		echo '<p class="description">' . esc_html__( 'Customers see this in the cart, for example "Waste + recycling bundle".', 'risaksin-service-bundle-pricing' ) . '</p></td></tr>';

		// Categories.
		echo '<tr><th scope="row"><label for="risaksin-quick-categories">' . esc_html__( 'Categories in the bundle', 'risaksin-service-bundle-pricing' ) . '</label></th><td>';
		echo '<select id="risaksin-quick-categories" name="category_ids[]" class="wc-enhanced-select risaksin-select" multiple="multiple" data-placeholder="' . esc_attr__( 'Choose categories…', 'risaksin-service-bundle-pricing' ) . '">';
		$selected = array_map( 'intval', (array) $values['category_ids'] );
		foreach ( RISAKSIN_Admin_Groups::category_options() as $term_id => $name ) {
			echo '<option value="' . esc_attr( $term_id ) . '"' . selected( in_array( (int) $term_id, $selected, true ), true, false ) . '>' . esc_html( $name ) . '</option>';
		}
		echo '</select>';
		echo '<p class="description">' . esc_html__( 'Each category is one part of the bundle. Any product from it (or its sub-categories) counts.', 'risaksin-service-bundle-pricing' ) . '</p></td></tr>';

		// Products.
		echo '<tr><th scope="row"><label for="risaksin-quick-products">' . esc_html__( 'Products in the bundle', 'risaksin-service-bundle-pricing' ) . '</label></th><td>';
		echo '<select id="risaksin-quick-products" name="products[]" class="wc-product-search risaksin-select" multiple="multiple" data-placeholder="' . esc_attr__( 'Search for a product…', 'risaksin-service-bundle-pricing' ) . '" data-action="woocommerce_json_search_products_and_variations">';
		foreach ( (array) $values['products'] as $product_id ) {
			$product = wc_get_product( $product_id );
			if ( $product ) {
				echo '<option value="' . esc_attr( $product->get_id() ) . '" selected="selected">' . esc_html( wp_strip_all_tags( $product->get_formatted_name() ) ) . '</option>';
			}
		}
		echo '</select>';
		echo '<p class="description">' . esc_html__( 'Optional. Each product is also one part of the bundle. Pick at least two parts in total.', 'risaksin-service-bundle-pricing' ) . '</p></td></tr>';

		// Percentage.
		echo '<tr><th scope="row"><label for="risaksin-quick-percent">' . esc_html__( 'Percentage off', 'risaksin-service-bundle-pricing' ) . '</label></th><td>';
		echo '<input type="number" id="risaksin-quick-percent" name="percent" class="risaksin-percent" min="0.01" max="100" step="0.01" value="' . esc_attr( (string) $values['percent'] ) . '" required> %';
		echo '<p class="description">' . esc_html__( 'Taken off every item in the bundle.', 'risaksin-service-bundle-pricing' ) . '</p></td></tr>';

		echo '</tbody></table>';

		echo '<p class="submit">';
		echo '<button type="submit" class="button button-primary">' . esc_html__( 'Create bundle', 'risaksin-service-bundle-pricing' ) . '</button> ';
		echo '<a class="button" href="' . esc_url( RISAKSIN_Admin::page_url() ) . '">' . esc_html__( 'Cancel', 'risaksin-service-bundle-pricing' ) . '</a>';
		echo '</p></form>';

		echo '<p class="description risaksin-intro">' . esc_html__( 'You can change everything afterwards: open the discount to set a different percentage per part, add services that must not be in the cart, or change its priority.', 'risaksin-service-bundle-pricing' ) . '</p>';
	}
}
