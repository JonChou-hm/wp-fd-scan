<?php
/**
 * Admin menu and React panel mount point.
 *
 * @package Optimazz
 */

namespace Optimazz\Admin;

use Optimazz\Core\ModuleLoader;
use Optimazz\Core\Settings;

defined( 'ABSPATH' ) || exit;

class Admin {

	const MENU_SLUG = 'optimazz';

	/**
	 * Network Admin page slug (multisite).
	 */
	const NETWORK_SLUG = 'optimazz-network';

	/**
	 * @var Settings
	 */
	private $settings;

	/**
	 * @var ModuleLoader
	 */
	private $loader;

	public function __construct( Settings $settings, ModuleLoader $loader ) {
		$this->settings = $settings;
		$this->loader   = $loader;
	}

	/**
	 * @return void
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_init', array( $this, 'maybe_activation_redirect' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'admin_notices', array( $this, 'render_notices' ) );
		add_action( 'network_admin_menu', array( $this, 'add_network_menu' ) );
		// Hide third-party admin notices on the Optimazz screen to keep it clean.
		add_action( 'in_admin_header', array( $this, 'suppress_foreign_notices' ), 1000 );
		// Highlight the correct sub-menu item for the current ?view= section.
		add_filter( 'submenu_file', array( $this, 'highlight_submenu' ) );
		add_filter( 'plugin_action_links_' . OPTIMAZZ_BASENAME, array( $this, 'action_links' ) );
		// Clear the default WP admin footer on our screen so it does not collide
		// with the app's own footer in the full-bleed layout.
		add_filter( 'admin_footer_text', array( $this, 'footer_text' ) );
		add_filter( 'update_footer', array( $this, 'footer_text' ), 11 );
	}

	/**
	 * After activation, send the user to the Optimazz settings page once.
	 *
	 * The transient is set by Lifecycle::activate(). It is always deleted here
	 * (so the redirect happens at most once), and the redirect itself is skipped
	 * when several plugins were activated at once (WP passes activate-multi), or
	 * for users who cannot manage options.
	 *
	 * @return void
	 */
	public function maybe_activation_redirect() {
		if ( ! get_transient( 'optimazz_activation_redirect' ) ) {
			return;
		}
		delete_transient( 'optimazz_activation_redirect' );

		// Don't hijack a bulk "activate selected" action, a network activation,
		// an AJAX request, or a user who can't manage options.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- presence check only, no data used.
		if ( isset( $_GET['activate-multi'] ) || is_network_admin() || wp_doing_ajax() || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		wp_safe_redirect( admin_url( 'admin.php?page=' . self::MENU_SLUG ) );
		exit;
	}

	/**
	 * Blank the admin footer text on the Optimazz screen only.
	 *
	 * @param string $text Default footer text.
	 * @return string
	 */
	public function footer_text( $text ) {
		return $this->is_optimazz_screen() ? '' : $text;
	}

	/**
	 * Make WordPress highlight the sub-menu item matching the current ?view=
	 * (all view items share page=optimazz, so WP otherwise highlights the first).
	 *
	 * @param string $submenu_file Current submenu file.
	 * @return string
	 */
	public function highlight_submenu( $submenu_file ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only menu highlight.
		if ( ! isset( $_GET['page'] ) || self::MENU_SLUG !== sanitize_key( wp_unslash( $_GET['page'] ) ) ) {
			return $submenu_file;
		}
		$view    = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$in_menu = array( 'cache', 'files', 'media', 'database', 'tools' );
		if ( in_array( $view, $in_menu, true ) ) {
			return 'admin.php?page=' . self::MENU_SLUG . '&view=' . $view;
		}
		// No view (or a view not in the submenu) → highlight Dashboard.
		return self::MENU_SLUG;
	}

	/**
	 * Whether the current screen is the Optimazz settings page.
	 *
	 * @return bool
	 */
	private function is_optimazz_screen() {
		if ( ! function_exists( 'get_current_screen' ) ) {
			return false;
		}
		$screen = get_current_screen();
		return $screen && in_array( $screen->id, array( 'toplevel_page_' . self::MENU_SLUG, 'toplevel_page_' . self::NETWORK_SLUG . '-network' ), true );
	}

	/**
	 * Remove other plugins' admin notices on the Optimazz page, then re-add
	 * Optimazz's own so ours still show.
	 *
	 * @return void
	 */
	public function suppress_foreign_notices() {
		if ( ! $this->is_optimazz_screen() ) {
			return;
		}
		// Strip ALL admin notices on our screen — including our own. The React
		// app renders Optimazz feedback as a branded toast instead, so nothing
		// floats awkwardly in the WordPress notice slot. (render_notices still
		// runs on OTHER admin screens for action confirmations landing there.)
		remove_all_actions( 'admin_notices' );
		remove_all_actions( 'all_admin_notices' );
		remove_all_actions( 'user_admin_notices' );
	}

	/**
	 * @return void
	 */
	public function add_menu() {
		add_menu_page(
			__( 'Optimazz', 'optimazz' ),
			__( 'Optimazz', 'optimazz' ),
			'manage_options',
			self::MENU_SLUG,
			array( $this, 'render' ),
			'dashicons-performance',
			81
		);

		// Sub-menu items. The first re-uses the parent slug (renames the default
		// first item to "Dashboard"); the rest are links into the SPA with a
		// ?view= param that admin-mobile.js uses to open the matching section.
		// Keep only the core sections in the WP admin submenu — the rest (Fonts,
		// Preload, Advanced Rules, Heartbeat, Tweaks, CDN) remain reachable from
		// the in-app sidebar nav.
		$base = 'admin.php?page=' . self::MENU_SLUG;
		$items = array(
			array( __( 'Dashboard', 'optimazz' ), self::MENU_SLUG ),
			array( __( 'Page Cache', 'optimazz' ), $base . '&view=cache' ),
			array( __( 'File Optimization', 'optimazz' ), $base . '&view=files' ),
			array( __( 'Media', 'optimazz' ), $base . '&view=media' ),
			array( __( 'Database', 'optimazz' ), $base . '&view=database' ),
			array( __( 'Tools', 'optimazz' ), $base . '&view=tools' ),
		);
		foreach ( $items as $item ) {
			add_submenu_page(
				self::MENU_SLUG,
				'Optimazz ' . $item[0],
				$item[0],
				'manage_options',
				$item[1],
				self::MENU_SLUG === $item[1] ? array( $this, 'render' ) : ''
			);
		}
	}

	/**
	 * Add a Settings link on the plugins list row.
	 *
	 * @param array $links Existing links.
	 * @return array
	 */
	public function action_links( $links ) {
		$url   = admin_url( 'admin.php?page=' . self::MENU_SLUG );
		$entry = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'optimazz' ) . '</a>';
		array_unshift( $links, $entry );
		return $links;
	}

