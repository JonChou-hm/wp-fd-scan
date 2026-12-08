<?php
/**
 * Global countdown timer behavior (plugin settings tab).
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once WPEXT_DEALPULSE_PATH . 'includes/settings/class-wpext-dealpulse-settings-registry.php';

/**
 * Summary.
 *
 * @return array{hide_days: bool, hide_hours: bool, reload_on_end: bool}
 */
function wpext_dealpulse_get_timer_general_settings() {
	$values = wpext_dealpulse_get_tabs_settings_values();
	$tab    = isset( $values['general_settings'] ) && is_array( $values['general_settings'] )
		? $values['general_settings']
		: array();

	$settings = array(
		'hide_days'     => ! empty( $tab['wpext_deal_pulse_hide_days'] ),
		'hide_hours'    => ! empty( $tab['wpext_deal_pulse_hide_hours'] ),
		'reload_on_end' => ! empty( $tab['wpext_deal_reload_page_on_end'] ),
	);

	/**
	 * Filter general timer settings.
	 *
	 * @param array<string, bool> $settings Timer settings.
	 * @param array<string, mixed> $tab     Saved general settings tab values.
	 */
	return apply_filters( 'wpext_dealpulse_timer_general_settings', $settings, $tab );
}
