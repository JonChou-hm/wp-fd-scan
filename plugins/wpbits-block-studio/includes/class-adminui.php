<?php
/**
 * Admin UI Class
 *
 * @package WPBitsBlockStudio
 * @since 1.0.0
 */

namespace WPBitsBlockStudio;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages admin interface and menu pages
 */
class AdminUI {


	use Traits\Singleton;

	/**
	 * Constructor
	 */
	private function __construct() {
		add_action( 'admin_menu', array( $this, 'register_admin_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_filter( 'plugin_action_links_' . WPBS_PLUGIN_BASENAME, array( $this, 'add_action_links' ) );
	}

	/**
	 * Register admin menu pages
	 */
	public function register_admin_menu() {
		$role_manager = Role_Manager::instance();

		// Determine minimum capability for viewing.
		$view_capability = $role_manager->current_user_can( 'manage_blocks' ) ? 'read' : 'manage_options';

		// Main menu page.
		add_menu_page(
			__( 'WPBits Block Studio', 'wpbits-block-studio' ),
			__( 'WPBits Block Studio', 'wpbits-block-studio' ),
			$view_capability,
			'wpbits-block-studio',
			array( $this, 'render_dashboard_page' ),
			'data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iMjAiIGhlaWdodD0iMjAiIHZpZXdCb3g9IjAgMCA2MiA2NCIgZmlsbD0ibm9uZSIgeG1sbnM9Imh0dHA6Ly93d3cudzMub3JnLzIwMDAvc3ZnIj4KPHBhdGggZD0iTTUuMDc2MzkgMTEuNjM5N0wyNy4yMDM0IDEuNDQ2NzVDMjkuNTUwNSAwLjM1NDE3MSAzMi4zMTc3IDAuNTAyMDA4IDM0LjUyNTggMS44Mzk0N0w1Ny4zNTgzIDE1LjY5NzhDNTkuNTY2MyAxNy4wMzUzIDYwLjkwMzMgMTkuMzc5OCA2MC44OTE5IDIxLjg5Mkw2MC44MDc4IDQ1LjQ1OTRDNjAuNzk2MiA0OC4yNDUxIDU5LjEzODcgNTAuNzgzOCA1Ni41MzYgNTEuOTk5MUwzNC40MDkgNjIuMTkyMUMzMi4wNjIgNjMuMjg0OCAyOS4yOTQ3IDYzLjEzNjkgMjcuMDg2NiA2MS43OTk0TDQuMjU0MjggNDcuOTQwOUMyLjA0NjE4IDQ2LjYwMzQgMC43MDkyODYgNDQuMjU5MSAwLjcyMDY1OCA0MS43NDY5TDAuNzYzMzcxIDI5LjA3NjJMMC43OTk5ODQgMTguMTc5NUMwLjgxMTM1NiAxNS4zOTM1IDIuNDY5MTYgMTIuODU1MiA1LjA2Njk1IDExLjY0NDJMNS4wNzYzOSAxMS42Mzk3WiIgc3Ryb2tlPSIjMEVBQUM2IiBzdHJva2Utd2lkdGg9IjEuNDQxMTgiIHN0cm9rZS1taXRlcmxpbWl0PSIxMCIvPgo8cGF0aCBkPSJNMzUuMTY4NiA1NC45NzU5TDUwLjk0NTYgNDcuNzA1NkM1Mi41NTg2IDQ2Ljk1MjIgNTMuNjA5IDQ1LjM0NSA1My42MTQ2IDQzLjYxMjlMNTMuNjc0OCAyNi41OTYzIiBzdHJva2U9IiMwQUFBQzYiIHN0cm9rZS13aWR0aD0iMS4xNTI5NCIgc3Ryb2tlLW1pdGVybGltaXQ9IjEwIi8+CjxwYXRoIGQ9Ik00Ny42MTM2IDI1LjQ2OTZMMzQuMDQzMyAzMS43OTY3QzMyLjQzODcgMzIuNTYyMyAzMS4zOTcgMzQuMTY1NiAzMS4zOTE0IDM1Ljg5MzdMMzEuMzM3MSA1MC44Nzk2IiBzdHJva2U9IiMwQUFBQzYiIHN0cm9rZS13aWR0aD0iMS4xNTI5NCIgc3Ryb2tlLW1pdGVybGltaXQ9IjEwIi8+CjxwYXRoIGQ9Ik01My42Mzk1IDMzLjYyODNMNTMuNjY3NCAyNS4xNzRDNTMuNjY4IDI0LjQxNTYgNTMuMTIyMiAyNC4wMDA3IDUyLjg4NTggMjMuODU1NUM1Mi42NDk1IDIzLjcxNDMgNTIuMDIxOSAyMy40MTU3IDUxLjMxMjIgMjMuNzQ2N0w0Ni44MTc0IDI1Ljg0MDUiIHN0cm9rZT0iIzBBQUFDNiIgc3Ryb2tlLXdpZHRoPSIxLjE1Mjk0IiBzdHJva2UtbWl0ZXJsaW1pdD0iMTAiLz4KPHBhdGggZD0iTTMxLjM2MDMgNDUuMTA2NEwzMS4zMjc2IDU0LjM2ODlDMzEuMzI3IDU1LjEyMzEgMzEuODM4MiA1NS41MTcxIDMyLjA1NzMgNTUuNjVDMzIuMjc2NyA1NS43ODI5IDMyLjg2NTYgNTYuMDYwOSAzMy41NzA5IDU1LjcyOTlMNDMuNTA2OSA1MS4xNjE0IiBzdHJva2U9IiMwQUFBQzYiIHN0cm9rZS13aWR0aD0iMS4xNTI5NCIgc3Ryb2tlLW1pdGVybGltaXQ9IjEwIi8+CjxwYXRoIGQ9Ik0yNi43MzA5IDMxLjAxNjVMNy40ODUyNyAxOC4wMzE1IiBzdHJva2U9IiMwRUFBQzYiIHN0cm9rZS13aWR0aD0iMS4xNSIgc3Ryb2tlLWxpbmVjYXA9InJvdW5kIi8+CjxlbGxpcHNlIGN4PSIzOS4zOTIiIGN5PSIzOS43MjA2IiByeD0iMS41IiByeT0iMiIgZmlsbD0iIzBBQUFDNiIvPgo8ZWxsaXBzZSBjeD0iNDYuMzkyIiBjeT0iMzYuNzIwNiIgcng9IjEuNSIgcnk9IjIiIGZpbGw9IiMwQUFBQzYiLz4KPC9zdmc+Cg==',
			30
		);

		// Dashboard submenu.
		add_submenu_page(
			'wpbits-block-studio',
			__( 'Dashboard', 'wpbits-block-studio' ),
			__( 'Dashboard', 'wpbits-block-studio' ),
			$view_capability,
			'wpbits-block-studio',
			array( $this, 'render_dashboard_page' )
		);

		// Create Block submenu.
		if ( $role_manager->current_user_can( 'manage_blocks' ) ) {
			// Check if we are currently editing a block.
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading $_GET['page'] and $_GET['block'] for admin menu routing; no data modification.
			$block_id = ( isset( $_GET['page'] ) && 'wpbits-block-studio-manage' === $_GET['page'] && isset( $_GET['block'] ) ) ? \sanitize_key( $_GET['block'] ) : '';

			$menu_label = $block_id ? __( 'Edit Block', 'wpbits-block-studio' ) : __( 'Create New Block', 'wpbits-block-studio' );

			add_submenu_page(
				'wpbits-block-studio',
				$menu_label,
				$menu_label,
				'read',
				'wpbits-block-studio-manage',
				array( $this, 'render_manage_page' )
			);
		}

		// Settings submenu.
		if ( $role_manager->current_user_can( 'manage_blocks' ) ) {
			add_submenu_page(
				'wpbits-block-studio',
				_x( 'Settings', 'submenu page title', 'wpbits-block-studio' ),
				_x( 'Settings', 'submenu page title', 'wpbits-block-studio' ),
				'read',
				'wpbits-block-studio-settings',
				array( $this, 'render_settings_page' )
			);
		}
	}

	/**
	 * Register plugin settings
	 */
	public function register_settings() {
		register_setting(
			'wpbs_settings_group',
			'wpbs_settings',
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'default'           => array(
					'auto_compile_scss'   => true,
					'enable_live_preview' => true,
					'default_namespace'   => 'custom',
				),
			)
		);
	}

	/**
	 * Sanitize settings
	 *
	 * @param array $settings Settings array to sanitize.
	 * @return array Sanitized settings.
	 */
	public function sanitize_settings( $settings ) {
		$sanitized = array();

		if ( isset( $settings['auto_compile_scss'] ) ) {
			$sanitized['auto_compile_scss'] = (bool) $settings['auto_compile_scss'];
		}

		if ( isset( $settings['enable_live_preview'] ) ) {
			$sanitized['enable_live_preview'] = (bool) $settings['enable_live_preview'];
		}

		if ( isset( $settings['default_namespace'] ) ) {
			$sanitized['default_namespace'] = \sanitize_key( $settings['default_namespace'] );
		}

		return $sanitized;
	}

	/**
	 * Render dashboard page
	 */
	public function render_dashboard_page() {
		echo '<div id="wpbs-admin-root" class="wrap" data-page="dashboard"></div>';
	}

	/**
	 * Render manage block page (handles both create and edit)
	 */
	public function render_manage_page() {
		// Check if we're editing (block parameter present) or creating (no parameter).
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading $_GET['block'] for admin page routing; no data modification.
		$block_id  = isset( $_GET['block'] ) ? \sanitize_key( $_GET['block'] ) : '';
		$page_type = $block_id ? 'edit' : 'create';

		echo '<div id="wpbs-admin-root" class="wrap" data-page="' . \esc_attr( $page_type ) . '" data-block-id="' . \esc_attr( $block_id ) . '"></div>';
	}

	/**
	 * Render create block page (legacy - redirects to manage page)
	 */
	public function render_create_page() {
		$this->render_manage_page();
	}

	/**
	 * Render settings page
	 */
	public function render_settings_page() {
		echo '<div id="wpbs-admin-root" class="wrap" data-page="settings"></div>';
	}

	/**
	 * Render edit block page
	 */
	public function render_edit_page() {
		// Verify nonce if provided, but allow access without nonce for direct admin navigation.
		if ( isset( $_GET['_wpnonce'] ) && ! \wp_verify_nonce( \sanitize_text_field( \wp_unslash( $_GET['_wpnonce'] ) ), 'edit_block' ) ) {
			\wp_die( \esc_html__( 'Security check failed.', 'wpbits-block-studio' ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading $_GET['id'] for admin page routing; nonce verified above when provided.
		$block_id = isset( $_GET['id'] ) ? \sanitize_key( $_GET['id'] ) : '';
		echo '<div id="wpbs-admin-root" class="wrap" data-page="edit" data-block-id="' . \esc_attr( $block_id ) . '"></div>';
	}

	/**
	 * Add plugin action links
	 *
	 * @param array $links Existing plugin action links.
	 * @return array Modified plugin action links.
	 */
	public function add_action_links( $links ) {
		$action_links = array(
			/* translators: %1$s: URL to the settings page */
			'settings' => sprintf( '<a href="%1$s">' . esc_html_x( 'Settings', 'plugin action link', 'wpbits-block-studio' ) . '</a>', esc_url( admin_url( 'admin.php?page=wpbits-block-studio-settings' ) ) ),
			'docs'     => '<a href="https://wpbits.net/docs/block-studio/" target="_blank" rel="noopener noreferrer">' . esc_html_x( 'Documentation', 'plugin action link', 'wpbits-block-studio' ) . '</a>',
		);

		return array_merge( $action_links, $links );
	}
}
