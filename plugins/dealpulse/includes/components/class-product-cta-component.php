<?php
/**
 * Optional product page description + button (Elements → Product page extras).
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lightweight product CTA block on single product pages.
 */
class WPEXT_Dealpulse_Product_Cta_Component {

	/**
	 * Summary.
	 * @return void
	 */
	public function init() {
		add_action( 'wp', array( $this, 'maybe_hook_product' ) );
	}

	/**
	 * Summary.
	 * @return void
	 */
	public function maybe_hook_product() {
		if ( wpext_dealpulse_should_skip_storefront_runtime() ) {
			return;
		}

		$product = WPEXT_Dealpulse_Theme_Helper::get_viewing_product();
		if ( ! $product ) {
			return;
		}

		$product_id = (int) $product->get_id();
		$deal   = WPEXT_Dealpulse_Deal_Engine::get_matched_deal_for_product( $product_id );
		if ( ! $deal ) {
			return;
		}

		$elements = $deal['settings']['elements'] ?? array();
		if ( ( $elements['product_cta_visibility'] ?? 'hide' ) !== 'show' ) {
			return;
		}

		$position = $elements['product_cta_position'] ?? 'below_price';
		if ( 'none' === $position ) {
			return;
		}

		$hook = WPEXT_Dealpulse_Theme_Helper::get_single_product_hook( $position );

		add_action(
			$hook['hook'],
			function () use ( $deal, $product_id ) {
				$this->render( $deal, $product_id );
			},
			$hook['priority']
		);
	}

	/**
	 * Summary.
	 * @param array<string, mixed> $deal Deal.
	 * @param int                  $product_id Product id.
	 * @return void
	 */
	public function render( $deal, $product_id ) {
		$config = WPEXT_Dealpulse_Component_Registry::build_product_cta_config(
			$deal['settings']['elements'] ?? array()
		);

		if ( empty( $config['visible'] ) ) {
			return;
		}

		$payload         = WPEXT_Dealpulse_Component_Registry::build_payload( $deal, $product_id );
		$merge_context   = WPEXT_Dealpulse_Merge_Tags::build_context( $deal, $payload, $product_id );
		$description     = WPEXT_Dealpulse_Merge_Tags::replace( (string) ( $config['description'] ?? '' ), $merge_context );
		$description     = WPEXT_Dealpulse_Security::sanitize_storefront_html( $description );
		$button_label    = trim( WPEXT_Dealpulse_Merge_Tags::replace( (string) ( $config['button_label'] ?? '' ), $merge_context ) );
		$button_label    = sanitize_text_field( $button_label );
		$button_link     = esc_url( (string) ( $config['button_link'] ?? '' ) );
		$has_description = '' !== trim( wp_strip_all_tags( $description ) );
		$has_button      = '' !== $button_label && '' !== $button_link;

		if ( ! $has_description && ! $has_button ) {
			return;
		}

		WPEXT_Dealpulse_Template_Loader::render(
			'product-cta',
			array(
				'description'     => $description,
				'button_label'    => $button_label,
				'button_link'     => $button_link,
				'has_description' => $has_description,
				'has_button'      => $has_button,
			)
		);
	}
}
