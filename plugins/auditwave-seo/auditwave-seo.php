<?php
/**
 * Plugin Name: AuditWave SEO
 * Plugin URI: https://shyhanamit.com/auditwave-seo
 * Description: Perform a detailed SEO audit for each WordPress post or page. Instantly check title, meta, headings, images, links, and word count right from your dashboard.
 * Version: 2.0.1
 * Author: Shyhan Amit
 * Author URI: https://shyhanamit.com
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: auditwave-seo
 * Domain Path: /languages
 * Requires at least: 5.2
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* Versioned assets */
define( 'AWSEO_VERSION', '2.0.1' );
define( 'AWSEO_PLUGIN_FILE', __FILE__ );
define( 'AWSEO_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'AWSEO_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

/* Require class files */
require_once AWSEO_PLUGIN_DIR . 'includes/class-awseo-core.php';
require_once AWSEO_PLUGIN_DIR . 'includes/class-awseo-audit.php';
require_once AWSEO_PLUGIN_DIR . 'includes/class-awseo-admin.php';
require_once AWSEO_PLUGIN_DIR . 'includes/class-awseo-homepage.php';

use Shyhan\AuditWaveSEO\AWSEO_Core;
use Shyhan\AuditWaveSEO\AWSEO_Audit;
use Shyhan\AuditWaveSEO\AWSEO_Admin;
use Shyhan\AuditWaveSEO\AWSEO_Homepage;

/**
 * Check PHP version requirement.
 */
if ( version_compare( PHP_VERSION, '7.4', '<' ) ) {
	add_action(
		'admin_notices',
		function () {
			?>
			<div class="notice notice-error">
				<p>
					<?php
					printf(
						/* translators: 1: Required PHP version, 2: Current PHP version */
						esc_html__( 'AuditWave SEO requires PHP version %1$s or higher. You are running PHP %2$s. The plugin has been deactivated for safety.', 'auditwave-seo' ),
						'7.4',
						PHP_VERSION
					);
					?>
				</p>
			</div>
			<?php
		}
	);
	deactivate_plugins( plugin_basename( __FILE__ ) );
	return;
}

/**
 * Initialize plugin. Do not call load_plugin_textdomain() (handled by wp.org since 4.6).
 */
function awseo_init_plugin() {
	$core     = new AWSEO_Core();
	$audit    = new AWSEO_Audit( $core );
	$homepage = new AWSEO_Homepage();
	new AWSEO_Admin( $core, $audit, $homepage );
}
add_action( 'plugins_loaded', 'awseo_init_plugin' );
