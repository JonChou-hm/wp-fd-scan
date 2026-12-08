<?php
/**
 * Admin menu registration.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation\Admin;

use Revenuza\RevenueAutomation\Support\Helpers;

defined( 'ABSPATH' ) || exit;

/**
 * Class Menu
 */
final class Menu {

	/**
	 * Parent menu slug.
	 */
	public const PARENT_SLUG = 'revenuza-dashboard';

	/**
	 * Required capability.
	 */
	public const CAPABILITY = 'manage_woocommerce';

	/**
	 * Top-level menu icon (WhatsApp green chat bubble).
	 */
	public const MENU_ICON = 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSIyMCIgaGVpZ2h0PSIyMCIgdmlld0JveD0iMCAwIDI0IDI0IiBmaWxsPSJub25lIj48cGF0aCBkPSJNMTIgMkM2LjQ4IDIgMiA2LjEzIDIgMTFjMCAxLjg1LjY4IDMuNTUgMS43IDQuOTVMMiAyMmw1LjA1LTEuNjVDOC4zNSAyMS4zNiA5Ljk4IDIyIDIyIDIyYzUuNTIgMCAxMC00LjQ4IDEwLTEwUzE3LjUyIDIgMTIgMnptNS4xNCAxMy4yNGMtLjI4LjgtMS40NSAxLjU2LTEuOTUgMS42NC0uNS4wOC0xLjE1LjEyLTEuODYtLjEyLS43Mi0uMjQtMi45Ny0xLjEtNS4wOC0zLjUzLTEuODgtMi4wOC0zLjE1LTQuNjQtMy41My01LjQyLS4zOC0uNzgtLjA0LTEuMi4yOC0uNTguNjItLjc1IDEuMDItMS41NCAxLjA4LTEuNzIuMDYtLjE4LjAzLS4zNC0uMDItLjQ4LS4wNi0uMTQtLjI4LS42Ni0uMzgtLjktLjEtLjI0LS4yLS4yLS4zOC0uMi0uMiAwLS40LjAxLS42Mi4wMS0uMiAwLS41Mi0uMDgtLjc5LS40LS4yNy0uMzItMS4wNi0xLjAzLTEuMDYtMi41IDAtMS4xNy42LTEuOTggMS42Mi0yLjM0IDEuNDEgMS40MSAzLjQ1IDQuOTEgNC43NCAxLjk0Ljc1IDMuMzUuNzIgNC42LjQ0IDEuNDgtLjMyIDIuOTctMS4yMiAzLjM5LTIuMzguNDItMS4xNi4wOC0xLjg0LS4yOC0yLjU4eiIgZmlsbD0iIzI1RDM2NiIvPjwvc3ZnPg==';

	/**
	 * Register admin menu pages.
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
	}

	/**
	 * Register the top-level menu and plugin submenus.
	 *
	 * @return void
	 */
	public function register_menu(): void {
		add_menu_page(
			__( 'Dashboard', 'revenuza-revenue-automation' ),
			__( 'WhatsApp Automation', 'revenuza-revenue-automation' ),
			self::CAPABILITY,
			self::PARENT_SLUG,
			array( $this, 'render_dashboard_page' ),
			self::MENU_ICON,
			56
		);

		add_submenu_page(
			self::PARENT_SLUG,
			__( 'Dashboard', 'revenuza-revenue-automation' ),
			__( 'Dashboard', 'revenuza-revenue-automation' ),
			self::CAPABILITY,
			self::PARENT_SLUG,
			array( $this, 'render_dashboard_page' )
		);

		$pages = array(
			'revenuza-automations'      => __( 'Automations', 'revenuza-revenue-automation' ),
			'revenuza-campaigns'        => __( 'Campaigns', 'revenuza-revenue-automation' ),
			'revenuza-templates'        => __( 'Templates', 'revenuza-revenue-automation' ),
			'revenuza-carts'            => __( 'Abandoned Carts', 'revenuza-revenue-automation' ),
			'revenuza-payment-recovery' => __( 'Payment Recovery', 'revenuza-revenue-automation' ),
			'revenuza-cod-orders'       => __( 'COD Orders', 'revenuza-revenue-automation' ),
			'revenuza-messages'         => __( 'Messages', 'revenuza-revenue-automation' ),
			'revenuza-revenue'          => __( 'Revenue', 'revenuza-revenue-automation' ),
			'revenuza-connection'       => __( 'WhatsApp Connection', 'revenuza-revenue-automation' ),
			'revenuza-settings'         => __( 'Settings', 'revenuza-revenue-automation' ),
		);

		/**
		 * Filter registered admin menu pages.
		 * Allows extensions (e.g. Pro) to add submenu pages.
		 *
		 * @param array<string, string> $pages Page slug => Page title.
		 */
		$pages = apply_filters( 'revenuza_admin_pages', $pages );

		foreach ( $pages as $slug => $title ) {
			add_submenu_page(
				self::PARENT_SLUG,
				$title,
				$title,
				self::CAPABILITY,
				$slug,
				array( $this, 'render_page' )
			);
		}
	}

