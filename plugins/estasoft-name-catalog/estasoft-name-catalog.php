<?php
/**
 * Plugin Name:       Estasoft Name Catalog
 * Description:       A clean, fast, general-purpose name directory for WordPress. Add names with gender, origin, meaning, and pronunciation, import in bulk from CSV/JSON/Excel, then let visitors search, browse A-Z, and discover a name of the day.
 * Version:           2.1.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            ESTASOFT TECHNOLOGIES
 * Author URI:        https://www.estasoft.com
 * License:           GPL v2 or later
 * License URI:        https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       estasoft-name-catalog
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

define( 'WPNED_VERSION', '2.1.0' );
define( 'WPNED_PLUGIN_FILE', __FILE__ );
define( 'WPNED_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'WPNED_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'WPNED_MIN_PHP', '7.4' );

/**
 * Bail out safely on unsupported PHP versions instead of causing a fatal error.
 */
if ( version_compare( PHP_VERSION, WPNED_MIN_PHP, '<' ) ) {
	add_action(
		'admin_notices',
		function () {
			if ( ! current_user_can( 'activate_plugins' ) ) {
				return;
			}
			echo '<div class="notice notice-error"><p>' .
				esc_html__( 'Estasoft Name Catalog requires PHP 7.4 or higher. Please contact your host to upgrade PHP.', 'estasoft-name-catalog' ) .
				'</p></div>';
		}
	);
	return;
}

/**
 * mb_substr() is virtually always available on WordPress hosts, but
 * this plugin degrades gracefully (multi-byte text truncates on a
 * byte boundary instead of a character boundary) rather than a fatal
 * error if the mbstring extension happens to be missing.
 *
 * @param string   $string
 * @param int      $start
 * @param int|null $length
 * @return string
 */
function wpned_safe_substr( $string, $start, $length = null ) {
	if ( function_exists( 'mb_substr' ) ) {
		return mb_substr( $string, $start, $length );
	}
	return null === $length ? substr( $string, $start ) : substr( $string, $start, $length );
}

require_once WPNED_PLUGIN_DIR . 'includes/class-kses.php';
require_once WPNED_PLUGIN_DIR . 'includes/class-cpt.php';
require_once WPNED_PLUGIN_DIR . 'includes/class-taxonomies.php';
require_once WPNED_PLUGIN_DIR . 'includes/class-redirects.php';
require_once WPNED_PLUGIN_DIR . 'includes/class-meta-fields.php';
require_once WPNED_PLUGIN_DIR . 'includes/class-admin-columns.php';
require_once WPNED_PLUGIN_DIR . 'includes/class-shortcodes.php';
require_once WPNED_PLUGIN_DIR . 'includes/class-assets.php';
require_once WPNED_PLUGIN_DIR . 'includes/class-templates.php';
require_once WPNED_PLUGIN_DIR . 'includes/class-alphabet.php';
require_once WPNED_PLUGIN_DIR . 'includes/class-query-filters.php';
require_once WPNED_PLUGIN_DIR . 'includes/class-similar-names.php';
require_once WPNED_PLUGIN_DIR . 'includes/class-import-undo.php';
require_once WPNED_PLUGIN_DIR . 'includes/class-importer.php';
require_once WPNED_PLUGIN_DIR . 'includes/class-import-samples.php';
require_once WPNED_PLUGIN_DIR . 'includes/class-breadcrumbs.php';
require_once WPNED_PLUGIN_DIR . 'includes/class-seo.php';
require_once WPNED_PLUGIN_DIR . 'includes/class-settings.php';
require_once WPNED_PLUGIN_DIR . 'includes/class-popularity.php';
require_once WPNED_PLUGIN_DIR . 'includes/class-bulk-edit.php';
require_once WPNED_PLUGIN_DIR . 'includes/class-export.php';
require_once WPNED_PLUGIN_DIR . 'includes/class-fulltext.php';
require_once WPNED_PLUGIN_DIR . 'includes/class-namelist-sync.php';
require_once WPNED_PLUGIN_DIR . 'includes/class-duplicates.php';
require_once WPNED_PLUGIN_DIR . 'includes/class-diagnostics.php';
require_once WPNED_PLUGIN_DIR . 'includes/class-getting-started.php';
require_once WPNED_PLUGIN_DIR . 'includes/class-term-tools.php';
require_once WPNED_PLUGIN_DIR . 'includes/class-completeness.php';
require_once WPNED_PLUGIN_DIR . 'includes/class-tools-nav.php';
require_once WPNED_PLUGIN_DIR . 'includes/class-shortcode-registry.php';

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once WPNED_PLUGIN_DIR . 'includes/class-cli-import.php';
}

