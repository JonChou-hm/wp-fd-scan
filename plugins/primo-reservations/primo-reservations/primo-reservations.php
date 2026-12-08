<?php
/**
 * Plugin Name:       Primo Reservations
 * Description:       Restaurant reservations for WordPress and Elementor by Republic Salad: online booking, a drag-and-drop floor plan, guest list, branded emails and an iPad host stand.
 * Version:           1.2.7
 * Requires at least: 6.4
 * Requires PHP:      8.0
 * Author:            Republic Salad
 * Author URI:        https://republicsalad.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       primo-reservations
 */

defined( 'ABSPATH' ) || exit;

define( 'PRIMORES_VERSION', '1.2.7' );
define( 'PRIMORES_DB_VERSION', '8' );
define( 'PRIMORES_FILE', __FILE__ );
define( 'PRIMORES_DIR', plugin_dir_path( __FILE__ ) );
define( 'PRIMORES_URL', plugin_dir_url( __FILE__ ) );
define( 'PRIMORES_AUTHOR_URL', 'https://republicsalad.com/' );
define( 'PRIMORES_UPGRADE_URL', 'https://republicsalad.com/primo-reservations-pro/' );

require_once PRIMORES_DIR . 'includes/class-primores-install.php';
require_once PRIMORES_DIR . 'includes/class-primores-settings.php';
require_once PRIMORES_DIR . 'includes/class-primores-files.php';
require_once PRIMORES_DIR . 'includes/class-primores-csv.php';
require_once PRIMORES_DIR . 'includes/class-primores-db.php';
require_once PRIMORES_DIR . 'includes/class-primores-tags.php';
require_once PRIMORES_DIR . 'includes/class-primores-availability.php';
require_once PRIMORES_DIR . 'includes/class-primores-emails.php';
require_once PRIMORES_DIR . 'includes/class-primores-email-admin.php';
require_once PRIMORES_DIR . 'includes/class-primores-rest.php';
require_once PRIMORES_DIR . 'includes/class-primores-admin.php';
require_once PRIMORES_DIR . 'includes/class-primores-guests.php';
require_once PRIMORES_DIR . 'includes/class-primores-import.php';
require_once PRIMORES_DIR . 'includes/class-primores-hoststand.php';
require_once PRIMORES_DIR . 'includes/class-primores-frontend.php';
require_once PRIMORES_DIR . 'includes/class-primores-elementor.php';
require_once PRIMORES_DIR . 'includes/class-primores-dashboard.php';
require_once PRIMORES_DIR . 'includes/class-primores-privacy.php';

register_activation_hook( __FILE__, array( 'Primores_Install', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Primores_Install', 'deactivate' ) );

add_action( 'plugins_loaded', function () {
	Primores_Install::maybe_upgrade();
	Primores_REST::init();
	Primores_Admin::init();
	Primores_Dashboard::init();
	Primores_Email_Admin::init();
	Primores_Guests::init();
	Primores_Import::init();
	Primores_Hoststand::init();
	Primores_Frontend::init();
	Primores_Elementor::init();
	Primores_Privacy::init();
	do_action( 'primores_loaded' ); // Add-ons such as Primo Reservations Pro start here.
} );
