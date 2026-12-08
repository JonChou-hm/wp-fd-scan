<?php
/**
 * Settings screens, notices and settings sanitising.
 *
 * @package AriSEO
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/screens/trait-ariseo-admin-fields.php';
require_once __DIR__ . '/screens/trait-ariseo-admin-dashboard.php';
require_once __DIR__ . '/screens/trait-ariseo-admin-appearance.php';
require_once __DIR__ . '/screens/trait-ariseo-admin-crawling.php';
require_once __DIR__ . '/screens/trait-ariseo-admin-settings.php';
require_once __DIR__ . '/screens/trait-ariseo-admin-tools.php';
require_once __DIR__ . '/screens/trait-ariseo-admin-setup.php';

/**
 * Admin.
 */
class AriSEO_Admin {

	use AriSEO_Admin_Fields;
	use AriSEO_Admin_Dashboard;
	use AriSEO_Admin_Appearance;
	use AriSEO_Admin_Crawling;
	use AriSEO_Admin_Settings;
	use AriSEO_Admin_Tools;
	use AriSEO_Admin_Setup;

	/**
	 * Option set when setup was finished or hidden.
	 */
	const SETUP_DONE = 'ariseo_setup_done';

	const SLUG = 'ariseo';

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_action( 'admin_post_ariseo_import_settings', array( __CLASS__, 'import_settings_json' ) );
		add_action( 'admin_post_ariseo_indexnow_test', array( __CLASS__, 'indexnow_test' ) );
		add_action( 'admin_post_ariseo_setup_done', array( __CLASS__, 'setup_done' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( ARISEO_FILE ), array( __CLASS__, 'action_links' ) );
		add_filter( 'submenu_file', array( __CLASS__, 'submenu_file' ), 10, 2 );
	}

	/**
	 * Highlight the right submenu item for the current tab.
	 *
	 * @param string|null $submenu_file Submenu file.
	 * @param string      $parent_file  Parent file.
	 * @return string|null
	 */
	public static function submenu_file( $submenu_file, $parent_file ) {
		if ( self::SLUG === $parent_file ) {
			$sections = self::sections();
			$first    = $sections[ self::section_of( self::current_tab() ) ]['tabs'][0];
			return 'overview' === $first ? self::SLUG : self::SLUG . '&tab=' . $first;
		}
		return $submenu_file;
	}

	/**
	 * Admin menu.
	 */
	public static function menu() {
		$icon = 'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="black" d="M8.5 2a6.5 6.5 0 0 1 5.17 10.44l4.2 4.2-1.42 1.42-4.2-4.2A6.5 6.5 0 1 1 8.5 2Zm0 2a4.5 4.5 0 1 0 0 9 4.5 4.5 0 0 0 0-9Zm-2 6.2 1.4-2.4 1.3 1.3L11 6l1 .6-2.6 4.6-1.3-1.3-.9 1.6-1.2-.7Z"/></svg>' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- menu icon.
		add_menu_page( __( 'AriSEO', 'ariseo' ), __( 'AriSEO', 'ariseo' ), 'manage_options', self::SLUG, array( __CLASS__, 'page' ), $icon, 80 );
		// One menu item per section; the tabs inside a section are shown on the page.
		foreach ( self::sections() as $section ) {
			$first = $section['tabs'][0];
			add_submenu_page( self::SLUG, $section['label'], $section['label'], 'manage_options', 'overview' === $first ? self::SLUG : self::SLUG . '&tab=' . $first, 'overview' === $first ? array( __CLASS__, 'page' ) : '__return_null' );
		}
	}

	/**
	 * Tabs.
	 *
	 * @return array
	 */
	public static function tabs() {
		$tabs = array(
			'overview'    => __( 'Overview', 'ariseo' ),
			'features'    => __( 'Features', 'ariseo' ),
			'general'     => __( 'Home & titles', 'ariseo' ),
			'content'     => __( 'Content types', 'ariseo' ),
			'archives'    => __( 'Archives', 'ariseo' ),
			'business'    => __( 'Business & social', 'ariseo' ),
			'crawl'       => __( 'Sitemaps & crawling', 'ariseo' ),
			'audit'       => __( 'Site audit', 'ariseo' ),
			'tools'       => __( 'Import & export', 'ariseo' ),
			'settings'    => __( 'General', 'ariseo' ),
			'breadcrumbs' => __( 'Breadcrumbs', 'ariseo' ),
		);
		/**
		 * Filter the settings tabs (AriSEO Pro adds its own).
		 *
		 * @param array $tabs slug => label.
		 */
		return apply_filters( 'ariseo_settings_tabs', $tabs );
	}

