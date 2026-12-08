<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tells whether the separate Pro add-on is installed and active, so the admin screens can
 * show its settings instead of the "what Pro adds" preview cards.
 *
 * The free plugin has no limits: every feature it contains works fully without the add-on.
 */
class WGBP_Addons {

	/**
	 * @return bool True when the Pro add-on reports itself through the wgbp_pro_active filter.
	 */
	public static function is_pro_active() {
		return (bool) apply_filters( 'wgbp_pro_active', false );
	}
}

// Old class name (1.0–1.1). Pro add-on versions before 1.1.0 look for it to find the free plugin.
if ( ! class_exists( 'WGBP_Limits', false ) ) {
	class_alias( 'WGBP_Addons', 'WGBP_Limits' );
}
