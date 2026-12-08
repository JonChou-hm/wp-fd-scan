<?php
/**
 * Core plumbing: settings, stored results, the optional daily run and its email.
 *
 * @package WeioSiteCheck
 */

defined( 'ABSPATH' ) || exit;

/**
 * Plugin-wide helpers.
 */
class Weio_SC_Plugin {

	/** Option holding the last results (not autoloaded). */
	const OPTION_RESULTS = 'weio_sc_results';

	/** Option holding the two opt-in switches. */
	const OPTION_SETTINGS = 'weio_sc_settings';

	/** Option holding the optional Weio API key (not autoloaded). */
	const OPTION_API_KEY = 'weio_sc_api_key';

	/** Option set on activation so the Plugins screen shows one notice. */
	const OPTION_NOTICE = 'weio_sc_activation_notice';

	/** Transient used as a simple lock so two runs do not overlap. */
	const LOCK = 'weio_sc_lock';

	/** Transient caching the last successful outside check. */
	const OUTSIDE_CACHE = 'weio_sc_outside_cache';

	/** WP-Cron hook for the optional daily run. */
	const CRON_HOOK = 'weio_sc_daily_check';

	/** Weio HTTPS check API (only called when the user opted in). */
	const API_URL = 'https://weio.ai/api/https-check';

	/** UTM source and medium of links to weio.ai (the campaign is added per link). */
	const UTM = 'utm_source=weio-site-check&utm_medium=plugin';

	/** How long the run lock lasts: longer than the 120 s cron budget plus its last request. */
	const LOCK_TTL = 5 * MINUTE_IN_SECONDS;

	/**
	 * Hook registration.
	 */
	public static function init() {
		add_action( self::CRON_HOOK, array( __CLASS__, 'cron_run' ) );
	}

	/**
	 * Activation: show one notice on the Plugins screen and restore the daily event if it was enabled before.
	 */
	public static function activate() {
		update_option( self::OPTION_NOTICE, 1, false );
		self::sync_schedule();
	}

	/**
	 * Deactivation: remove the scheduled event.
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON_HOOK );
		delete_transient( self::LOCK );
	}

	/**
	 * Capability needed to see the page, run the checks and change settings.
	 *
	 * On multisite the checks read server-wide files (WordPress core), so only super admins
	 * (manage_network_options) may use them; on a single site, administrators (manage_options).
	 *
	 * @return string
	 */
	public static function capability() {
		return is_multisite() ? 'manage_network_options' : 'manage_options';
	}

