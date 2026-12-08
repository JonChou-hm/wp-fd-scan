<?php
/**
 * Connect to LLMs Ledger: links this site to an LLMs Ledger account to show its AI readiness score.
 *
 * Nothing is sent to llmsledger.com until an administrator clicks "Connect to LLMs Ledger".
 *
 * @package LLMsLedger
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The connection: the approve round trip, the verification file, the site token and the cached status.
 *
 * How connecting works:
 * 1. "Connect" sends the administrator to llmsledger.com/connect/wordpress with this site's domain, a return address
 *    in this wp-admin and a random state.
 * 2. After they approve, llmsledger.com sends them back here with a one-time code and a verification code. This
 *    plugin serves the verification code at /.well-known/llmsledger-verification.txt (and as a meta tag on the
 *    home page), so LLMs Ledger can see the site really runs this plugin.
 * 3. The plugin swaps the one-time code for a token that only works for this site.
 */
class LLMs_Ledger_Connect {

	const OPTION = 'llms_ledger_connection';

	/**
	 * Transient prefix for the state of a connect round trip (per user).
	 */
	const STATE = 'llms_ledger_connect_state_';

	/**
	 * Cron hook that refreshes the cached status in the background.
	 */
	const REFRESH_HOOK = 'llms_ledger_refresh_status';

	/**
	 * How long the cached status is used before asking llmsledger.com again.
	 */
	const STATUS_TTL = 12 * HOUR_IN_SECONDS;

