<?php
/**
 * PersoNailit admin menu's "Global Settings" tab: the personalization
 * box's appearance (title, colors, padding, border radius) and the
 * default "required" value when a new element is created on a
 * product.
 *
 * @package PersoNailit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Self-registers on the 'personailit_admin_tabs' filter (see
 * PersoNailit_Admin_Menu), the same way
 * PersoNailit_Products::add_product_tab() already does for the
 * product tab — the menu class never needs to know this tab exists.
 *
 * The fields saved here do NOT yet feed frontend.css (that's for
 * later, if/when the design system starts reading these values via
 * inline custom properties); for now this class only saves/reads via
 * PersoNailit_Settings::get_global_settings()/save_global_settings().
 */
class PersoNailit_Admin_Global_Settings {

	const NONCE_ACTION = 'personailit_save_global_settings';
	const NONCE_NAME   = 'personailit_global_settings_nonce';
	const SUBMIT_NAME  = 'personailit_global_settings_submit';

	/**
	 * Register hooks.
	 */
	public function __construct() {
		add_filter( 'personailit_admin_tabs', array( $this, 'register_tab' ) );
		add_action( 'admin_init', array( $this, 'maybe_save' ) );
	}

	/**
	 * Registers this tab on the central filter, in the format
	 * PersoNailit_Admin_Menu::get_registered_tabs() expects.
	 *
	 * @param array $tabs Tabs already registered by other classes.
	 * @return array
	 */
	public function register_tab( $tabs ) {

		$tabs[] = array(
			'label'           => __( 'Global Settings', 'personailit' ),
			'target'          => 'global-settings',
			'priority'        => 10,
			'render_callback' => array( $this, 'render' ),
		);

		return $tabs;
	}

	/**
	 * Factory default values — used to pre-populate the form when
	 * nothing is saved yet, and as sanitize()'s fallback when a
	 * submitted value is invalid.
	 *
	 * @return array
	 */
	public static function get_defaults() {
		return array(
			'background_color'       => '#ffffff',
			'accent_color'           => '#c2185b',
			'show_box_title'         => 'yes',
			'box_title'              => __( 'Personalize this product', 'personailit' ),
			'box_title_font_size'    => 12,
			'box_padding'            => 22,
			'border_radius'          => 10,
			'required_by_default'    => 'no',
			'cart_details_label'     => 'PersoNailit',
			'cart_details_color'     => '#2271b1',
			'cart_details_font_size' => 13,
			'listing_swatches'       => 'no',
			'listing_swatch_size'    => 16,
			'listing_swatches_max'   => 5,
			'listing_elements_max'   => 3,
			'listing_sheet_height'   => 40,
			'product_dock'           => 'no',
			'product_dock_height'    => 40,
		);
	}

