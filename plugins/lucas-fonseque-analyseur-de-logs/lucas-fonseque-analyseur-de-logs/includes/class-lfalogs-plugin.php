<?php
/**
 * Hooks, stored settings and the actions of the admin page (connect, disconnect, send now…).
 *
 * Every action of the admin page is an admin-post.php action. Each one starts the same way: the administrator capability
 * (manage_options), then the nonce, and only then does it read what was sent.
 *
 * @package AnalyseurDeLogs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Main plugin class.
 */
class LFALOGS_Plugin {

	/** Admin pages under Tools (the identifiers start with the prefix of the plugin). */
	const PAGE          = 'lfalogs';
	const PAGE_SETTINGS = 'lfalogs-settings';
	/** WP-Cron events. */
	const CRON = 'lfalogs_hourly';
	const MORE = 'lfalogs_more';
	/** Option that holds the version of the stored settings (see maybe_upgrade()). */
	const VERSION_OPTION = 'lfalogs_version';

	/**
	 * Registers the hooks. Nothing runs on the public side of the site.
	 */
	public static function init() {
		add_action( self::CRON, array( __CLASS__, 'cron' ) );
		add_action( self::MORE, array( __CLASS__, 'more' ) );
		if ( ! is_admin() ) {
			return;
		}
		add_action( 'admin_menu', array( 'LFALOGS_Admin', 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( 'LFALOGS_Admin', 'assets' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_upgrade' ) );
		add_action( 'admin_init', array( __CLASS__, 'schedule' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( LFALOGS_FILE ), array( 'LFALOGS_Admin', 'action_links' ) );
		foreach ( array( 'connect', 'return', 'manual_key', 'disconnect', 'run', 'refresh', 'logname', 'loghome' ) as $action ) {
			add_action( 'admin_post_lfalogs_' . $action, array( __CLASS__, 'action_' . $action ) );
		}
	}

	/**
	 * Activation: nothing is sent. If the site was already connected (reactivation), the hourly task comes back.
	 */
	public static function activate() {
		self::migrate_options();
		self::maybe_upgrade();
		if ( self::connected() ) {
			self::schedule();
		}
	}

	/**
	 * Settings of the versions published before 1.0.0 (options named lfal_*): copied once, so a site that was already
	 * connected stays connected and the log is not sent again from the start. The old plugin removes its own options.
	 */
	private static function migrate_options() {
		foreach ( array( 'conn', 'state', 'log', 'summary', 'logname' ) as $name ) {
			$old = get_option( 'lfal_' . $name );
			if ( false !== $old && false === get_option( 'lfalogs_' . $name ) ) {
				update_option( 'lfalogs_' . $name, $old, false );
			}
		}
	}

	/**
	 * Runs once after an update (the activation hook does not run when WordPress updates a plugin).
	 * The names of the stored settings did not change between 1.0.0 and 1.0.1: the connection, the sending state and the
	 * log are kept as they are. The only thing dropped is a connection request left pending by 1.0.0: it would come back
	 * to an address that no longer exists, and the administrator just clicks "Connect this site" again.
	 */
	public static function maybe_upgrade() {
		$stored = (string) get_option( self::VERSION_OPTION, '' );
		if ( LFALOGS_VERSION === $stored ) {
			return;
		}
		self::migrate_options();
		if ( '' === $stored || version_compare( $stored, '1.0.1', '<' ) ) {
			delete_option( 'lfalogs_pending' );
		}
		update_option( self::VERSION_OPTION, LFALOGS_VERSION, true );
	}

	/**
	 * Deactivation: the hourly task stops (the key is kept until the plugin is deleted).
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON );
		wp_clear_scheduled_hook( self::MORE );
		delete_option( 'lfalogs_lock' );
	}

	/* ---------- Stored settings ---------- */

	/**
	 * Connection to the dashboard: array( 'site' => id, 'key' => sending key, 'at' => time, 'how' => button|key ), or null.
	 *
	 * @return array|null
	 */
	public static function connection() {
		$c = get_option( 'lfalogs_conn' );
		return ( is_array( $c ) && ! empty( $c['site'] ) && ! empty( $c['key'] ) ) ? $c : null;
	}

	/**
	 * Whether the site is connected.
	 *
	 * @return bool
	 */
	public static function connected() {
		return null !== self::connection();
	}

	/**
	 * Saves a new connection and starts the hourly task.
	 *
	 * @param string $site Site identifier in the dashboard.
	 * @param string $key  Sending key.
	 * @param string $how  button or key.
	 */
	public static function save_connection( $site, $key, $how ) {
		update_option(
			'lfalogs_conn',
			array(
				'site' => $site,
				'key'  => $key,
				'at'   => time(),
				'how'  => $how,
			),
			false
		);
		delete_option( 'lfalogs_state' );
		delete_option( 'lfalogs_summary' );
		self::log( 'info', __( 'Site connected to the dashboard.', 'lucas-fonseque-analyseur-de-logs' ) );
		self::schedule();
		wp_schedule_single_event( time() + 5, self::CRON );
	}

	/**
	 * Makes sure the hourly task exists while the site is connected (a cache or backup plugin can drop it).
	 */
	public static function schedule() {
		if ( self::connected() && ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + 300, 'hourly', self::CRON );
		}
	}

	/**
	 * Short log of the last sends, kept in the options (20 lines).
	 *
	 * @param string $level   info, ok or error.
	 * @param string $message Text shown on the admin page.
	 * @param string $kind    Optional: a repeated message of the same kind only updates its time.
	 */
	public static function log( $level, $message, $kind = '' ) {
		$log = get_option( 'lfalogs_log' );
		$log = is_array( $log ) ? $log : array();
		if ( '' !== $kind && isset( $log[0]['k'] ) && $log[0]['k'] === $kind ) {
			$log[0]['t'] = time();
			update_option( 'lfalogs_log', $log, false );
			return;
		}
		array_unshift(
			$log,
			array(
				't' => time(),
				'l' => $level,
				'm' => $message,
				'k' => $kind,
			)
		);
		update_option( 'lfalogs_log', array_slice( $log, 0, 20 ), false );
	}

	/**
	 * Message shown once on the admin page after an action.
	 *
	 * @param string $type    success, error, warning or info.
	 * @param string $message Text.
	 */
	public static function notice( $type, $message ) {
		update_user_meta(
			get_current_user_id(),
			'lfalogs_notice',
			array(
				'type' => $type,
				'text' => $message,
			)
		);
	}

	/**
	 * Address of the admin page.
	 *
	 * @return string
	 */
	public static function page_url() {
		return admin_url( 'tools.php?page=' . self::PAGE );
	}

	/**
	 * Address of the settings page (connection, sending, logs).
	 *
	 * @return string
	 */
	public static function settings_url() {
		return admin_url( 'tools.php?page=' . self::PAGE_SETTINGS );
	}

	/**
	 * Back to the admin page, or to the settings page after an action of that page.
	 *
	 * @param bool $settings True to go back to the settings page.
	 */
	private static function back( $settings = false ) {
		wp_safe_redirect( $settings ? self::settings_url() : self::page_url() );
		exit;
	}

	/**
	 * Back to the plugin page the button was clicked on (the summary page or the settings page).
	 */
	private static function back_to_page() {
		$referer = wp_get_referer();
		$known   = array( self::settings_url(), self::page_url() ); // the settings address starts with the main one: it goes first.
		foreach ( $known as $url ) {
			if ( $referer && 0 === strpos( $referer, $url ) ) {
				wp_safe_redirect( $url );
				exit;
			}
		}
		self::back( true );
	}

	/* ---------- Hourly task ---------- */

	/**
	 * Sends the new log lines, then refreshes the summary.
	 */
	public static function cron() {
		self::maybe_upgrade();
		if ( ! self::connected() ) {
			return;
		}
		LFALOGS_Logs::run( 25 );
		$s = get_option( 'lfalogs_summary' );
		if ( ! is_array( $s ) || empty( $s['at'] ) || time() - (int) $s['at'] > 50 * MINUTE_IN_SECONDS ) {
			LFALOGS_Api::refresh_summary();
		}
	}

	/**
	 * Follow-up of a long send (first send of a big log): the next piece, a minute after the previous one.
	 */
	public static function more() {
		if ( self::connected() ) {
			LFALOGS_Logs::run( 25 );
		}
	}

	/* ---------- Connection in one click ---------- */

	/**
	 * "Connect this site": opens the dashboard, which asks the account owner to confirm.
	 *
	 * What protects the way back (see action_return()): the nonce and the state value are made here, in this administrator's
	 * session, and written in the return address; the state is also stored on this site, with the user who asked and the time.
	 */
	public static function action_connect() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do this.', 'lucas-fonseque-analyseur-de-logs' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'lfalogs_connect' );
		$consent = isset( $_POST['lfalogs_consent'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['lfalogs_consent'] ) );
		if ( ! $consent ) {
			self::notice( 'error', __( 'Tick the box to accept the terms and the privacy policy before connecting. Nothing was sent.', 'lucas-fonseque-analyseur-de-logs' ) );
			self::back();
		}
		$state = wp_generate_password( 32, false );
		update_option(
			'lfalogs_pending',
			array(
				'state' => $state,
				't'     => time(),
				'user'  => get_current_user_id(),
			),
			false
		);
		// The dashboard gives this address back, with the one-time code added (lfalogs_code). The state travels in the address
		// itself, under a name of this plugin, so that the check does not depend on a parameter name chosen by someone else.
		$return = add_query_arg(
			array(
				'action'        => 'lfalogs_return',
				'lfalogs_state' => $state,
				'_wpnonce'      => wp_create_nonce( 'lfalogs_return' ),
			),
			admin_url( 'admin-post.php' )
		);
		$url    = LFALOGS_Api::url(
			array(
				'p'      => 'wp-connect',
				'site'   => home_url(),
				'return' => $return,
				'state'  => $state,
			)
		);
		add_filter( 'allowed_redirect_hosts', array( 'LFALOGS_Api', 'allowed_hosts' ) );
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Back from the dashboard with a one-time code: exchanged at once for the sending key (server to server).
	 *
	 * This address can be opened by anyone who knows it, so nothing is read before three checks pass: the person is signed in
	 * with the manage_options capability, the nonce made by action_connect() is valid, and the state value matches the request
	 * stored on this site by the same user (less than one hour old, usable once). There is no admin_post_nopriv_ handler: someone
	 * who is not signed in gets an empty page and nothing is read.
	 */
	public static function action_return() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do this.', 'lucas-fonseque-analyseur-de-logs' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'lfalogs_return' );
		$pending = get_option( 'lfalogs_pending' );
		delete_option( 'lfalogs_pending' ); // one try only: a second use of the same address finds nothing.
		$state = isset( $_GET['lfalogs_state'] ) ? sanitize_text_field( wp_unslash( $_GET['lfalogs_state'] ) ) : '';
		$code  = isset( $_GET['lfalogs_code'] ) ? sanitize_text_field( wp_unslash( $_GET['lfalogs_code'] ) ) : '';
		if (
			! is_array( $pending )
			|| empty( $pending['state'] )
			|| ! isset( $pending['t'], $pending['user'] )
			|| get_current_user_id() !== (int) $pending['user']
			|| time() - (int) $pending['t'] > HOUR_IN_SECONDS
			|| ! hash_equals( (string) $pending['state'], $state )
		) {
			self::notice( 'error', __( 'This answer does not match the request made from this site. Click "Connect this site" again.', 'lucas-fonseque-analyseur-de-logs' ) );
			self::back();
		}
		if ( '' === $code ) {
			self::notice( 'info', __( 'Connection cancelled. Nothing was sent.', 'lucas-fonseque-analyseur-de-logs' ) );
			self::back();
		}
		if ( ! preg_match( '/^[A-Za-z0-9_-]{16,200}$/', $code ) ) {
			self::notice( 'error', __( 'This answer does not match the request made from this site. Click "Connect this site" again.', 'lucas-fonseque-analyseur-de-logs' ) );
			self::back();
		}
		$r = LFALOGS_Api::exchange( $code );
		if ( is_wp_error( $r ) ) {
			self::notice( 'error', $r->get_error_message() );
			self::back();
		}
		self::save_connection( $r['site'], $r['key'], 'button' );
		LFALOGS_Api::refresh_summary();
		self::notice( 'success', __( 'This site is connected. Its logs will be sent every hour; the first figures appear in the dashboard within a few hours.', 'lucas-fonseque-analyseur-de-logs' ) );
		self::back();
	}

	/**
	 * Fallback: key created in the dashboard (Connect a site page) and pasted here.
	 */
	public static function action_manual_key() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do this.', 'lucas-fonseque-analyseur-de-logs' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'lfalogs_manual_key' );
		$consent = isset( $_POST['lfalogs_consent'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['lfalogs_consent'] ) );
		if ( ! $consent ) {
			self::notice( 'error', __( 'Tick the box to accept the terms and the privacy policy before connecting. Nothing was sent.', 'lucas-fonseque-analyseur-de-logs' ) );
			self::back();
		}
		$raw = isset( $_POST['lfalogs_key'] ) ? sanitize_text_field( wp_unslash( $_POST['lfalogs_key'] ) ) : '';
		if ( ! preg_match( '/^([a-z0-9_-]{1,64}):([a-f0-9]{64})$/', trim( $raw ), $m ) ) {
			self::notice( 'error', __( 'This key does not look right. Copy the whole key shown in the dashboard (site name, colon, 64 characters).', 'lucas-fonseque-analyseur-de-logs' ) );
			self::back();
		}
		$test = LFALOGS_Api::summary( $m[1], $m[2] );
		if ( is_wp_error( $test ) ) {
			self::notice( 'error', $test->get_error_message() );
			self::back();
		}
		self::save_connection( $m[1], $m[2], 'key' );
		update_option(
			'lfalogs_summary',
			array(
				'at'   => time(),
				'data' => $test,
			),
			false
		);
		self::notice( 'success', __( 'This site is connected with the key. Its logs will be sent every hour.', 'lucas-fonseque-analyseur-de-logs' ) );
		self::back();
	}

	/**
	 * Disconnect: the key is forgotten here and invalidated by the dashboard (the site and its figures stay in the account).
	 */
	public static function action_disconnect() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do this.', 'lucas-fonseque-analyseur-de-logs' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'lfalogs_disconnect' );
		$c = self::connection();
		if ( $c ) {
			$r = LFALOGS_Api::disconnect( $c['site'], $c['key'] );
			foreach ( array( 'lfalogs_conn', 'lfalogs_state', 'lfalogs_summary', 'lfalogs_pending', 'lfalogs_lock' ) as $option ) {
				delete_option( $option );
			}
			wp_clear_scheduled_hook( self::CRON );
			wp_clear_scheduled_hook( self::MORE );
			self::log( 'info', __( 'Site disconnected: nothing is sent any more.', 'lucas-fonseque-analyseur-de-logs' ) );
			self::notice(
				is_wp_error( $r ) ? 'warning' : 'success',
				is_wp_error( $r )
					? __( 'The site is disconnected here and nothing is sent any more. The dashboard could not be reached to cancel the key: it will be refused anyway once you connect again.', 'lucas-fonseque-analyseur-de-logs' )
					: __( 'The site is disconnected: nothing is sent any more and the key is cancelled. Its figures stay in your dashboard account.', 'lucas-fonseque-analyseur-de-logs' )
			);
		}
		self::back();
	}

