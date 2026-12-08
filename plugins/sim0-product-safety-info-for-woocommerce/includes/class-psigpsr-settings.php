<?php
/**
 * Store-wide settings.
 *
 * @package Product_Safety_Info_GPSR
 */

defined( 'ABSPATH' ) || exit;

/**
 * Adds WooCommerce > Settings > Products > Product safety.
 */
final class PSIGPSR_Settings {

	/**
	 * Section id.
	 */
	const SECTION = 'psigpsr';

	/**
	 * Paid plugin on Gumroad (verified live before this commit).
	 */
	const PRO_URL = 'https://joesimo.gumroad.com/l/gpsr-product-safety';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'woocommerce_get_sections_products', array( __CLASS__, 'add_section' ) );
		add_filter( 'woocommerce_get_settings_products', array( __CLASS__, 'get_settings' ), 10, 2 );
		add_filter( 'plugin_action_links_' . plugin_basename( PSIGPSR_FILE ), array( __CLASS__, 'action_links' ) );
		add_action( 'woocommerce_admin_field_psigpsr_pro_card', array( __CLASS__, 'render_pro_card' ) );
		foreach ( PSIGPSR_Fields::get_defaultable_keys() as $key ) {
			add_filter( 'woocommerce_admin_settings_sanitize_option_' . PSIGPSR_Fields::OPTION_PREFIX . $key, array( __CLASS__, 'sanitize_default' ), 10, 3 );
		}
	}

	/**
	 * Settings page URL.
	 *
	 * @return string
	 */
	public static function url() {
		return admin_url( 'admin.php?page=wc-settings&tab=products&section=' . self::SECTION );
	}

	/**
	 * Add the section.
	 *
	 * @param array<int|string, mixed> $sections Sections.
	 * @return array<int|string, mixed>
	 */
	public static function add_section( $sections ) {
		$sections[ self::SECTION ] = __( 'Product safety', 'sim0-product-safety-info-for-woocommerce' );
		return $sections;
	}

	/**
	 * Settings for the section.
	 *
	 * @param array<int|string, mixed> $settings Settings.
	 * @param string                   $section  Current section.
	 * @return array<int|string, mixed>
	 */
	public static function get_settings( $settings, $section ) {
		if ( self::SECTION !== $section ) {
			return $settings;
		}

		$fields   = PSIGPSR_Fields::get_fields();
		$settings = array(
			array(
				'title' => __( 'Display', 'sim0-product-safety-info-for-woocommerce' ),
				'desc'  => self::status_html(),
				'type'  => 'title',
				'id'    => 'psigpsr_display',
			),
			array(
				'title'    => __( 'Tab title', 'sim0-product-safety-info-for-woocommerce' ),
				'id'       => 'psigpsr_tab_title',
				'type'     => 'text',
				'default'  => __( 'Product safety', 'sim0-product-safety-info-for-woocommerce' ),
				'desc_tip' => __( 'Title of the product page tab that shows the information.', 'sim0-product-safety-info-for-woocommerce' ),
			),
			array(
				'type' => 'sectionend',
				'id'   => 'psigpsr_display',
			),
			array(
				'title' => __( 'Store defaults', 'sim0-product-safety-info-for-woocommerce' ),
				'desc'  => __( 'Shown on any product that leaves a field empty. Fill these in once when most products share one manufacturer or EU responsible person. Variable, grouped and external products always show these defaults.', 'sim0-product-safety-info-for-woocommerce' ),
				'type'  => 'title',
				'id'    => 'psigpsr_defaults',
			),
		);

		$settings[] = array(
			'type' => 'sectionend',
			'id'   => 'psigpsr_defaults',
		);

		$defaultable = PSIGPSR_Fields::get_defaultable_keys();
		foreach ( PSIGPSR_Fields::get_groups() as $group => $group_label ) {
			$rows = array();
			foreach ( $defaultable as $key ) {
				if ( ! isset( $fields[ $key ] ) || $fields[ $key ]['group'] !== $group ) {
					continue;
				}
				$is_textarea = 'textarea' === $fields[ $key ]['type'];
				$row         = array(
					'title'    => isset( $fields[ $key ]['display_label'] ) && '' !== $fields[ $key ]['display_label'] ? $fields[ $key ]['display_label'] : $fields[ $key ]['label'],
					'desc_tip' => $fields[ $key ]['description'],
					'id'       => PSIGPSR_Fields::OPTION_PREFIX . $key,
					'type'     => $is_textarea ? 'textarea' : 'text',
					'default'  => '',
					'css'      => $is_textarea ? 'min-width: 400px; min-height: 6.5em;' : 'min-width: 400px;',
				);
				if ( $is_textarea ) {
					$row['custom_attributes'] = array( 'rows' => 4 );
				}
				$rows[] = $row;
			}
			if ( ! $rows ) {
				continue;
			}
			$settings[] = array(
				'title' => $group_label,
				'type'  => 'title',
				'id'    => 'psigpsr_defaults_' . $group,
			);
			$settings   = array_merge( $settings, $rows );
			$settings[] = array(
				'type' => 'sectionend',
				'id'   => 'psigpsr_defaults_' . $group,
			);
		}

		$settings[] = array(
			'title' => __( 'Data', 'sim0-product-safety-info-for-woocommerce' ),
			'type'  => 'title',
			'id'    => 'psigpsr_data',
		);
		$settings[] = array(
			'title'   => __( 'Remove data on uninstall', 'sim0-product-safety-info-for-woocommerce' ),
			'desc'    => __( 'Delete all product safety values and settings when the plugin is deleted.', 'sim0-product-safety-info-for-woocommerce' ),
			'id'      => 'psigpsr_remove_data',
			'type'    => 'checkbox',
			'default' => 'no',
		);
		$settings[] = array(
			'type' => 'sectionend',
			'id'   => 'psigpsr_data',
		);
		$settings[] = array(
			'type' => 'psigpsr_pro_card',
		);

		/**
		 * Filter the Product safety settings.
		 *
		 * @since 1.0.0
		 *
		 * @param array $settings Settings.
		 */
		return apply_filters( 'psigpsr_settings', $settings );
	}

	/**
	 * Short status line for the top of the settings page, with a link to see the result.
	 *
	 * @return string Escaped HTML.
	 */
	private static function status_html() {
		if ( ! PSIGPSR_Onboarding::is_configured() ) {
			return '<strong>' . esc_html__( 'Not showing yet.', 'sim0-product-safety-info-for-woocommerce' ) . '</strong> '
				. esc_html__( 'Fill in at least one store default below, for example your manufacturer name, and save. The Product safety tab then appears on your product pages.', 'sim0-product-safety-info-for-woocommerce' );
		}

		$html = '<strong>' . esc_html__( 'Showing on your product pages.', 'sim0-product-safety-info-for-woocommerce' ) . '</strong> ';
		$ids  = wc_get_products(
			array(
				'limit'   => 1,
				'status'  => 'publish',
				'orderby' => 'date',
				'order'   => 'DESC',
				'return'  => 'ids',
			)
		);
		if ( $ids ) {
			$html .= '<a href="' . esc_url( get_permalink( $ids[0] ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'View your newest product', 'sim0-product-safety-info-for-woocommerce' ) . '</a>';
		}
		return $html;
	}

	/**
	 * Sanitize a store default with the same rules as product values.
	 *
	 * @param mixed                    $value     Sanitized value from WooCommerce.
	 * @param array<int|string, mixed> $option    Option definition.
	 * @param mixed                    $raw_value Raw value.
	 * @return string
	 */
	public static function sanitize_default( $value, $option, $raw_value ) {
		$key = substr( (string) $option['id'], strlen( PSIGPSR_Fields::OPTION_PREFIX ) );
		return PSIGPSR_Fields::sanitize( $key, $raw_value );
	}

	/**
	 * Settings and Get Pro links on the Plugins screen.
	 *
	 * @param array<int|string, mixed> $links Links.
	 * @return array<int|string, mixed>
	 */
	public static function action_links( $links ) {
		$settings = '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'sim0-product-safety-info-for-woocommerce' ) . '</a>';
		$pro      = '<a href="' . esc_url( self::PRO_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Get Pro', 'sim0-product-safety-info-for-woocommerce' ) . '</a>';
		array_unshift( $links, $settings, $pro );
		return $links;
	}

	/**
	 * Static Get Pro card at the bottom of this plugin's settings section only.
	 *
	 * @return void
	 */
	public static function render_pro_card() {
		echo '<div class="psigpsr-pro-card" style="margin:16px 0 0;max-width:800px;padding:12px 16px;border:1px solid #c3c4c7;border-radius:4px;background:#fff;">';
		echo '<p style="margin:0 0 8px;">' . esc_html__( 'A separate paid plugin, GPSR Product Safety Info, is $59 a year and adds a product identifier for each variation, a position below the add to cart button, the Product Safety Info block, the [gpsr_product_safety] shortcode, and product safety columns in the WooCommerce CSV import and export.', 'sim0-product-safety-info-for-woocommerce' ) . '</p>';
		echo '<p style="margin:0;"><a class="button button-secondary" href="' . esc_url( self::PRO_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Get Pro', 'sim0-product-safety-info-for-woocommerce' ) . '</a></p>';
		echo '</div>';
	}
}
