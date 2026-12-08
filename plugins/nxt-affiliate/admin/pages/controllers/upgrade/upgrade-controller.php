<?php
// phpcs:ignoreFile WordPress.Files.FileName.InvalidClassFileName -- Project architecture uses controller/view filenames without class- prefixes.
/**
 * Upgrade admin controller.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Upgrade_Controller
 */
class NXTAF_Upgrade_Controller {

	/**
	 * Assets manager.
	 *
	 * @var NXTAF_Assets
	 */
	protected $assets;

	/**
	 * Constructor.
	 *
	 * @param NXTAF_Assets $assets Assets manager.
	 */
	public function __construct( $assets ) {
		$this->assets = $assets;
	}

	/**
	 * Register controller hooks.
	 *
	 * @param NXTAF_Loader $loader Loader instance.
	 * @return void
	 */
	public function register( $loader ) {
		$loader->add_action( 'admin_enqueue_scripts', $this, 'enqueue_assets', 20 );
	}

	/**
	 * Enqueue upgrade assets only on the Upgrade screen.
	 *
	 * @param string $hook_suffix Current hook suffix.
	 * @return void
	 */
	public function enqueue_assets( $hook_suffix = '' ) {
		unset( $hook_suffix );

		if ( ! $this->is_upgrade_screen() ) {
			return;
		}

		$this->assets->enqueue_admin_upgrade_assets();
	}

	/**
	 * Render the Upgrade page.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( NXTAF_Config::get_capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to access the affiliate upgrade page.', 'nxt-affiliate' ) );
		}

		NXTAF_Upgrade_Page::render(
			array(
				'page_title' => __( 'Upgrade', 'nxt-affiliate' ),
			)
		);
	}

	/**
	 * Determine whether the current screen is the Upgrade screen.
	 *
	 * @return bool
	 */
	protected function is_upgrade_screen() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen detection from the admin page query string.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : '';

		return NXTAF_Config::get_upgrade_page_slug() === $page;
	}
}