	/**
	 * Render Optimazz's own admin notices: the wp-config warning and the
	 * admin-bar action confirmations.
	 *
	 * @return void
	 */
	public function render_notices() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Update safety guard — shown on every admin screen (including Optimazz's
		// own), because "your site was breaking and we protected it" is important
		// enough to surface wherever the admin happens to be.
		$guard = \Optimazz\Core\Guard::state();
		// Safe Mode can be switched off by paths other than the toggle (Undo last
		// change, Reset, Import). If the guard says "protected" but Safe Mode is
		// no longer on, the notice is stale — drop it rather than mislead.
		if ( $guard && isset( $guard['status'] ) && in_array( $guard['status'], array( 'protected', 'recovered' ), true ) && ! $this->settings->safe_mode() ) {
			\Optimazz\Core\Guard::clear();
			$guard = null;
		}
		if ( $guard && isset( $guard['status'] ) ) {
			$tools_url = admin_url( 'admin.php?page=' . self::MENU_SLUG . '&view=tools' );
			$locked    = ! empty( $guard['locked'] );
			if ( 'protected' === $guard['status'] ) {
				echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'Optimazz Safe Mode is on.', 'optimazz' ) . '</strong> '
					. esc_html__( 'Some pages were loading without styling — their optimized CSS could not be found, usually because a server or CDN cache was serving old pages. Optimazz paused advanced CSS/JS optimization to keep your site working.', 'optimazz' ) . ' '
					. ( $locked
						? esc_html__( 'It broke again shortly after full optimization was restored, so Safe Mode will stay on until you switch it off in', 'optimazz' )
						: esc_html__( 'It re-checks automatically and restores full optimization as soon as pages load correctly — clearing your server/CDN cache speeds that up. You can also manage it in', 'optimazz' ) )
					. ' <a href="' . esc_url( $tools_url ) . '">' . esc_html__( 'Tools', 'optimazz' ) . '</a>.</p></div>';
			} elseif ( 'recovered' === $guard['status'] ) {
				echo '<div class="notice notice-success is-dismissible"><p><strong>Optimazz:</strong> '
					. esc_html__( 'Your pages are loading correctly again — you can switch Safe Mode off in', 'optimazz' )
					. ' <a href="' . esc_url( $tools_url ) . '">' . esc_html__( 'Tools', 'optimazz' ) . '</a>.</p></div>';
			} elseif ( 'restored' === $guard['status'] ) {
				echo '<div class="notice notice-success is-dismissible"><p><strong>Optimazz:</strong> '
					. esc_html__( 'Pages are loading correctly again, so Safe Mode was switched off automatically and full optimization is back on.', 'optimazz' )
					. '</p></div>';
			}
		}

