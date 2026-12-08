<?php
/**
 * Order notification settings.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation\Orders;

defined( 'ABSPATH' ) || exit;

/**
 * Class OrderNotificationSettings
 */
final class OrderNotificationSettings {

	/**
	 * Option name for per-event settings.
	 */
	public const OPTION_EVENTS = 'revenuza_order_notification_events';

	/**
	 * Master enable option.
	 */
	public const OPTION_ENABLED = 'revenuza_order_notifications_enabled';

	/**
	 * Default enabled events.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function default_event_settings(): array {
		$defaults = array();

		foreach ( array_keys( OrderEventRegistry::get_events() ) as $event_key ) {
			$defaults[ $event_key ] = array(
				'enabled'     => in_array( $event_key, array( 'new_order', 'processing', 'completed' ), true ) ? 'yes' : 'no',
				'template_id' => 0,
			);
		}

		return $defaults;
	}

	/**
	 * Whether order notifications are enabled globally.
	 *
	 * @return bool
	 */
	public static function is_enabled(): bool {
		return 'yes' === get_option( self::OPTION_ENABLED, 'no' );
	}

	/**
	 * Whether a specific event is enabled.
	 *
	 * @param string $event_key Event key.
	 * @return bool
	 */
	public static function is_event_enabled( string $event_key ): bool {
		if ( ! self::is_enabled() ) {
			return false;
		}

		$settings = self::get_event_settings( $event_key );

		return ! empty( $settings['enabled'] ) && 'yes' === $settings['enabled'];
	}

	/**
	 * Get template ID mapped to an event.
	 *
	 * @param string $event_key Event key.
	 * @return int
	 */
	public static function get_template_id_for_event( string $event_key ): int {
		$settings = self::get_event_settings( $event_key );

		return absint( $settings['template_id'] ?? 0 );
	}

	/**
	 * Get settings for one event.
	 *
	 * @param string $event_key Event key.
	 * @return array<string, mixed>
	 */
	public static function get_event_settings( string $event_key ): array {
		$all      = self::get_all_event_settings();
		$defaults = self::default_event_settings();

		if ( ! isset( $all[ $event_key ] ) ) {
			return $defaults[ $event_key ] ?? array(
				'enabled'     => 'no',
				'template_id' => 0,
			);
		}

		return wp_parse_args( $all[ $event_key ], $defaults[ $event_key ] ?? array() );
	}

	/**
	 * Get all event settings.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function get_all_event_settings(): array {
		$stored   = get_option( self::OPTION_EVENTS, array() );
		$stored   = is_array( $stored ) ? $stored : array();
		$defaults = self::default_event_settings();

		return array_merge( $defaults, $stored );
	}

	/**
	 * Save event settings.
	 *
	 * @param array<string, array<string, mixed>> $settings Event settings.
	 * @return void
	 */
	public static function save_event_settings( array $settings ): void {
		$sanitized = self::default_event_settings();

		foreach ( $settings as $event_key => $values ) {
			if ( ! is_array( $values ) ) {
				continue;
			}

			$clean_key = sanitize_key( (string) $event_key );

			if ( empty( $clean_key ) ) {
				continue;
			}

			$raw_mapping   = is_array( $values['variable_mapping'] ?? null ) ? $values['variable_mapping'] : array();
			$clean_mapping = array();
			foreach ( $raw_mapping as $var_idx => $var_token ) {
				$clean_mapping[ sanitize_key( (string) $var_idx ) ] = sanitize_key( (string) $var_token );
			}

			$sanitized[ $clean_key ] = array(
				'enabled'          => isset( $values['enabled'] ) && 'yes' === $values['enabled'] ? 'yes' : 'no',
				'template_id'      => absint( $values['template_id'] ?? 0 ),
				'variable_mapping' => $clean_mapping,
			);
		}

		update_option( self::OPTION_EVENTS, $sanitized, false );
	}

	/**
	 * Sanitize posted event settings.
	 *
	 * @param mixed $value Raw value.
	 * @return array<string, array<string, mixed>>
	 */
	public static function sanitize_settings( $value ): array {
		if ( ! is_array( $value ) ) {
			return self::default_event_settings();
		}

		self::save_event_settings( $value );

		return self::get_all_event_settings();
	}
}
