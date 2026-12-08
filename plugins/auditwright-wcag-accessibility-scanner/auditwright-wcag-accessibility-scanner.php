<?php
/**
 * Plugin Name:       Auditwright WCAG Accessibility Scanner
 * Description:       Scan your whole site against WCAG 2.2, see exactly which element fails and why, and generate a client-ready accessibility audit report. Tests the rendered page, so hidden content is correctly excluded.
 * Version:           0.6.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            pragadees
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       auditwright-wcag-accessibility-scanner
 *
 * Bundles axe-core (MPL-2.0) in assets/vendor/. See assets/vendor/axe-core-LICENSE.txt.
 *
 * @package Auditwright
 */

namespace Auditwright;

defined( 'ABSPATH' ) || exit;

const VERSION = '0.6.0';

define( 'AUDITWRIGHT_FILE', __FILE__ );
define( 'AUDITWRIGHT_DIR', plugin_dir_path( __FILE__ ) );
define( 'AUDITWRIGHT_URL', plugin_dir_url( __FILE__ ) );

require_once AUDITWRIGHT_DIR . 'includes/class-license.php';
require_once AUDITWRIGHT_DIR . 'includes/class-remediation.php';
require_once AUDITWRIGHT_DIR . 'includes/class-database.php';
require_once AUDITWRIGHT_DIR . 'includes/class-rest.php';
require_once AUDITWRIGHT_DIR . 'includes/class-admin.php';
require_once AUDITWRIGHT_DIR . 'includes/class-statement.php';

register_activation_hook( __FILE__, array( Database::class, 'install' ) );

/**
 * Boot the plugin.
 */
function boot() {
	Database::maybe_upgrade();
	( new Rest() )->register();
	( new Admin() )->register();
	( new Statement() )->register();
}
add_action( 'plugins_loaded', __NAMESPACE__ . '\\boot' );
