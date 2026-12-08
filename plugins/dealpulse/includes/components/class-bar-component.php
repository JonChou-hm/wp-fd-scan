<?php
/**
 * Counter progress bar frontend component.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Inventory progress bar.
 */
class WPEXT_Dealpulse_Bar_Component {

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
		if ( ( $elements['bar_visibility'] ?? 'hide' ) !== 'show' ) {
			return;
		}

		$inventory = $deal['settings']['inventory'] ?? array();
		if ( ! WPEXT_Dealpulse_Inventory_Module::is_inventory_enabled( $inventory ) ) {
			return;
		}

		if ( ! WPEXT_Dealpulse_Inventory_Module::inventory_applies_to_product( $product, $deal, $inventory ) ) {
			return;
		}

		$position = $elements['bar_position'] ?? 'below_price';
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
		$payload = WPEXT_Dealpulse_Component_Registry::build_payload( $deal, $product_id );
		if ( empty( $payload['bar']['visible'] ) ) {
			return;
		}

		$bar = $payload['bar'];
		if ( ! WPEXT_Dealpulse_Device_Detect::should_show_on_device( $bar ) ) {
			return;
		}

		$percent         = (float) $bar['percent'];
		$edges           = isset( $bar['edges'] ) ? sanitize_key( (string) $bar['edges'] ) : 'rounded';
		$skin            = isset( $bar['skin'] ) ? sanitize_key( (string) $bar['skin'] ) : 'fill';
		$skin_slug       = self::get_bar_skin_class_slug( $skin );
		$radius          = self::get_bar_edge_radius( $edges );
		$border_style    = sanitize_key( (string) ( $bar['border_style'] ?? 'none' ) );
		$border_width    = max( 0, min( 20, (int) ( $bar['border_width'] ?? 0 ) ) );
		$has_wrap_border = 'none' !== $border_style && $border_width > 0;
		$style           = sprintf(
			'--wpext-dealpulse-bar-bg:%1$s;--wpext-dealpulse-bar-active:%2$s;--wpext-dealpulse-bar-height:%3$dpx;--wpext-dealpulse-bar-border:%4$s;--wpext-dealpulse-bar-border-width:%5$s;--wpext-dealpulse-bar-border-color:%6$s;--wpext-dealpulse-bar-radius:%7$s;',
			esc_attr( $bar['bg_color'] ),
			esc_attr( $bar['active_color'] ),
			(int) $bar['height'],
			esc_attr( $has_wrap_border ? $border_style : 'none' ),
			esc_attr( $has_wrap_border ? $border_width . 'px' : '0' ),
			esc_attr( $bar['border_color'] ?? '#cccccc' ),
			esc_attr( $radius )
		);

		$delay = isset( $bar['delay'] ) ? absint( $bar['delay'] ) : 0;

		$merge_context = WPEXT_Dealpulse_Merge_Tags::build_context( $deal, $payload, $product_id );

		$headline = trim( (string) ( $bar['headline'] ?? '' ) );
		if ( '' !== $headline ) {
			$headline = WPEXT_Dealpulse_Merge_Tags::replace( $headline, $merge_context );
		}

		$display_parts = WPEXT_Dealpulse_Merge_Tags::parse_display_text(
			$bar['display_text'],
			$merge_context,
			'{{counter_bar}}'
		);
		if ( 'full' === ( $display_parts['mode'] ?? '' ) && '' === ( $display_parts['text'] ?? '' ) ) {
			$display_parts = array(
				'mode' => 'full',
				'text' => sprintf(
					/* translators: 1: sold units, 2: goal units */
					__( '%1$d / %2$d sold', 'dealpulse' ),
					(int) $bar['sold'],
					(int) $bar['goal']
				),
			);
		}

		$fill_width = 'rtl' === ( $bar['direction'] ?? 'ltr' ) ? ( 100 - $percent ) : $percent;

		WPEXT_Dealpulse_Template_Loader::render(
			'bar',
			array(
				'bar'             => $bar,
				'headline'        => $headline,
				'display_parts'   => $display_parts,
				'fill_width'      => $fill_width,
				'style'           => $style,
				'delay'           => $delay,
				'edges'           => $edges,
				'skin'            => $skin,
				'skin_slug'       => $skin_slug,
				'has_wrap_border' => $has_wrap_border,
			),
			'lite'
		);
	}

	/**
	 * CSS class slug for bar skin (hyphenated for BEM modifiers).
	 *
	 * @param string $skin fill|stripe|stripe_animate.
	 * @return string
	 */
	public static function get_bar_skin_class_slug( $skin ) {
		$skin = sanitize_key( (string) $skin );

		if ( 'stripe_animate' === $skin ) {
			return 'stripe-animate';
		}

		if ( in_array( $skin, array( 'fill', 'stripe' ), true ) ) {
			return $skin;
		}

		return 'fill';
	}

	/**
	 * CSS class for bar fill stripe modifiers.
	 *
	 * @param string $skin fill|stripe|stripe_animate.
	 * @return string
	 */
	public static function get_bar_fill_skin_class( $skin ) {
		$skin = sanitize_key( (string) $skin );

		if ( 'stripe_animate' === $skin ) {
			return 'wpext-dealpulse-bar__fill--striped-animate';
		}

		if ( 'stripe' === $skin ) {
			return 'wpext-dealpulse-bar__fill--striped';
		}

		return '';
	}

	/**
	 * CSS border-radius for bar edge presets.
	 *
	 * @param string $edges rounded|smooth|sharp.
	 * @return string
	 */
	private static function get_bar_edge_radius( $edges ) {
		switch ( $edges ) {
			case 'sharp':
				return '0';
			case 'smooth':
				return '4px';
			default:
				return '999px';
		}
	}
}
