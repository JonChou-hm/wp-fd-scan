<?php
/**
 * Family screens: registration, assets and page shells.
 *
 * @package Lazybee\Core
 * @since   2.17.0
 */

namespace Lazybee\Core\Admin;

use Lazybee\Core\Core;
use Lazybee\Core\Menu;
use Lazybee\Core\Registry;
use Lazybee\Core\Settings\PageRenderer;

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Registers the family screens under the shared "Lazybee" menu.
 *
 * The screens are Overview, Settings and Import & Export, plus what an
 * edition adds. Reserved menu priorities keep them in place: Overview first
 * (1), then the plugin pages (below 50), then Import & Export (91) and the
 * remaining family screens (92, 93) at the end.
 *
 * @since 2.17.0
 */
final class Screens {

	/**
	 * Scope under which the colour scheme choice of the family screens is stored.
	 *
	 * @since 2.17.0
	 * @var string
	 */
	const THEME_SCOPE        = 'lazybee';

	/**
	 * Handle of the Design System stylesheet and script.
	 *
	 * A plugin declares it as a dependency of its own assets instead of
	 * enqueueing the Design System itself.
	 *
	 * @since 2.17.0
	 * @var string
	 */
	const HANDLE_DS      = 'lazybee-core-lazybee';

	/**
	 * Handle of the settings page layout stylesheet.
	 *
	 * @since 2.17.0
	 * @var string
	 */
	const HANDLE_PAGE        = 'lazybee-settings-page';

	/**
	 * Handle of the Select2 adapter script, with jQuery as its only dependency.
	 *
	 * For a page that already loads a Select2 library. The optional handles
	 * are registered on every admin request and enqueued only on demand.
	 *
	 * @since 2.27.0
	 * @var string
	 */
	const HANDLE_SELECT2       = 'lazybee-select2';

	/**
	 * Handle of the bundled Select2 library, script and stylesheet.
	 *
	 * @since 2.27.0
	 * @var string
	 */
	const HANDLE_SELECT2_LIB   = 'lazybee-select2-lib';

	/**
	 * Handle loading the bundled Select2 library together with the adapter.
	 *
	 * @since 2.27.0
	 * @var string
	 */
	const HANDLE_SELECT2_FULL  = 'lazybee-select2-full';

	/**
	 * Handle of the Simplebar adapter script.
	 *
	 * @since 2.27.0
	 * @var string
	 */
	const HANDLE_SIMPLEBAR     = 'lazybee-simplebar';

	/**
	 * Handle of the bundled Simplebar library, script and stylesheet.
	 *
	 * @since 2.27.0
	 * @var string
	 */
	const HANDLE_SIMPLEBAR_LIB = 'lazybee-simplebar-lib';

	/**
	 * Page slug of the Overview screen.
	 *
	 * @since 2.17.0
	 * @var string
	 */
	const OVERVIEW_SLUG      = 'lazybee-overview';

	/**
	 * Page slug of the Settings screen.
	 *
	 * @since 2.31.0
	 * @var string
	 */
	const SETTINGS_SLUG      = 'lazybee-settings';

	/**
	 * Page slug of the former Diagnostics screen, kept for the redirect to the Settings screen.
	 *
	 * @since 2.17.0
	 * @var string
	 */
	const DIAGNOSTICS_SLUG   = 'lazybee-diagnostics';

	/**
	 * Page slug of the Import & Export screen.
	 *
	 * @since 2.17.0
	 * @var string
	 */
	const IMPORT_EXPORT_SLUG = 'lazybee-import-export';

	/**
	 * Whether boot() has run.
	 *
	 * @since 2.17.0
	 * @var bool
	 */
	private static $booted = false;

