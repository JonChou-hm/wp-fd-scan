<?php
/**
 * Free plugin: one-click add page to default menu.
 *
 * @package AddPageToMenu
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers row actions and AJAX handler for the free flow.
 */
class SAPTM_Add_To_Menu {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function init(): void {
		add_filter( 'page_row_actions', array( $this, 'add_row_action' ), 10, 2 );
		add_action( 'wp_ajax_saptm_add_page_to_menu', array( $this, 'ajax_add_page_to_menu' ) );
	}

	/**
	 * Add row action on the Pages list.
	 *
	 * @param array<string, string> $actions Row actions.
	 * @param WP_Post                 $post    Current post.
	 * @return array<string, string>
	 */
	public function add_row_action( array $actions, WP_Post $post ): array {
		if ( 'page' !== $post->post_type ) {
			return $actions;
		}

		if ( ! current_user_can( 'edit_theme_options' ) ) {
			return $actions;
		}

		if ( 'publish' !== $post->post_status ) {
			return $actions;
		}

		$actions['saptm_add_to_menu'] = sprintf(
			'<a href="#" class="saptm-add-to-menu-link" data-page-id="%1$d" data-nonce="%2$s">%3$s</a>',
			(int) $post->ID,
			esc_attr( wp_create_nonce( 'saptm_add_page_to_menu' ) ),
			esc_html__( 'Add to Menu', 'menulo-add-page-to-menu' )
		);

		return $actions;
	}

	/**
	 * AJAX: add a single page to the default menu.
	 *
	 * @return void
	 */
	public function ajax_add_page_to_menu(): void {
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'saptm_add_page_to_menu' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Security check failed.', 'menulo-add-page-to-menu' ) ),
				403
			);
		}

		if ( ! current_user_can( 'edit_theme_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You do not have permission to do this.', 'menulo-add-page-to-menu' ) ),
				403
			);
		}

		$page_id = isset( $_POST['page_id'] ) ? absint( wp_unslash( $_POST['page_id'] ) ) : 0;

		if ( $page_id <= 0 ) {
			wp_send_json_error( array( 'message' => __( 'Invalid page.', 'menulo-add-page-to-menu' ) ) );
		}

		$result = SAPTM_Menu_Helper::add_page_to_default_menu( $page_id );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => wp_strip_all_tags( $result->get_error_message() ) ) );
		}

		$page      = get_post( $page_id );
		$menu_name = SAPTM_Menu_Helper::get_menu_name( SAPTM_Menu_Helper::get_default_menu_id() );

		wp_send_json_success(
			array(
				'message' => sprintf(
					/* translators: 1: page title, 2: menu name */
					__( '"%1$s" was added to "%2$s".', 'menulo-add-page-to-menu' ),
					wp_strip_all_tags( $page ? $page->post_title : '' ),
					wp_strip_all_tags( $menu_name )
				),
			)
		);
	}
}