	/**
	 * The admin's sections: one menu item each, holding related tabs. Tabs added by
	 * add-ons through `ariseo_settings_tabs` go to Settings unless `ariseo_tab_section` says otherwise.
	 *
	 * @return array<string,array{label:string,tabs:string[]}>
	 */
	public static function sections() {
		$map      = array(
			'dashboard'  => array( __( 'Dashboard', 'ariseo' ), array( 'overview', 'features' ) ),
			'appearance' => array( __( 'Search appearance', 'ariseo' ), array( 'general', 'content', 'archives', 'business' ) ),
			'crawling'   => array( __( 'Crawling', 'ariseo' ), array( 'crawl' ) ),
			'redirects'  => array( __( 'Redirects', 'ariseo' ), array( 'redirects' ) ),
			'tools'      => array( __( 'Content tools', 'ariseo' ), array( 'audit', 'bulk', 'tools' ) ),
			'settings'   => array( __( 'Settings', 'ariseo' ), array( 'settings', 'breadcrumbs' ) ),
		);
		$tabs     = self::tabs();
		$sections = array();
		$placed   = array();
		foreach ( $map as $id => $row ) {
			$sections[ $id ] = array(
				'label' => $row[0],
				'tabs'  => array_values( array_intersect( $row[1], array_keys( $tabs ) ) ),
			);
			$placed = array_merge( $placed, $row[1] );
		}
		foreach ( array_diff( array_keys( $tabs ), $placed ) as $tab ) {
			/**
			 * Filter which section an add-on tab belongs to.
			 *
			 * @param string $section Section ID (dashboard, appearance, crawling, redirects, tools, settings).
			 * @param string $tab     Tab slug.
			 */
			$section = (string) apply_filters( 'ariseo_tab_section', 'settings', $tab );
			$section = isset( $sections[ $section ] ) ? $section : 'settings';
			$sections[ $section ]['tabs'][] = $tab;
		}
		return array_filter(
			$sections,
			function ( $section ) {
				return ! empty( $section['tabs'] );
			}
		);
	}

	/**
	 * Section a tab belongs to.
	 *
	 * @param string $tab Tab slug.
	 * @return string
	 */
	public static function section_of( $tab ) {
		foreach ( self::sections() as $id => $section ) {
			if ( in_array( $tab, $section['tabs'], true ) ) {
				return $id;
			}
		}
		return 'dashboard';
	}

	/**
	 * Current tab.
	 *
	 * @return string
	 */
	private static function current_tab() {
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'overview'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- navigation only.
		return array_key_exists( $tab, self::tabs() ) ? $tab : 'overview';
	}