		// Never emit a WordPress notice on the Optimazz screen — the React app
		// shows these as branded toasts. (Guards against notice relocation and
		// any in_admin_header timing/opcache edge cases.)
		if ( $this->is_optimazz_screen() ) {
			return;
		}

		if ( get_transient( 'optimazz_wpconfig_unwritable' ) ) {
			echo '<div class="notice notice-warning"><p><strong>Optimazz:</strong> '
				. esc_html__( 'wp-config.php is not writable, so page caching could not be enabled. Add', 'optimazz' )
				. ' <code>define( \'WP_CACHE\', true );</code> '
				. esc_html__( 'manually, or make wp-config.php writable.', 'optimazz' )
				. '</p></div>';
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display flag set by our own nonce-verified redirect.
		$key = isset( $_GET['optimazz_notice'] ) ? sanitize_key( wp_unslash( $_GET['optimazz_notice'] ) ) : '';
		$map = array(
			'purged'    => __( 'Optimazz cache purged.', 'optimazz' ),
			'preloaded' => __( 'Optimazz cache preload started in the background.', 'optimazz' ),
			'cleared'   => __( 'Optimazz cache cleared; preload started in the background.', 'optimazz' ),
		);
		if ( isset( $map[ $key ] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $map[ $key ] ) . '</p></div>';
		}
	}

	/**
	 * Render the React mount node.
	 *
	 * @return void
	 */
	public function render() {
		echo '<div class="wrap"><div id="optimazz-app"></div></div>';
	}

	/**
	 * Network Admin → Optimazz (super admins): network page caching and sites.
	 *
	 * @return void
	 */
	public function add_network_menu() {
		add_menu_page(
			__( 'Optimazz', 'optimazz' ),
			__( 'Optimazz', 'optimazz' ),
			'manage_network_options',
			self::NETWORK_SLUG,
			array( $this, 'render_network' ),
			'dashicons-performance',
			81
		);
	}

	/**
	 * Render the Network Admin mount node.
	 *
	 * @return void
	 */
	public function render_network() {
		echo '<div class="wrap"><div id="optimazz-network-app"></div></div>';
	}

	/**
	 * Enqueue the built React app on our page only.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public function enqueue( $hook ) {
		$network = 'toplevel_page_' . self::NETWORK_SLUG === $hook;
		if ( 'toplevel_page_' . self::MENU_SLUG !== $hook && ! $network ) {
			return;
		}

		$asset_file = OPTIMAZZ_DIR . 'build/index.asset.php';
		$deps       = array( 'wp-element', 'wp-api-fetch', 'wp-components', 'wp-i18n' );
		$version    = OPTIMAZZ_VERSION;

		if ( is_readable( $asset_file ) ) {
			$asset   = include $asset_file;
			$deps    = isset( $asset['dependencies'] ) ? $asset['dependencies'] : $deps;
			$version = isset( $asset['version'] ) ? $asset['version'] : $version;
		}

		/**
		 * Let an add-on (e.g. Optimazz Pro) add its script as a dependency of the
		 * admin app, so its `optimazz.adminSections` filter is registered before
		 * the app reads it. The add-on registers the handle it returns here.
		 *
		 * @param string[] $deps Script dependency handles.
		 */
		$deps = apply_filters( 'optimazz_admin_script_deps', $deps );

		wp_enqueue_script(
			'optimazz-admin',
			OPTIMAZZ_URL . 'build/index.js',
			$deps,
			$version,
			true
		);
		// Load JavaScript translations for the React admin. Without this call
		// the admin app stays in English even when a translation exists, because
		// WordPress does not know which script the JSON strings belong to. The
		// JSON files live in /languages (generated by `wp i18n make-json`, and on
		// WordPress.org delivered automatically by the translation system).
		wp_set_script_translations( 'optimazz-admin', 'optimazz', OPTIMAZZ_DIR . 'languages' );
		wp_enqueue_style( 'wp-components' );
		wp_enqueue_style(
			'optimazz-admin',
			OPTIMAZZ_URL . 'build/index.css',
			array( 'wp-components' ),
			$version
		);
		// Right-to-left languages (Arabic, Hebrew, Persian, Urdu…) load the
		// mirrored build/index-rtl.css instead.
		wp_style_add_data( 'optimazz-admin', 'rtl', 'replace' );
		// Responsive overrides — plain CSS loaded after the built stylesheet.
		// Version by filemtime so edits always bust the browser cache.
		$css_path = OPTIMAZZ_DIR . 'assets/css/responsive.css';
		$js_path  = OPTIMAZZ_DIR . 'assets/js/admin-mobile.js';
		wp_enqueue_style(
			'optimazz-responsive',
			OPTIMAZZ_URL . 'assets/css/responsive.css',
			array( 'optimazz-admin' ),
			is_readable( $css_path ) ? (string) filemtime( $css_path ) : OPTIMAZZ_VERSION
		);
		// Mobile drawer toggle — plain JS, no build step required.
		wp_enqueue_script(
			'optimazz-mobile',
			OPTIMAZZ_URL . 'assets/js/admin-mobile.js',
			array(),
			is_readable( $js_path ) ? (string) filemtime( $js_path ) : OPTIMAZZ_VERSION,
			true
		);

