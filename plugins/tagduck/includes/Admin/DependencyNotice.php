<?php
/**
 * Notice shown when the bundled libraries (vendor/) are missing.
 *
 * @package TagDuck
 */

namespace TagDuck\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * A git clone without `composer install` has no Action Scheduler. The plugin
 * still boots (settings, connection test) but background processing cannot run.
 */
class DependencyNotice {

	public const ACTION_SCHEDULER_FILE = 'vendor/woocommerce/action-scheduler/action-scheduler.php';

	/**
	 * Constructor.
	 *
	 * @param string|null   $plugin_dir       Plugin directory with trailing slash (tests).
	 * @param callable|null $scheduler_loaded Returns whether Action Scheduler is loaded (tests); default checks the function.
	 */
	public function __construct( private ?string $plugin_dir = null, private $scheduler_loaded = null ) {
		$this->plugin_dir = $plugin_dir ?? TAGDUCK_DIR;
	}

	/**
	 * Hooks (only when something is missing).
	 *
	 * @return void
	 */
	public function register(): void {
		if ( $this->is_missing() ) {
			add_action( 'admin_notices', array( $this, 'render' ) );
		}
	}

	/**
	 * Whether Action Scheduler is not shipped with this copy of the plugin.
	 *
	 * @return bool
	 */
	public function is_missing(): bool {
		return ! is_readable( $this->plugin_dir . self::ACTION_SCHEDULER_FILE );
	}

	/**
	 * Prints the notice for users who can manage plugins.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ( ! current_user_can( 'activate_plugins' ) && ! current_user_can( 'manage_options' ) ) || ! NoticeScreens::allowed() ) {
			return;
		}
		// Another plugin may already provide Action Scheduler (e.g. WooCommerce).
		$loaded = is_callable( $this->scheduler_loaded ) ? (bool) call_user_func( $this->scheduler_loaded ) : function_exists( 'as_schedule_single_action' );
		if ( $loaded ) {
			return;
		}
		printf(
			'<div class="notice notice-error"><p>%1$s <a href="%2$s">%3$s</a></p></div>',
			esc_html__( 'TagDuck: the bundled libraries are missing, so background processing is off. Run "composer install" in the plugin folder, or reinstall the plugin from a release package.', 'tagduck' ),
			esc_url( admin_url( 'plugins.php' ) ),
			esc_html__( 'Go to Plugins', 'tagduck' )
		);
	}
}
