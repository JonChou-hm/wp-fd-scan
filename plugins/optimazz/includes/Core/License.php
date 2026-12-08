<?php
/**
 * Premium-tier gate.
 *
 * Today everything is free, so this always reports "free". It exists as the
 * single seam the module loader checks, so when the premium tier ships we
 * only change this class — not every module.
 *
 * @package Optimazz
 */

namespace Optimazz\Core;

defined( 'ABSPATH' ) || exit;

class License {

	/**
	 * Whether the site is entitled to premium modules.
	 *
	 * @return bool
	 */
	public function is_premium_active() {
		/**
		 * Filter the premium entitlement. The future premium add-on will hook
		 * here (or this method will validate a license key).
		 *
		 * @param bool $active Default false.
		 */
		return (bool) apply_filters( 'optimazz_premium_active', false );
	}
}
