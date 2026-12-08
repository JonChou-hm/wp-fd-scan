<?php
defined( 'ABSPATH' ) || exit;

/**
 * License stub for the WordPress.org version of Cyclone Static.
 *
 * All features are fully available with no restrictions.
 * A premium version with priority support is available at kryptonmediagroup.com.
 */
class Cyclone_License {

	const UPGRADE_URL = 'https://kryptonmediagroup.com/cyclone-static';

	public static function can_cache_more(): bool {
		return true;
	}

	public static function get_batch_limit(): int {
		return 50;
	}

}
