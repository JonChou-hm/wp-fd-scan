<?php
/**
 * No-menu guard popup on the Pages list.
 *
 * @package AddPageToMenu
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders and enqueues the "create a menu first" popup.
 */
class SAPTM_No_Menu_Notice {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_footer', array( $this, 'maybe_render' ) );
	}

	/**
	 * Whether the current screen supports the no-menu notice.
	 *
	 * @return bool
	 */
	private function is_target_screen(): bool {
		if ( ! function_exists( 'get_current_screen' ) ) {
			return false;
		}

		$screen = get_current_screen();

		if ( ! $screen || 'page' !== $screen->post_type ) {
			return false;
		}

		if ( 'edit' === $screen->base ) {
			return true;
		}

		return $screen->is_block_editor();
	}

	/**
	 * Enqueue popup assets when menus are missing on the Pages list.
	 *
	 * @param string $hook_suffix Admin hook suffix.
	 * @return void
	 */
	public function enqueue_assets( string $hook_suffix ): void {
		unset( $hook_suffix );

		if ( ! $this->is_target_screen() || SAPTM_Menu_Helper::has_menus() ) {
			return;
		}

		wp_enqueue_style(
			'saptm-no-menu-notice',
			SAPTM_URL . 'assets/css/no-menu-notice.css',
			array(),
			SAPTM_VERSION
		);

		wp_enqueue_script(
			'saptm-no-menu-notice',
			SAPTM_URL . 'assets/js/no-menu-notice.js',
			array(),
			SAPTM_VERSION,
			true
		);
	}

	/**
	 * Output popup markup in the admin footer.
	 *
	 * @return void
	 */
	public function maybe_render(): void {
		if ( ! $this->is_target_screen() || SAPTM_Menu_Helper::has_menus() ) {
			return;
		}

		$menus_url = admin_url( 'nav-menus.php' );

		include SAPTM_DIR . 'includes/views/no-menu-notice.php';
	}
}
