<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Where the banner scripts come from.
 *
 * The banner has two files. The core script blocks trackers and has to be the first script of every
 * page, so it is always this plugin's own file, served from the site itself, connected or not: it is
 * never loaded from anywhere else. The interface file (texts, styles, dialogs) loads in the background
 * after it. By default that one is a file inside this plugin too, so a visitor's browser talks to nobody
 * but the site itself. When the site owner connects the site to the Colchis service, the interface is the
 * service's own and is loaded from the service (cdn.colchislab.com), the same way embeds of other hosted
 * services are; its design and texts then come from the owner's Colchis dashboard.
 */
class Colchis_CC_Assets {

	/** Cron event used by versions before 0.7.0 to keep a downloaded copy fresh. Only cleaned up now. */
	const LEGACY_CRON    = 'colchis_cc_refresh_script';
	const LEGACY_CLEANUP = 'colchis_cc_legacy_cleanup';
	const LEGACY_META    = 'colchis_cc_script_meta';
	const LEGACY_DIR     = 'colchis-cc';

	/** True when the interface file comes from the Colchis service: only on a site the owner has connected. */
	public static function use_cdn() {
		return Colchis_CC_Settings::is_connected();
	}

	/** The core script: the plugin's own file, from the site's own address, whether or not the site is connected. */
	public static function script_url() {
		return add_query_arg( 'ver', COLCHIS_CC_VERSION, COLCHIS_CC_PLUGIN_URL . 'assets/cookie-banner.min.js' );
	}

	/**
	 * Whether the core script is written into the page itself instead of being loaded as a file.
	 *
	 * The core has to run before any other script of the page, so the browser does not paint the page until it has
	 * it. As a separate file that means a request the first paint waits for (PageSpeed: "render-blocking");
	 * written into the page the browser runs it straight away, without waiting for a request.
	 * The price is about 13 KB more on every page (the file was cached between pages), and on a very large page its
	 * run time joins the page's own first long task (lab: up to about two Lighthouse points there); on the first
	 * visit, which is the one PageSpeed and visitors from search see, a normal page is faster.
	 *
	 * Off with `define( 'COLCHIS_CC_INLINE_CORE', false )` or the `colchis_cc_inline_core` filter.
	 */
	public static function inline_core() {
		$on = defined( 'COLCHIS_CC_INLINE_CORE' ) ? (bool) COLCHIS_CC_INLINE_CORE : true;
		return (bool) apply_filters( 'colchis_cc_inline_core', $on );
	}

	/**
	 * The core script's code for writing into the page, or '' when the file cannot be read (then the file is
	 * loaded the usual way). Read once per request.
	 */
	public static function core_source() {
		static $src = null;
		if ( null === $src ) {
			$file = ( defined( 'COLCHIS_CC_PLUGIN_DIR' ) ? COLCHIS_CC_PLUGIN_DIR : dirname( __DIR__ ) . '/' ) . 'assets/cookie-banner.min.js';
			$src  = is_readable( $file ) ? (string) file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the plugin's own file.
			// The file is JavaScript, never HTML: a closing tag inside it would end the inline script early, and an HTML
			// comment opener or a script opener would put the browser's parser into its "escaped" state. None of them
			// is in the file; if one ever were, the file is loaded the usual way instead.
			if ( '' !== $src && ( false !== stripos( $src, '</script' ) || false !== strpos( $src, '<!--' ) || false !== stripos( $src, '<script' ) || false === strpos( $src, 'Colchis' ) ) ) {
				$src = '';
			}
		}
		return $src;
	}

	/** The interface file (texts, styles, dialogs). The number in the name is its agreement with the core file. */
	public static function ui_url() {
		if ( self::use_cdn() ) {
			return COLCHIS_CC_UI_URL;
		}
		return add_query_arg( 'ver', COLCHIS_CC_VERSION, COLCHIS_CC_PLUGIN_URL . 'assets/cookie-banner-ui-1.min.js' );
	}

	/**
	 * Versions before 0.7.0 saved a downloaded copy of the script in the uploads folder. Pages that were
	 * cached before the update may still point at it, so the copy is removed a week later, not at once.
	 */
	public static function schedule_legacy_cleanup() {
		if ( ! wp_next_scheduled( self::LEGACY_CLEANUP ) ) {
			wp_schedule_single_event( time() + WEEK_IN_SECONDS, self::LEGACY_CLEANUP );
		}
	}

	public static function cleanup_legacy() {
		wp_clear_scheduled_hook( self::LEGACY_CRON );
		$up = wp_upload_dir( null, false );
		if ( empty( $up['error'] ) ) {
			$dir = trailingslashit( $up['basedir'] ) . self::LEGACY_DIR;
			if ( is_dir( $dir ) ) {
				wp_delete_file( $dir . '/cookie-banner.js' );
				wp_delete_file( $dir . '/index.php' );
				@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- only removes the folder if it is empty.
			}
		}
		delete_option( self::LEGACY_META );
	}
}
