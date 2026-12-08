<?php
/**
 * Plugin Name: Japeto Labs – Write to Your MP
 * Description: Postcode to MP lookup with editable campaign letters that open in the visitor's own email client. Run multiple campaigns, each with its own shortcode. Uses postcodes.io and the UK Parliament Members API.
 * Version: 1.0.0
 * Author: Japeto Labs
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: japeto-labs-write-to-your-mp
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WTYM_VERSION', '1.0.0' );
define( 'WTYM_FILE', __FILE__ );
define( 'WTYM_DIR', plugin_dir_path( __FILE__ ) );
define( 'WTYM_URL', plugin_dir_url( __FILE__ ) );

require_once WTYM_DIR . 'includes/defaults.php';
require_once WTYM_DIR . 'includes/cpt.php';
require_once WTYM_DIR . 'includes/meta.php';
require_once WTYM_DIR . 'includes/lookup.php';
require_once WTYM_DIR . 'includes/rest.php';
require_once WTYM_DIR . 'includes/shortcode.php';
require_once WTYM_DIR . 'includes/assets.php';
require_once WTYM_DIR . 'includes/admin-metaboxes.php';
require_once WTYM_DIR . 'includes/migrate.php';

wtym_cpt_init();
wtym_meta_init();
wtym_rest_init();
wtym_shortcode_init();
wtym_assets_init();
wtym_admin_init();
wtym_migrate_init();
