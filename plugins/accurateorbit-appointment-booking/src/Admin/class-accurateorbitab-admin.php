<?php
/**
 * Screen-isolated admin application.
 *
 * @package accurateorbitab
 */

defined( 'ABSPATH' ) || exit;

/**
 * Plugin-owned component with the mandatory lowercase project prefix.
 */
final class accurateorbitab_Admin {
	/**
	 * Exact hook suffixes returned by the WordPress menu API.
	 *
	 * @var string[]
	 */
	private array $accurateorbitab_hooks = array();

	/**
	 * Register this component with WordPress.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'accurateorbitab_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'accurateorbitab_assets' ) );
		add_filter( 'admin_body_class', array( $this, 'accurateorbitab_body_class' ) );
	}

	/**
	 * Register the plugin page and retain its exact screen hook suffix.
	 *
	 * @return void Operation result.
	 */
	public function accurateorbitab_menu(): void {
		$accurateorbitab_hook = add_menu_page(
			__( 'AccurateOrbit Appointment Booking', 'accurateorbit-appointment-booking' ),
			__( 'AccurateOrbit', 'accurateorbit-appointment-booking' ),
			'accurateorbitab_manage_services',
			'accurateorbitab-services',
			array( $this, 'accurateorbitab_render' ),
			$this->accurateorbitab_menu_icon(),
			30
		);
		if ( $accurateorbitab_hook ) {
			$this->accurateorbitab_hooks[] = $accurateorbitab_hook;
		}
	}

	/**
	 * Menu icon as an SVG data URI, so WordPress draws and sizes it in the admin menu itself.
	 * No plugin CSS is needed for the icon, so nothing loads on other admin screens.
	 *
	 * The logo is drawn with filled shapes only (no strokes): WordPress recolours menu icons by
	 * replacing their fills, so it follows the admin colour scheme, hover and current page.
	 *
	 * @return string Data URI of the menu icon.
	 */
	private function accurateorbitab_menu_icon(): string {
		$accurateorbitab_svg = implode(
			'',
			array(
				'<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="5 5 53 53">',
				// Top-right arc.
				'<path fill="#ffffff" d="M20 6.25H42A14.75 14.75 0 0 1 56.75 21V45',
				'A2.75 2.75 0 0 1 51.25 45V21A9.25 9.25 0 0 0 42 11.75H20A2.75 2.75 0 0 1 20 6.25Z"/>',
				// Rounded square frame.
				'<path fill="#ffffff" fill-rule="evenodd" d="M16 15.25H37A9.75 9.75 0 0 1 46.75 25V46',
				'A9.75 9.75 0 0 1 37 55.75H16A9.75 9.75 0 0 1 6.25 46V25A9.75 9.75 0 0 1 16 15.25Z',
				'M16 20.75H37A4.25 4.25 0 0 1 41.25 25V46A4.25 4.25 0 0 1 37 50.25H16',
				'A4.25 4.25 0 0 1 11.75 46V25A4.25 4.25 0 0 1 16 20.75Z"/>',
				// Check mark.
				'<path fill="#ffffff" d="M17.0555 34.9445L25.0555 42.9445A2.75 2.75 0 0 0 29.0273 42.8581',
				'L40.0273 30.8581A2.75 2.75 0 0 0 35.9727 27.1419L26.9138 37.0244L20.9445 31.0555',
				'A2.75 2.75 0 0 0 17.0555 34.9445Z"/>',
				// Dot.
				'<circle fill="#ffffff" cx="18" cy="46" r="3"/>',
				'</svg>',
			)
		);
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- WordPress menu icons take a base64 SVG data URI.
		return 'data:image/svg+xml;base64,' . base64_encode( $accurateorbitab_svg );
	}

