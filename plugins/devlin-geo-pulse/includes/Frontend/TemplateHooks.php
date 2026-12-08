<?php
/**
 * Frontend hooks for the live presence tracker.
 *
 * @package DevlinGeoPulse\Frontend
 */

declare(strict_types=1);

namespace DevlinGeoPulse\Frontend;

defined( 'ABSPATH' ) || exit;

final class TemplateHooks {

	public function __construct() {
		if ( get_option( 'devlin_geo_pulse_enable', 'yes' ) !== 'yes' ) {
			return;
		}

		add_action( 'wp_footer', array( $this, 'render_tracker_mount' ) );
	}

	/**
	 * Render a hidden frontend tracker mount.
	 */
	public function render_tracker_mount(): void {
		if ( is_admin() ) {
			return;
		}

		printf(
			'<div id="%1$s" hidden aria-hidden="%2$s"></div>',
			esc_attr( 'devlin-geo-pulse-tracker' ),
			esc_attr( 'true' )
		);
	}
}