	/**
	 * Path of the verification file, at the domain's root.
	 */
	const VERIFY_PATH = '/.well-known/llmsledger-verification.txt';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'parse_request', array( __CLASS__, 'maybe_serve_verification' ), 0 );
		add_action( 'wp_head', array( __CLASS__, 'verification_meta' ), 1 );
		add_action( self::REFRESH_HOOK, array( __CLASS__, 'refresh' ) );
		if ( is_admin() ) {
			add_action( 'admin_post_llms_ledger_connect', array( __CLASS__, 'handle_connect' ) );
			add_action( 'admin_post_llms_ledger_connected', array( __CLASS__, 'handle_connected' ) );
			add_action( 'admin_post_llms_ledger_connect_retry', array( __CLASS__, 'handle_retry' ) );
			add_action( 'admin_post_llms_ledger_connect_cancel', array( __CLASS__, 'handle_cancel' ) );
			add_action( 'admin_post_llms_ledger_recheck', array( __CLASS__, 'handle_recheck' ) );
			add_action( 'admin_post_llms_ledger_disconnect', array( __CLASS__, 'handle_disconnect' ) );
			add_filter( 'allowed_redirect_hosts', array( __CLASS__, 'allowed_hosts' ) );
		}
	}

	/**
	 * The LLMs Ledger address. Developers can point it at a test server.
	 *
	 * @return string
	 */
	public static function service_url() {
		return untrailingslashit( (string) apply_filters( 'llms_ledger_service_url', 'https://llmsledger.com' ) );
	}

	/**
	 * Lets wp_safe_redirect() send the administrator to the LLMs Ledger approve page.
	 *
	 * @param string[] $hosts Allowed hosts.
	 * @return string[]
	 */
	public static function allowed_hosts( $hosts ) {
		$host = wp_parse_url( self::service_url(), PHP_URL_HOST );
		if ( $host ) {
			$hosts[] = $host;
		}
		return $hosts;
	}

	/**
	 * The stored connection merged over empty defaults.
	 *
	 * @return array
	 */
	public static function get() {
		$saved = get_option( self::OPTION, array() );
		return wp_parse_args(
			is_array( $saved ) ? $saved : array(),
			array(
				'token'        => '',
				'connected_at' => 0,
				'verify'       => '',
				'code'         => '',
				'code_at'      => 0,
				'status'       => array(),
				'fetched_at'   => 0,
				'error'        => '',
				'notice'       => '',
			)
		);
	}

	/**
	 * Saves the connection (never autoloaded: it's only needed on this plugin's screens).
	 *
	 * @param array $c Connection.
	 */
	private static function save( array $c ) {
		update_option( self::OPTION, $c, false );
	}

	/**
	 * True when this site has a token.
	 *
	 * @return bool
	 */
	public static function is_connected() {
		$c = self::get();
		return '' !== $c['token'];
	}

	/**
	 * True while a connect round trip is waiting for "Try again" (the one-time code lasts 15 minutes).
	 *
	 * @return bool
	 */
	public static function is_pending() {
		$c = self::get();
		return '' === $c['token'] && '' !== $c['code'] && time() - (int) $c['code_at'] < 15 * MINUTE_IN_SECONDS;
	}

	/**
	 * This site's domain as LLMs Ledger knows it.
	 *
	 * @return string
	 */
	public static function domain() {
		return (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );
	}

	/**
	 * Shows a message once on the next screen.
	 *
	 * @param string $error  Error text.
	 * @param string $notice Success text.
	 */
	private static function flash( $error, $notice = '' ) {
		$c           = self::get();
		$c['error']  = (string) $error;
		$c['notice'] = (string) $notice;
		self::save( $c );
	}

	/**
	 * Reads and clears the one-time messages.
	 *
	 * @return array{error:string,notice:string}
	 */
	public static function take_messages() {
		$c   = self::get();
		$out = array(
			'error'  => (string) $c['error'],
			'notice' => (string) $c['notice'],
		);
		if ( '' !== $out['error'] || '' !== $out['notice'] ) {
			$c['error']  = '';
			$c['notice'] = '';
			self::save( $c );
		}
		return $out;
	}

	/**
	 * The last status from llmsledger.com, asking again when it's older than STATUS_TTL.
	 *
	 * @param bool $allow_fetch Ask llmsledger.com now if the copy is old. When false, a background refresh is
	 *                          scheduled instead, so a screen like the WordPress dashboard never waits.
	 * @return array Empty when not connected.
	 */
	public static function status( $allow_fetch = true ) {
		$c = self::get();
		if ( '' === $c['token'] ) {
			return array();
		}
		if ( time() - (int) $c['fetched_at'] > self::STATUS_TTL ) {
			if ( $allow_fetch ) {
				self::refresh();
				$c = self::get();
			} elseif ( ! wp_next_scheduled( self::REFRESH_HOOK ) ) {
				wp_schedule_single_event( time() + 30, self::REFRESH_HOOK );
			}
		}
		return is_array( $c['status'] ) ? $c['status'] : array();
	}

	/**
	 * Asks llmsledger.com for this site's status (cached report only; it never starts a scan).
	 */
	public static function refresh() {
		$c = self::get();
		if ( '' === $c['token'] ) {
			return;
		}
		$response = self::request( 'GET', '/api/v1/plugin/site', null, 8 );
		$c        = self::get();
		if ( 401 === $response['code'] ) {
			self::forget( __( 'This site was disconnected from LLMs Ledger (it may have been connected again from another install, or moved to another account). Connect it again to see your score.', 'llms-ledger' ) );
			return;
		}
		// On a failure keep the old copy, and try again in an hour rather than on every screen load.
		$c['fetched_at'] = 200 === $response['code'] ? time() : time() - self::STATUS_TTL + HOUR_IN_SECONDS;
		if ( 200 === $response['code'] && is_array( $response['body'] ) ) {
			$c['status'] = self::clean_status( $response['body'] );
		}
		self::save( $c );
	}

	/**
	 * Calls the LLMs Ledger API.
	 *
	 * @param string     $method  HTTP method.
	 * @param string     $path    Path under the service URL.
	 * @param array|null $body    JSON body.
	 * @param int        $timeout Seconds.
	 * @param bool       $auth    Send the site token.
	 * @return array{code:int,body:mixed,error:string}
	 */
	private static function request( $method, $path, $body = null, $timeout = 10, $auth = true ) {
		$headers = array(
			'Accept'     => 'application/json',
			'User-Agent' => 'LLMs-Ledger-WordPress/' . LLMS_LEDGER_VERSION . '; ' . home_url( '/' ),
		);
		$c       = self::get();
		if ( $auth && '' !== $c['token'] ) {
			$headers['Authorization'] = 'Bearer ' . $c['token'];
		}
		$args = array(
			'method'  => $method,
			'timeout' => $timeout,
			'headers' => $headers,
		);
		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $body );
		}
		$response = wp_remote_request( self::service_url() . $path, $args );
		if ( is_wp_error( $response ) ) {
			return array(
				'code'  => 0,
				'body'  => null,
				'error' => $response->get_error_message(),
			);
		}
		$code    = (int) wp_remote_retrieve_response_code( $response );
		$decoded = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		return array(
			'code'  => $code,
			'body'  => $decoded,
			'error' => is_array( $decoded ) && isset( $decoded['error'] ) ? (string) $decoded['error'] : '',
		);
	}

	/**
	 * Keeps only what the screens use from the status, with safe types.
	 *
	 * @param array $s Status from the API.
	 * @return array
	 */
	private static function clean_status( array $s ) {
		$r     = isset( $s['readiness'] ) && is_array( $s['readiness'] ) ? $s['readiness'] : null;
		$trial = isset( $s['trial'] ) && is_array( $s['trial'] ) ? $s['trial'] : null;
		$out   = array(
			'domain'        => isset( $s['domain'] ) ? sanitize_text_field( $s['domain'] ) : '',
			'verified'      => ! empty( $s['verified'] ),
			'plan'          => isset( $s['plan'] ) ? sanitize_text_field( $s['plan'] ) : 'Free',
			'paid'          => ! empty( $s['paid'] ),
			'trial_days'    => $trial && isset( $trial['daysLeft'] ) ? (int) $trial['daysLeft'] : null,
			'listed'        => ! empty( $s['listed'] ),
			'listing_url'   => isset( $s['listingUrl'] ) ? esc_url_raw( $s['listingUrl'] ) : '',
			'dashboard_url' => isset( $s['dashboardUrl'] ) ? esc_url_raw( $s['dashboardUrl'] ) : '',
			'plans_url'     => isset( $s['plansUrl'] ) ? esc_url_raw( $s['plansUrl'] ) : '',
			'llms_score'    => isset( $s['llmsTxtScore'] ) ? (int) $s['llmsTxtScore'] : null,
			'rechecks'      => isset( $s['rescansPerHour'] ) ? (int) $s['rescansPerHour'] : 6,
			'readiness'     => null,
		);
		if ( $r ) {
			$checks = array();
			foreach ( isset( $r['checks'] ) && is_array( $r['checks'] ) ? $r['checks'] : array() as $check ) {
				if ( ! is_array( $check ) || empty( $check['code'] ) ) {
					continue;
				}
				$checks[ sanitize_key( $check['code'] ) ] = array(
					'title'   => isset( $check['title'] ) ? sanitize_text_field( $check['title'] ) : '',
					'points'  => isset( $check['points'] ) ? (int) $check['points'] : 0,
					'max'     => isset( $check['maxPoints'] ) ? (int) $check['maxPoints'] : 0,
					'status'  => isset( $check['status'] ) ? sanitize_key( $check['status'] ) : 'info',
					'message' => isset( $check['message'] ) ? sanitize_text_field( $check['message'] ) : '',
					'fix'     => isset( $check['fix'] ) ? sanitize_text_field( $check['fix'] ) : '',
				);
			}
			$categories = array();
			foreach ( isset( $r['categories'] ) && is_array( $r['categories'] ) ? $r['categories'] : array() as $cat ) {
				if ( is_array( $cat ) && isset( $cat['name'] ) ) {
					$categories[] = array(
						'name'    => sanitize_text_field( $cat['name'] ),
						'points'  => isset( $cat['points'] ) ? (int) $cat['points'] : 0,
						'max'     => isset( $cat['maxPoints'] ) ? (int) $cat['maxPoints'] : 0,
						'percent' => isset( $cat['percent'] ) ? max( 0, min( 100, (int) $cat['percent'] ) ) : 0,
					);
				}
			}
			$out['readiness'] = array(
				'score'      => isset( $r['score'] ) && null !== $r['score'] ? (int) $r['score'] : null,
				'band'       => isset( $r['band'] ) ? sanitize_text_field( $r['band'] ) : '',
				'checked_at' => isset( $r['checkedAt'] ) ? (int) strtotime( (string) $r['checkedAt'] ) : 0,
				'report_url' => isset( $r['reportUrl'] ) ? esc_url_raw( $r['reportUrl'] ) : '',
				'to_fix'     => array_values( array_map( 'sanitize_key', isset( $r['toFix'] ) && is_array( $r['toFix'] ) ? $r['toFix'] : array() ) ),
				'checks'     => $checks,
				'categories' => $categories,
			);
		}
		return $out;
	}

	/**
	 * Clears the token (keeps nothing but an optional message).
	 *
	 * @param string $error Message to show.
	 */
	private static function forget( $error = '' ) {
		delete_option( self::OPTION );
		wp_clear_scheduled_hook( self::REFRESH_HOOK );
		if ( '' !== $error ) {
			self::flash( $error );
		}
	}

	/**
	 * Only administrators who can manage options change the connection.
	 */
	private static function require_admin() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to change these settings.', 'llms-ledger' ) );
		}
	}

	/**
	 * Step 1: send the administrator to LLMs Ledger to approve.
	 */
	public static function handle_connect() {
		self::require_admin();
		check_admin_referer( 'llms_ledger_connect' );
		$state = wp_generate_password( 32, false, false );
		set_transient( self::STATE . get_current_user_id(), $state, 30 * MINUTE_IN_SECONDS );
		$url = add_query_arg(
			array(
				'domain' => rawurlencode( self::domain() ),
				'return' => rawurlencode( admin_url( 'admin-post.php?action=llms_ledger_connected' ) ),
				'state'  => rawurlencode( $state ),
				'v'      => rawurlencode( LLMS_LEDGER_VERSION ),
			),
			self::service_url() . '/connect/wordpress'
		);
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Step 2: back from LLMs Ledger with a one-time code. The state stands in for a nonce (this request comes from
	 * llmsledger.com), and only matches for the administrator who clicked Connect.
	 */
	public static function handle_connected() {
		self::require_admin();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- checked against the stored state below.
		$state  = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';
		$code   = isset( $_GET['llmsl_code'] ) ? preg_replace( '/[^A-Za-z0-9]/', '', sanitize_text_field( wp_unslash( $_GET['llmsl_code'] ) ) ) : '';
		$verify = isset( $_GET['llmsl_verify'] ) ? preg_replace( '/[^a-f0-9]/', '', sanitize_text_field( wp_unslash( $_GET['llmsl_verify'] ) ) ) : '';
		// phpcs:enable
		$expected = get_transient( self::STATE . get_current_user_id() );
		delete_transient( self::STATE . get_current_user_id() );
		if ( ! is_string( $expected ) || '' === $state || ! hash_equals( $expected, $state ) || '' === $code ) {
			self::flash( __( 'That connect link didn\'t match this site, or it was more than 30 minutes old. Click Connect to try again.', 'llms-ledger' ) );
			self::back();
		}

		$c            = self::get();
		$c['code']    = $code;
		$c['code_at'] = time();
		$c['verify']  = $verify;
		self::save( $c );
		self::exchange();
		self::back();
	}

	/**
	 * "Try again" after the verification code wasn't seen yet (usually a page cache).
	 */
	public static function handle_retry() {
		self::require_admin();
		check_admin_referer( 'llms_ledger_connect_retry' );
		if ( self::is_pending() ) {
			self::exchange();
		} else {
			self::flash( __( 'That connect link has expired. Click Connect to start again.', 'llms-ledger' ) );
		}
		self::back();
	}

	/**
	 * Abandons a connect that's waiting for "Try again".
	 */
	public static function handle_cancel() {
		self::require_admin();
		check_admin_referer( 'llms_ledger_connect_cancel' );
		if ( ! self::is_connected() ) {
			delete_option( self::OPTION );
		}
		self::back();
	}

	/**
	 * Step 3: swap the code for this site's token. LLMs Ledger reads the verification file first, so this can take
	 * up to a minute the first time (it also checks the site's llms.txt and readiness).
	 */
	private static function exchange() {
		$c        = self::get();
		$response = self::request(
			'POST',
			'/api/v1/plugin/connect',
			array(
				'code'    => $c['code'],
				'domain'  => self::domain(),
				'version' => LLMS_LEDGER_VERSION,
			),
			60,
			false
		);
		$c = self::get();
		if ( 200 === $response['code'] && is_array( $response['body'] ) && ! empty( $response['body']['token'] ) ) {
			$c['token']        = sanitize_text_field( $response['body']['token'] );
			$c['connected_at'] = time();
			$c['code']         = '';
			$c['verify']       = '';
			$c['status']       = isset( $response['body']['site'] ) && is_array( $response['body']['site'] ) ? self::clean_status( $response['body']['site'] ) : array();
			$c['fetched_at']   = time();
			$c['error']        = '';
			$c['notice']       = isset( $response['body']['message'] ) ? sanitize_text_field( $response['body']['message'] ) : __( 'Connected.', 'llms-ledger' );
			self::save( $c );
			return;
		}
		if ( 409 !== $response['code'] ) {
			// The code can't be used again (expired, already used, or the request failed): start over.
			$c['code']   = '';
			$c['verify'] = '';
		}
		$c['error'] = '' !== $response['error']
			? $response['error']
			: ( 0 === $response['code']
				/* translators: %s: error from WordPress's HTTP request. */
				? sprintf( __( 'Your site couldn\'t reach llmsledger.com (%s). Some hosts block outgoing requests; ask yours to allow llmsledger.com.', 'llms-ledger' ), '' !== $response['error'] ? $response['error'] : __( 'no answer', 'llms-ledger' ) )
				: __( 'LLMs Ledger couldn\'t connect this site just now. Please try again in a few minutes.', 'llms-ledger' ) );
		self::save( $c );
	}

	/**
	 * "Re-check now": a fresh AI readiness scan (limited to a few an hour by LLMs Ledger).
	 */
	public static function handle_recheck() {
		self::require_admin();
		check_admin_referer( 'llms_ledger_recheck' );
		$response = self::request( 'POST', '/api/v1/plugin/rescan', null, 45 );
		if ( 401 === $response['code'] ) {
			self::forget( __( 'This site isn\'t connected any more. Connect it again to see your score.', 'llms-ledger' ) );
		} elseif ( 200 === $response['code'] && is_array( $response['body'] ) ) {
			$c               = self::get();
			$c['status']     = self::clean_status( $response['body'] );
			$c['fetched_at'] = time();
			self::save( $c );
			self::flash( '', __( 'Checked again just now.', 'llms-ledger' ) );
		} else {
			self::flash( '' !== $response['error'] ? $response['error'] : __( 'The check didn\'t finish. Please try again in a few minutes.', 'llms-ledger' ) );
		}
		self::back();
	}

	/**
	 * Disconnects: tells LLMs Ledger to forget the token, then removes it here. The site stays in the account.
	 */
	public static function handle_disconnect() {
		self::require_admin();
		check_admin_referer( 'llms_ledger_disconnect' );
		if ( self::is_connected() ) {
			self::request( 'DELETE', '/api/v1/plugin/connection', null, 5 );
		}
		self::forget();
		self::flash( '', __( 'Disconnected. This site no longer talks to llmsledger.com.', 'llms-ledger' ) );
		self::back();
	}

	/**
	 * Back to the Overview screen.
	 */
	private static function back() {
		wp_safe_redirect( admin_url( 'admin.php?page=' . LLMs_Ledger_Admin::PAGE ) );
		exit;
	}

	/**
	 * Serves the verification code while a connect is waiting, at the domain's root.
	 */
	public static function maybe_serve_verification() {
		if ( empty( $_SERVER['REQUEST_URI'] ) ) {
			return;
		}
		$path = wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH );
		if ( self::VERIFY_PATH !== $path ) {
			return;
		}
		$c = self::get();
		if ( '' === $c['verify'] ) {
			return;
		}
		status_header( 200 );
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'Cache-Control: no-store' );
		header( 'X-Content-Type-Options: nosniff' );
		echo esc_html( $c['verify'] );
		exit;
	}

	/**
	 * The same code as a meta tag on the home page, for hosts that don't pass /.well-known/ to WordPress.
	 */
	public static function verification_meta() {
		if ( ! is_front_page() ) {
			return;
		}
		$c = self::get();
		if ( '' !== $c['verify'] ) {
			printf( '<meta name="llmsledger-verification" content="%s">' . "\n", esc_attr( $c['verify'] ) );
		}
	}
}
