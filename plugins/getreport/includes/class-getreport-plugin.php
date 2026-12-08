<?php
/**
 * Settings and bootstrap.
 *
 * @package GetReport
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings and bootstrap.
 */
class GetReport_Plugin {

	const SETTINGS = 'getreport_settings';

	/** Whether the admin clicked Connect (no call to getReport happens before). */
	public static function connected() {
		return (bool) get_option( 'getreport_connected', false );
	}

	/** The getReport verification token for this site (ADR 0055), or ''. */
	public static function verify_token() {
		$t = (string) get_option( 'getreport_verify_token', '' );
		return preg_match( '/^[A-Za-z0-9_-]{22}$/', $t ) ? $t : '';
	}

	/** Answers /.well-known/getreport.txt with the token, so getReport can confirm this is your site. */
	public static function serve_verify_file() {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) strtok( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ), '?' ) : '';
		$base = rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		if ( $base . '/.well-known/getreport.txt' !== $uri ) {
			return;
		}
		status_header( 200 );
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'Cache-Control: no-store' );
		header( 'X-Robots-Tag: noindex' );
		echo esc_html( self::verify_token() );
		exit;
	}

	/** The same token as a meta tag on the home page (the file can be hidden by a server rule). */
	public static function print_verify_meta() {
		if ( is_front_page() ) {
			echo '<meta name="getreport-verify" content="' . esc_attr( self::verify_token() ) . "\">\n";
		}
	}

	/**
	 * Connect, step 2 (ADR 0055): publishes getReport's token and asks for this site's key. On
	 * success the key is saved: Check now, re-tests and the weekly email work from WordPress.
	 *
	 * @return true|WP_Error
	 */
	public static function fetch_site_key() {
		$token = GetReport_Api::verify_token();
		if ( is_wp_error( $token ) ) {
			return $token;
		}
		update_option( 'getreport_verify_token', $token, true );
		$key = GetReport_Api::plugin_key();
		if ( is_wp_error( $key ) ) {
			return $key;
		}
		update_option( 'getreport_api_key', $key['key'], false );
		return true;
	}

	/** The saved API key, or ''. */
	public static function api_key() {
		return (string) get_option( 'getreport_api_key', '' );
	}

	/**
	 * Defaults. Everything that sends data anywhere is off; everything local is on.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults() {
		return array(
			'capture_bots'        => true,
			'trusted_proxies'     => '',
			'ip_refresh'          => false,
			'beacon'              => false,
			'post_types'          => array( 'post', 'page', 'product' ),
			'stale_months'        => 18,
			'retention_days'      => 90,
			'delete_on_uninstall' => false,
			'welcome_dismissed'   => false,
			'date_types'          => array( 'post' ),
			'author_types'        => array( 'post' ),
			'facts'               => array(
				'name'    => '',
				'founded' => '',
				'address' => '',
				'phone'   => '',
				'email'   => '',
				'same_as' => '',
			),
		);
	}

	/**
	 * One setting, or all of them.
	 *
	 * @param string|null $key Setting.
	 * @return mixed
	 */
	public static function setting( $key = null ) {
		$saved = get_option( self::SETTINGS, array() );
		$all   = array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
		return null === $key ? $all : ( $all[ $key ] ?? null );
	}

	/**
	 * Saves some settings, keeping the others.
	 *
	 * @param array<string, mixed> $values Values.
	 */
	public static function save_settings( $values ) {
		$all = array_merge( self::setting(), $values );
		update_option( self::SETTINGS, array_intersect_key( $all, self::defaults() ), false );
	}

	/**
	 * Post types the audit and the editor panel cover (the saved ones that exist here).
	 *
	 * @return string[]
	 */
	public static function post_types() {
		return array_values( array_filter( (array) self::setting( 'post_types' ), 'post_type_exists' ) );
	}

	/** Activation: tables and the daily maintenance event. */
	public static function activate() {
		GetReport_Db::install();
		GetReport_Cron::schedule_daily();
	}

	/** Hooks everything. */
	public static function boot() {
		GetReport_Db::maybe_upgrade();
		if ( self::connected() && self::verify_token() ) {
			add_action( 'init', array( __CLASS__, 'serve_verify_file' ), 1 );
			add_action( 'wp_head', array( __CLASS__, 'print_verify_meta' ), 1 );
		}
		GetReport_Fixes::register_runtime();
		GetReport_Bots::register();
		GetReport_Referrals::register();
		GetReport_Audit::register();
		GetReport_Editor::register();
		if ( is_admin() ) {
			GetReport_Admin::register();
		}
		GetReport_Cron::register();
	}
}