	/**
	 * Settings link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ) . '">' . esc_html__( 'Settings', 'ariseo' ) . '</a>' );
		return $links;
	}

	/**
	 * Register the setting.
	 */
	public static function register() {
		register_setting(
			self::SLUG,
			AriSEO_Options::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Sanitise submitted settings and merge them into the saved ones,
	 * so each tab only changes its own fields.
	 *
	 * @param mixed $input Input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$saved = AriSEO_Options::saved();
		if ( ! is_array( $input ) ) {
			return $saved;
		}
		// Settings saved by code (import, IndexNow key) arrive complete; only form posts are partial.
		$clean = array();
		foreach ( $input as $key => $value ) {
			$key = sanitize_key( $key );
			if ( '' === $key || ! self::known_key( $key ) ) {
				continue;
			}
			$clean[ $key ] = self::sanitize_value( $key, $value );
		}

		$old_sitemap = ! empty( $saved['sitemap_enabled'] ) || ! isset( $saved['sitemap_enabled'] );
		$merged      = array_merge( $saved, $clean );

		if ( ! empty( $merged['indexnow_enabled'] ) && empty( $merged['indexnow_key'] ) ) {
			$merged['indexnow_key'] = md5( wp_generate_password( 40, true, true ) . home_url() );
		}
		$new_sitemap = ! empty( $merged['sitemap_enabled'] );
		$old_strip = ! empty( $saved['strip_category_base'] );
		if ( $old_sitemap !== $new_sitemap || isset( $clean['llms_enabled'] ) || $old_strip !== ! empty( $merged['strip_category_base'] ) ) {
			update_option( 'ariseo_flush_rules', 1, false );
		}
		AriSEO_Options::flush();
		return $merged;
	}

	/**
	 * Whether a key is an AriSEO setting, so stray form fields never grow the autoloaded option.
	 *
	 * @param string $key Key.
	 * @return bool
	 */
	public static function known_key( $key ) {
		$known = array_key_exists( $key, AriSEO_Options::defaults() ) || null !== AriSEO_Options::dynamic_default( $key ) || 'installed' === $key;
		/**
		 * Filter whether a settings key may be saved (add-ons register their own keys here).
		 *
		 * @param bool   $known Known.
		 * @param string $key   Key.
		 */
		return (bool) apply_filters( 'ariseo_known_setting', $known, $key );
	}

	/**
	 * Sanitise one value by key.
	 *
	 * @param string $key   Key.
	 * @param mixed  $value Value.
	 * @return mixed
	 */
	public static function sanitize_value( $key, $value ) {
		$bools = array( 'local_enabled', 'og_enabled', 'twitter_enabled', 'schema_enabled', 'author_noindex', 'author_disable', 'author_sitemap', 'date_noindex', 'date_disable', 'attachment_redirect', 'sitemap_enabled', 'sitemap_images', 'bc_enabled', 'bc_show_home', 'bc_show_current', 'bc_show_blog', 'llms_enabled', 'indexnow_enabled', 'redirects_enabled', 'auto_redirect', 'log_404', 'img_alt_library', 'analysis_enabled', 'primary_term', 'delete_on_uninstall', 'strip_category_base', 'abilities_enabled', 'headless_enabled', 'ai_training', 'ai_answers', 'ai_signals', 'query_protection', 'search_spam' );
		if ( in_array( $key, $bools, true ) || preg_match( '/^(pt|tax|ptarchive)_.+_(noindex|sitemap|box)$/', $key ) ) {
			return empty( $value ) ? 0 : 1;
		}
		if ( in_array( $key, array( 'org_logo_id', 'person_user_id', 'default_og_image_id' ), true ) ) {
			return absint( $value );
		}
		if ( 'roles_seo' === $key || 'roles_bulk' === $key ) {
			return AriSEO_Roles::sanitize( $value );
		}
		if ( 'shop_return_days' === $key ) {
			return min( 365, max( 1, absint( $value ) ) );
		}
		if ( 'shop_return_page' === $key ) {
			return absint( $value );
		}
		if ( 'shop_return_country' === $key ) {
			$value = strtoupper( trim( (string) $value ) );
			return preg_match( '/^[A-Z]{2}$/', $value ) ? $value : '';
		}
		if ( 'shop_return_fee' === $key ) {
			$value = str_replace( ',', '.', trim( (string) $value ) );
			return is_numeric( $value ) && (float) $value >= 0 ? $value : '';
		}
		if ( preg_match( '/^shop_return_(category|fees|method|refund)$/', $key, $m ) ) {
			$choices = AriSEO_WooCommerce::choices();
			$keys    = array_map( 'strval', array_keys( $choices[ 'category' === $m[1] ? 'category' : $m[1] ] ) );
			$default = array(
				'category' => '',
				'fees'     => 'free',
				'method'   => 'mail',
				'refund'   => 'full',
			);
			return in_array( (string) $value, $keys, true ) ? (string) $value : $default[ $m[1] ];
		}
		if ( 'log_404_days' === $key ) {
			return min( 365, max( 1, absint( $value ) ) );
		}
		if ( 'sitemap_per_page' === $key ) {
			// Each sitemap page is built in one request; more than 2,000 links runs out of memory on shared hosting.
			return min( AriSEO_Sitemap::MAX_PER_PAGE, max( 10, absint( $value ) ) );
		}
		if ( 'separator' === $key ) {
			return in_array( (string) $value, AriSEO_Options::separators(), true ) ? (string) $value : '-';
		}
		if ( 'kg_type' === $key ) {
			return 'person' === $value ? 'person' : 'organization';
		}
		if ( 'local_type' === $key ) {
			return array_key_exists( (string) $value, AriSEO_Options::local_types() ) ? (string) $value : 'LocalBusiness';
		}
		if ( preg_match( '/^pt_.+_schema$/', $key ) ) {
			return array_key_exists( (string) $value, AriSEO_Options::schema_types() ) ? (string) $value : 'WebPage';
		}
		if ( 0 === strpos( $key, 'verify_' ) ) {
			$value = (string) $value;
			// Accept a pasted <meta> tag and keep only its content.
			if ( preg_match( '/content=["\']([^"\']+)["\']/i', $value, $m ) ) {
				$value = $m[1];
			}
			return preg_replace( '/[^A-Za-z0-9_\-=:.\/+]/', '', $value );
		}
		if ( 'indexnow_key' === $key ) {
			return preg_match( '/^[a-f0-9]{32}$/', (string) $value ) ? (string) $value : '';
		}
		if ( in_array( $key, array( 'local_lat', 'local_lng' ), true ) ) {
			$value = str_replace( ',', '.', trim( (string) $value ) );
			return is_numeric( $value ) ? $value : '';
		}
		if ( 'local_email' === $key ) {
			return sanitize_email( (string) $value );
		}
		if ( in_array( $key, array( 'social_profiles', 'robots_extra', 'local_hours', 'llms_intro', 'sitemap_exclude_ids' ), true ) ) {
			return AriSEO_Meta::sanitize_template( $value, true );
		}
		return AriSEO_Meta::sanitize_template( $value, false );
	}

	/**
	 * Admin assets.
	 *
	 * @param string $hook Hook suffix.
	 */
	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, self::SLUG ) ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_style( 'ariseo-admin', ARISEO_URL . 'assets/css/admin.css', array(), ARISEO_VERSION );
		wp_enqueue_script( 'ariseo-hours', ARISEO_URL . 'assets/js/hours.js', array(), ARISEO_VERSION, true );
		wp_enqueue_script( 'ariseo-admin', ARISEO_URL . 'assets/js/admin.js', array( 'wp-i18n', 'ariseo-hours' ), ARISEO_VERSION, true );
		wp_set_script_translations( 'ariseo-admin', 'ariseo', ARISEO_DIR . 'languages' );
		wp_localize_script(
			'ariseo-admin',
			'ariseoAdmin',
			array(
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'ariseo_import' ),
				'audit' => wp_create_nonce( 'ariseo_audit' ),
			)
		);
	}

	/**
	 * Notices: another SEO plugin active, site hidden from search engines.
	 */
	public static function notices() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$screen  = get_current_screen();
		$on_ours = $screen && false !== strpos( (string) $screen->id, self::SLUG );
		// The pause notice also shows on Plugins, where the clashing plugin is deactivated; nowhere else outside AriSEO.
		$where   = $on_ours || ( $screen && 'plugins' === $screen->id );

		$conflicts = AriSEO_Compat::active();
		if ( $conflicts && $where ) {
			$names = implode( ', ', $conflicts );
			echo '<div class="notice notice-warning ariseo-notice"><p><strong>' . esc_html__( 'AriSEO is paused', 'ariseo' ) . '</strong> ';
			/* translators: %s: plugin names */
			echo esc_html( sprintf( __( 'because %s is also active. Two SEO plugins print duplicate tags, so AriSEO waits. Import your data, then deactivate the other plugin to switch on AriSEO.', 'ariseo' ), $names ) );
			echo '</p><p><a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG . '&tab=tools' ) ) . '">' . esc_html__( 'Import my SEO data', 'ariseo' ) . '</a> <a class="button" href="' . esc_url( admin_url( 'plugins.php' ) ) . '">' . esc_html__( 'Go to Plugins', 'ariseo' ) . '</a></p></div>';
		}
		if ( $on_ours && '0' === (string) get_option( 'blog_public' ) ) {
			echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'Search engines are blocked.', 'ariseo' ) . '</strong> ';
			echo esc_html__( 'WordPress is set to discourage search engines from indexing this site, so nothing will appear in Google.', 'ariseo' );
			echo ' <a href="' . esc_url( admin_url( 'options-reading.php' ) ) . '">' . esc_html__( 'Change this in Settings → Reading', 'ariseo' ) . '</a></p></div>';
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		if ( $on_ours && isset( $_GET['ariseo_msg'] ) ) {
			$msg = sanitize_key( wp_unslash( $_GET['ariseo_msg'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
			$map = array(
				'imported'     => array( 'success', __( 'Settings imported.', 'ariseo' ) ),
				'import_error' => array( 'error', __( 'That file is not an AriSEO settings export.', 'ariseo' ) ),
				'indexnow_ok'  => array( 'success', __( 'IndexNow test sent. See the result in the log below.', 'ariseo' ) ),
				'indexnow_off' => array( 'warning', __( 'IndexNow only sends from a public production site with IndexNow switched on.', 'ariseo' ) ),
				'setup_done'   => array( 'success', __( 'AriSEO is set up. You can change any of these settings in the tabs above.', 'ariseo' ) ),
				'setup_hidden' => array( 'info', __( 'Setup hidden. The "Run setup again" link under Your content brings it back.', 'ariseo' ) ),
				'setup_error'  => array( 'error', __( 'That could not be saved. Please try again.', 'ariseo' ) ),
			);
			if ( isset( $map[ $msg ] ) ) {
				echo '<div class="notice notice-' . esc_attr( $map[ $msg ][0] ) . ' is-dismissible"><p>' . esc_html( $map[ $msg ][1] ) . '</p></div>';
			}
		}
	}

	/**
	 * Settings page.
	 */
	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$tab = self::current_tab();
		echo '<div class="wrap ariseo-wrap">';
		echo '<header class="ariseo-header"><div class="ariseo-brand"><span class="ariseo-logo" aria-hidden="true"></span><h1>' . esc_html__( 'AriSEO', 'ariseo' ) . '</h1><span class="ariseo-version">' . esc_html( ARISEO_VERSION ) . '</span></div>';
		echo '<a class="ariseo-header-link" href="https://www.arihub.com/help/ariseo/get-started/" target="_blank" rel="noopener">' . esc_html__( 'Documentation', 'ariseo' ) . '</a></header>';
		echo '<hr class="wp-header-end">';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- navigation only.
		if ( isset( $_GET['tab'] ) && 'setup' === sanitize_key( wp_unslash( $_GET['tab'] ) ) ) {
			self::setup();
			echo '</div>';
			return;
		}
		$sections = self::sections();
		$section  = $sections[ self::section_of( $tab ) ];
		$labels   = self::tabs();
		echo '<h2 class="ariseo-section-title">' . esc_html( $section['label'] ) . '</h2>';
		if ( count( $section['tabs'] ) > 1 ) {
			/* translators: %s: section name */
			echo '<nav class="nav-tab-wrapper ariseo-tabs" aria-label="' . esc_attr( sprintf( __( '%s pages', 'ariseo' ), $section['label'] ) ) . '">';
			foreach ( $section['tabs'] as $slug ) {
				$url = admin_url( 'admin.php?page=' . self::SLUG . ( 'overview' === $slug ? '' : '&tab=' . $slug ) );
				echo '<a href="' . esc_url( $url ) . '" class="nav-tab' . ( $tab === $slug ? ' nav-tab-active' : '' ) . '"' . ( $tab === $slug ? ' aria-current="page"' : '' ) . '>' . esc_html( $labels[ $slug ] ) . '</a>';
			}
			echo '</nav>';
		} else {
			echo '<div class="ariseo-tabs-spacer"></div>';
		}
		settings_errors();

		if ( in_array( $tab, array( 'overview', 'audit', 'tools' ), true ) ) {
			call_user_func( array( __CLASS__, 'tab_' . $tab ) );
		} elseif ( method_exists( __CLASS__, 'tab_' . $tab ) ) {
			echo '<form method="post" action="options.php" class="ariseo-form">';
			settings_fields( self::SLUG );
			call_user_func( array( __CLASS__, 'tab_' . $tab ) );
			echo '<div class="ariseo-savebar">';
			submit_button( __( 'Save changes', 'ariseo' ), 'primary', 'submit', false );
			echo '</div></form>';
		} else {
			/**
			 * Render a tab added by an add-on.
			 *
			 * @param string $tab Tab slug.
			 */
			do_action( 'ariseo_settings_tab_' . $tab );
		}
		echo '</div>';
	}

}