	/**
	 * Field definitions in the same format PersoNailit_Field_Renderer
	 * already consumes (id/name/label/type/description). Naming
	 * convention: id => 'personailit_global_{key}', name =>
	 * 'personailit_global_settings[{key}]'.
	 *
	 * @return array List of fields (not keyed — display order is the one defined here).
	 */
	public static function get_fields() {

		return array(
			array(
				'key'         => 'background_color',
				'id'          => 'personailit_global_background_color',
				'name'        => 'personailit_global_settings[background_color]',
				'label'       => __( 'Box Background Color', 'personailit' ),
				'type'        => 'text',
				'description' => __( 'Hex color, e.g. #ffffff. Used as the personalization box background.', 'personailit' ),
			),
			array(
				'key'         => 'accent_color',
				'id'          => 'personailit_global_accent_color',
				'name'        => 'personailit_global_settings[accent_color]',
				'label'       => __( 'Box Accent Color', 'personailit' ),
				'type'        => 'text',
				'description' => __( 'Hex color used for highlights, selected states and buttons.', 'personailit' ),
			),
			array(
				'type'        => 'field_group',
				'label'       => __( 'Box Title', 'personailit' ),
				'description' => __( 'Heading shown above the personalization fields on the product page. Uncheck "Show" to hide it entirely.', 'personailit' ),
				'fields'      => array(
					array(
						'key'     => 'show_box_title',
						'id'      => 'personailit_global_show_box_title',
						'name'    => 'personailit_global_settings[show_box_title]',
						'type'    => 'checkbox',
						'label'   => __( 'Show', 'personailit' ),
						'cbvalue' => 'yes',
					),
					array(
						'key'         => 'box_title',
						'id'          => 'personailit_global_box_title',
						'name'        => 'personailit_global_settings[box_title]',
						'type'        => 'text',
						'placeholder' => __( 'Title text', 'personailit' ),
					),
					array(
						'key'               => 'box_title_font_size',
						'id'                => 'personailit_global_box_title_font_size',
						'name'              => 'personailit_global_settings[box_title_font_size]',
						'type'              => 'number',
						'label'             => __( 'Font size (px)', 'personailit' ),
						'custom_attributes' => array( 'min' => '8' ),
					),
				),
			),
			array(
				'key'         => 'box_padding',
				'id'          => 'personailit_global_box_padding',
				'name'        => 'personailit_global_settings[box_padding]',
				'label'       => __( 'Box Padding (px)', 'personailit' ),
				'type'        => 'number',
				'description' => __( 'Inner padding of the personalization box, in pixels.', 'personailit' ),
			),
			array(
				'key'         => 'border_radius',
				'id'          => 'personailit_global_border_radius',
				'name'        => 'personailit_global_settings[border_radius]',
				'label'       => __( 'Border Radius (px)', 'personailit' ),
				'type'        => 'number',
				'description' => __( 'Corner rounding of the personalization box, in pixels.', 'personailit' ),
			),
			array(
				'key'         => 'required_by_default',
				'id'          => 'personailit_global_required_by_default',
				'name'        => 'personailit_global_settings[required_by_default]',
				'label'       => __( 'Require Elements By Default', 'personailit' ),
				'type'        => 'checkbox',
				'description' => __( 'New elements added to a product start as required when this is checked.', 'personailit' ),
			),
			array(
				'type'        => 'field_group',
				'label'       => __( 'Cart Details Button', 'personailit' ),
				'description' => __( 'Button that shows/hides a cart item\'s personalization in the cart, checkout and mini-cart.', 'personailit' ),
				'fields'      => array(
					array(
						'key'         => 'cart_details_label',
						'id'          => 'personailit_global_cart_details_label',
						'name'        => 'personailit_global_settings[cart_details_label]',
						'type'        => 'text',
						'label'       => __( 'Text', 'personailit' ),
						'placeholder' => 'PersoNailit',
					),
					array(
						'key'   => 'cart_details_color',
						'id'    => 'personailit_global_cart_details_color',
						'name'  => 'personailit_global_settings[cart_details_color]',
						'type'  => 'color',
						'label' => __( 'Color', 'personailit' ),
					),
					array(
						'key'               => 'cart_details_font_size',
						'id'                => 'personailit_global_cart_details_font_size',
						'name'              => 'personailit_global_settings[cart_details_font_size]',
						'type'              => 'number',
						'label'             => __( 'Font size (px)', 'personailit' ),
						'custom_attributes' => array( 'min' => '8' ),
					),
				),
			),
			array(
				'type'        => 'field_group',
				'label'       => __( 'Shop Listing Swatches', 'personailit' ),
				'description' => __( 'Shows the personalization options (colors, boxes...) on each product image in the shop and category pages, to preview them before opening the product. "Max visible": options per element when its list is open. "Max elements": elements per product. "Phone panel height": how much of the screen the phone panel takes when the options of a card are opened.', 'personailit' ),
				'fields'      => array(
					array(
						'key'     => 'listing_swatches',
						'id'      => 'personailit_global_listing_swatches',
						'name'    => 'personailit_global_settings[listing_swatches]',
						'type'    => 'checkbox',
						'label'   => __( 'Show', 'personailit' ),
						'cbvalue' => 'yes',
					),
					array(
						'key'               => 'listing_swatch_size',
						'id'                => 'personailit_global_listing_swatch_size',
						'name'              => 'personailit_global_settings[listing_swatch_size]',
						'type'              => 'number',
						'label'             => __( 'Size (px)', 'personailit' ),
						'custom_attributes' => array( 'min' => '10' ),
					),
					array(
						'key'               => 'listing_swatches_max',
						'id'                => 'personailit_global_listing_swatches_max',
						'name'              => 'personailit_global_settings[listing_swatches_max]',
						'type'              => 'number',
						'label'             => __( 'Max visible', 'personailit' ),
						'custom_attributes' => array( 'min' => '1' ),
					),
					array(
						'key'               => 'listing_elements_max',
						'id'                => 'personailit_global_listing_elements_max',
						'name'              => 'personailit_global_settings[listing_elements_max]',
						'type'              => 'number',
						'label'             => __( 'Max elements', 'personailit' ),
						'custom_attributes' => array( 'min' => '1' ),
					),
					array(
						'key'               => 'listing_sheet_height',
						'id'                => 'personailit_global_listing_sheet_height',
						'name'              => 'personailit_global_settings[listing_sheet_height]',
						'type'              => 'number',
						'label'             => __( 'Phone panel height (% of screen)', 'personailit' ),
						'custom_attributes' => array(
							'min' => '25',
							'max' => '90',
						),
					),
				),
			),
			array(
				'type'        => 'field_group',
				'label'       => __( 'Mobile Product Panel', 'personailit' ),
				'description' => __( 'On phones, keeps the personalization box within reach on the product page: docked at the bottom of the screen while the customer looks at the product images (it can be minimized to a slim bar), and back in its place once they scroll down to it. "Open height": how much of the screen the open panel takes at most (its content scrolls inside). Only touch screens up to 768px wide (phones, small tablets held upright); computers are not affected.', 'personailit' ),
				'fields'      => array(
					array(
						'key'     => 'product_dock',
						'id'      => 'personailit_global_product_dock',
						'name'    => 'personailit_global_settings[product_dock]',
						'type'    => 'checkbox',
						'label'   => __( 'Use on phones', 'personailit' ),
						'cbvalue' => 'yes',
					),
					array(
						'key'               => 'product_dock_height',
						'id'                => 'personailit_global_product_dock_height',
						'name'              => 'personailit_global_settings[product_dock_height]',
						'type'              => 'number',
						'label'             => __( 'Open height (% of screen)', 'personailit' ),
						'custom_attributes' => array(
							'min' => '25',
							'max' => '90',
						),
					),
				),
			),
		);
	}

