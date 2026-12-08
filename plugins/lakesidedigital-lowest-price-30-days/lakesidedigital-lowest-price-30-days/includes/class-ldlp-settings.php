<?php
/**
 * Settings section in WooCommerce > Settings > Products.
 *
 * @package LowestPrice30Days
 */

defined( 'ABSPATH' ) || exit;

/**
 * Plugin settings.
 */
class LDLP_Settings {

	const SECTION = 'ldlp';

	/**
	 * Hook into WooCommerce.
	 */
	public static function init() {
		add_filter( 'woocommerce_get_sections_products', array( __CLASS__, 'section' ) );
		add_filter( 'woocommerce_get_settings_products', array( __CLASS__, 'fields' ), 10, 2 );
	}

	/**
	 * Add the section.
	 *
	 * @param array $sections Sections.
	 * @return array
	 */
	public static function section( $sections ) {
		$sections[ self::SECTION ] = __( 'Lowest price', 'lakesidedigital-lowest-price-30-days' );
		return $sections;
	}

	/**
	 * Settings URL.
	 *
	 * @return string
	 */
	public static function url() {
		return admin_url( 'admin.php?page=wc-settings&tab=products&section=' . self::SECTION );
	}

	/**
	 * Settings fields of the section.
	 *
	 * @param array  $settings Settings.
	 * @param string $section  Current section.
	 * @return array
	 */
	public static function fields( $settings, $section ) {
		if ( self::SECTION !== $section ) {
			return $settings;
		}
		$fields   = array(
			array(
				'type'  => 'title',
				'id'    => 'ldlp_options',
				'title' => __( 'Lowest price of the last 30 days', 'lakesidedigital-lowest-price-30-days' ),
				'desc'  => __( 'Every price change of your products is recorded. When a product is on sale, the lowest price before the discount is shown next to it. Prices from before the plugin was activated are not known.', 'lakesidedigital-lowest-price-30-days' ),
			),
			array(
				'type'    => 'checkbox',
				'id'      => 'ldlp_enabled',
				'title'   => __( 'Show lowest price', 'lakesidedigital-lowest-price-30-days' ),
				'desc'    => __( 'Show the lowest price next to discounted products', 'lakesidedigital-lowest-price-30-days' ),
				'default' => 'yes',
			),
			array(
				'type'              => 'number',
				'id'                => 'ldlp_days',
				'title'             => __( 'Period (days)', 'lakesidedigital-lowest-price-30-days' ),
				'desc'              => __( 'The EU Omnibus Directive requires at least 30 days.', 'lakesidedigital-lowest-price-30-days' ),
				'default'           => '30',
				'custom_attributes' => array(
					'min'  => '1',
					'max'  => '365',
					'step' => '1',
				),
			),
			array(
				'type'     => 'text',
				'id'       => 'ldlp_text',
				'title'    => __( 'Text', 'lakesidedigital-lowest-price-30-days' ),
				/* translators: Placeholders in the setting, keep them in English. */
				'desc'     => __( 'Placeholders: {price} and {days}.', 'lakesidedigital-lowest-price-30-days' ),
				'default'  => self::default_text(),
				'css'      => 'min-width:420px;',
				'desc_tip' => false,
			),
			array(
				'type'    => 'checkbox',
				'id'      => 'ldlp_on_product',
				'title'   => __( 'Show on', 'lakesidedigital-lowest-price-30-days' ),
				'desc'    => __( 'Product pages (including each variation)', 'lakesidedigital-lowest-price-30-days' ),
				'default' => 'yes',
			),
			array(
				'type'    => 'checkbox',
				'id'      => 'ldlp_on_loop',
				'desc'    => __( 'Shop, category and search pages, related products', 'lakesidedigital-lowest-price-30-days' ),
				'default' => 'yes',
			),
			array(
				'type'    => 'checkbox',
				'id'      => 'ldlp_always',
				'title'   => __( 'Products without discount', 'lakesidedigital-lowest-price-30-days' ),
				'desc'    => __( 'Also show the lowest price when a product is not on sale', 'lakesidedigital-lowest-price-30-days' ),
				'default' => 'no',
			),
			array(
				'type'    => 'select',
				'id'      => 'ldlp_fallback',
				'title'   => __( 'No earlier price recorded', 'lakesidedigital-lowest-price-30-days' ),
				'desc'    => __( 'For discounts that started before the plugin recorded a price.', 'lakesidedigital-lowest-price-30-days' ),
				'default' => 'regular',
				'options' => array(
					'regular' => __( 'Show the regular price as lowest price', 'lakesidedigital-lowest-price-30-days' ),
					'hide'    => __( 'Show nothing', 'lakesidedigital-lowest-price-30-days' ),
				),
			),
			array(
				'type'              => 'number',
				'id'                => 'ldlp_keep_days',
				'title'             => __( 'Keep history (days)', 'lakesidedigital-lowest-price-30-days' ),
				'desc'              => __( 'Older price changes are deleted daily. The latest price of each product is always kept.', 'lakesidedigital-lowest-price-30-days' ),
				'default'           => '400',
				'custom_attributes' => array(
					'min'  => '60',
					'step' => '1',
				),
			),
			array(
				'type'    => 'checkbox',
				'id'      => 'ldlp_delete_on_uninstall',
				'title'   => __( 'Uninstall', 'lakesidedigital-lowest-price-30-days' ),
				'desc'    => __( 'Delete the price history and settings when the plugin is deleted', 'lakesidedigital-lowest-price-30-days' ),
				'default' => 'no',
			),
		);
		$fields   = apply_filters( 'ldlp_settings_fields', $fields );
		$fields[] = array(
			'type' => 'sectionend',
			'id'   => 'ldlp_options',
		);
		return $fields;
	}

	/**
	 * Default display text.
	 *
	 * @return string
	 */
	public static function default_text() {
		return __( 'Lowest price in the last {days} days before the discount: {price}', 'lakesidedigital-lowest-price-30-days' );
	}

	/**
	 * Option getter with "yes"/"no" handling.
	 *
	 * @param string $key     Option name without prefix.
	 * @param string $fallback Default.
	 * @return bool
	 */
	public static function on( $key, $fallback = 'yes' ) {
		return 'yes' === get_option( 'ldlp_' . $key, $fallback );
	}

	/**
	 * Period in days.
	 *
	 * @return int
	 */
	public static function days() {
		return max( 1, min( 365, (int) get_option( 'ldlp_days', 30 ) ) );
	}
}
