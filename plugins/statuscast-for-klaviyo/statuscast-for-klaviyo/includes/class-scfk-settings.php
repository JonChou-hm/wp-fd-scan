<?php
/**
 * Stored settings and the list of statuses offered.
 */

defined( 'ABSPATH' ) || exit;

class SCFK_Settings {

	const OPTION = 'scfk_settings';

	const DEFAULT_METRIC = 'Order Status Changed';

	/**
	 * Statuses the Klaviyo plugin's own order sync already reports
	 * (Placed Order, Fulfilled Order, Cancelled Order, Refunded Order).
	 * They can still be relayed, the admin screen only flags them.
	 */
	const KLAVIYO_COVERED = array( 'processing', 'completed', 'cancelled', 'refunded' );

	public static function defaults() {
		return array(
			'statuses'    => array(),
			'metric_name' => self::DEFAULT_METRIC,
			'order_notes' => 1,
			'private_key' => '',
			'remove_data' => 0,
		);
	}

	public static function get( $key = null ) {
		$settings = wp_parse_args( (array) get_option( self::OPTION, array() ), self::defaults() );
		return null === $key ? $settings : ( $settings[ $key ] ?? null );
	}

	/**
	 * Order statuses that can be relayed, keyed by slug without the "wc-" prefix.
	 * Includes statuses registered by other plugins through wc_order_statuses.
	 */
	public static function available_statuses() {
		$statuses = array();
		foreach ( wc_get_order_statuses() as $key => $label ) {
			$slug = 'wc-' === substr( $key, 0, 3 ) ? substr( $key, 3 ) : $key;
			// Block checkout drafts are not orders yet and usually have no email.
			if ( 'checkout-draft' === $slug ) {
				continue;
			}
			$statuses[ $slug ] = $label;
		}
		return $statuses;
	}

	/**
	 * Selected statuses that still exist (a custom status may have been removed).
	 */
	public static function selected_statuses() {
		return array_values( array_intersect( (array) self::get( 'statuses' ), array_keys( self::available_statuses() ) ) );
	}

	public static function metric_name() {
		$name = trim( (string) self::get( 'metric_name' ) );
		return '' === $name ? self::DEFAULT_METRIC : $name;
	}

	public static function sanitize( $input ) {
		$input    = is_array( $input ) ? $input : array();
		$current  = self::get();
		$clean    = self::defaults();
		$statuses = isset( $input['statuses'] ) ? array_map( 'sanitize_key', (array) $input['statuses'] ) : array();

		// Keep slugs of statuses that are registered later than the settings screen (rare, but harmless).
		$clean['statuses']    = array_values( array_unique( array_filter( $statuses ) ) );
		$clean['metric_name'] = isset( $input['metric_name'] ) ? substr( sanitize_text_field( $input['metric_name'] ), 0, 128 ) : self::DEFAULT_METRIC;
		$clean['order_notes'] = empty( $input['order_notes'] ) ? 0 : 1;
		$clean['remove_data'] = empty( $input['remove_data'] ) ? 0 : 1;

		// The key field is left blank on screen; blank means "keep the saved key".
		$key = isset( $input['private_key'] ) ? trim( sanitize_text_field( $input['private_key'] ) ) : '';
		if ( ! empty( $input['clear_private_key'] ) ) {
			$clean['private_key'] = '';
		} elseif ( '' === $key ) {
			$clean['private_key'] = $current['private_key'];
		} elseif ( SCFK_Klaviyo::is_private_key( $key ) ) {
			$clean['private_key'] = $key;
		} else {
			$clean['private_key'] = $current['private_key'];
			add_settings_error( self::OPTION, 'scfk_bad_key', __( 'That is not a Klaviyo private API key (it should start with "pk_"). The previous key was kept.', 'statuscast-for-klaviyo' ) );
		}

		return $clean;
	}
}
