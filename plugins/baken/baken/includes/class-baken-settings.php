<?php
/**
 * Settings storage and defaults.
 *
 * @package Baken
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Wraps the single `baken_settings` option.
 */
class BAKEN_Settings {

	const OPTION = 'baken_settings';

	/**
	 * Per-request cache.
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
			// llms.txt.
			'llms_enabled'       => 1,
			'llms_full_enabled'  => 1,
			'llms_post_types'    => array( 'page', 'post' ),
			'llms_limit'         => 50,
			'llms_full_limit'    => 30,
			'llms_summary'       => '',
			'llms_details'       => '',
			// Crawlers.
			'blocked_bots'       => array(),
			'enforce_block'      => 0,
			'robots_llms_hint'   => 1,
			// Schema.
			'schema_enabled'     => 1,
			'schema_force'       => 0,
			'org_type'           => 'Organization',
			'org_name'           => '',
			'org_logo'           => '',
			'org_same_as'        => '',
			// Content check.
			'check_rules_off'    => array(),
			'check_pending_days' => 14,
			'check_stale_months' => 12,
			'check_post_types'   => array(),
			'check_age_scope'    => 'pages',
			'check_age_cats'     => array(),
			'check_phrases'      => '',
			// AI referral traffic.
			'ref_enabled'        => 1,
			// Logging.
			'log_enabled'        => 1,
			'log_retention'      => 90,
		);
	}

	/**
	 * All settings merged with defaults.
	 *
	 * @return array
	 */
	public static function all() {
		if ( null === self::$cache ) {
			$saved       = get_option( self::OPTION, array() );
			self::$cache = wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
		}
		return self::$cache;
	}

	/**
	 * Get one setting.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Drop the per-request cache (after saving).
	 */
	public static function flush_cache() {
		self::$cache = null;
	}

