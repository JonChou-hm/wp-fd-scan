<?php
/**
 * Twig Admin Notices Class
 *
 * Handles admin notices and user guidance for Twig template features.
 *
 * @package WPBitsBlockStudio
 * @since 1.0.0
 */

namespace WPBitsBlockStudio;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages admin notices for Twig template system
 */
class Twig_Admin_Notices {

	use Traits\Singleton;

	/**
	 * User meta key for dismissing Timber notice
	 *
	 * @var string
	 */
	const TIMBER_NOTICE_DISMISSED = 'wpbs_timber_notice_dismissed';

	/**
	 * User meta key for dismissing Twig intro notice
	 *
	 * @var string
	 */
	const TWIG_INTRO_DISMISSED = 'wpbs_twig_intro_dismissed';

	/**
	 * Constructor
	 */
	private function __construct() {
		add_action( 'admin_notices', array( $this, 'show_timber_missing_notice' ) );
		// Removed Twig intro notice as requested by user
		// add_action( 'admin_notices', array( $this, 'show_twig_intro_notice' ) );
		add_action( 'wp_ajax_wpbs_dismiss_timber_notice', array( $this, 'dismiss_timber_notice' ) );
		add_action( 'wp_ajax_wpbs_dismiss_twig_intro', array( $this, 'dismiss_twig_intro' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_notice_scripts' ) );
	}

	/**
	 * Show admin notice for missing Timber dependency
	 */
	public function show_timber_missing_notice() {
		// Only show to users who can install plugins.
		if ( ! current_user_can( 'install_plugins' ) ) {
			return;
		}

		// Check if notice was dismissed.
		if ( get_user_meta( get_current_user_id(), self::TIMBER_NOTICE_DISMISSED, true ) ) {
			return;
		}

		// Check if Timber is available.
		$timber_integration = Timber_Integration::instance();
		if ( $timber_integration->is_timber_available() ) {
			return;
		}

		// Only show on Block Builder pages.
		$screen = get_current_screen();
		if ( ! $screen || strpos( $screen->id, 'wpbits-block-studio' ) === false ) {
			return;
		}

		?>
		<div class="notice notice-warning is-dismissible wpbs-timber-notice" data-notice="timber">
			<?php /* translators: "Timber" is a WordPress library name and should not be translated */ ?>
			<h3><?php esc_html_e( 'WPBitsBlockStudio: Timber Library Required', 'wpbits-block-studio' ); ?></h3>
			<p>
				<?php
				/* translators: "Timber" is a WordPress library name, "Twig" is a template engine name, "PHP" is a programming language — none should be translated */
				esc_html_e(
					'The Timber library is required to use Twig templates in your blocks. Without Timber, you can only use PHP templates.',
					'wpbits-block-studio'
				);
				?>
			</p>
			<p><strong><?php esc_html_e( 'Installation Options:', 'wpbits-block-studio' ); ?></strong></p>
			<ol>
				<li>
					<?php /* translators: "Composer" is a PHP dependency manager and should not be translated */ ?>
					<strong><?php esc_html_e( 'Via Composer (Recommended):', 'wpbits-block-studio' ); ?></strong>
					<br>
					<code>composer require timber/timber</code>
				</li>
				<li>
					<?php /* translators: "Timber" is a WordPress library name and should not be translated */ ?>
					<strong><?php esc_html_e( 'Via WordPress Plugin:', 'wpbits-block-studio' ); ?></strong>
					<br>
					<a href="<?php echo esc_url( admin_url( 'plugin-install.php?s=timber-library&tab=search&type=term' ) ); ?>" class="button button-secondary">
						<?php /* translators: "Timber" is a WordPress library name and should not be translated */ ?>
						<?php esc_html_e( 'Install Timber Plugin', 'wpbits-block-studio' ); ?>
					</a>
					<?php esc_html_e( 'or download from', 'wpbits-block-studio' ); ?>
					<a href="https://wordpress.org/plugins/timber-library/" target="_blank" rel="noopener noreferrer">
						<?php esc_html_e( 'WordPress.org', 'wpbits-block-studio' ); ?>
					</a>
				</li>
			</ol>
			<p>
				<em>
					<?php
					esc_html_e(
						'After installing Timber, refresh this page to enable Twig template features.',
						'wpbits-block-studio'
					);
					?>
				</em>
			</p>
		</div>
		<?php
	}

	/**
	 * Show introductory notice for Twig mode (first-time users)
	 */
	public function show_twig_intro_notice() {
		// Only show to users who can create blocks.
		$role_manager = Role_Manager::instance();
		if ( ! $role_manager->current_user_can( 'manage_blocks' ) ) {
			return;
		}

		// Check if notice was dismissed.
		if ( get_user_meta( get_current_user_id(), self::TWIG_INTRO_DISMISSED, true ) ) {
			return;
		}

		// Check if Timber is available.
		$timber_integration = Timber_Integration::instance();
		if ( ! $timber_integration->is_timber_available() ) {
			return;
		}

		// Only show on Block Builder pages.
		$screen = get_current_screen();
		if ( ! $screen || strpos( $screen->id, 'wpbits-block-studio' ) === false ) {
			return;
		}

		?>
		<div class="notice notice-info is-dismissible wpbs-twig-intro-notice" data-notice="twig-intro">
			<?php /* translators: "Twig" is a template engine name and should not be translated */ ?>
			<h3><?php esc_html_e( 'New: Twig Template Mode Available!', 'wpbits-block-studio' ); ?></h3>
			<p>
				<?php
				/* translators: "Twig" is a template engine name and should not be translated */
				esc_html_e(
					'You can now create block templates using Twig syntax for a safer and more maintainable approach.',
					'wpbits-block-studio'
				);
				?>
			</p>
			<?php /* translators: "Twig" is a template engine name and should not be translated */ ?>
			<p><strong><?php esc_html_e( 'Benefits of Twig Templates:', 'wpbits-block-studio' ); ?></strong></p>
			<ul style="list-style: disc; margin-left: 20px;">
				<li><?php esc_html_e( 'Cleaner, more readable syntax', 'wpbits-block-studio' ); ?></li>
				<li><?php esc_html_e( 'Built-in security with automatic output escaping', 'wpbits-block-studio' ); ?></li>
				<li><?php esc_html_e( 'Sandboxed execution prevents dangerous operations', 'wpbits-block-studio' ); ?></li>
				<li><?php esc_html_e( 'Integrated documentation and examples in the editor', 'wpbits-block-studio' ); ?></li>
				<li><?php esc_html_e( 'Template caching for better performance', 'wpbits-block-studio' ); ?></li>
			</ul>
			<p>
				<?php
				esc_html_e(
					'When creating or editing a block, look for the template mode selector to switch between Twig and PHP templates.',
					'wpbits-block-studio'
				);
				?>
			</p>
		</div>
		<?php
	}

	/**
	 * Dismiss Timber missing notice
	 */
	public function dismiss_timber_notice() {
		check_ajax_referer( 'wpbs-dismiss-notice', 'nonce' );

		if ( ! current_user_can( 'install_plugins' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'wpbits-block-studio' ) ) );
		}

		update_user_meta( get_current_user_id(), self::TIMBER_NOTICE_DISMISSED, true );
		wp_send_json_success();
	}

