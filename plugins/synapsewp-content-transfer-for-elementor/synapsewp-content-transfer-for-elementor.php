<?php
/**
 * Plugin Name:       SynapseWP Content Transfer for Elementor
 * Description:       Export any page, post or template, including all of its Elementor data, to a single JSON file with one click, and import it on this or another site.
 * Version:           1.3.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Requires Plugins:  elementor
 * Author:            SynapseWP
 * Author URI:        https://synapsewp.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       synapsewp-content-transfer-for-elementor
 * Elementor tested up to: 4.3.5
 *
 * @package Content_Transfer_For_Elementor
 */

defined( 'ABSPATH' ) || exit;

define( 'SYNWP_CT_VERSION', '1.3.0' );
define( 'SYNWP_CT_FILE', __FILE__ );
define( 'SYNWP_CT_DIR', plugin_dir_path( __FILE__ ) );
define( 'SYNWP_CT_URL', plugin_dir_url( __FILE__ ) );

require_once SYNWP_CT_DIR . 'includes/class-synwp-ct-plugin.php';
require_once SYNWP_CT_DIR . 'includes/class-synwp-ct-tree.php';
require_once SYNWP_CT_DIR . 'includes/class-synwp-ct-elementor.php';
require_once SYNWP_CT_DIR . 'includes/class-synwp-ct-exporter.php';
require_once SYNWP_CT_DIR . 'includes/class-synwp-ct-media.php';
require_once SYNWP_CT_DIR . 'includes/class-synwp-ct-warnings.php';
require_once SYNWP_CT_DIR . 'includes/class-synwp-ct-importer.php';
require_once SYNWP_CT_DIR . 'includes/class-synwp-ct-admin.php';

register_activation_hook( __FILE__, array( 'SynWP_CT_Plugin', 'migrate' ) );
add_action( 'plugins_loaded', array( 'SynWP_CT_Plugin', 'init' ) );
