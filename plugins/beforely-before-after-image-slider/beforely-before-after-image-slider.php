<?php
/**
 * Plugin Name:       Beforely – Before After Slider & Image Comparison
 * Plugin URI:        https://beforely.appholdings.org/wordpress/
 * Description:       Put two photos in one frame and let visitors drag a handle to compare them. Adds a "Before After Slider" block.
 * Version:           1.0.2
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            App Holdings
 * Author URI:        https://appholdings.org/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       beforely-before-after-image-slider
 *
 * @package Beforely
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'BEFORELY_VERSION', '1.0.2' );
define( 'BEFORELY_DIR', plugin_dir_path( __FILE__ ) );

require_once BEFORELY_DIR . 'includes/render.php';

/**
 * Registers the block. The block is rendered on the server, so its
 * markup always comes from the same sanitized settings.
 */
function beforely_register_block() {
	register_block_type(
		BEFORELY_DIR . 'blocks/slider',
		array(
			'render_callback' => 'beforely_render_block',
		)
	);
}
add_action( 'init', 'beforely_register_block' );
