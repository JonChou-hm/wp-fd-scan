<?php
/**
 * Plugin Name:       Content Visibility
 * Plugin URI:        https://www.sitetrail.com/plugins/content-visibility/
 * Description:       Help site owners understand and improve how their content is seen by visitors and crawlers.
 * Version:           2.0.2
 * Requires at least: 6.4
 * Requires PHP:      8.0
 * Author:            Sitetrail
 * Author URI:        https://www.sitetrail.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       content-publicity
 * Domain Path:       /languages
 *
 * @package ContentVisibility
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CONTENT_VISIBILITY_VERSION', '2.0.2' );
define( 'CONTENT_VISIBILITY_PLUGIN_FILE', __FILE__ );
define( 'CONTENT_VISIBILITY_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'CONTENT_VISIBILITY_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

if ( ! defined( 'CONTENT_VISIBILITY_OPENAI_MODEL' ) ) {
	define( 'CONTENT_VISIBILITY_OPENAI_MODEL', 'gpt-5.4-mini' );
}

if ( ! defined( 'CONTENT_VISIBILITY_REWRITE_RULES_VERSION' ) ) {
	define( 'CONTENT_VISIBILITY_REWRITE_RULES_VERSION', '2' );
}

require_once CONTENT_VISIBILITY_PLUGIN_DIR . 'includes/class-content-visibility.php';

register_activation_hook( __FILE__, array( 'Content_Visibility', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Content_Visibility', 'deactivate' ) );

/**
 * Returns the main plugin instance.
 */
function content_visibility(): Content_Visibility {
	return Content_Visibility::instance();
}

content_visibility()->init();

/**
 * Runs a content visibility scan and returns the report payload.
 *
 * @return array<string, mixed>
 */
function content_visibility_run_scan(): array {
	return Content_Visibility_Scanner::run();
}

/**
 * Returns the latest persisted scan report, if available.
 *
 * @return array<string, mixed>|null
 */
function content_visibility_get_report(): ?array {
	return Content_Visibility_Scan_Results::get();
}
