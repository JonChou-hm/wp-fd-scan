<?php
/**
 * Settings storage, defaults and sanitising.
 *
 * Everything lives in one option, aeff_settings. It is autoloaded because the
 * front end reads it on every page (container ID, consent defaults, events).
 *
 * @package AdEfficiency
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings for the Ad-Efficiency plugin.
 */
class AEFF_Settings {

	/**
	 * Option name.
	 */
	const OPTION = 'aeff_settings';

	/**
	 * Settings group used by the Settings API (options.php).
	 */
	const GROUP = 'aeff_settings_group';

	/**
	 * Accepted Google Tag Manager container ID format.
	 */
	const CONTAINER_PATTERN = '/^GTM-[A-Z0-9]{4,12}$/';

	/**
	 * Highest accepted wait_for_update value in milliseconds.
	 */
	const MAX_WAIT = 10000;

	/**
	 * Lead retention in days: default, lowest and highest.
	 */
	const DEFAULT_RETENTION = 540;
	const MIN_RETENTION     = 90;
	const MAX_RETENTION     = 1095;

	/**
	 * Consent default modes.
	 */
	const CONSENT_REGIONAL = 'regional';
	const CONSENT_DENIED   = 'denied';
	const CONSENT_OFF      = 'off';

	/**
	 * Request-level cache of the merged settings.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Default values.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'container_id'             => '',
			'consent_mode'             => self::CONSENT_REGIONAL,
			'wait_for_update'          => 500,
			'ads_data_redaction'       => true,
			'url_passthrough'          => false,
			'wc_events'                => true,
			'coupon_codes'             => true,
			'item_id'                  => 'sku',
			'skip_roles'               => array(),
			'lead_capture'             => false,
			'lead_retention_days'      => self::DEFAULT_RETENTION,
			'lead_conversion_statuses' => array( 'customer' ),
			'lead_currency'            => '',
			'product_content'          => false,
			'pages'                    => false,
			'page_tests'               => false,
		);
	}

	/**
	 * Current settings merged with defaults.
	 *
	 * @return array
	 */
	public static function all() {
		if ( null === self::$cache ) {
			$stored      = get_option( self::OPTION, array() );
			$stored      = is_array( $stored ) ? $stored : array();
			self::$cache = array_merge( self::defaults(), array_intersect_key( $stored, self::defaults() ) );
		}
		return self::$cache;
	}

	/**
	 * One setting.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Forget the request-level cache (after an update).
	 */
	public static function flush_cache() {
		self::$cache = null;
	}

	/**
	 * The settings changed (update_option_ fires only for a changed value):
	 * clear the page caches of the cache plugins that offer a way to, so
	 * cached pages do not keep the old container, consent defaults or event
	 * settings. WP Super Cache (on a network, only this site's pages), W3
	 * Total Cache (its page cache, not its object or database caches) and
	 * LiteSpeed Cache; any other page cache must be cleared by hand (readme
	 * FAQ).
	 */
	public static function purge_page_caches() {
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			if ( is_multisite() ) {
				wp_cache_clear_cache( get_current_blog_id() );
			} else {
				wp_cache_clear_cache();
			}
		}
		if ( function_exists( 'w3tc_flush_posts' ) ) {
			w3tc_flush_posts();
		}
		do_action( 'litespeed_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's own action to purge its cache.
	}

	/**
	 * The saved container ID, or an empty string.
	 *
	 * @return string
	 */
	public static function container_id() {
		$id = (string) self::get( 'container_id' );
		return preg_match( self::CONTAINER_PATTERN, $id ) ? $id : '';
	}

	/**
	 * Activation: create the option with autoload on, so the front end reads
	 * it from the autoloaded options instead of a separate query.
	 */
	public static function activate() {
		if ( false === get_option( self::OPTION, false ) ) {
			add_option( self::OPTION, self::defaults(), '', true );
		}
	}

	/**
	 * Register the option with the Settings API.
	 */
	public static function register() {
		register_setting(
			self::GROUP,
			self::OPTION,
			array(
				'type'              => 'object',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => self::defaults(),
				'show_in_rest'      => false,
			)
		);
		add_action( 'update_option_' . self::OPTION, array( __CLASS__, 'flush_cache' ) );
		add_action( 'add_option_' . self::OPTION, array( __CLASS__, 'flush_cache' ) );
	}

