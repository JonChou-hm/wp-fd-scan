<?php
/**
 * Feature contract.
 *
 * @package Lazybee\Admin
 */

namespace Lazybee\Admin\Features;

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Describes a single feature switch.
 *
 * Only enabled features are instantiated, so a disabled feature registers no
 * hooks.
 *
 * @since 0.5.0
 */
interface FeatureInterface {

	/**
	 * Registers the feature's WordPress hooks.
	 *
	 * @since 0.5.0
	 */
	public function register();
}
