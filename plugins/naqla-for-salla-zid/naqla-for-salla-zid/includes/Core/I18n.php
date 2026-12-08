<?php
/**
 * Internationalization helpers.
 *
 * All UI strings use the standard WordPress gettext functions with the
 * 'naqla-for-salla-zid' text domain. Translations (including Arabic) are
 * delivered through translate.wordpress.org language packs, and the interface
 * language/direction follows the current user's WordPress locale.
 *
 * @package NaqlaSallaZid\Core
 */

declare(strict_types=1);

namespace NaqlaSallaZid\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class I18n {

	/**
	 * Whether the admin interface is right-to-left (e.g. Arabic locale).
	 */
	public static function is_rtl(): bool {
		return function_exists( 'is_rtl' ) && is_rtl();
	}
}