	/**
	 * Load assets only on the stored plugin screen allowlist.
	 *
	 * @param string $accurateorbitab_hook_suffix  hook suffix value.
	 * @return void Operation result.
	 */
	public function accurateorbitab_assets( string $accurateorbitab_hook_suffix ): void {
		if ( ! in_array( $accurateorbitab_hook_suffix, $this->accurateorbitab_hooks, true ) || ! current_user_can( 'accurateorbitab_manage_services' ) ) {
			return;
		}
		$accurateorbitab_manifest_path = ACCURATEORBITAB_PLUGIN_PATH . 'public/build/accurateorbitab-admin-asset.php';
		if ( ! file_exists( $accurateorbitab_manifest_path ) ) {
			return;
		}
		$accurateorbitab_manifest = require $accurateorbitab_manifest_path;
		wp_enqueue_style( 'accurateorbitab-admin', accurateorbitab_Plugin::accurateorbitab_build_url( 'accurateorbitab-admin.css' ), array(), $accurateorbitab_manifest['version'] );
		// Full-screen layout for the plugin's own screens only (this function returns early everywhere else).
		wp_add_inline_style(
			'admin-bar',
			implode(
				"\n",
				array(
					'html.wp-toolbar { margin-top: 0 !important; padding-top: 0 !important; }',
					'body.accurateorbitab-screen #wpcontent,',
					'body.accurateorbitab-screen #wpfooter { margin-left: 0 !important; margin-right: 0 !important; padding-left: 0 !important; }',
					'body.accurateorbitab-screen #wpbody-content { padding-bottom: 0 !important; }',
					'body.accurateorbitab-screen #wpadminbar,',
					'body.accurateorbitab-screen #adminmenumain,',
					'body.accurateorbitab-screen #wpfooter { display: none !important; }',
					// The full-screen app has no room for admin notices; hide other notices on this screen only.
					// They still show on every other admin page, and the plugin's own notices stay visible.
					'body.accurateorbitab-screen #wpbody-content > :is(.notice, .update-nag, .updated, .error):not([class*="accurateorbitab-"]),',
					'body.accurateorbitab-screen #wpbody-content > .wrap > :is(.notice, .update-nag, .updated, .error):not([class*="accurateorbitab-"]) { display: none !important; }',
				)
			)
		);
		/**
		 * Fires on the plugin's own admin screens before its admin app is enqueued.
		 *
		 * Extensions register their admin assets here and add their handles through
		 * the accurateorbitab_admin_script_dependencies filter, so they load first.
		 *
		 * @param string $accurateorbitab_hook_suffix Current admin screen hook suffix.
		 */
		do_action( 'accurateorbitab_register_admin_assets', $accurateorbitab_hook_suffix );
		/**
		 * Filters the admin app's script dependencies.
		 *
		 * @param string[] $accurateorbitab_dependencies Script handles.
		 */
		$accurateorbitab_dependencies = (array) apply_filters( 'accurateorbitab_admin_script_dependencies', $accurateorbitab_manifest['dependencies'] );
		// The WordPress editor (TinyMCE and wp.editor) for the email messages on the Notifications screen.
		wp_enqueue_editor();
		wp_enqueue_script( 'accurateorbitab-admin', accurateorbitab_Plugin::accurateorbitab_build_url( 'accurateorbitab-admin.js' ), $accurateorbitab_dependencies, $accurateorbitab_manifest['version'], true );
		wp_add_inline_script(
			'accurateorbitab-admin',
			'window.accurateorbitabConfig = ' . wp_json_encode(
				array(
					'accurateorbitab_booking_translations' => accurateorbitab_Validation::accurateorbitab_booking_translations(),
					'accurateorbitab_root_url'             => esc_url_raw( rest_url() ),
					'accurateorbitab_logo_url'             => esc_url_raw( add_query_arg( 'ver', (string) filemtime( ACCURATEORBITAB_PLUGIN_PATH . 'public/build/branding/accurateorbitab-full-logo.svg' ), ACCURATEORBITAB_PLUGIN_URL . 'public/build/branding/accurateorbitab-full-logo.svg' ) ),
					'accurateorbitab_logo_mark_url'        => esc_url_raw( add_query_arg( 'ver', (string) filemtime( ACCURATEORBITAB_PLUGIN_PATH . 'public/build/branding/accurateorbitab-monogram.svg' ), ACCURATEORBITAB_PLUGIN_URL . 'public/build/branding/accurateorbitab-monogram.svg' ) ),
					'accurateorbitab_nonce'                => wp_create_nonce( 'wp_rest' ),
					'accurateorbitab_can_upload'           => current_user_can( 'upload_files' ),
					'accurateorbitab_timezone'             => wp_timezone_string(),
					// Site currency: every price on the plugin screens shows its symbol.
					'accurateorbitab_currency'             => (string) ( get_option( 'ACCURATEORBITAB_settings', array() )['accurateorbitab_currency'] ?? 'USD' ),
					'accurateorbitab_general'              => array_merge( accurateorbitab_Validation::accurateorbitab_general_defaults(), array_intersect_key( get_option( 'ACCURATEORBITAB_settings', array() ), accurateorbitab_Validation::accurateorbitab_general_defaults() ) ),
					'accurateorbitab_timezone_url'         => current_user_can( 'manage_options' ) ? esc_url_raw( admin_url( 'options-general.php#timezone_string' ) ) : '',
					'accurateorbitab_version'              => ACCURATEORBITAB_VERSION,
					'accurateorbitab_wordpress_url'        => esc_url_raw( admin_url( 'index.php' ) ),
					'accurateorbitab_home_url'             => esc_url_raw( home_url( '/' ) ),
					/**
					 * Filters the documentation link in the admin header (opens in a new tab).
					 *
					 * @param string $accurateorbitab_url Documentation URL.
					 */
					'accurateorbitab_docs_url'             => esc_url_raw( (string) apply_filters( 'accurateorbitab_documentation_url', 'https://accurateorbit.com/plugin/accurateorbit-appointment-booking/docs/' ) ),
					/**
					 * Filters the support link in the admin header (opens in a new tab).
					 *
					 * @param string $accurateorbitab_url Support URL.
					 */
					'accurateorbitab_support_url'          => esc_url_raw( (string) apply_filters( 'accurateorbitab_support_url', 'https://accurateorbit.com/plugin/accurateorbit-appointment-booking/contact/' ) ),
					// The Booking Form screen frames the real booking form from this admin-only page.
					'accurateorbitab_form_preview_url'     => esc_url_raw(
						add_query_arg(
							array(
								'action'   => 'accurateorbitab_form_preview',
								'_wpnonce' => wp_create_nonce( 'accurateorbitab_form_preview' ),
							),
							admin_url( 'admin-post.php' )
						)
					),
					// Addon states and staff readiness; the server enforces both on every request.
					'accurateorbitab_addon_summary'        => accurateorbitab_Addons::accurateorbitab_summary(),
					'accurateorbitab_can_manage_addons'    => current_user_can( 'manage_options' ),
					// Display names of the payment methods, including those extensions add.
					'accurateorbitab_gateway_labels'       => accurateorbitab_Stripe::accurateorbitab_gateway_labels(),
				)
			) . ';',
			'before'
		);
		wp_set_script_translations( 'accurateorbitab-admin', 'accurateorbit-appointment-booking', ACCURATEORBITAB_PLUGIN_PATH . 'languages' );
		if ( current_user_can( 'upload_files' ) ) {
			wp_enqueue_media();
		}
	}

