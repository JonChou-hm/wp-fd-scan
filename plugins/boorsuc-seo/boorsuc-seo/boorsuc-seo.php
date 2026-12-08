<?php
/**
 * Plugin Name:       Boorsuc SEO
 * Plugin URI:        https://boorsuc.com/
 * Description:       Audit, fix, and track content health over time. Find stale content, broken links, and metadata issues; resolve problems with AI or manually; see your latest audit summary. Optional Pro add-on adds multi-run history, CSV, and scheduled audits.
 * Version:           0.7.8
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Author:            Boorsuc
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       boorsuc-seo
 * Domain Path:       /languages
 *
 * @package BoorsucSEO
 */

defined( 'ABSPATH' ) || exit;

define( 'BOORSUC_SEO_VERSION', '0.7.8' );
define( 'BOORSUC_SEO_FILE', __FILE__ );
define( 'BOORSUC_SEO_PATH', plugin_dir_path( __FILE__ ) );
define( 'BOORSUC_SEO_URL', plugin_dir_url( __FILE__ ) );

require_once BOORSUC_SEO_PATH . 'includes/class-autoloader.php';
require_once BOORSUC_SEO_PATH . 'includes/class-plugin.php';

register_deactivation_hook(
	BOORSUC_SEO_FILE,
	static function (): void {
		wp_clear_scheduled_hook( 'boorsuc_seo_audit_scheduler' );
		wp_clear_scheduled_hook( 'boorsuc_seo_history_prune' );
	}
);

register_activation_hook(
	BOORSUC_SEO_FILE,
	static function (): void {
		// Clear leftover free-era crons; Pro owns schedule + history prune when licensed.
		wp_clear_scheduled_hook( 'boorsuc_seo_audit_scheduler' );
		wp_clear_scheduled_hook( 'boorsuc_seo_history_prune' );
	}
);

BoorsucSEO\Plugin::instance();
