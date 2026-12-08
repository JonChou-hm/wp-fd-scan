<?php
defined( 'ABSPATH' ) || exit;

class OF4301_Core {

	private static ?OF4301_Core $instance = null;

	public static function instance(): OF4301_Core {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		$this->load_includes();
		$this->init_hooks();
	}

	private function load_includes(): void {
		require_once OF4301_PATH . 'includes/class-of4301-icons.php';
		require_once OF4301_PATH . 'includes/class-of4301-logger.php';
		require_once OF4301_PATH . 'includes/class-of4301-redirects.php';
		require_once OF4301_PATH . 'includes/class-of4301-404-handler.php';
		require_once OF4301_PATH . 'includes/class-of4301-email.php';
		require_once OF4301_PATH . 'includes/class-of4301-woocommerce.php';
		require_once OF4301_PATH . 'includes/class-of4301-suggestions.php';
		require_once OF4301_PATH . 'includes/class-of4301-gsc.php';
		require_once OF4301_PATH . 'includes/class-of4301-dead-check.php';
		require_once OF4301_PATH . 'includes/class-of4301-ajax.php';

		if ( is_admin() ) {
			require_once OF4301_PATH . 'includes/class-of4301-our-plugins.php';
			require_once OF4301_PATH . 'admin/class-of4301-admin.php';
			OF4301_Admin::instance();
		}
	}

	private function init_hooks(): void {
		// Cron: auto-clean old logs.
		add_action( 'of4301_auto_clean_logs', [ OF4301_Logger::class, 'auto_clean' ] );

		// Cron: digest email.
		add_action( 'of4301_digest_email', [ OF4301_Email::class, 'send_digest' ] );

		// 404 handler.
		add_action( 'template_redirect', [ OF4301_404_Handler::class, 'handle' ], 1 );

		// Invalidate suggestion URL index on content changes.
		add_action( 'save_post',    [ OF4301_Suggestions::class, 'invalidate' ] );
		add_action( 'delete_post',  [ OF4301_Suggestions::class, 'invalidate' ] );
		add_action( 'edited_term',  [ OF4301_Suggestions::class, 'invalidate' ] );
		add_action( 'delete_term',  [ OF4301_Suggestions::class, 'invalidate' ] );

		// GSC OAuth callback (fires before admin page renders).
		add_action( 'admin_init', [ OF4301_GSC::class, 'handle_callback' ] );

		// Cron: weekly dead destination check.
		add_action( OF4301_Dead_Check::CRON_HOOK, [ OF4301_Dead_Check::class, 'run_check' ] );
	}
}
