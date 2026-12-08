<?php

namespace GTLSS\Utils;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Security {

	/**
	 * Common frontend guard for content filters.
	 */
	public static function is_allowed_frontend_context(): bool {
		if ( is_admin() ) {
			return false;
		}
		if ( is_feed() ) {
			return false;
		}
		if ( ! is_singular() ) {
			return false;
		}
		if ( ! in_the_loop() || ! is_main_query() ) {
			return false;
		}
		if ( is_preview() ) {
			return false;
		}
		return true;
	}

	/**
	 * Check if current user can manage plugin settings.
	 */
	public static function can_manage_settings(): bool {
		return current_user_can( 'manage_options' );
	}
}
