<?php
/**
 * Plugin Name:       WalnutPOS Online Ordering
 * Plugin URI:        https://www.walnutpos.com/features/online-ordering
 * Description:       Adds an "Order online" button that opens your restaurant's WalnutPOS ordering page.
 * Version:           1.0.0
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            WalnutPOS
 * Author URI:        https://www.walnutpos.com/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       walnutpos-online-ordering
 *
 * @package WalnutPOS_Online_Ordering
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WALNUTPOS_ORDERING_VERSION', '1.0.0' );
define( 'WALNUTPOS_ORDERING_FILE', __FILE__ );
define( 'WALNUTPOS_ORDERING_DIR', plugin_dir_path( __FILE__ ) );
define( 'WALNUTPOS_ORDERING_URL', plugin_dir_url( __FILE__ ) );
define( 'WALNUTPOS_ORDERING_OPTION', 'walnutpos_ordering_settings' );
define( 'WALNUTPOS_ORDERING_PAGE', 'walnutpos-online-ordering' );

require_once WALNUTPOS_ORDERING_DIR . 'includes/settings.php';
require_once WALNUTPOS_ORDERING_DIR . 'includes/button.php';
