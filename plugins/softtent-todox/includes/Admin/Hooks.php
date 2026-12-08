<?php

namespace SoftTent\TodoX\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Admin-related action hooks.
 *
 * @since 0.1.0
 */
class Hooks {

	public function __construct() {
		add_action( 'in_admin_header', [ $this, 'hide_admin_notices' ], 1000 );
	}

	/**
	 * Hide all admin notices on TodoX admin pages.
	 *
	 * @since 0.1.0
	 *
	 * @return void
	 */
	public function hide_admin_notices(): void {
		$screen = get_current_screen();

		if ( $screen && strpos( $screen->id, \ST_TODOX_SLUG ) !== false ) {
			remove_all_actions( 'admin_notices' );
			remove_all_actions( 'all_admin_notices' );
		}
	}
}
