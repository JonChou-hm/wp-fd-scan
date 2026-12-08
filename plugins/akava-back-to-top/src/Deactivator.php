<?php
/**
 * Deactivation handler.
 *
 * No data is deleted and no global state needs to be reverted.
 *
 * @package AkavaBackToTop
 */

namespace Akava\BackToTop;

defined( 'ABSPATH' ) || exit;

final class Deactivator {

	/**
	 * Keep deactivation intentionally side-effect free.
	 *
	 * @return void
	 */
	public static function deactivate() {
		// Nothing to clean up.
	}
}
