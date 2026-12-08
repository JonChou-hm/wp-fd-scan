<?php
/**
 * Plugin Name:       Proovora Client Galleries for photoproof.io
 * Description:       Show your photoproof.io client galleries on your own WordPress site: a "View your gallery" button, an embedded gallery, and a client access box. Shortcode, block and Elementor widget.
 * Version:           0.1.2
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            photoproof.io
 * Author URI:        https://photoproof.io
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       proovora-client-galleries
 * Domain Path:       /languages
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 *
 * @package Photoproof
 */

defined( 'ABSPATH' ) || exit;

define( 'PHOTOPROOF_VERSION', '0.1.2' );
define( 'PHOTOPROOF_FILE', __FILE__ );
define( 'PHOTOPROOF_DIR', plugin_dir_path( __FILE__ ) );
define( 'PHOTOPROOF_URL', plugin_dir_url( __FILE__ ) );

require_once PHOTOPROOF_DIR . 'includes/class-photoproof-api.php';
require_once PHOTOPROOF_DIR . 'includes/class-photoproof-render.php';
require_once PHOTOPROOF_DIR . 'includes/class-photoproof-shortcodes.php';
require_once PHOTOPROOF_DIR . 'includes/class-photoproof-login.php';
require_once PHOTOPROOF_DIR . 'includes/class-photoproof-rest.php';
require_once PHOTOPROOF_DIR . 'includes/class-photoproof-block.php';
require_once PHOTOPROOF_DIR . 'includes/class-photoproof-elementor.php';
require_once PHOTOPROOF_DIR . 'includes/class-photoproof-settings.php';
require_once PHOTOPROOF_DIR . 'includes/class-photoproof-plugin.php';

Photoproof_Plugin::init();