	/**
	 * Dismiss Twig intro notice
	 */
	public function dismiss_twig_intro() {
		check_ajax_referer( 'wpbs-dismiss-notice', 'nonce' );

		$role_manager = Role_Manager::instance();
		if ( ! $role_manager->current_user_can( 'manage_blocks' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'wpbits-block-studio' ) ) );
		}

		update_user_meta( get_current_user_id(), self::TWIG_INTRO_DISMISSED, true );
		wp_send_json_success();
	}

	/**
	 * Enqueue scripts for dismissible notices
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_notice_scripts( $hook ) {
		// Only load on Block Builder pages.
		if ( strpos( $hook, 'wpbits-block-studio' ) === false ) {
			return;
		}

		$script_path = WPBS_PLUGIN_DIR . 'assets/js/admin-notices.js';
		if ( ! file_exists( $script_path ) ) {
			return;
		}

		wp_enqueue_script(
			'wpbs-admin-notices',
			WPBS_PLUGIN_URL . 'assets/js/admin-notices.js',
			array( 'jquery' ),
			WPBS_VERSION,
			true
		);

		wp_localize_script(
			'wpbs-admin-notices',
			'wpbsNotices',
			array(
				'nonce'   => wp_create_nonce( 'wpbs-dismiss-notice' ),
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			)
		);
	}
}