	/**
	 * Get all registered plugin admin page slugs.
	 *
	 * @return array<int, string>
	 */
	public static function get_page_slugs(): array {
		$slugs = array(
			self::PARENT_SLUG,
			'revenuza-automations',
			'revenuza-campaigns',
			'revenuza-templates',
			'revenuza-carts',
			'revenuza-payment-recovery',
			'revenuza-cod-orders',
			'revenuza-messages',
			'revenuza-revenue',
			'revenuza-connection',
			'revenuza-settings',
		);

		$views = apply_filters( 'revenuza_admin_views', array() );
		foreach ( array_keys( $views ) as $custom_slug ) {
			if ( ! in_array( $custom_slug, $slugs, true ) ) {
				$slugs[] = (string) $custom_slug;
			}
		}

		return $slugs;
	}

	/**
	 * Render the dashboard page.
	 *
	 * @return void
	 */
	public function render_dashboard_page(): void {
		$this->render_view(
			'dashboard',
			array(
				'page_title' => __( 'Dashboard', 'revenuza-revenue-automation' ),
				'page_slug'  => self::PARENT_SLUG,
			)
		);
	}

	/**
	 * Render a submenu page based on the current screen.
	 *
	 * @return void
	 */
	public function render_page(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- page slug is validated against an allowlist.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

		$views = array(
			'revenuza-automations'      => array(
				'view'  => 'automations',
				'title' => __( 'Automations', 'revenuza-revenue-automation' ),
			),
			'revenuza-campaigns'        => array(
				'view'  => 'campaigns',
				'title' => __( 'Campaigns', 'revenuza-revenue-automation' ),
			),
			'revenuza-templates'        => array(
				'view'  => 'templates',
				'title' => __( 'Templates', 'revenuza-revenue-automation' ),
			),
			'revenuza-carts'            => array(
				'view'  => 'carts',
				'title' => __( 'Abandoned Carts', 'revenuza-revenue-automation' ),
			),
			'revenuza-payment-recovery' => array(
				'view'  => 'payment-recovery',
				'title' => __( 'Payment Recovery', 'revenuza-revenue-automation' ),
			),
			'revenuza-cod-orders'       => array(
				'view'  => 'cod-orders',
				'title' => __( 'COD Orders', 'revenuza-revenue-automation' ),
			),
			'revenuza-messages'         => array(
				'view'  => 'messages',
				'title' => __( 'Messages', 'revenuza-revenue-automation' ),
			),
			'revenuza-revenue'          => array(
				'view'  => 'revenue',
				'title' => __( 'Revenue', 'revenuza-revenue-automation' ),
			),
			'revenuza-connection'       => array(
				'view'  => 'connection',
				'title' => __( 'WhatsApp Connection', 'revenuza-revenue-automation' ),
			),
			'revenuza-settings'         => array(
				'view'  => 'settings',
				'title' => __( 'Settings', 'revenuza-revenue-automation' ),
			),
		);

		/**
		 * Filter registered admin views.
		 * Allows Pro extension to add additional admin pages/views.
		 *
		 * @param array<string, array{view: string, title: string}> $views Registered admin view definitions.
		 */
		$views = apply_filters( 'revenuza_admin_views', $views );

		if ( ! isset( $views[ $page ] ) ) {
			if ( ! headers_sent() ) {
				Helpers::redirect_and_exit( admin_url( 'admin.php?page=' . self::PARENT_SLUG ) );
			}
			wp_die( esc_html__( 'The requested admin page does not exist.', 'revenuza-revenue-automation' ), '', array( 'back_link' => true ) );
		}

		$this->render_view(
			$views[ $page ]['view'],
			array(
				'page_title' => $views[ $page ]['title'],
				'page_slug'  => $page,
			)
		);
	}

	/**
	 * Load and render an admin view template.
	 *
	 * @param string               $view View file name without extension.
	 * @param array<string, mixed> $args Variables for the view.
	 * @return void
	 */
	private function render_view( string $view, array $args = array() ): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'revenuza-revenue-automation' ) );
		}

		$view_file = REVENUZA_RA_PLUGIN_DIR . 'admin/views/' . $view . '.php';

		/**
		 * Filter admin view template path.
		 * Allows Pro extension to provide view template file paths.
		 *
		 * @param string               $view_file Template file path.
		 * @param string               $view      View name.
		 * @param array<string, mixed> $args      View variables.
		 */
		$view_file = apply_filters( 'revenuza_admin_view_file', $view_file, $view, $args );

		if ( ! is_readable( $view_file ) ) {
			wp_die( esc_html__( 'View not found.', 'revenuza-revenue-automation' ) );
		}

		$args = apply_filters( 'revenuza_admin_view_args', $args, $view );

		// Extract args for the view template.
		// phpcs:ignore WordPress.PHP.DontExtract.extract_extract -- controlled internal view rendering.
		extract( $args, EXTR_SKIP );

		include REVENUZA_RA_PLUGIN_DIR . 'admin/views/partials/header.php';
		include $view_file;
		include REVENUZA_RA_PLUGIN_DIR . 'admin/views/partials/footer.php';
	}
}