	/**
	 * Mark only this plugin screen so its full-width layout can hide the WordPress menu.
	 *
	 * The stylesheet that uses this class is enqueued only for the stored hook allowlist.
	 *
	 * @param string $accurateorbitab_classes  classes value.
	 * @return string Operation result.
	 */
	public function accurateorbitab_body_class( string $accurateorbitab_classes ): string {
		$accurateorbitab_screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $accurateorbitab_screen || ! in_array( $accurateorbitab_screen->id, $this->accurateorbitab_hooks, true ) ) {
			return $accurateorbitab_classes;
		}
		return $accurateorbitab_classes . ' accurateorbitab-screen';
	}

	/**
	 * Render the accessible React mount point for authorized users.
	 *
	 * @return void Operation result.
	 */
	public function accurateorbitab_render(): void {
		if ( ! current_user_can( 'accurateorbitab_manage_services' ) ) {
			return;
		}
		if ( ! file_exists( ACCURATEORBITAB_PLUGIN_PATH . 'public/build/accurateorbitab-admin-asset.php' ) ) {
			echo '<div class="notice notice-error accurateorbitab-build-notice"><p>' . esc_html__( 'Build files are missing. Run npm install and npm run build in the plugin directory.', 'accurateorbit-appointment-booking' ) . '</p></div>';
		}
		echo '<div id="accurateorbitab-admin-root" class="accurateorbitab-admin"></div>';
		echo '<noscript>' . esc_html__( 'Enable JavaScript to manage services.', 'accurateorbit-appointment-booking' ) . '</noscript>';
	}
}
