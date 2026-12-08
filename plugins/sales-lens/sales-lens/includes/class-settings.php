<?php
/**
 * Settings (Settings API).
 *
 * @package SalesLens
 */

namespace SalesLens;

defined( 'ABSPATH' ) || exit;

/**
 * Stores which statuses count as sales and the returning-customer lookup limit.
 */
class Settings {

	const OPTION = 'sales_lens_settings';
	const GROUP  = 'sales_lens';

	/**
	 * Statuses never counted by default (same as WooCommerce Analytics).
	 */
	const EXCLUDED_DEFAULT = array( 'pending', 'failed', 'cancelled', 'checkout-draft' );

	/**
	 * Register hooks.
	 */
	public function register() {
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'update_option_' . self::OPTION, array( 'SalesLens\\Plugin', 'flush_cache' ) );
	}

	/**
	 * Saved options merged with defaults.
	 *
	 * @return array
	 */
	public static function get() {
		$saved = get_option( self::OPTION, array() );
		return wp_parse_args(
			is_array( $saved ) ? $saved : array(),
			array(
				'statuses'         => array(),
				'customer_lookups' => 200,
				'ai_mode'          => 'auto',
			)
		);
	}

	/**
	 * AI mode: auto (site AI, else browser AI), site, browser or off.
	 *
	 * @return string
	 */
	public static function ai_mode() {
		$m = self::get()['ai_mode'];
		return in_array( $m, array( 'auto', 'site', 'browser', 'off' ), true ) ? $m : 'auto';
	}

	/**
	 * All order statuses without the wc- prefix.
	 *
	 * @return array slug => label
	 */
	public static function all_statuses() {
		$out = array();
		foreach ( wc_get_order_statuses() as $slug => $label ) {
			$key         = ( 0 === strpos( $slug, 'wc-' ) ) ? substr( $slug, 3 ) : $slug;
			$out[ $key ] = $label;
		}
		unset( $out['checkout-draft'] );
		return $out;
	}

	/**
	 * Statuses counted as sales.
	 *
	 * @return string[]
	 */
	public static function statuses() {
		$opt      = self::get();
		$statuses = ! empty( $opt['statuses'] ) ? (array) $opt['statuses'] : array_diff( array_keys( self::all_statuses() ), self::EXCLUDED_DEFAULT );
		/**
		 * Filter which order statuses count as sales.
		 *
		 * @param string[] $statuses Status slugs without "wc-".
		 */
		$statuses = (array) apply_filters( 'sales_lens_order_statuses', array_values( $statuses ) );
		$statuses = array_values( array_unique( array_map( 'sanitize_key', $statuses ) ) );
		sort( $statuses );
		return $statuses;
	}

	/**
	 * Max customers checked for "returning" per report (each check is one small query).
	 *
	 * @return int
	 */
	public static function customer_lookups() {
		$opt = self::get();
		return (int) apply_filters( 'sales_lens_customer_lookups', max( 0, min( 2000, (int) $opt['customer_lookups'] ) ) );
	}

	/**
	 * Register setting + fields.
	 */
	public function register_settings() {
		register_setting(
			self::GROUP,
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => array(),
			)
		);

		add_settings_section( 'sales_lens_main', __( 'Report settings', 'sales-lens' ), '__return_false', self::GROUP );

		add_settings_field( 'statuses', __( 'Count orders with status', 'sales-lens' ), array( $this, 'field_statuses' ), self::GROUP, 'sales_lens_main' );
		add_settings_field( 'ai_mode', __( 'AI summary', 'sales-lens' ), array( $this, 'field_ai' ), self::GROUP, 'sales_lens_main' );
		add_settings_field( 'customer_lookups', __( 'Returning-customer checks', 'sales-lens' ), array( $this, 'field_lookups' ), self::GROUP, 'sales_lens_main' );
	}

	/**
	 * Sanitize.
	 *
	 * @param mixed $in Input.
	 * @return array
	 */
	public function sanitize( $in ) {
		$in      = is_array( $in ) ? $in : array();
		$valid   = array_keys( self::all_statuses() );
		$picked  = isset( $in['statuses'] ) ? array_map( 'sanitize_key', (array) $in['statuses'] ) : array();
		$picked  = array_values( array_intersect( $picked, $valid ) );
		$lookups = isset( $in['customer_lookups'] ) ? absint( $in['customer_lookups'] ) : 200;
		$ai      = isset( $in['ai_mode'] ) ? sanitize_key( $in['ai_mode'] ) : 'auto';
		return array(
			'statuses'         => $picked,
			'customer_lookups' => min( 2000, $lookups ),
			'ai_mode'          => in_array( $ai, array( 'auto', 'site', 'browser', 'off' ), true ) ? $ai : 'auto',
		);
	}

	/**
	 * Status checkboxes.
	 */
	public function field_statuses() {
		$current = self::statuses();
		foreach ( self::all_statuses() as $slug => $label ) {
			printf(
				'<label style="display:inline-block;min-width:160px;margin:0 12px 6px 0"><input type="checkbox" name="%1$s[statuses][]" value="%2$s" %3$s> %4$s</label>',
				esc_attr( self::OPTION ),
				esc_attr( $slug ),
				checked( in_array( $slug, $current, true ), true, false ),
				esc_html( $label )
			);
		}
		echo '<p class="description">' . esc_html__( 'Default: everything except Pending payment, Failed and Cancelled (same as WooCommerce Analytics). Leave all unticked to restore the default.', 'sales-lens' ) . '</p>';
	}

	/**
	 * AI mode field + live status.
	 */
	public function field_ai() {
		$opts = array(
			'auto'    => __( 'Automatic – use site AI when available, otherwise browser AI (recommended)', 'sales-lens' ),
			'site'    => __( 'Site AI only (WordPress 7.0+ AI Client)', 'sales-lens' ),
			'browser' => __( 'Browser AI only (Chrome on-device, data stays on the computer)', 'sales-lens' ),
			'off'     => __( 'Off – free rule-based insights only', 'sales-lens' ),
		);
		$cur  = self::ai_mode();
		foreach ( $opts as $k => $label ) {
			printf( '<label style="display:block;margin-bottom:4px"><input type="radio" name="%1$s[ai_mode]" value="%2$s" %3$s> %4$s</label>', esc_attr( self::OPTION ), esc_attr( $k ), checked( $cur, $k, false ), esc_html( $label ) );
		}
		$st  = Insights::ai_status()['site'];
		$msg = array(
			'ready'       => __( 'Site AI: ready – a provider is connected.', 'sales-lens' ),
			/* translators: 1: WordPress version, 2: PHP version */
			'wp_old'      => sprintf( __( 'Site AI: needs WordPress 7.0+ (PHP 7.4+). This site runs WordPress %1$s on PHP %2$s. It switches on by itself after you update and connect a provider.', 'sales-lens' ), $st['wp_version'], $st['php_version'] ),
			'no_provider' => __( 'Site AI: WordPress AI Client found – connect a provider under Settings → Connectors.', 'sales-lens' ),
			'no_client'   => __( 'Site AI: the WordPress AI Client is not available on this site.', 'sales-lens' ),
			'disabled'    => __( 'Site AI: turned off by the option above.', 'sales-lens' ),
		);
		echo '<p class="description">' . esc_html( $msg[ $st['reason'] ] ) . ' ' . esc_html__( 'Browser AI availability is shown on the report screen (desktop Chrome 138+ over HTTPS).', 'sales-lens' ) . '</p>';
	}

	/**
	 * Lookup cap field.
	 */
	public function field_lookups() {
		printf(
			'<input type="number" min="0" max="2000" step="10" name="%1$s[customer_lookups]" value="%2$d" class="small-text">',
			esc_attr( self::OPTION ),
			(int) self::get()['customer_lookups']
		);
		echo '<p class="description">' . esc_html__( 'How many customers per report are checked for earlier orders (new vs returning). Above this the split is estimated from that sample. Lower it on slow servers.', 'sales-lens' ) . '</p>';
	}
}