	/**
	 * Validates the raw data submitted by the form, always returning a
	 * valid value per key (the factory default when the submitted
	 * value is invalid/missing).
	 *
	 * @param array $raw Raw data (already wp_unslash-ed).
	 * @return array
	 */
	public static function sanitize( $raw ) {

		$raw      = (array) $raw;
		$defaults = self::get_defaults();

		return array(
			'background_color'       => self::sanitize_color(
				isset( $raw['background_color'] ) ? $raw['background_color'] : '',
				$defaults['background_color']
			),
			'accent_color'           => self::sanitize_color(
				isset( $raw['accent_color'] ) ? $raw['accent_color'] : '',
				$defaults['accent_color']
			),
			'show_box_title'         => ! empty( $raw['show_box_title'] ) ? 'yes' : 'no',
			'box_title'              => self::sanitize_text(
				isset( $raw['box_title'] ) ? $raw['box_title'] : '',
				$defaults['box_title']
			),
			'box_title_font_size'    => self::sanitize_pixels(
				isset( $raw['box_title_font_size'] ) ? $raw['box_title_font_size'] : null,
				$defaults['box_title_font_size'],
				8
			),
			'box_padding'            => self::sanitize_pixels(
				isset( $raw['box_padding'] ) ? $raw['box_padding'] : null,
				$defaults['box_padding']
			),
			'border_radius'          => self::sanitize_pixels(
				isset( $raw['border_radius'] ) ? $raw['border_radius'] : null,
				$defaults['border_radius'],
				0
			),
			'required_by_default'    => ! empty( $raw['required_by_default'] ) ? 'yes' : 'no',
			'cart_details_label'     => self::sanitize_text(
				isset( $raw['cart_details_label'] ) ? $raw['cart_details_label'] : '',
				$defaults['cart_details_label']
			),
			'cart_details_color'     => self::sanitize_color(
				isset( $raw['cart_details_color'] ) ? $raw['cart_details_color'] : '',
				$defaults['cart_details_color']
			),
			'cart_details_font_size' => self::sanitize_pixels(
				isset( $raw['cart_details_font_size'] ) ? $raw['cart_details_font_size'] : null,
				$defaults['cart_details_font_size'],
				8
			),
			'listing_swatches'       => ! empty( $raw['listing_swatches'] ) ? 'yes' : 'no',
			'listing_swatch_size'    => self::sanitize_pixels(
				isset( $raw['listing_swatch_size'] ) ? $raw['listing_swatch_size'] : null,
				$defaults['listing_swatch_size'],
				10
			),
			'listing_swatches_max'   => self::sanitize_pixels(
				isset( $raw['listing_swatches_max'] ) ? $raw['listing_swatches_max'] : null,
				$defaults['listing_swatches_max'],
				1
			),
			'listing_elements_max'   => self::sanitize_pixels(
				isset( $raw['listing_elements_max'] ) ? $raw['listing_elements_max'] : null,
				$defaults['listing_elements_max'],
				1
			),
			// A share of the screen (%), kept between 25 and 90.
			'listing_sheet_height'   => isset( $raw['listing_sheet_height'] ) && is_numeric( $raw['listing_sheet_height'] )
				? max( 25, min( 90, (int) $raw['listing_sheet_height'] ) )
				: $defaults['listing_sheet_height'],
			'product_dock'           => ! empty( $raw['product_dock'] ) ? 'yes' : 'no',
			// A share of the screen (%), kept between 25 and 90.
			'product_dock_height'    => isset( $raw['product_dock_height'] ) && is_numeric( $raw['product_dock_height'] )
				? max( 25, min( 90, (int) $raw['product_dock_height'] ) )
				: $defaults['product_dock_height'],
		);
	}

