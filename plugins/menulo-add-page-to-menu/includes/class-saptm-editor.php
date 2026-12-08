<?php
/**
 * Block editor sidebar panel for adding a page to the menu.
 *
 * @package AddPageToMenu
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Enqueues Gutenberg document panel assets on the page editor.
 */
class SAPTM_Editor {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_editor_assets' ) );
	}

	/**
	 * Whether the current screen is the block editor for a page.
	 *
	 * @return bool
	 */
	private function is_page_block_editor(): bool {
		if ( ! function_exists( 'get_current_screen' ) ) {
			return false;
		}

		$screen = get_current_screen();

		if ( ! $screen || ! $screen->is_block_editor() || 'page' !== $screen->post_type ) {
			return false;
		}

		return true;
	}

	/**
	 * Enqueue editor script and feedback styles on the page block editor.
	 *
	 * @return void
	 */
	public function enqueue_editor_assets(): void {
		if ( ! $this->is_page_block_editor() || ! current_user_can( 'edit_theme_options' ) ) {
			return;
		}

		wp_enqueue_style(
			'saptm-admin-feedback',
			SAPTM_URL . 'assets/css/admin-feedback.css',
			array(),
			SAPTM_VERSION
		);

		wp_enqueue_script(
			'saptm-editor',
			SAPTM_URL . 'assets/js/editor.js',
			array(
				'wp-plugins',
				'wp-edit-post',
				'wp-element',
				'wp-components',
				'wp-data',
				'wp-i18n',
			),
			SAPTM_VERSION,
			true
		);

		wp_localize_script(
			'saptm-editor',
			'saptmEditor',
			array(
				'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
				'action'      => 'saptm_add_page_to_menu',
				'nonce'       => wp_create_nonce( 'saptm_add_page_to_menu' ),
				'postId'      => absint( get_the_ID() ),
				'i18nAdding'  => __( 'Adding to menu…', 'menulo-add-page-to-menu' ),
				'i18nNetwork' => __( 'Network error. Please try again.', 'menulo-add-page-to-menu' ),
				'i18nGeneric' => __( 'Something went wrong. Please try again.', 'menulo-add-page-to-menu' ),
				'i18nClose'   => __( 'Close', 'menulo-add-page-to-menu' ),
				'i18nButton'  => __( 'Add to menu', 'menulo-add-page-to-menu' ),
				'i18nHelp'    => __( 'Publish this page before adding it to a menu.', 'menulo-add-page-to-menu' ),
			)
		);

		if ( function_exists( 'wp_set_script_translations' ) ) {
			wp_set_script_translations( 'saptm-editor', 'menulo-add-page-to-menu', SAPTM_DIR . 'languages' );
		}
	}
}
