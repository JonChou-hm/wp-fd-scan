<?php
/**
 * Asset helpers.
 *
 * @package Sanestly\ConditionManager
 */

namespace Sanestly\ConditionManager\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Enqueues local scripts only where needed.
 */
final class Assets {

	/**
	 * @param array<string, mixed> $data Localized data.
	 * @return void
	 */
	public function enqueue_variation_script( array $data ) {
		$path = SNCM_PATH . 'assets/js/variation-condition.js';
		if ( ! is_readable( $path ) ) {
			return;
		}
		wp_enqueue_script(
			'sncm-variation-condition',
			SNCM_URL . 'assets/js/variation-condition.js',
			array( 'jquery', 'wc-add-to-cart-variation' ),
			SNCM_VERSION,
			true
		);
		wp_localize_script( 'sncm-variation-condition', 'sncmVariationCondition', $data );
	}
}
