<?php
/**
 * Check-ins admin: menu, enqueue, settings save, page rendering.
 *
 * Replaces the legacy Wbcom wrapper chrome (admin/wbcom/). Follows the
 * wp-plugin-development skill Part 6 card-panel pattern and the
 * references/wbcom-wrapper-migration.md playbook (Parts 5, 6, 7.1, 16).
 *
 * IMPORTANT: this plugin persists its General settings through a custom
 * POST handler ({@see save_general_settings()}) into the single option
 * `bpchk_general_settings` — NOT the Settings API / options.php. The
 * card-panel form below points at that same handler so the save contract
 * stays byte-identical to the pre-2.5.0 form (Playbook Part 0.2).
 *
 * @package    Bp_Checkins
 * @subpackage Bp_Checkins/includes/admin
 * @since      2.5.0
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Bpchk_Admin' ) ) :

	/**
	 * Class Bpchk_Admin
	 *
	 * @since 2.5.0
	 */
	class Bpchk_Admin {

		/**
		 * Primary settings page slug (kept identical to legacy so bookmarks,
		 * the plugin "Settings" action link, and the post-activation redirect
		 * keep working).
		 *
		 * @var string
		 */
		const MENU_SLUG = 'bp-check-in';

		/**
		 * Single option array all General settings live in.
		 *
		 * @var string
		 */
		const OPTION_NAME = 'bpchk_general_settings';

		/**
		 * All sidebar tabs rendered inside the one admin page.
		 *
		 * @since 2.5.0
		 * @return array<string, array{label:string, icon:string, group:string}>
		 */
		public static function get_tabs() {
			$tabs = array(
				'overview' => array(
					'label' => __( 'Overview', 'bp-check-in' ),
					'icon'  => 'dashicons-chart-bar',
					'group' => 'main',
				),
				'general'  => array(
					'label' => __( 'General', 'bp-check-in' ),
					'icon'  => 'dashicons-admin-settings',
					'group' => 'settings',
				),
				'pro'      => array(
					'label' => __( 'Pro Features', 'bp-check-in' ),
					'icon'  => 'dashicons-star-filled',
					'group' => 'settings',
				),
				'support'  => array(
					'label' => __( 'Support', 'bp-check-in' ),
					'icon'  => 'dashicons-sos',
					'group' => 'account',
				),
				'discover' => array(
					'label' => __( 'Discover', 'bp-check-in' ),
					'icon'  => 'dashicons-products',
					'group' => 'discover',
				),
			);
			return apply_filters( 'bpchk_admin_tabs', $tabs );
		}

		/**
		 * Bootstrap hooks.
		 *
		 * @since 2.5.0
		 */
		public function register() {
			// The shared WB Plugins hub registers on bp_core_admin_hook()
			// (admin_menu on a single site, network_admin_menu on a network),
			// matching where the legacy admin class registered its menu.
			add_action( bp_core_admin_hook(), array( $this, 'add_menu' ) );
			// Priority 999 reclaims the hub landing render when a legacy
			// wbcom-wrapper peer plugin registered wbcomplugins first.
			add_action( bp_core_admin_hook(), array( $this, 'takeover_hub_landing' ), 999 );
			// Save runs on admin_init (before any output) so we can do a real
			// Post/Redirect/Get; the settings-updated query arg carries the notice
			// across the redirect and shell.php surfaces it.
			add_action( 'admin_init', array( $this, 'save_general_settings' ) );
			add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
			add_action( 'in_admin_header', array( $this, 'suppress_foreign_notices' ), 1 );
		}

		/**
		 * Attach as a single submenu under the shared WB Plugins hub.
		 *
		 * @since 2.5.0
		 */
		public function add_menu() {
			$cap = apply_filters( 'bpchk_admin_capability', 'manage_options' );

			// First Wbcom plugin to load creates the shared WB Plugins hub.
			if ( empty( $GLOBALS['admin_page_hooks']['wbcomplugins'] ) ) {
				add_menu_page(
					esc_html( 'WB Plugins' ),
					esc_html( 'WB Plugins' ),
					$cap,
					'wbcomplugins',
					array( $this, 'render_hub' ),
					'dashicons-lightbulb',
					59
				);
			}

			add_submenu_page(
				'wbcomplugins',
				esc_html( 'BuddyPress Check-ins' ), // Product name: not translated.
				esc_html__( 'Check-ins', 'bp-check-in' ),
				$cap,
				self::MENU_SLUG,
				array( $this, 'render_page' )
			);
		}

		/**
		 * Force the shared hub's landing page to render our clean card-panel
		 * dashboard, overriding whatever a legacy wbcom-wrapper plugin may
		 * have registered. See playbook Part 16.
		 *
		 * @since 2.5.0
		 */
		public function takeover_hub_landing() {
			global $admin_page_hooks;
			if ( empty( $admin_page_hooks['wbcomplugins'] ) ) {
				return;
			}
			remove_all_actions( 'toplevel_page_wbcomplugins' );
			add_action( 'toplevel_page_wbcomplugins', array( $this, 'render_hub' ) );
		}

		/**
		 * Persist General settings from the card-panel form.
		 *
		 * Mirrors the legacy Bpchk_Checkins_Admin::bpchk_save_general_settings()
		 * contract byte-for-byte: same nonce (bpci_option_nonce via bpci_nonce),
		 * same submit sentinel (bpchk-submit-general-settings), same $_POST field
		 * names, same option key (bpchk_general_settings), same value shape.
		 *
		 * Per playbook Part 7.1 we MERGE onto the stored option instead of
		 * rebuilding from scratch, so keys the form does not render (the
		 * pre-2.5.0 checkin_by, range and placetypes, which nothing reads now)
		 * stay in the stored option instead of being blanked.
		 *
		 * @since 2.5.0
		 * @return void
		 */
		public function save_general_settings() {
			if ( ! isset( $_POST['bpchk-submit-general-settings'] ) ) {
				return;
			}
			if ( ! isset( $_POST['bpci_nonce'] )
				|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['bpci_nonce'] ) ), 'bpci_option_nonce' ) ) {
				return;
			}
			if ( ! current_user_can( apply_filters( 'bpchk_admin_capability', 'manage_options' ) ) ) {
				return;
			}

			// Start from the stored option so keys this form does not render survive the save.
			$settings = bp_get_option( self::OPTION_NAME, array() );
			if ( ! is_array( $settings ) ) {
				$settings = array();
			}

			$settings['apikey']                = isset( $_POST['bpchk-api-key'] ) ? sanitize_text_field( wp_unslash( $_POST['bpchk-api-key'] ) ) : '';
			$settings['tab_visibility']        = isset( $_POST['bpchk-tab-visibility'] ) ? sanitize_text_field( wp_unslash( $_POST['bpchk-tab-visibility'] ) ) : '';
			$settings['tab_name']              = isset( $_POST['bpchk-tab-name'] ) ? sanitize_text_field( wp_unslash( $_POST['bpchk-tab-name'] ) ) : '';
			$settings['enable_location_field'] = isset( $_POST['bpchk-enable-xprofile-field'] ) ? sanitize_text_field( wp_unslash( $_POST['bpchk-enable-xprofile-field'] ) ) : '';

			bp_update_option( self::OPTION_NAME, $settings );

			// Post/Redirect/Get: settings-updated carries the notice to this admin's
			// own next page load (shell.php), and an F5 does not resubmit the form.
			wp_safe_redirect(
				add_query_arg(
					array(
						'page'             => self::MENU_SLUG,
						'tab'              => 'general',
						'settings-updated' => 'true',
					),
					admin_url( 'admin.php' )
				)
			);
			exit;
		}

		/**
		 * Enqueue admin assets only on our screen + the shared hub landing.
		 *
		 * @since 2.5.0
		 * @param string $hook_suffix Current admin page hook.
		 */
		public function enqueue_assets( $hook_suffix ) {
			unset( $hook_suffix );
			$screen = get_current_screen();
			if ( ! $screen || ! $this->is_our_screen( $screen ) ) {
				return;
			}

			$version = defined( 'BPCHK_PLUGIN_VERSION' ) ? BPCHK_PLUGIN_VERSION : '1.0.0';

			wp_enqueue_style(
				'bpchk-admin',
				BPCHK_PLUGIN_URL . 'assets/css/admin.css',
				array(),
				$version
			);

			wp_enqueue_script(
				'bpchk-admin',
				BPCHK_PLUGIN_URL . 'assets/js/admin.js',
				array( 'jquery' ),
				$version,
				true
			);
			wp_set_script_translations( 'bpchk-admin', 'bp-check-in', BPCHK_PLUGIN_PATH . 'languages' );

			wp_localize_script(
				'bpchk-admin',
				'bpchkAdmin',
				array(
					'ajaxUrl' => admin_url( 'admin-ajax.php' ),
					'nonce'   => wp_create_nonce( 'bp-checkin-nonce' ),
					'i18n'    => array(
						'verifying'       => __( 'Verifying…', 'bp-check-in' ),
						'verified'        => __( 'Map API key has been successfully verified and is ready for use.', 'bp-check-in' ),
						'unverified'      => __( 'Map API key status is unverified. Please verify your API key to access map services.', 'bp-check-in' ),
						'verifyError'     => __( 'Could not verify the API key. Please try again.', 'bp-check-in' ),
						'verify'          => __( 'Verify', 'bp-check-in' ),
						// Read by confirmModal() in assets/js/admin.js; without
						// these keys it fell back to hardcoded English.
						'confirmCancel'   => __( 'Cancel', 'bp-check-in' ),
						'confirmContinue' => __( 'Continue', 'bp-check-in' ),
					),
				)
			);
		}

		/**
		 * Suppress 3rd-party admin notices on our screen.
		 *
		 * @since 2.5.0
		 */
		public function suppress_foreign_notices() {
			$screen = get_current_screen();
			if ( ! $screen || ! $this->is_our_screen( $screen ) ) {
				return;
			}
			remove_all_actions( 'admin_notices' );
			remove_all_actions( 'all_admin_notices' );
		}

		/**
		 * True if the current screen is the plugin's admin page OR the shared
		 * hub landing (our callback owns the hub render too).
		 *
		 * @since 2.5.0
		 * @param WP_Screen $screen Current screen.
		 * @return bool
		 */
		private function is_our_screen( $screen ) {
			if ( empty( $screen->id ) ) {
				return false;
			}
			return (bool) preg_match( '/_page_' . preg_quote( self::MENU_SLUG, '/' ) . '$/', $screen->id )
				|| 'toplevel_page_wbcomplugins' === $screen->id;
		}

		/**
		 * Render the shared WB Plugins hub landing page.
		 *
		 * @since 2.5.0
		 */
		public function render_hub() {
			$view = BPCHK_PLUGIN_PATH . 'includes/admin/views/hub.php';
			if ( file_exists( $view ) ) {
				include $view;
			}
		}

		/**
		 * Render the single admin page. Routes to the active tab.
		 *
		 * @since 2.5.0
		 */
		public function render_page() {
			// A General-tab save is handled earlier, on admin_init (see
			// save_general_settings()), which redirects back here (PRG).
			$bpchk_tabs = self::get_tabs();
			$tab_slugs  = array_keys( $bpchk_tabs );
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only tab routing.
			$active = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : $tab_slugs[0];
			if ( ! isset( $bpchk_tabs[ $active ] ) ) {
				$active = $tab_slugs[0];
			}

			$page_url = admin_url( 'admin.php?page=' . self::MENU_SLUG );
			$settings = bp_get_option( self::OPTION_NAME, array() );
			if ( ! is_array( $settings ) ) {
				$settings = array();
			}

			$view_map  = array(
				'overview' => 'overview',
				'general'  => 'settings-general',
				'pro'      => 'pro',
				'support'  => 'support',
				'discover' => 'discover',
			);
			$view      = isset( $view_map[ $active ] ) ? $view_map[ $active ] : 'overview';
			$view_path = BPCHK_PLUGIN_PATH . 'includes/admin/views/' . $view . '.php';
			$shell     = BPCHK_PLUGIN_PATH . 'includes/admin/views/shell.php';

			include $shell;
		}
	}
endif;
