<?php
/**
 * Plugin Name: StudioMeta SEO Audit & Fix
 * Description: AI SEO auditing that writes the fix, not just the checklist. Scans your content, proposes rewritten titles, meta descriptions and paragraphs you can apply in one click and roll back, tracks whether AI answer engines cite you, and audits English, Québec French and Persian natively.
 * Version:     0.3.9
 * Author:      StudioMeta
 * Author URI:  https://studiometa.io
 * License:     GPL-2.0+
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Requires PHP: 7.4
 * Requires at least: 6.9
 * Text Domain: studiometa-seo-audit-fix
 * Domain Path: /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The same plugin under its earlier folder name is still active: one copy at a
// time, or every class would be declared twice.
if ( defined( 'SMSEO_VERSION' ) ) {
	return;
}

define( 'SMSEO_VERSION', '0.3.9' );
define( 'SMSEO_PATH', plugin_dir_path( __FILE__ ) );
define( 'SMSEO_URL', plugin_dir_url( __FILE__ ) );
define( 'SMSEO_BASENAME', plugin_basename( __FILE__ ) );

/**
 * The backend origin.
 *
 * Kept unversioned because it is also what gets shown to the customer in
 * support screens. SMSEO_API_V1 is what every call actually targets, so a
 * future breaking change can ship as /v2 without touching installs that never
 * update. The backend serves both forms.
 */
if ( ! defined( 'SMSEO_API_URL' ) ) {
	define( 'SMSEO_API_URL', 'https://seo-api.studiometa.io' );
}
define( 'SMSEO_API_V1', SMSEO_API_URL . '/v1' );

// View helpers (smseo_icon, smseo_score_dial, ...) are used by every admin
// view, so they load with the plugin rather than from inside a template.
require_once SMSEO_PATH . 'admin/views/partials/helpers.php';

require_once SMSEO_PATH . 'includes/class-smseo-db.php';
require_once SMSEO_PATH . 'includes/class-smseo-api-client.php';
require_once SMSEO_PATH . 'includes/class-smseo-license.php';
require_once SMSEO_PATH . 'includes/class-smseo-builders.php';
require_once SMSEO_PATH . 'includes/class-smseo-undo.php';
require_once SMSEO_PATH . 'includes/class-smseo-content-source.php';
require_once SMSEO_PATH . 'includes/class-smseo-alt.php';
require_once SMSEO_PATH . 'includes/class-smseo-apply.php';
require_once SMSEO_PATH . 'includes/class-smseo-gate.php';
require_once SMSEO_PATH . 'includes/class-smseo-schema.php';
require_once SMSEO_PATH . 'includes/class-smseo-head.php';
require_once SMSEO_PATH . 'includes/class-smseo-i18n.php';
require_once SMSEO_PATH . 'includes/class-smseo-cron.php';
require_once SMSEO_PATH . 'includes/class-smseo-indexnow.php';
require_once SMSEO_PATH . 'includes/class-smseo-bing.php';
require_once SMSEO_PATH . 'includes/class-smseo-report.php';
require_once SMSEO_PATH . 'includes/class-smseo-rest.php';
require_once SMSEO_PATH . 'includes/class-smseo-improve.php';
require_once SMSEO_PATH . 'includes/class-smseo-tasks.php';
require_once SMSEO_PATH . 'includes/class-smseo-autopilot.php';
require_once SMSEO_PATH . 'includes/class-smseo-display.php';
require_once SMSEO_PATH . 'includes/class-smseo-notices.php';
require_once SMSEO_PATH . 'includes/class-smseo-lifecycle.php';
require_once SMSEO_PATH . 'includes/class-smseo-admin.php';
require_once SMSEO_PATH . 'includes/class-smseo-plugin.php';

register_activation_hook( __FILE__, array( 'SMSEO_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'SMSEO_Plugin', 'deactivate' ) );

SMSEO_Plugin::get_instance();
