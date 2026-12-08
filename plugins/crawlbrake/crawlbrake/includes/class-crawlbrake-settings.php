<?php
/**
 * Settings storage and defaults.
 *
 * @package CrawlBrake
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings helper.
 */
class CrawlBrake_Settings {

	const OPTION = 'crawlbrake_settings';

	/**
	 * Policies a bot category can have.
	 *
	 * allow     – never interfere.
	 * expensive – block only expensive, uncacheable URLs (recommended).
	 * block     – block every front-end request.
	 */
	const POLICIES = array( 'allow', 'expensive', 'block' );

	/**
	 * Runtime cache.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'mode'               => 'enforce', // enforce | monitor.
			'policy_search'      => 'expensive',
			'policy_ai_search'   => 'expensive',
			'policy_ai_training' => 'expensive',
			'policy_seo'         => 'expensive',
			'policy_other'       => 'expensive',
			'policy_unknown'     => 'expensive',
			'protect_cart'       => 1,  // ?add-to-cart=, /cart, /checkout, wc-ajax.
			'protect_filters'    => 1,  // filter_*, query_type_*, min_price, orderby…
			'protect_search'     => 1,  // ?s=.
			'protect_comments'   => 1,  // ?replytocom=.
			'protect_params'     => 1,  // Requests with many query parameters.
			'max_params'         => 3,
			'robots_rules'       => 1,  // Add matching robots.txt rules.
			'block_status'       => 403,
			'allow_ips'          => '',
			'retention_days'     => 7,
			// Pro.
			'verify_search_bots' => 0,
			'rate_limit'         => 0,
			'rate_limit_per_min' => 60,
			'custom_rules'       => '',
			'weekly_report'      => 0,
			'report_email'       => '',
		);
	}

	/**
	 * Get all settings.
	 *
	 * @return array
	 */
	public static function all() {
		if ( null === self::$cache ) {
			$stored      = get_option( self::OPTION, array() );
			self::$cache = wp_parse_args( is_array( $stored ) ? $stored : array(), self::defaults() );
		}
		return self::$cache;
	}

	/**
	 * Get a single setting.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Save settings.
	 *
	 * @param array $values Values.
	 */
	public static function save( array $values ) {
		update_option( self::OPTION, $values, true );
		self::$cache = null;
	}

	/**
	 * Sanitize settings submitted from the admin screen.
	 *
	 * @param array $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$defaults = self::defaults();
		$current  = self::all();
		$out      = array();
		$input    = is_array( $input ) ? $input : array();

		$out['mode'] = ( isset( $input['mode'] ) && 'monitor' === $input['mode'] ) ? 'monitor' : 'enforce';

		foreach ( array_keys( CrawlBrake_Bots::categories() ) as $cat ) {
			$key         = 'policy_' . $cat;
			$val         = isset( $input[ $key ] ) ? sanitize_key( $input[ $key ] ) : $defaults[ $key ];
			$out[ $key ] = in_array( $val, self::POLICIES, true ) ? $val : $defaults[ $key ];
		}
		// Never allow fully blocking verified search engines from the free UI by accident.
		if ( 'block' === $out['policy_search'] && empty( $input['confirm_block_search'] ) ) {
			$out['policy_search'] = 'expensive';
		}

		foreach ( array( 'protect_cart', 'protect_filters', 'protect_search', 'protect_comments', 'protect_params', 'robots_rules' ) as $flag ) {
			$out[ $flag ] = empty( $input[ $flag ] ) ? 0 : 1;
		}

		$out['max_params']   = isset( $input['max_params'] ) ? max( 1, min( 20, absint( $input['max_params'] ) ) ) : $defaults['max_params'];
		$status              = isset( $input['block_status'] ) ? absint( $input['block_status'] ) : 403;
		$out['block_status'] = in_array( $status, array( 403, 410, 429 ), true ) ? $status : 403;

		$ips = isset( $input['allow_ips'] ) ? explode( "\n", (string) $input['allow_ips'] ) : array();
		$ips = array_filter( array_map( 'trim', $ips ), array( 'CrawlBrake_Request', 'is_valid_ip_or_cidr' ) );
		$out['allow_ips'] = implode( "\n", $ips );

		$out['retention_days'] = isset( $input['retention_days'] ) ? max( 1, min( 365, absint( $input['retention_days'] ) ) ) : 7;

		// Pro settings are kept as-is when Pro is inactive so a lapsed licence
		// doesn't wipe configuration.
		if ( crawlbrake_is_pro() ) {
			$out['verify_search_bots'] = empty( $input['verify_search_bots'] ) ? 0 : 1;
			$out['rate_limit']         = empty( $input['rate_limit'] ) ? 0 : 1;
			$out['rate_limit_per_min'] = isset( $input['rate_limit_per_min'] ) ? max( 5, min( 10000, absint( $input['rate_limit_per_min'] ) ) ) : 60;
			$out['custom_rules']       = isset( $input['custom_rules'] ) ? self::sanitize_rules( $input['custom_rules'] ) : '';
			$out['weekly_report']      = empty( $input['weekly_report'] ) ? 0 : 1;
			$out['report_email']       = isset( $input['report_email'] ) ? sanitize_email( $input['report_email'] ) : '';
		} else {
			foreach ( array( 'verify_search_bots', 'rate_limit', 'rate_limit_per_min', 'custom_rules', 'weekly_report', 'report_email' ) as $k ) {
				$out[ $k ] = $current[ $k ];
			}
		}

		self::$cache = null;
		return $out;
	}

	/**
	 * Keep only non-empty custom rule lines (one URL pattern per line, `*` wildcard).
	 *
	 * @param string $raw Raw textarea.
	 * @return string
	 */
	private static function sanitize_rules( $raw ) {
		$lines = array_filter( array_map( 'trim', explode( "\n", (string) $raw ) ) );
		$lines = array_map( 'sanitize_text_field', $lines );
		return implode( "\n", array_slice( $lines, 0, 200 ) );
	}
}
