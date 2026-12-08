<?php
/**
 * Plugin Name:       Sobi Forms
 * Plugin URI:        https://sobiforms.com
 * Description:       Create fast, lightweight WordPress contact forms with drag-and-drop builder, CSV export, file uploads, SMTP, webhooks, spam protection, and inbox.
 * Version:           1.12.5
 * Author:            alesas
 * Author URI:        https://profiles.wordpress.org/alesas/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       sobi-forms
 * Domain Path:       /languages
 * Requires at least: 6.0
 * Requires PHP:      7.4
 */

// Sécurité absolue : Bloquer l'accès direct par URL.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SOBIFORMS_VERSION', '1.12.5' );
define( 'SOBIFORMS_FILE', __FILE__ );
define( 'SOBIFORMS_PATH', plugin_dir_path( __FILE__ ) );
define( 'SOBIFORMS_URL', plugin_dir_url( __FILE__ ) );
define( 'SOBIFORMS_BASENAME', plugin_basename( __FILE__ ) );

require_once SOBIFORMS_PATH . 'includes/class-license.php';
require_once SOBIFORMS_PATH . 'includes/class-feature-flags.php';
require_once SOBIFORMS_PATH . 'includes/class-pro-extensions.php';
require_once SOBIFORMS_PATH . 'includes/class-db.php';
require_once SOBIFORMS_PATH . 'includes/class-capabilities.php';
require_once SOBIFORMS_PATH . 'includes/class-akismet.php';
require_once SOBIFORMS_PATH . 'includes/class-features.php';
require_once SOBIFORMS_PATH . 'includes/class-smtp.php';
require_once SOBIFORMS_PATH . 'includes/class-mail.php';
require_once SOBIFORMS_PATH . 'includes/class-mail-log.php';
require_once SOBIFORMS_PATH . 'includes/class-webhook-log.php';
require_once SOBIFORMS_PATH . 'includes/class-turnstile.php';
require_once SOBIFORMS_PATH . 'includes/class-apps.php';
require_once SOBIFORMS_PATH . 'includes/class-apps-smtp.php';
require_once SOBIFORMS_PATH . 'includes/class-apps-webhooks.php';
require_once SOBIFORMS_PATH . 'includes/class-brevo.php';
require_once SOBIFORMS_PATH . 'includes/class-apps-brevo.php';
require_once SOBIFORMS_PATH . 'includes/class-mailchimp.php';
require_once SOBIFORMS_PATH . 'includes/class-apps-mailchimp.php';
require_once SOBIFORMS_PATH . 'includes/class-apps-antispam.php';
require_once SOBIFORMS_PATH . 'includes/class-export-jobs.php';
require_once SOBIFORMS_PATH . 'includes/class-export-csv.php';
require_once SOBIFORMS_PATH . 'includes/class-export-json.php';
require_once SOBIFORMS_PATH . 'includes/class-apps-exports.php';
require_once SOBIFORMS_PATH . 'includes/class-apps-admin.php';
require_once SOBIFORMS_PATH . 'includes/class-submission-actions.php';
require_once SOBIFORMS_PATH . 'includes/class-template-resolver.php';
require_once SOBIFORMS_PATH . 'includes/class-email-templates.php';
require_once SOBIFORMS_PATH . 'includes/class-automations.php';
require_once SOBIFORMS_PATH . 'includes/class-form-repository.php';
require_once SOBIFORMS_PATH . 'includes/class-form-transfer.php';
require_once SOBIFORMS_PATH . 'includes/class-conditional-logic.php';
require_once SOBIFORMS_PATH . 'includes/class-form-templates.php';
require_once SOBIFORMS_PATH . 'includes/class-file-upload.php';
require_once SOBIFORMS_PATH . 'includes/class-submission-timeline.php';
require_once SOBIFORMS_PATH . 'includes/class-submission-tags.php';
require_once SOBIFORMS_PATH . 'includes/class-submission-statuses.php';
require_once SOBIFORMS_PATH . 'includes/class-inbox-pro-settings.php';
require_once SOBIFORMS_PATH . 'includes/class-reply-templates.php';
require_once SOBIFORMS_PATH . 'includes/class-portal-viewers.php';
require_once SOBIFORMS_PATH . 'includes/class-portal-actor.php';
require_once SOBIFORMS_PATH . 'includes/class-portal-auth.php';
require_once SOBIFORMS_PATH . 'includes/class-inbox-actor.php';
require_once SOBIFORMS_PATH . 'includes/class-portal-router.php';
require_once SOBIFORMS_PATH . 'includes/class-portal-ajax.php';
require_once SOBIFORMS_PATH . 'includes/class-portal-export-ajax.php';
require_once SOBIFORMS_PATH . 'includes/class-submission-store.php';
require_once SOBIFORMS_PATH . 'includes/class-privacy.php';
require_once SOBIFORMS_PATH . 'includes/class-form-renderer.php';
require_once SOBIFORMS_PATH . 'includes/class-form-handler.php';
require_once SOBIFORMS_PATH . 'includes/class-webhooks.php';
require_once SOBIFORMS_PATH . 'includes/class-forms-admin.php';
require_once SOBIFORMS_PATH . 'includes/class-email-template-test.php';
require_once SOBIFORMS_PATH . 'includes/class-admin-icons.php';
require_once SOBIFORMS_PATH . 'includes/class-marketing-urls.php';
require_once SOBIFORMS_PATH . 'includes/class-branding.php';
require_once SOBIFORMS_PATH . 'includes/class-admin.php';
require_once SOBIFORMS_PATH . 'includes/class-admin-inbox-ajax.php';
require_once SOBIFORMS_PATH . 'includes/class-block.php';

