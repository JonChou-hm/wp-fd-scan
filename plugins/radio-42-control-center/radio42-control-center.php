<?php
/**
 * Plugin Name:       Radio 42 Control Center
 * Plugin URI:        https://github.com/tlloancy/radio42-control-center
 * Description:       Control room for your web radio: see what is on air, skip a track, queue sounds, upload tracks and covers, and know when a host is live. Companion of Simple Radio Forty Two and the Radio 42 Server playbook.
 * Version:           0.2.1
 * Requires at least: 6.6
 * Requires PHP:      8.0
 * Author:            Thomas Lloancy
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       radio-42-control-center
 *
 * @package Radio42ControlCenter
 */

defined( 'ABSPATH' ) || exit;

define( 'R42CC_VERSION', '0.2.1' );
define( 'R42CC_FILE', __FILE__ );
define( 'R42CC_DIR', plugin_dir_path( __FILE__ ) );
define( 'R42CC_URL', plugin_dir_url( __FILE__ ) );

require_once R42CC_DIR . 'includes/class-r42cc-client.php';
require_once R42CC_DIR . 'includes/class-r42cc-ajax.php';
require_once R42CC_DIR . 'includes/class-r42cc-admin.php';

if ( is_admin() ) {
	R42CC_Admin::init();
	R42CC_Ajax::init();
}
