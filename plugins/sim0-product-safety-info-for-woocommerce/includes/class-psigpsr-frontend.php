<?php
/**
 * Storefront output.
 *
 * @package Product_Safety_Info_GPSR
 */

defined( 'ABSPATH' ) || exit;

/**
 * Shows product safety information in a product page tab.
 */
final class PSIGPSR_Frontend {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'woocommerce_product_tabs', array( __CLASS__, 'add_tab' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
	}

	/**
	 * Title for the tab and heading.
	 *
	 * @return string
	 */
	public static function title() {
		$title = (string) get_option( 'psigpsr_tab_title', '' );
		return '' !== trim( $title ) ? $title : __( 'Product safety', 'sim0-product-safety-info-for-woocommerce' );
	}

	/**
	 * Register the stylesheet.
	 *
	 * @return void
	 */
	public static function register_assets() {
		wp_register_style( 'psigpsr-frontend', PSIGPSR_URL . 'assets/css/frontend.css', array(), PSIGPSR_VERSION );
	}

	/**
	 * Add the product tab when there is something to show.
	 *
	 * @param array<int|string, mixed> $tabs Tabs.
	 * @return array<int|string, mixed>
	 */
	public static function add_tab( $tabs ) {
		global $product;

		if ( ! $product instanceof WC_Product || ! PSIGPSR_Data::get_resolved( $product ) ) {
			return $tabs;
		}

		$tabs['psigpsr_product_safety'] = array(
			'title'    => self::title(),
			'priority' => 35,
			'callback' => array( __CLASS__, 'render_tab' ),
		);
		return $tabs;
	}

	/**
	 * Tab callback.
	 *
	 * @return void
	 */
	public static function render_tab() {
		global $product;
		if ( $product instanceof WC_Product ) {
			echo self::render( $product, true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in render().
		}
	}

	/**
	 * Build the escaped HTML block.
	 *
	 * @param WC_Product $product      Product.
	 * @param bool       $show_heading Whether to print the heading.
	 * @return string
	 */
	public static function render( $product, $show_heading = true ) {
		$values = PSIGPSR_Data::get_resolved( $product );
		if ( ! $values ) {
			return '';
		}

		wp_enqueue_style( 'psigpsr-frontend' );

		$fields = PSIGPSR_Fields::get_fields();
		$groups = '';

		foreach ( PSIGPSR_Fields::get_groups() as $group => $group_label ) {
			$rows = '';
			foreach ( $fields as $key => $field ) {
				if ( $field['group'] !== $group || ! isset( $values[ $key ] ) ) {
					continue;
				}
				$formatted = self::format_value( $field['type'], $values[ $key ] );
				if ( '' === $formatted ) {
					continue;
				}
				$label = isset( $field['display_label'] ) && '' !== $field['display_label'] ? $field['display_label'] : $field['label'];
				$rows .= '<dt>' . esc_html( $label ) . '</dt><dd>' . $formatted . '</dd>';
			}
			if ( '' !== $rows ) {
				$groups .= '<div class="psigpsr-group psigpsr-group-' . esc_attr( $group ) . '"><h3>' . esc_html( $group_label ) . '</h3><dl>' . $rows . '</dl></div>';
			}
		}

		if ( '' === $groups ) {
			return '';
		}

		$html = '<section class="psigpsr-product-safety">';
		if ( $show_heading ) {
			$html .= '<h2 class="psigpsr-title">' . esc_html( self::title() ) . '</h2>';
		}
		$html .= $groups . '</section>';

		/**
		 * Filter the rendered product safety HTML.
		 *
		 * @since 1.0.0
		 *
		 * @param string     $html    HTML.
		 * @param WC_Product $product Product.
		 * @param array      $values  Resolved values.
		 */
		return (string) apply_filters( 'psigpsr_render_html', $html, $product, $values );
	}

	/**
	 * Format one value as escaped HTML.
	 *
	 * @param string $type  Field type.
	 * @param string $value Value.
	 * @return string
	 */
	public static function format_value( $type, $value ) {
		if ( 'url' === $type || ( 'email_or_url' === $type && preg_match( '#^https?://#i', $value ) ) ) {
			$url = esc_url( $value, array( 'http', 'https' ) );
			if ( '' === $url ) {
				// Not a usable link: show a contact as plain text, drop a broken document link.
				return 'url' === $type ? '' : esc_html( $value );
			}
			$label = 'url' === $type ? __( 'View document', 'sim0-product-safety-info-for-woocommerce' ) : $value;
			return '<a href="' . $url . '" rel="noopener nofollow" target="_blank">' . esc_html( $label ) . '</a>';
		}
		if ( 'email_or_url' === $type && is_email( $value ) ) {
			return '<a href="' . esc_url( 'mailto:' . antispambot( $value ) ) . '">' . esc_html( antispambot( $value ) ) . '</a>';
		}
		if ( 'textarea' === $type ) {
			return nl2br( esc_html( $value ), false );
		}
		return esc_html( $value );
	}
}