	/**
	 * Registers the hooks of the family screens, once per request.
	 *
	 * @since 2.17.0
	 */
	public static function boot() {

		if ( self::$booted ) {
			return;
		}

		self::$booted = true;

		// The pages are registered late on init: after every plugin has registered
		// and supplied its labels, and before admin_menu, on which Menu::add_page()
		// adds its own callback.
		add_action( 'init', array( __CLASS__, 'register' ), 100 );

		// Registered early, so that a plugin enqueueing a handle at the default
		// priority finds it registered.
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'register_optional_assets' ), 1 );

		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_filter( 'admin_body_class', array( __CLASS__, 'body_class' ) );

		// Redirect the former Diagnostics page. This runs late on admin_menu,
		// because WordPress rejects an unregistered page slug before admin_init.
		add_action( 'admin_menu', array( __CLASS__, 'redirect_legacy' ), 9999 );

		ImportExportPage::boot();
	}

	/**
	 * Redirects the former Diagnostics page to the Diagnostics section of the Settings screen.
	 *
	 * @since 2.31.0
	 */
	public static function redirect_legacy() {

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing
		if ( ! isset( $_GET['page'] ) || self::DIAGNOSTICS_SLUG !== $_GET['page'] ) {
			return;
		}

		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SETTINGS_SLUG ) . '#diagnostics' );
		exit;
	}

	/**
	 * Adds the family screens to the menu.
	 *
	 * @since 2.17.0
	 */
	public static function register() {

		if ( ! Registry::all() ) {
			return;
		}

		$strings = Strings::all();

		Menu::add_page(
			$strings['overview'],
			$strings['overview'],
			self::OVERVIEW_SLUG,
			array( __CLASS__, 'render_overview' ),
			1,
			Menu::TOP_LEVEL_CAPABILITY
		);

		/**
		 * Fires after the Overview screen is registered.
		 *
		 * Lets an edition register a family screen of its own.
		 *
		 * @since 0.3.5
		 */
		do_action( 'lazybee_register_screens' );

		// The Settings screen is registered when at least one of its sections is
		// available to the current user. Each section checks its own capability.
		if ( self::settings_sections() ) {
			Menu::add_page(
				$strings['settings'],
				$strings['settings'],
				self::SETTINGS_SLUG,
				array( __CLASS__, 'render_settings' ),
				93,
				defined( 'LAZYBEE_ADMIN_CAPABILITY' ) ? LAZYBEE_ADMIN_CAPABILITY : 'manage_options'
			);
		}

		Menu::add_page(
			$strings['import_export'],
			$strings['import_export'],
			self::IMPORT_EXPORT_SLUG,
			array( __CLASS__, 'render_import_export' ),
			91,
			Menu::TOP_LEVEL_CAPABILITY
		);
	}

	/**
	 * Returns the title of a family screen, prefixed with the family name.
	 *
	 * @since 2.17.0
	 *
	 * @param string $name Translated screen name.
	 * @return string Title, e.g. "Lazybee / Overview".
	 */
	public static function page_title( $name ) {

		$strings = Strings::all();

		return $strings['family'] . ' / ' . $name;
	}

	/**
	 * Enqueues the Design System and the page layout on every Lazybee screen.
	 *
	 * This covers the family screens and each plugin's settings page. A plugin
	 * adds only its own stylesheet and script, with HANDLE_DS as a
	 * dependency, so every screen is served from the same bundle.
	 *
	 * @since 2.17.0
	 *
	 * @param string $hook_suffix Hook suffix of the current admin page.
	 */
	public static function enqueue_assets( $hook_suffix ) {

		if ( ! in_array( $hook_suffix, self::all_hook_suffixes(), true ) ) {
			return;
		}

		$version = Core::version();

		wp_enqueue_style( self::HANDLE_DS, Core::assets_url( 'css/lazybee-wp-admin.css' ), array(), $version );

		// The page layout belongs to the library, not to the Design System bundle.
		wp_enqueue_style(
			self::HANDLE_PAGE,
			Core::url( 'assets/settings-page.css' ),
			array( self::HANDLE_DS ),
			$version
		);

		wp_enqueue_script( self::HANDLE_DS, Core::assets_url( 'js/lazybee.js' ), array(), $version, true );

		// The settings search. The script does nothing on a page without a search field.
		wp_enqueue_script(
			'lazybee-settings-search',
			Core::url( 'assets/settings-search.js' ),
			array(),
			$version,
			true
		);

		// The section switcher of the library's own Settings screen. Plugin
		// pages bring their own.
		if ( Menu::SLUG . '_page_' . self::SETTINGS_SLUG === $hook_suffix ) {
			wp_enqueue_script(
				'lazybee-settings-nav',
				Core::url( 'assets/settings-nav.js' ),
				array( self::HANDLE_DS ), // The Design System tabs must be bound first.
				$version,
				true
			);
		}

		// The scope chooser, on the only screen that has one.
		if ( Menu::SLUG . '_page_' . self::IMPORT_EXPORT_SLUG === $hook_suffix ) {
			wp_enqueue_script(
				'lazybee-import-export',
				Core::url( 'assets/import-export.js' ),
				array(),
				$version,
				true
			);
		}
	}

	/**
	 * Registers the optional Design System assets without enqueueing them.
	 *
	 * Runs on every admin request, so a plugin can enqueue a handle on any
	 * screen.
	 *
	 * @since 2.27.0
	 */
	public static function register_optional_assets() {

		$version = Core::version();

		/**
		 * Fires when the optional Design System assets are registered.
		 *
		 * @since 0.3.5
		 *
		 * @param string $version Version of the library, for the asset URLs.
		 */
		do_action( 'lazybee_register_optional_assets', $version );

		wp_register_style(
			self::HANDLE_SIMPLEBAR_LIB,
			Core::assets_url( 'js/vendor/simplebar/simplebar.min.css' ),
			array(),
			$version
		);

		wp_register_script(
			self::HANDLE_SIMPLEBAR_LIB,
			Core::assets_url( 'js/vendor/simplebar/simplebar.min.js' ),
			array(),
			$version,
			true
		);

		wp_register_script(
			self::HANDLE_SIMPLEBAR,
			Core::assets_url( 'js/lazybee-simplebar.js' ),
			array( self::HANDLE_SIMPLEBAR_LIB ),
			$version,
			true
		);
	}

	/**
	 * Enqueues the Select2 adapter, optionally with the bundled library.
	 *
	 * The library ships with the edition that has fields using it, which
	 * registers and enqueues it on this action.
	 *
	 * @since 2.27.0
	 *
	 * @param bool $with_library Optional. Whether to load the bundled Select2 too.
	 *                           Leave false where the page already loads one.
	 *                           Default false.
	 */
	public static function enqueue_select2( $with_library = false ) {

		/**
		 * Fires when a page asks for the Select2 adapter.
		 *
		 * @since 0.3.5
		 *
		 * @param bool $with_library Whether the bundled Select2 library is wanted too.
		 */
		do_action( 'lazybee_enqueue_select2', (bool) $with_library );
	}

	/**
	 * Enqueues Simplebar and its adapter.
	 *
	 * The settings pages use it for the horizontal overflow of the tab row.
	 *
	 * @since 2.27.0
	 */
	public static function enqueue_simplebar() {

		wp_enqueue_style( self::HANDLE_SIMPLEBAR_LIB );
		wp_enqueue_script( self::HANDLE_SIMPLEBAR );
	}

	/**
	 * Returns the hook suffixes of the family screens.
	 *
	 * @since 2.17.0
	 *
	 * @return string[] Hook suffixes.
	 */
	private static function hook_suffixes() {

		return array(
			Menu::SLUG . '_page_' . self::OVERVIEW_SLUG,
			Menu::SLUG . '_page_' . self::SETTINGS_SLUG,
			Menu::SLUG . '_page_' . self::IMPORT_EXPORT_SLUG,
		);
	}

	/**
	 * Returns the hook suffix of a plugin's settings page.
	 *
	 * A plugin uses it to enqueue its own assets on that page.
	 *
	 * @since 2.17.0
	 *
	 * @param string $page Page slug as registered.
	 * @return string Hook suffix.
	 */
	public static function plugin_hook( $page ) {
		return Menu::SLUG . '_page_' . $page;
	}

	/**
	 * Returns the hook suffixes of every Lazybee screen.
	 *
	 * @since 2.17.0
	 *
	 * @return string[] Hook suffixes of the family screens and of each plugin's settings page.
	 */
	private static function all_hook_suffixes() {

		$hooks = self::hook_suffixes();

		foreach ( Registry::all() as $plugin ) {
			if ( '' !== $plugin['page'] ) {
				$hooks[] = self::plugin_hook( $plugin['page'] );
			}
		}

		/**
		 * Filters the hook suffixes of the screens that get the Design System.
		 *
		 * Lets a plugin add a screen of its own that is neither a family
		 * screen nor its settings page.
		 *
		 * @since 0.1.0
		 *
		 * @param string[] $hooks Hook suffixes.
		 */
		return (array) apply_filters( 'lazybee_screen_hook_suffixes', $hooks );
	}

	/**
	 * Adds the Design System's screen class to the body of every Lazybee screen.
	 *
	 * The page background is set on the body element, which a class on the
	 * page wrapper cannot reach.
	 *
	 * @since 2.17.0
	 *
	 * @param string $classes Space-separated body classes.
	 * @return string Body classes.
	 */
	public static function body_class( $classes ) {

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( ! $screen || ! in_array( $screen->id, self::all_hook_suffixes(), true ) ) {
			return $classes;
		}

		return trim( $classes . ' lbee-screen' );
	}

	/**
	 * Returns the registered plugin that provides the Diagnostics section.
	 *
	 * @since 2.17.0
	 *
	 * @return array|null Registration, or null when no plugin provides it.
	 */
	public static function diagnostics_owner() {

		foreach ( Registry::all() as $plugin ) {
			if ( ! empty( $plugin['diagnostics'] ) ) {
				return $plugin;
			}
		}

		return null;
	}

	/**
	 * Creates the page renderer of a family screen.
	 *
	 * @since 2.17.0
	 *
	 * @param string $slug  Page slug.
	 * @param string $title Translated screen name.
	 * @return PageRenderer The renderer.
	 */
	public static function renderer( $slug, $title ) {

		$strings = Strings::all();

		return new PageRenderer( array(
			'slug'        => $slug,
			'title'       => self::page_title( $title ),
			// Family screens show no version badge.
			'version'     => '',
			// One scope for all family screens, so they share the colour scheme choice.
			'theme_scope' => self::THEME_SCOPE,
			'strings' => array(
				'heading'      => $title,
				'tabs_label'   => $strings['sections'],
				'theme_toggle' => $strings['theme_toggle'],
				'open_nav'     => $strings['open_nav'],
				'collapse_nav' => $strings['collapse_nav'],
			),
		) );
	}

	/**
	 * Renders the Overview screen.
	 *
	 * @since 2.17.0
	 */
	public static function render_overview() {

		$strings = Strings::all();
		$page    = self::renderer( self::OVERVIEW_SLUG, $strings['overview'] );

		$page->open();
		OverviewPage::render_cards();
		$page->close();
	}

	/**
	 * Returns the sections of the Settings screen the current user may use.
	 *
	 * Each section checks its own capability. Diagnostics exists only where a plugin registered with the `diagnostics`
	 * flag, and is gated by that plugin's capability.
	 *
	 * @since 2.31.0
	 *
	 * @return array<string,array{label:string,icon:string,intro:string}> Sections keyed by section key, in navigation order.
	 */
	public static function settings_sections() {

		$strings  = Strings::all();
		$sections = array();

		$owner = self::diagnostics_owner();

		if ( $owner && current_user_can( $owner['capability'] ) && DiagnosticsPage::may_view() ) {
			$sections['diagnostics'] = array(
				'label' => $strings['diagnostics'],
				'icon'  => 'heroicons:outline:clipboard-document-check',
				'intro' => '',
			);
		}

		/**
		 * Filters the sections of the Settings screen.
		 *
		 * @since 0.3.5
		 *
		 * @param array<string,array{label:string,icon:string,intro:string}> $sections Sections keyed by section key, in navigation order.
		 */
		return (array) apply_filters( 'lazybee_settings_sections', $sections );
	}

	/**
	 * Renders the Settings screen with one panel per section.
	 *
	 * @since 2.31.0
	 */
	public static function render_settings() {

		$sections = self::settings_sections();

		if ( ! $sections ) {
			return;
		}

		$strings = Strings::all();
		$page    = self::renderer( self::SETTINGS_SLUG, $strings['settings'] );

		// A single group named after the family, so the renderer draws the sidebar.
		$page->open( array(
			'family' => array(
				'label'    => $strings['family'],
				'sections' => $sections,
			),
		) );

		$first = true;

		foreach ( array_keys( $sections ) as $key ) {

			$page->open_panel( $key, ! $first );

			/**
			 * Fires inside a panel of the Settings screen, before its own cards.
			 *
			 * @since 0.3.5
			 *
			 * @param string $key Section key.
			 */
			do_action( 'lazybee_settings_section', $key );

			if ( 'diagnostics' === $key ) {
				DiagnosticsPage::render_cards();
			}

			$page->close_panel();

			$first = false;
		}

		$page->close();
	}

	/**
	 * Renders the Import & Export screen.
	 *
	 * @since 2.17.0
	 */
	public static function render_import_export() {

		$strings = Strings::all();
		$page    = self::renderer( self::IMPORT_EXPORT_SLUG, $strings['import_export'] );

		$page->open();
		ImportExportPage::render_cards();
		$page->close();
	}
}