	/**
	 * "Send now".
	 */
	public static function action_run() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do this.', 'lucas-fonseque-analyseur-de-logs' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'lfalogs_run' );
		if ( self::connected() ) {
			$done = LFALOGS_Logs::run( 40 );
			LFALOGS_Api::refresh_summary();
			self::notice( $done ? 'success' : 'warning', $done ? __( 'Logs sent. They appear in the dashboard after its next reading.', 'lucas-fonseque-analyseur-de-logs' ) : __( 'Nothing could be sent: see the log of the last sends below.', 'lucas-fonseque-analyseur-de-logs' ) );
		}
		self::back_to_page();
	}

	/**
	 * "Refresh" the summary.
	 */
	public static function action_refresh() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do this.', 'lucas-fonseque-analyseur-de-logs' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'lfalogs_refresh' );
		$r = LFALOGS_Api::refresh_summary();
		if ( is_wp_error( $r ) ) {
			self::notice( 'error', $r->get_error_message() );
		}
		self::back_to_page();
	}

	/**
	 * Name of the log file, when it cannot be found on its own.
	 */
	public static function action_logname() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do this.', 'lucas-fonseque-analyseur-de-logs' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'lfalogs_logname' );
		$name = isset( $_POST['lfalogs_logname'] ) ? sanitize_file_name( wp_unslash( $_POST['lfalogs_logname'] ) ) : '';
		if ( '' !== $name && ! preg_match( '/^[A-Za-z0-9._-]{1,200}-ssl_log$/', $name ) ) {
			self::notice( 'error', __( 'The name must be that of a file in the access-logs folder, ending with -ssl_log.', 'lucas-fonseque-analyseur-de-logs' ) );
			self::back( true );
		}
		update_option( 'lfalogs_logname', $name, false );
		delete_option( 'lfalogs_state' );
		self::notice( 'success', '' === $name ? __( 'The log file is found on its own again.', 'lucas-fonseque-analyseur-de-logs' ) : __( 'Log file saved.', 'lucas-fonseque-analyseur-de-logs' ) );
		self::back( true );
	}

	/**
	 * Folder of the hosting account that holds the access-logs folder, when it cannot be found on its own.
	 */
	public static function action_loghome() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do this.', 'lucas-fonseque-analyseur-de-logs' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'lfalogs_loghome' );
		$path = isset( $_POST['lfalogs_loghome'] ) ? sanitize_text_field( wp_unslash( $_POST['lfalogs_loghome'] ) ) : '';
		$path = '' === $path ? '' : untrailingslashit( wp_normalize_path( $path ) );
		if ( '' !== $path && ( ! path_is_absolute( $path ) || false !== strpos( $path, '..' ) ) ) {
			self::notice( 'error', __( 'Enter the full path of a folder of the hosting account, starting with a slash.', 'lucas-fonseque-analyseur-de-logs' ) );
			self::back( true );
		}
		if ( '' === $path ) {
			delete_option( 'lfalogs_loghome' );
		} else {
			update_option( 'lfalogs_loghome', $path, false );
		}
		delete_option( 'lfalogs_state' );
		self::notice( 'success', '' === $path ? __( 'The folder is found on its own again.', 'lucas-fonseque-analyseur-de-logs' ) : __( 'Folder saved.', 'lucas-fonseque-analyseur-de-logs' ) );
		self::back( true );
	}
}
