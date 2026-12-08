<?php
/**
 * Plugin Name:       Wholefeed Customer Reviews
 * Plugin URI:        https://github.com/yog18r/Wordpress-Reviews
 * Description:       Show your business's real customer reviews with source badges, an honest summary, grid, list or carousel layouts, CSV and Google import, blocks and a [wholefeed_reviews] shortcode.
 * Version:           4.0.1
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            yog18r
 * Author URI:        https://github.com/yog18r
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       wholefeed-customer-reviews
 * Domain Path:       /languages
 *
 * Wholefeed Customer Reviews is free software: you can redistribute it and/or modify it
 * under the terms of the GNU General Public License as published by the
 * Free Software Foundation, either version 2 of the License, or (at your
 * option) any later version. See LICENSE for the full text.
 *
 * Data stored by versions before 4.0.0 under earlier names is moved
 * automatically (see includes/legacy.php).
 *
 * @package Wholefeed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Two copies of this plugin active (one from GitHub, one from the plugin
// directory): the first one loaded runs.
if ( defined( 'WHOLEFEED_VERSION' ) ) {
	return;
}

define( 'WHOLEFEED_VERSION', '4.0.1' );
define( 'WHOLEFEED_FILE', __FILE__ );
define( 'WHOLEFEED_PATH', plugin_dir_path( __FILE__ ) );
define( 'WHOLEFEED_URL', plugin_dir_url( __FILE__ ) );
define( 'WHOLEFEED_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

// Order matters: legacy maps earlier wp-config.php constants before they are
// read; helpers and sources are used by everything after them.
require_once WHOLEFEED_PATH . 'includes/legacy.php';
require_once WHOLEFEED_PATH . 'includes/crypto.php';
require_once WHOLEFEED_PATH . 'includes/helpers.php';
require_once WHOLEFEED_PATH . 'includes/sources.php';
require_once WHOLEFEED_PATH . 'includes/settings.php';
require_once WHOLEFEED_PATH . 'includes/enqueue.php';
require_once WHOLEFEED_PATH . 'includes/post-type.php';
require_once WHOLEFEED_PATH . 'includes/meta-box.php';
require_once WHOLEFEED_PATH . 'includes/shortcode.php';
require_once WHOLEFEED_PATH . 'includes/snippets.php';
require_once WHOLEFEED_PATH . 'includes/cta.php';
require_once WHOLEFEED_PATH . 'includes/block.php';
require_once WHOLEFEED_PATH . 'includes/import-export.php';
require_once WHOLEFEED_PATH . 'includes/google-import.php';