/**
 * Main plugin bootstrap.
 */
final class Sobiforms_Plugin {

	/** @var Sobiforms_Plugin|null */
	private static $instance = null;

	/**
	 * @return Sobiforms_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		register_activation_hook( SOBIFORMS_FILE, array( 'Sobiforms_DB', 'activate' ) );
		add_action( 'plugins_loaded', array( $this, 'load_textdomain' ) );
		add_action( 'plugins_loaded', array( 'Sobiforms_DB', 'maybe_upgrade' ) );
		add_action( 'admin_init', array( 'Sobiforms_Capabilities', 'register_default_caps' ), 1 );
		add_action( 'plugins_loaded', array( 'Sobiforms_File_Upload', 'maybe_harden_upload_directory' ), 20 );
		add_action( 'init', array( $this, 'register_shortcode' ) );

		Sobiforms_Pro_Extensions::init();
		Sobiforms_Akismet::init();
		Sobiforms_Form_Renderer::register_assets();
		Sobiforms_Form_Handler::init();
		Sobiforms_Webhooks::init();
		Sobiforms_Automations::init();
		Sobiforms_Brevo::init();
		Sobiforms_Mailchimp::init();
		Sobiforms_Submission_Store::init();
		Sobiforms_Privacy::init();
		Sobiforms_Export_Jobs::init();
		Sobiforms_Admin::init();
		Sobiforms_Admin_Inbox_Ajax::init();
		Sobiforms_Portal_Router::init();
		Sobiforms_Portal_Ajax::init();
		Sobiforms_Portal_Export_Ajax::init();
		Sobiforms_Apps_Admin::init();
		Sobiforms_Forms_Admin::init();
		Sobiforms_Email_Template_Test::init();
		Sobiforms_Block::init();
	}

	public function register_shortcode() {
		add_shortcode( 'sobiforms', array( 'Sobiforms_Form_Renderer', 'shortcode' ) );
	}

	/**
	 * Load plugin translations from languages/ (site locale — standard WordPress i18n).
	 */
	public function load_textdomain() {
		$domain = 'sobi-forms';
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core filter for plugin MO locale.
		$locale = apply_filters( 'plugin_locale', determine_locale(), $domain );
		$mofile = SOBIFORMS_PATH . 'languages/' . $domain . '-' . $locale . '.mo';

		// Prefer bundled MO (ship fr/de/nl/es/pt/it/pl) — works with WP 6.7+ JIT loading + local dev.
		if ( is_readable( $mofile ) ) {
			load_textdomain( $domain, $mofile );
		}

		// phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound
		load_plugin_textdomain(
			'sobi-forms',
			false,
			dirname( SOBIFORMS_BASENAME ) . '/languages'
		);
	}
}

Sobiforms_Plugin::instance();
