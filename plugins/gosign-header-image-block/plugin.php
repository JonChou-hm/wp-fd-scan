<?php
/**
 * Plugin Name: gosign-header-image-block
 * Plugin URI: https://www.gosign.de/
 * Description: gosign-header-image-block — is a Gutenberg plugin created.
 * Author: Muhammad Awais - Gosign.de
 * Author URI: https://www.gosign.de/team/
 * Version: 2.2.3
 * License: GPL2+
 * License URI: https://www.gnu.org/licenses/gpl-2.0.txt
 *
 * @package GOSIGN
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Block Initializer.
 */
require_once plugin_dir_path( __FILE__ ) . 'src/init.php';