	/**
	 * Sanitize the whole settings array coming from the settings form.
	 *
	 * Fields from tabs that were not submitted keep their stored values.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$current = self::all();
		$input   = is_array( $input ) ? $input : array();
		$tab     = isset( $input['_tab'] ) ? sanitize_key( $input['_tab'] ) : '';

		// Without a tab (WordPress runs the callback a second time when the option is first
		// created, or the option is saved from code): validate every field.
		if ( '' === $tab ) {
			return self::clean( wp_parse_args( $input, $current ) );
		}

		$out = $current;

		if ( 'llms' === $tab ) {
			$out['llms_enabled']      = empty( $input['llms_enabled'] ) ? 0 : 1;
			$out['llms_full_enabled'] = empty( $input['llms_full_enabled'] ) ? 0 : 1;
			$types                    = isset( $input['llms_post_types'] ) ? (array) $input['llms_post_types'] : array();
			$public_types             = get_post_types( array( 'public' => true ) );
			$out['llms_post_types']   = array_values( array_intersect( array_map( 'sanitize_key', $types ), $public_types ) );
			$out['llms_limit']        = min( 500, max( 1, absint( $input['llms_limit'] ?? 50 ) ) );
			$out['llms_full_limit']   = min( 200, max( 1, absint( $input['llms_full_limit'] ?? 30 ) ) );
			$out['llms_summary']      = sanitize_text_field( wp_unslash( $input['llms_summary'] ?? '' ) );
			$out['llms_details']      = sanitize_textarea_field( wp_unslash( $input['llms_details'] ?? '' ) );
		}

		if ( 'bots' === $tab ) {
			$known                   = array_keys( BAKEN_Bots::all() );
			$blocked                 = isset( $input['blocked_bots'] ) ? (array) $input['blocked_bots'] : array();
			$out['blocked_bots']     = array_values( array_intersect( array_map( 'sanitize_key', $blocked ), $known ) );
			$out['enforce_block']    = empty( $input['enforce_block'] ) ? 0 : 1;
			$out['robots_llms_hint'] = empty( $input['robots_llms_hint'] ) ? 0 : 1;
			$out['log_enabled']      = empty( $input['log_enabled'] ) ? 0 : 1;
			$out['log_retention']    = min( 365, max( 7, absint( $input['log_retention'] ?? 90 ) ) );
		}

		if ( 'content' === $tab ) {
			$on                        = isset( $input['check_rules_on'] ) ? array_map( 'sanitize_key', (array) $input['check_rules_on'] ) : array();
			$out['check_rules_off']    = array_values( array_diff( array_keys( BAKEN_Watchdog::rules() ), $on ) );
			$days                      = absint( $input['check_pending_days'] ?? 14 );
			$out['check_pending_days'] = in_array( $days, array( 7, 14, 30, 60 ), true ) ? $days : 14;
			$months                    = absint( $input['check_stale_months'] ?? 12 );
			$out['check_stale_months'] = in_array( $months, array( 6, 12, 24 ), true ) ? $months : 12;
			$out['check_phrases']      = sanitize_textarea_field( wp_unslash( $input['check_phrases'] ?? '' ) );
			$public                    = array_keys( get_post_types( array( 'public' => true ) ) );
			$out['check_post_types']   = array_values( array_intersect( array_map( 'sanitize_key', (array) ( $input['check_post_types'] ?? array() ) ), $public ) );
			$scope                     = sanitize_key( $input['check_age_scope'] ?? 'pages' );
			$out['check_age_scope']    = in_array( $scope, array( 'pages', 'cats', 'all' ), true ) ? $scope : 'pages';
			$out['check_age_cats']     = array_values( array_filter( array_map( 'absint', (array) ( $input['check_age_cats'] ?? array() ) ) ) );
			BAKEN_Watchdog::flush();
			if ( $out['check_phrases'] !== $current['check_phrases'] || $out['check_post_types'] !== (array) $current['check_post_types'] ) {
				BAKEN_Watchdog::restart();
			}
		}

		if ( 'traffic' === $tab ) {
			$out['ref_enabled'] = empty( $input['ref_enabled'] ) ? 0 : 1;
		}

		if ( 'schema' === $tab ) {
			$out['schema_enabled'] = empty( $input['schema_enabled'] ) ? 0 : 1;
			$out['schema_force']   = empty( $input['schema_force'] ) ? 0 : 1;
			$type                  = sanitize_text_field( $input['org_type'] ?? 'Organization' );
			$out['org_type']       = in_array( $type, array( 'Organization', 'LocalBusiness', 'Person' ), true ) ? $type : 'Organization';
			$out['org_name']       = sanitize_text_field( wp_unslash( $input['org_name'] ?? '' ) );
			$out['org_logo']       = esc_url_raw( wp_unslash( $input['org_logo'] ?? '' ) );
			$lines                 = preg_split( '/\r\n|\r|\n/', (string) wp_unslash( $input['org_same_as'] ?? '' ) );
			$urls                  = array_filter( array_map( 'esc_url_raw', array_map( 'trim', $lines ) ) );
			$out['org_same_as']    = implode( "\n", $urls );
		}

		self::flush_cache();
		BAKEN_LLMS::purge_cache();
		delete_transient( 'baken_self_check' );
		delete_option( 'baken_external_schema' );

		return self::clean( $out );
	}

	/**
	 * Validate every field of a settings array against its type and allowed values.
	 * Unknown keys are dropped, missing keys get defaults.
	 *
	 * @param array $in Settings.
	 * @return array
	 */
	private static function clean( $in ) {
		$d   = self::defaults();
		$in  = array_intersect_key( wp_parse_args( (array) $in, $d ), $d );
		$out = array();

		foreach ( array( 'llms_enabled', 'llms_full_enabled', 'enforce_block', 'robots_llms_hint', 'schema_enabled', 'schema_force', 'ref_enabled', 'log_enabled' ) as $key ) {
			$out[ $key ] = empty( $in[ $key ] ) ? 0 : 1;
		}

		$public                  = array_keys( get_post_types( array( 'public' => true ) ) );
		$out['llms_post_types']  = array_values( array_intersect( array_map( 'sanitize_key', (array) $in['llms_post_types'] ), $public ) );
		$out['check_post_types'] = array_values( array_intersect( array_map( 'sanitize_key', (array) $in['check_post_types'] ), $public ) );
		$out['llms_limit']       = min( 500, max( 1, absint( $in['llms_limit'] ) ) );
		$out['llms_full_limit']  = min( 200, max( 1, absint( $in['llms_full_limit'] ) ) );
		$out['log_retention']    = min( 365, max( 7, absint( $in['log_retention'] ) ) );
		$out['llms_summary']     = sanitize_text_field( (string) $in['llms_summary'] );
		$out['llms_details']     = sanitize_textarea_field( (string) $in['llms_details'] );
		$out['check_phrases']    = sanitize_textarea_field( (string) $in['check_phrases'] );
		$out['org_name']         = sanitize_text_field( (string) $in['org_name'] );
		$out['org_logo']         = esc_url_raw( (string) $in['org_logo'] );

		$out['blocked_bots']    = array_values( array_intersect( array_map( 'sanitize_key', (array) $in['blocked_bots'] ), array_keys( BAKEN_Bots::all() ) ) );
		$out['check_rules_off'] = array_values( array_intersect( array_map( 'sanitize_key', (array) $in['check_rules_off'] ), array_keys( BAKEN_Watchdog::rules() ) ) );
		$out['check_age_cats']  = array_values( array_filter( array_map( 'absint', (array) $in['check_age_cats'] ) ) );

		$days                      = absint( $in['check_pending_days'] );
		$out['check_pending_days'] = in_array( $days, array( 7, 14, 30, 60 ), true ) ? $days : $d['check_pending_days'];
		$months                    = absint( $in['check_stale_months'] );
		$out['check_stale_months'] = in_array( $months, array( 6, 12, 24 ), true ) ? $months : $d['check_stale_months'];
		$scope                     = sanitize_key( (string) $in['check_age_scope'] );
		$out['check_age_scope']    = in_array( $scope, array( 'pages', 'cats', 'all' ), true ) ? $scope : $d['check_age_scope'];
		$type                      = sanitize_text_field( (string) $in['org_type'] );
		$out['org_type']           = in_array( $type, array( 'Organization', 'LocalBusiness', 'Person' ), true ) ? $type : $d['org_type'];

		$lines              = preg_split( '/\r\n|\r|\n/', (string) $in['org_same_as'] );
		$out['org_same_as'] = implode( "\n", array_filter( array_map( 'esc_url_raw', array_map( 'trim', $lines ) ) ) );

		return $out;
	}
}