	/**
	 * Validates a free-text field, falling back to the factory default
	 * if empty (never saves an empty title).
	 *
	 * @param mixed  $value    Submitted value.
	 * @param string $fallback Factory default for this key.
	 * @return string
	 */
	private static function sanitize_text( $value, $fallback ) {

		$value = is_string( $value ) ? sanitize_text_field( $value ) : '';

		return '' !== $value ? $value : $fallback;
	}

	/**
	 * Validates a hex color, falling back to the factory default if
	 * invalid or empty (never saves an empty/broken color).
	 *
	 * @param mixed  $value    Submitted value.
	 * @param string $fallback Factory default for this key.
	 * @return string
	 */
	private static function sanitize_color( $value, $fallback ) {

		$value = is_string( $value ) ? sanitize_text_field( $value ) : '';
		$color = sanitize_hex_color( $value );

		return $color ? $color : $fallback;
	}

	/**
	 * Validates a pixel value: a positive integer (or >= $minimum),
	 * falling back to the factory default if it's not numeric or too
	 * small.
	 *
	 * @param mixed $value    Submitted value.
	 * @param int   $fallback Factory default for this key.
	 * @param int   $minimum  Minimum accepted value (1 by default — a swatch/padding of 0 doesn't make sense).
	 * @return int
	 */
	private static function sanitize_pixels( $value, $fallback, $minimum = 1 ) {

		if ( ! is_numeric( $value ) ) {
			return $fallback;
		}

		$value = (int) $value;

		return $value >= $minimum ? $value : $fallback;
	}

	/**
	 * Processes the form submission, if any. Extracted from render() so
	 * it can run on admin_init (before any output), allowing a
	 * post-save redirect instead of resubmission on page refresh.
	 *
	 * @return void
	 */
	public function maybe_save() {

		if ( ! isset( $_POST[ self::SUBMIT_NAME ] ) ) {
			return;
		}

		check_admin_referer( self::NONCE_ACTION, self::NONCE_NAME );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$raw = isset( $_POST['personailit_global_settings'] ) ? wp_unslash( $_POST['personailit_global_settings'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing

		PersoNailit_Settings::save_global_settings( self::sanitize( $raw ) );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'    => PersoNailit_Admin_Menu::PAGE_SLUG,
					'tab'     => 'global-settings',
					'updated' => '1',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Renders the form. Called by the render_callback registered in
	 * register_tab() — no arguments, as PersoNailit_Admin_Menu expects.
	 *
	 * @return void
	 */
	public function render() {

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		if ( ! empty( $_GET['updated'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Global settings saved.', 'personailit' ) . '</p></div>';
		}

		$values = wp_parse_args( PersoNailit_Settings::get_global_settings(), self::get_defaults() );

		$renderer = new PersoNailit_Field_Renderer();

		echo '<form method="post">';

		wp_nonce_field( self::NONCE_ACTION, self::NONCE_NAME );

		foreach ( self::get_fields() as $field ) {
			$renderer->render( $field, $values );
		}

		submit_button( __( 'Save Global Settings', 'personailit' ), 'primary', self::SUBMIT_NAME );

		echo '</form>';
	}
}