	/**
	 * Saved settings with defaults (both opt-ins are off by default).
	 *
	 * @return array{outside:bool,monitor:bool}
	 */
	public static function get_settings() {
		$saved = get_option( self::OPTION_SETTINGS, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return array(
			'outside' => ! empty( $saved['outside'] ),
			'monitor' => ! empty( $saved['monitor'] ),
		);
	}

	/**
	 * Store settings.
	 *
	 * @param bool $outside Outside check opt-in.
	 * @param bool $monitor Daily monitoring opt-in.
	 */
	public static function save_settings( $outside, $monitor ) {
		update_option(
			self::OPTION_SETTINGS,
			array(
				'outside' => (bool) $outside,
				'monitor' => (bool) $monitor,
			),
			false
		);
		self::sync_schedule();
	}

	/**
	 * Schedule or clear the daily event to match the monitoring setting.
	 */
	public static function sync_schedule() {
		$settings = self::get_settings();
		$next     = wp_next_scheduled( self::CRON_HOOK );
		if ( $settings['monitor'] && ! $next ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		} elseif ( ! $settings['monitor'] && $next ) {
			wp_clear_scheduled_hook( self::CRON_HOOK );
		}
	}

	/**
	 * The saved API key, or an empty string.
	 *
	 * @return string
	 */
	public static function get_api_key() {
		$key = get_option( self::OPTION_API_KEY, '' );
		return ( is_string( $key ) && self::is_valid_key( $key ) ) ? $key : '';
	}

	/**
	 * Whether a string has the format of a Weio API key.
	 *
	 * @param string $key Candidate key.
	 * @return bool
	 */
	public static function is_valid_key( $key ) {
		return (bool) preg_match( '/^wk_[A-Za-z0-9_-]{24,64}$/', $key );
	}

	/**
	 * Masked version of the key for display (never the full key).
	 *
	 * @param string $key Key.
	 * @return string
	 */
	public static function mask_key( $key ) {
		if ( '' === $key ) {
			return '';
		}
		return 'wk_' . str_repeat( '*', 8 ) . substr( $key, -4 );
	}

	/**
	 * Last stored results.
	 *
	 * @return array|null
	 */
	public static function get_results() {
		$data = get_option( self::OPTION_RESULTS, null );
		return ( is_array( $data ) && isset( $data['checks'] ) && is_array( $data['checks'] ) ) ? $data : null;
	}

	/**
	 * Run every check, store the results and return them.
	 *
	 * @param string $context 'manual' or 'cron'.
	 * @return array|WP_Error Results, or an error when another run is in progress.
	 */
	public static function run( $context = 'manual' ) {
		if ( get_transient( self::LOCK ) ) {
			return new WP_Error( 'weio_sc_locked', __( 'A check is already running. Please wait a minute and try again.', 'weio-site-check' ) );
		}
		set_transient( self::LOCK, 1, self::LOCK_TTL );

		try {
			$settings = self::get_settings();
			$runner   = new Weio_SC_Checks( $context, $settings['outside'], self::get_api_key() );
			$checks   = $runner->run_all();

			$data = array(
				'time'     => time(),
				'context'  => ( 'cron' === $context ) ? 'cron' : 'manual',
				'duration' => $runner->elapsed(),
				'version'  => WEIO_SC_VERSION,
				'checks'   => $checks,
			);
			update_option( self::OPTION_RESULTS, $data, false );
		} finally {
			delete_transient( self::LOCK );
		}
		return $data;
	}

	/**
	 * Daily WP-Cron run. Emails the site admin only when a check newly became a problem.
	 */
	public static function cron_run() {
		$settings = self::get_settings();
		if ( ! $settings['monitor'] ) {
			wp_clear_scheduled_hook( self::CRON_HOOK );
			return;
		}
		$previous = self::get_results();
		$current  = self::run( 'cron' );
		if ( is_wp_error( $current ) ) {
			return;
		}
		$new_problems = array();
		foreach ( $current['checks'] as $id => $check ) {
			if ( 'problem' !== $check['status'] ) {
				continue;
			}
			$before = ( $previous && isset( $previous['checks'][ $id ]['status'] ) ) ? $previous['checks'][ $id ]['status'] : '';
			if ( 'problem' !== $before ) {
				$new_problems[ $id ] = $check;
			}
		}
		if ( $new_problems ) {
			self::send_alert( $new_problems );
		}
	}

	/**
	 * Email the site admin about new problems.
	 *
	 * @param array $problems Checks that newly have status 'problem'.
	 */
	private static function send_alert( array $problems ) {
		$to = get_option( 'admin_email' );
		if ( ! is_email( $to ) ) {
			return;
		}
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		/* translators: %s: site name. */
		$subject = sprintf( __( '[%s] Weio Site Check found a new problem', 'weio-site-check' ), $site );

		$lines   = array();
		$lines[] = sprintf(
			/* translators: %s: site address. */
			__( 'The daily check of %s found something that was not a problem at the previous check:', 'weio-site-check' ),
			home_url( '/' )
		);
		$lines[] = '';
		foreach ( $problems as $check ) {
			$lines[] = '- ' . $check['title'] . ': ' . $check['finding'];
		}
		$lines[] = '';
		$lines[] = __( 'Full results and how to fix each item:', 'weio-site-check' );
		$lines[] = admin_url( 'tools.php?page=weio-site-check' );
		$lines[] = '';
		$lines[] = __( 'You get this email because daily monitoring is turned on in Tools > Site Check. Turn it off there to stop these emails.', 'weio-site-check' );

		wp_mail( $to, $subject, implode( "\n", $lines ) );
	}

	/**
	 * Optional fix services that Weio sells, keyed by service id.
	 *
	 * @return array<string,array{label:string,url:string,on_warning:bool}>
	 */
	public static function services() {
		return array(
			'https'  => array(
				'label'      => __( 'HTTPS and SSL fix, $99 fixed price', 'weio-site-check' ),
				'url'        => self::utm( 'https://weio.ai/services/https-fix.html', 'https-fix' ),
				'on_warning' => true,
			),
			'hacked' => array(
				'label'      => __( 'Hacked site cleanup, $199 for one site (complex cases are quoted first)', 'weio-site-check' ),
				'url'        => self::utm( 'https://weio.ai/services/hacked-site-cleanup.html', 'hacked-site-cleanup' ),
				'on_warning' => false,
			),
			'speed'  => array(
				'label'      => __( 'WordPress speed fix, $249 fixed price', 'weio-site-check' ),
				'url'        => self::utm( 'https://weio.ai/services/wp-speed-fix.html', 'wp-speed-fix' ),
				'on_warning' => true,
			),
		);
	}

	/**
	 * The fix service to offer next to a result, or null.
	 *
	 * Offered only on a problem, or on a warning for the HTTPS and speed services. The hacked
	 * site cleanup is never offered next to a warning: those are signs worth a look, not a hack.
	 *
	 * @param array $check Check result.
	 * @return array{label:string,url:string,on_warning:bool}|null
	 */
	public static function service_for( $check ) {
		$services = self::services();
		$status   = isset( $check['status'] ) ? $check['status'] : '';
		$key      = isset( $check['service'] ) ? (string) $check['service'] : '';
		if ( '' === $key || ! isset( $services[ $key ] ) ) {
			return null;
		}
		if ( 'problem' === $status || ( 'warning' === $status && $services[ $key ]['on_warning'] ) ) {
			return $services[ $key ];
		}
		return null;
	}

	/**
	 * Add the plugin's UTM tags to a weio.ai URL (keeps any #fragment at the end).
	 *
	 * @param string $url      URL on weio.ai.
	 * @param string $campaign utm_campaign value.
	 * @return string
	 */
	public static function utm( $url, $campaign = 'weio-site-check' ) {
		$fragment = '';
		$hash     = strpos( $url, '#' );
		if ( false !== $hash ) {
			$fragment = substr( $url, $hash );
			$url      = substr( $url, 0, $hash );
		}
		return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . self::UTM . '&utm_campaign=' . rawurlencode( $campaign ) . $fragment;
	}
}
