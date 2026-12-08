<?php
/**
 * Admin assets for the free plugin.
 *
 * @package AddPageToMenu
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Enqueue admin scripts on the Pages list screen.
 */
class SAPTM_Assets {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
	}

	/**
	 * Enqueue scripts only on edit.php?post_type=page.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 * @return void
	 */
	public function enqueue_admin_assets( string $hook_suffix ): void {
		if ( 'edit.php' !== $hook_suffix ) {
			return;
		}

		global $typenow;

		if ( 'page' !== $typenow ) {
			return;
		}

		wp_enqueue_style(
			'saptm-admin-feedback',
			SAPTM_URL . 'assets/css/admin-feedback.css',
			array(),
			SAPTM_VERSION
		);

		wp_enqueue_script(
			'saptm-admin',
			SAPTM_URL . 'assets/js/admin.js',
			array(),
			SAPTM_VERSION,
			true
		);

		wp_localize_script(
			'saptm-admin',
			'saptmAdmin',
			array(
				'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
				'action'      => 'saptm_add_page_to_menu',
				'i18nAdding'  => esc_html__( 'Adding to menu…', 'menulo-add-page-to-menu' ),
				'i18nNetwork' => esc_html__( 'Network error. Please try again.', 'menulo-add-page-to-menu' ),
				'i18nGeneric' => esc_html__( 'Something went wrong. Please try again.', 'menulo-add-page-to-menu' ),
				'i18nClose'   => esc_html__( 'Close', 'menulo-add-page-to-menu' ),
			)
		);

		if ( function_exists( 'wp_set_script_translations' ) ) {
			wp_set_script_translations( 'saptm-admin', 'menulo-add-page-to-menu', SAPTM_DIR . 'languages' );
		}
	}
}
