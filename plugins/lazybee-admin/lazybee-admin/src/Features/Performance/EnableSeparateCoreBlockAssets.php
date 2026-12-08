<?php
/**
 * Feature: load block assets separately.
 *
 * @package Lazybee\Admin
 */

namespace Lazybee\Admin\Features\Performance;

use Lazybee\Admin\Features\FeatureInterface;

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Loads each block's assets separately instead of the combined Core files.
 *
 * A page then only loads assets for the blocks it uses.
 *
 * @since 0.5.0
 */
final class EnableSeparateCoreBlockAssets implements FeatureInterface {

	/**
	 * Filters should_load_separate_core_block_assets to true.
	 *
	 * @since 0.5.0
	 */
	public function register() {
		add_filter( 'should_load_separate_core_block_assets', '__return_true' );
	}
}
