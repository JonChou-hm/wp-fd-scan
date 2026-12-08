<?php
/**
 * Sidrena source file.
 *
 * @package Sidrena
 * @author Brendigo
 * @link https://brendigo.com/sidrene-cijene/
 * @see https://brendigo.com/
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Sidrena_Price_Rules {
	private const SAFE_GENERATION_TIME = '06:30';
	private const PUBLICATION_DEADLINE  = '08:00';

	private static $instance;

	public static function instance() {
		if ( ! self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function hooks() {
		add_filter( 'option_sidrena_settings', array( $this, 'normalize_runtime_settings' ) );
		add_filter( 'pre_update_option_sidrena_settings', array( $this, 'normalize_saved_settings' ), 10, 2 );
	}

	public function normalize_runtime_settings( $settings ) {
		return self::normalize_settings( $settings );
	}

	public function normalize_saved_settings( $settings, $old_settings ) {
		unset( $old_settings );
		return self::normalize_settings( $settings );
	}

	/**
	 * Normalize only the values the administrator actually configured.
	 * Recommended defaults live in Sidrena_Utils::defaults(); this method must
	 * not silently re-enable public surfaces or overwrite reference dates.
	 */
	public static function normalize_settings( $settings ) {
		if ( ! is_array( $settings ) ) {
			return $settings;
		}

		$defaults = Sidrena_Utils::defaults();
		$settings['generation_time'] = self::normalize_generation_time( $settings['generation_time'] ?? $defaults['generation_time'] );
		$settings['retention_days']  = max( 30, min( 3650, absint( $settings['retention_days'] ?? $defaults['retention_days'] ) ) );
		$settings['default_ref_date'] = Sidrena_Utils::sanitize_date( $settings['default_ref_date'] ?? $defaults['default_ref_date'], $defaults['default_ref_date'] );
		$settings['fmcg_ref_date']    = Sidrena_Utils::sanitize_date( $settings['fmcg_ref_date'] ?? $defaults['fmcg_ref_date'], $defaults['fmcg_ref_date'] );

		$delimiter = isset( $settings['csv_delimiter'] ) && is_scalar( $settings['csv_delimiter'] ) ? (string) $settings['csv_delimiter'] : $defaults['csv_delimiter'];
		if ( ! in_array( $delimiter, array( ';', ',', "\t" ), true ) ) {
			$delimiter = $defaults['csv_delimiter'];
		}
		$settings['csv_delimiter'] = $delimiter;

		foreach ( self::boolean_setting_keys() as $key ) {
			if ( array_key_exists( $key, $settings ) ) {
				$settings[ $key ] = 'yes' === (string) $settings[ $key ] ? 'yes' : 'no';
			}
		}

		foreach (
			array(
				'business_name',
				'business_address',
				'business_oib',
				'business_email',
				'business_phone',
				'business_registry',
				'business_registry_number',
				'business_vat_id',
				'business_supervisory_authority',
				'show_business_identity',
				'label_mode',
				'label_custom',
				'anchor_tooltip_enabled',
				'anchor_tooltip_text',
			) as $legacy_key
		) {
			unset( $settings[ $legacy_key ] );
		}

		return $settings;
	}

	public static function normalize_generation_time( $time ) {
		$time = is_scalar( $time ) ? sanitize_text_field( (string) $time ) : '';
		if ( ! preg_match( '/^([01]?\d|2[0-3]):([0-5]\d)$/', $time, $match ) ) {
			return self::SAFE_GENERATION_TIME;
		}

		$hour   = (int) $match[1];
		$minute = (int) $match[2];
		return sprintf( '%02d:%02d', $hour, $minute );
	}

	public static function publication_deadline() {
		return self::PUBLICATION_DEADLINE;
	}

	public static function publication_deadline_minutes() {
		return 8 * 60;
	}

	public static function boolean_setting_keys() {
		return array(
			'generate_csv',
			'generate_xml',
			'enable_rest_index',
			'publish_manifest',
			'enable_public_html',
			'strict_publication',
			'failure_notifications',
			'display_anchor',
			'display_lowest_30',
			'track_price_history',
		);
	}
}
