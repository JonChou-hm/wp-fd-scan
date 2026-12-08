<?php
/**
 * Main plugin bootstrap.
 *
 * @package ContentVisibility
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once CONTENT_VISIBILITY_PLUGIN_DIR . 'includes/class-settings.php';
require_once CONTENT_VISIBILITY_PLUGIN_DIR . 'includes/class-scan-signals.php';
require_once CONTENT_VISIBILITY_PLUGIN_DIR . 'includes/class-scan-results.php';
require_once CONTENT_VISIBILITY_PLUGIN_DIR . 'includes/class-scan-state.php';
require_once CONTENT_VISIBILITY_PLUGIN_DIR . 'includes/class-scanner.php';
require_once CONTENT_VISIBILITY_PLUGIN_DIR . 'includes/class-recommendations.php';
require_once CONTENT_VISIBILITY_PLUGIN_DIR . 'includes/class-recommendation-rules.php';
require_once CONTENT_VISIBILITY_PLUGIN_DIR . 'includes/class-openai-client.php';
require_once CONTENT_VISIBILITY_PLUGIN_DIR . 'includes/class-ai-improvement-plan.php';
require_once CONTENT_VISIBILITY_PLUGIN_DIR . 'includes/class-ai-readable-files.php';
require_once CONTENT_VISIBILITY_PLUGIN_DIR . 'includes/class-ai-readable-endpoints.php';
require_once CONTENT_VISIBILITY_PLUGIN_DIR . 'includes/class-admin-scan.php';
require_once CONTENT_VISIBILITY_PLUGIN_DIR . 'includes/class-admin-ai-plan.php';
require_once CONTENT_VISIBILITY_PLUGIN_DIR . 'includes/class-admin-ai-readable.php';
require_once CONTENT_VISIBILITY_PLUGIN_DIR . 'includes/class-admin-status.php';
require_once CONTENT_VISIBILITY_PLUGIN_DIR . 'includes/class-admin-dashboard.php';
require_once CONTENT_VISIBILITY_PLUGIN_DIR . 'includes/class-admin-user-guide.php';
require_once CONTENT_VISIBILITY_PLUGIN_DIR . 'includes/class-admin-external-ai-ranking.php';
require_once CONTENT_VISIBILITY_PLUGIN_DIR . 'includes/class-admin-settings.php';

/**
 * Core plugin loader.
 */
final class Content_Visibility {

	private static ?self $instance = null;

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	private function __construct() {}

	public function init(): void {
		if ( ! $this->meets_requirements() ) {
			add_action( 'admin_notices', array( $this, 'render_requirements_notice' ) );
			return;
		}

		if ( is_admin() ) {
			Content_Visibility_Admin_Scan::init();
			Content_Visibility_Admin_AI_Plan::init();
			Content_Visibility_Admin_AI_Readable::init();
			Content_Visibility_Admin_Status::init();
			Content_Visibility_Admin_Dashboard::instance()->init();
			Content_Visibility_Admin_User_Guide::instance()->init();
			Content_Visibility_Admin_External_AI_Ranking::instance()->init();
			Content_Visibility_Admin_Settings::instance()->init();
		}

		Content_Visibility_AI_Readable_Endpoints::init();
	}

	public static function activate(): void {
		if ( ! get_option( Content_Visibility_Settings::OPTION_KEY ) ) {
			add_option( Content_Visibility_Settings::OPTION_KEY, Content_Visibility_Settings::defaults(), '', false );
		}

		Content_Visibility_AI_Readable_Endpoints::flush_rewrite_rules();
	}

	public static function deactivate(): void {
		flush_rewrite_rules();
	}

	private function meets_requirements(): bool {
		global $wp_version;

		return version_compare( (string) $wp_version, '6.4', '>=' )
			&& version_compare( PHP_VERSION, '8.0', '>=' );
	}

	public function render_requirements_notice(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		echo '<div class="notice notice-error"><p>';
		echo esc_html__(
			'Content Visibility requires WordPress 6.4 or newer and PHP 8.0 or newer.',
			'content-publicity'
		);
		echo '</p></div>';
	}
}
