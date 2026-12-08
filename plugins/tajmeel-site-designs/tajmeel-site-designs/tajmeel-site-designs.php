<?php
/**
 * Plugin Name:       Tajmeel Site Designs
 * Plugin URI:        https://innovationia.ca/tajmeel/
 * Description:       Gives your whole website a ready-made design: colours, fonts, buttons, cards and the look of the header and footer. Nothing on your pages moves, and turning it off brings your old look back.
 * Version:           1.3.1
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Author:            Innovationia Inc.
 * Author URI:        https://innovationia.ca/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       tajmeel-site-designs
 *
 * @package Tajmeel
 */

defined( 'ABSPATH' ) || exit;

define( 'TAJMEEL_VERSION', '1.3.1' );
define( 'TAJMEEL_FILE', __FILE__ );
define( 'TAJMEEL_DIR', plugin_dir_path( __FILE__ ) );
define( 'TAJMEEL_URL', plugin_dir_url( __FILE__ ) );

require_once TAJMEEL_DIR . 'includes/class-tajmeel-registry.php';
require_once TAJMEEL_DIR . 'includes/class-tajmeel-settings.php';
require_once TAJMEEL_DIR . 'includes/class-tajmeel-cache.php';
require_once TAJMEEL_DIR . 'includes/class-tajmeel-check.php';
require_once TAJMEEL_DIR . 'includes/class-tajmeel-front.php';
require_once TAJMEEL_DIR . 'includes/class-tajmeel-admin.php';
require_once TAJMEEL_DIR . 'includes/class-tajmeel-help.php';

Tajmeel_Settings::init();
Tajmeel_Front::init();
if ( is_admin() ) {
	Tajmeel_Admin::init();
	Tajmeel_Help::init();
}

register_activation_hook( __FILE__, 'tajmeel_activate' );

/**
 * Activation: default settings and the first activation time.
 */
function tajmeel_activate() {
	Tajmeel_Settings::activate();
	Tajmeel_Help::activate();
}