		wp_localize_script(
			'optimazz-admin',
			'optimazzData',
			array(
				'restUrl'            => esc_url_raw( rest_url( RestController::NAMESPACE ) ),
				'nonce'              => wp_create_nonce( 'wp_rest' ),
				'settings'           => $this->settings->all(),
				'modules'            => $this->module_meta(),
				'version'            => OPTIMAZZ_VERSION,
				'logoUrl'            => OPTIMAZZ_URL . 'assets/img/logo.svg',
				'wpconfigUnwritable' => (bool) get_transient( 'optimazz_wpconfig_unwritable' ),
				'hasBackup'          => $this->settings->has_backup(),
				'serverFeatures'     => \Optimazz\Core\Settings::server_features_allowed(),
				// AI assistants: Abilities API is in WordPress 6.9+; the MCP Adapter is a separate plugin.
				'abilities'          => function_exists( 'wp_register_ability' ),
				'mcpEndpoint'        => rest_url( 'mcp/mcp-adapter-default-server' ),
				'mcp'                => $this->mcp_setup(),
				'multisite'          => is_multisite(),
				// 'network' screen = Network Admin → Optimazz; 'site' = a site's own screen.
				'context'            => $network ? 'network' : 'site',
				'networkCache'       => is_multisite() ? \Optimazz\Core\Network::settings() : null,
				'networkAdminUrl'    => is_multisite() ? network_admin_url( 'admin.php?page=' . self::NETWORK_SLUG ) : '',
				'isSuperAdmin'       => is_super_admin(),
			)
		);
	}

	/**
	 * AI assistants setup state for Tools → AI Assistants (MCP): whether the
	 * MCP Adapter plugin is installed/active (with nonce links to install or
	 * activate it), and whether application passwords are available.
	 *
	 * @return array|null Null before WordPress 6.9.
	 */
	private function mcp_setup() {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return null;
		}
		$file = 'mcp-adapter/mcp-adapter.php';
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$installed = array_key_exists( $file, get_plugins() );
		$active    = $installed && ( is_plugin_active( $file ) || is_plugin_active_for_network( $file ) );
		$user      = wp_get_current_user();

		return array(
			// MCP Adapter (WordPress.org plugin "mcp-adapter"): missing / inactive / active.
			// Install/activate links are raw URLs (used as href by React, which escapes them itself).
			'adapter'     => $active ? 'active' : ( $installed ? 'inactive' : 'missing' ),
			'installUrl'  => ( ! $installed && current_user_can( 'install_plugins' ) )
				? add_query_arg( '_wpnonce', wp_create_nonce( 'install-plugin_mcp-adapter' ), self_admin_url( 'update.php?action=install-plugin&plugin=mcp-adapter' ) )
				: '',
			'activateUrl' => ( $installed && ! $active && current_user_can( 'activate_plugins' ) )
				? add_query_arg( '_wpnonce', wp_create_nonce( 'activate-plugin_' . $file ), self_admin_url( 'plugins.php?action=activate&plugin=' . rawurlencode( $file ) ) )
				: '',
			// Application passwords: off on plain-http sites (unless local) or by a filter.
			'appPasswords' => wp_is_application_passwords_available_for_user( $user ),
			'username'     => $user->user_login,
			'profileUrl'   => self_admin_url( 'profile.php#application-passwords-section' ),
		);
	}

	/**
	 * Lightweight metadata about each module for the UI.
	 *
	 * @return array
	 */
	private function module_meta() {
		$meta = array();
		foreach ( $this->loader->all() as $module ) {
			$meta[] = array(
				'id'      => $module->id(),
				'name'    => $module->name(),
				'premium' => $module->is_premium(),
			);
		}
		return $meta;
	}
}