/**
 * Main plugin bootstrap. Single responsibility: wire up every module.
 */
final class WPNED_Plugin {

	/**
	 * @var WPNED_Plugin|null
	 */
	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		WPNED_CPT::instance();
		WPNED_Taxonomies::instance();
		WPNED_Meta_Fields::instance();
		WPNED_Redirects::instance();
		WPNED_Admin_Columns::instance();
		WPNED_Shortcodes::instance();
		WPNED_Assets::instance();
		WPNED_Templates::instance();
		WPNED_Query_Filters::instance();
		WPNED_Similar::instance();
		WPNED_Importer::instance();
		WPNED_Import_Samples::instance();
		WPNED_SEO::instance();
		WPNED_Settings::instance();
		WPNED_Popularity::instance();
		WPNED_Bulk_Edit::instance();
		WPNED_Export::instance();
		WPNED_Fulltext::instance();
		WPNED_Namelist_Sync::instance();
		WPNED_Duplicates::instance();
		WPNED_Diagnostics::instance();
		WPNED_Getting_Started::instance();
		WPNED_Term_Tools::instance();
		WPNED_Completeness::instance();
		WPNED_Tools_Nav::instance();
		WPNED_Shortcode_Registry::instance();

		// No load_plugin_textdomain() call: WordPress.org automatically loads this plugin's
		// translations for any hosted plugin since WP 4.6 - calling it manually is now redundant
		// (and, per the plugin directory's own guidelines, discouraged).
		// Priority 99: runs after our CPT/taxonomies register on the
		// default priority, so the rules being flushed include them.
		add_action( 'init', array( $this, 'maybe_flush_rewrite_rules' ), 99 );
	}

	/**
	 * Activation already flushes rewrite rules, but a plugin *update*
	 * doesn't re-run activation - so a release that adds new URL
	 * structures (e.g. the /root/... pages) would 404 until someone
	 * happened to re-save Settings > Permalinks. This compares the
	 * version rewrite rules were last flushed for against the current
	 * one and flushes once whenever they differ.
	 *
	 * @param string|false $stored  Last version flushed for.
	 * @param string       $current Running version.
	 * @return bool
	 */
	public static function needs_rewrite_flush( $stored, $current ) {
		return (string) $stored !== (string) $current;
	}

	public function maybe_flush_rewrite_rules() {
		if ( ! self::needs_rewrite_flush( get_option( 'wpned_rewrite_version', false ), WPNED_VERSION ) ) {
			return;
		}
		flush_rewrite_rules();
		update_option( 'wpned_rewrite_version', WPNED_VERSION );
	}

	/**
	 * Prevent cloning and unserialization (singleton integrity).
	 */
	private function __clone() {}
	public function __wakeup() {
		throw new Exception( 'Cannot unserialize a singleton.' );
	}
}

/**
 * Boot the plugin once all plugins are loaded (so taxonomies/CPTs from
 * other plugins, if any dependency existed, would already be available).
 */
function wpned_boot() {
	return WPNED_Plugin::instance();
}
add_action( 'plugins_loaded', 'wpned_boot' );

/**
 * Activation: register CPT + taxonomies immediately so rewrite rules
 * flush correctly on the same request, and seed default gender terms.
 */
register_activation_hook( __FILE__, 'wpned_activate' );
function wpned_activate() {
	require_once WPNED_PLUGIN_DIR . 'includes/class-cpt.php';
	require_once WPNED_PLUGIN_DIR . 'includes/class-taxonomies.php';

	WPNED_CPT::register_post_type();
	WPNED_Taxonomies::register_taxonomies();

	if ( ! term_exists( 'Boy', 'wpned_gender' ) ) {
		wp_insert_term( __( 'Boy', 'estasoft-name-catalog' ), 'wpned_gender' );
	}
	if ( ! term_exists( 'Girl', 'wpned_gender' ) ) {
		wp_insert_term( __( 'Girl', 'estasoft-name-catalog' ), 'wpned_gender' );
	}

	flush_rewrite_rules();
}

/**
 * Deactivation: flush rewrite rules only. We deliberately do NOT delete
 * any content on deactivation - only uninstall.php (explicit delete) does that.
 */
register_deactivation_hook( __FILE__, 'wpned_deactivate' );
function wpned_deactivate() {
	flush_rewrite_rules();
}