	/**
	 * Sanitize callback for the whole option.
	 *
	 * Unknown keys are dropped. An invalid container ID keeps the previous
	 * value and shows an error.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$defaults = self::defaults();
		$previous = self::all();
		$input    = is_array( $input ) ? $input : array();
		$clean    = array();

		// Container ID.
		$raw_id = isset( $input['container_id'] ) ? strtoupper( trim( sanitize_text_field( (string) $input['container_id'] ) ) ) : '';
		if ( '' === $raw_id || preg_match( self::CONTAINER_PATTERN, $raw_id ) ) {
			$clean['container_id'] = $raw_id;
		} else {
			$clean['container_id'] = (string) $previous['container_id'];
			add_settings_error(
				self::OPTION,
				'aeff_container_id',
				__( 'The Tag Manager container ID must look like GTM-XXXXXXX (GTM- followed by 4 to 12 letters or digits). The previous value was kept.', 'ad-efficiency' )
			);
		}

		// Consent defaults.
		$modes                 = array( self::CONSENT_REGIONAL, self::CONSENT_DENIED, self::CONSENT_OFF );
		$mode                  = isset( $input['consent_mode'] ) ? sanitize_key( $input['consent_mode'] ) : $defaults['consent_mode'];
		$clean['consent_mode'] = in_array( $mode, $modes, true ) ? $mode : $defaults['consent_mode'];

		$wait                     = isset( $input['wait_for_update'] ) ? absint( $input['wait_for_update'] ) : $defaults['wait_for_update'];
		$clean['wait_for_update'] = min( $wait, self::MAX_WAIT );

		// Checkboxes: absent means off. The form always posts this option as a whole.
		$clean['ads_data_redaction'] = ! empty( $input['ads_data_redaction'] );
		$clean['url_passthrough']    = ! empty( $input['url_passthrough'] );
		$clean['wc_events']          = ! empty( $input['wc_events'] );
		$clean['coupon_codes']       = ! empty( $input['coupon_codes'] );

		$item_id          = isset( $input['item_id'] ) ? sanitize_key( $input['item_id'] ) : $defaults['item_id'];
		$clean['item_id'] = in_array( $item_id, array( 'sku', 'id', 'gla' ), true ) ? $item_id : $defaults['item_id'];

		$known_roles = array_keys( wp_roles()->get_names() );
		$roles       = isset( $input['skip_roles'] ) && is_array( $input['skip_roles'] ) ? array_map( 'sanitize_key', $input['skip_roles'] ) : array();

		$clean['skip_roles'] = array_values( array_unique( array_intersect( $roles, $known_roles ) ) );

		// Leads.
		$clean['lead_capture'] = ! empty( $input['lead_capture'] );
		$days                  = isset( $input['lead_retention_days'] ) ? absint( $input['lead_retention_days'] ) : $defaults['lead_retention_days'];

		$clean['lead_retention_days']      = max( self::MIN_RETENTION, min( self::MAX_RETENTION, $days ) );
		$conversions                       = isset( $input['lead_conversion_statuses'] ) ? sanitize_key( is_array( $input['lead_conversion_statuses'] ) ? 'customer' : $input['lead_conversion_statuses'] ) : 'customer';
		$clean['lead_conversion_statuses'] = 'qualified_customer' === $conversions ? array( 'qualified', 'customer' ) : array( 'customer' );

		$currency = isset( $input['lead_currency'] ) ? strtoupper( trim( sanitize_text_field( (string) $input['lead_currency'] ) ) ) : '';
		if ( '' === $currency || preg_match( '/^[A-Z]{3}$/', $currency ) ) {
			$clean['lead_currency'] = $currency;
		} else {
			$clean['lead_currency'] = (string) $previous['lead_currency'];
			add_settings_error(
				self::OPTION,
				'aeff_lead_currency',
				__( 'The lead currency must be a three letter ISO 4217 code, such as GBP, EUR or USD. The previous value was kept.', 'ad-efficiency' )
			);
		}

		// Product content (AEFF_Content): off until the owner turns it on.
		$clean['product_content'] = ! empty( $input['product_content'] );

		// Pages (AEFF_Pages): off until the owner turns them on.
		$clean['pages'] = ! empty( $input['pages'] );

		// Page tests (AEFF_Page_Tests): off until the owner turns them on.
		$clean['page_tests'] = ! empty( $input['page_tests'] );
		if ( ! $clean['page_tests'] && class_exists( 'AEFF_Page_Tests' ) ) {
			AEFF_Page_Tests::forget();
		}

		return $clean;
	}
}
