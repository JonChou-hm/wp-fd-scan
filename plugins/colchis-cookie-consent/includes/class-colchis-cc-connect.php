<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The "Connect" button: links this WordPress site to a Colchis account with nothing to copy, paste or upload.
 *
 * How it works (the service side is explained in backend/connect.py of the Colchis project):
 *
 *  1. The owner presses Connect. This plugin makes up a secret (the verifier) that never leaves this site, and tells
 *     the service "this site wants to connect", sending only the site's address and a hash of that secret.
 *     The service answers with a request id (a secret for the owner's browser), a public label (cid) and a random
 *     value (nonce) that only this plugin is told. The owner's browser is sent to the Colchis dashboard.
 *  2. In the dashboard the owner signs in (or creates a free account) and presses Connect. Only then the service asks
 *     THIS SITE for proof: GET <site address>/?colchis_connect=<cid>. answer_challenge() below replies with the nonce,
 *     and only while this very request is waiting. That proves that the person who approved controls a site whose own
 *     plugin started the request, in the same way a certificate authority checks a site with an HTTP challenge.
 *     Approving does not link anything. It only records WHICH ACCOUNT approved.
 *  3. This plugin asks the service whether the request has been approved (it sends the verifier) and is told "approved"
 *     together with the account's address with part of it hidden (never the code). The settings page shows that
 *     account to the site's administrator, who is logged in here. The administrator types the six-digit code that the
 *     dashboard showed to the approving browser and presses "Link this site", or presses "Cancel". Only a yes reaches
 *     the service (confirm: the verifier and the code); only then does the service link the site to that account, and
 *     only then is the site switched to the connected mode (Colchis_CC_Settings::set_connection()).
 *
 * Why step 3 asks a person to type a code: the request id that takes the owner's browser to the dashboard is a bearer
 * secret. If it leaked, a stranger could approve the request with his own account (this site would answer the proof,
 * because the request is its own). The stranger still cannot take the site: his browser was shown a code, but the real
 * administrator never saw it (he was shut out of the approval, or never approved), so he has nothing to type that the
 * service would accept. The hidden address on the page is only context: a stranger could make an account that looks
 * the same. The request id (browser), the approval (dashboard) and the verifier (this site) are each useless alone.
 *
 * Nothing in this class talks to the service until the owner presses the button, and nothing here can be triggered
 * by a visitor: the only public entry point is answer_challenge(), which answers nothing without the secret label.
 */
class Colchis_CC_Connect {

	/** Slug of the settings page; the dashboard sends the owner back to it. */
	const PAGE = 'colchis-cookie-consent';

	/** The request in progress (secrets included). Not autoloaded, not part of the Settings API. */
	const PENDING = 'colchis_cc_connect';

	const CRON_POLL     = 'colchis_cc_connect_poll';
	const ACTION_START   = 'colchis_cc_connect_start';
	const ACTION_RESUME  = 'colchis_cc_connect_resume';
	const ACTION_CANCEL  = 'colchis_cc_connect_cancel';
	const ACTION_CONFIRM = 'colchis_cc_connect_confirm';
	const ACTION_DECLINE = 'colchis_cc_connect_decline';
	const ACTION_MANUAL  = 'colchis_cc_connect_manual';
	const ACTION_OFF     = 'colchis_cc_disconnect';
	const ACTION_HINT    = 'colchis_cc_hint_dismiss';
	const AJAX_STATUS    = 'colchis_cc_connect_status';

	/** Query argument: =<cid> is the service checking this site; =done is the dashboard sending the owner back. */
	const QUERY = 'colchis_connect';

	/** A message for the owner's next page view: transient name prefix, then the user id. */
	const FLASH = 'colchis_cc_flash_';

	/** The most the service lets a request live (15 minutes to approve, then an hour to collect). Dropped after this. */
	const MAX_AGE = 4500;

	/** Prefix of the first line of the proof the service reads. */
	const PROOF_PREFIX = 'colchis-connect:';

	public function __construct() {
		add_action( 'init', array( __CLASS__, 'answer_challenge' ), 0 );
		add_action( self::CRON_POLL, array( __CLASS__, 'poll' ) );
		if ( is_admin() ) {
			add_action( 'admin_post_' . self::ACTION_START, array( __CLASS__, 'handle_start' ) );
			add_action( 'admin_post_' . self::ACTION_RESUME, array( __CLASS__, 'handle_resume' ) );
			add_action( 'admin_post_' . self::ACTION_CANCEL, array( __CLASS__, 'handle_cancel' ) );
			add_action( 'admin_post_' . self::ACTION_CONFIRM, array( __CLASS__, 'handle_confirm' ) );
			add_action( 'admin_post_' . self::ACTION_DECLINE, array( __CLASS__, 'handle_decline' ) );
			add_action( 'admin_post_' . self::ACTION_MANUAL, array( __CLASS__, 'handle_manual' ) );
			add_action( 'admin_post_' . self::ACTION_OFF, array( __CLASS__, 'handle_disconnect' ) );
			add_action( 'admin_post_' . self::ACTION_HINT, array( __CLASS__, 'handle_hint' ) );
			add_action( 'wp_ajax_' . self::AJAX_STATUS, array( __CLASS__, 'ajax_status' ) );
		}
	}

	// ------------------------------------------------------------------------------------------ addresses

	/** The settings page. */
	public static function page_url( $args = array() ) {
		return add_query_arg( $args, admin_url( 'admin.php?page=' . self::PAGE ) );
	}

	/** Where the owner approves the request. Built here from the fixed dashboard address, never taken from an answer. */
	public static function approve_url( $request_id ) {
		return trailingslashit( COLCHIS_CC_APP_URL ) . '#/connect/' . $request_id;
	}

	/**
	 * Where the administrator lands after "Link this site": the dashboard, which opens the new site with a welcome note.
	 * Built from the fixed dashboard address and a number, never from an answer.
	 */
	public static function welcome_url( $domain_id, $scan = false ) {
		$args = array( 'connected' => max( 0, (int) $domain_id ) );
		if ( $scan ) {
			$args['scan'] = 1;
		}
		return add_query_arg( $args, COLCHIS_CC_APP_URL );
	}

	private static function endpoint( $path ) {
		return trailingslashit( COLCHIS_CC_API_URL ) . 'v1/connect/' . $path;
	}

	// ------------------------------------------------------------------------------------------ small helpers

	private static function b64url( $binary ) {
		return rtrim( strtr( base64_encode( $binary ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- the URL-safe form of a hash, as the service expects it; nothing is hidden.
	}

	/** 32 random bytes as 43 URL-safe characters. */
	private static function random_token() {
		try {
			return self::b64url( random_bytes( 32 ) );
		} catch ( Exception $e ) { // the server has no source of randomness at all: fall back to WordPress's own generator
			return substr( wp_generate_password( 64, false ), 0, 43 );
		}
	}

	/** True when the stored request is complete and still inside the time the service gives it to be approved. */
	private static function is_live( $p ) {
		return is_array( $p )
			&& ! empty( $p['cid'] ) && is_string( $p['cid'] )
			&& ! empty( $p['nonce'] ) && is_string( $p['nonce'] )
			&& isset( $p['expires'] ) && (int) $p['expires'] > time();
	}

	/** True once the service has told this site which account approved the request: the administrator has to decide now. */
	public static function is_approved( $p ) {
		return is_array( $p ) && ! empty( $p['approved_account'] ) && is_string( $p['approved_account'] );
	}

	/** The request in progress, or null. Returned for the owner's page only; it contains the secrets. */
	public static function pending() {
		$p = get_option( self::PENDING, array() );
		if ( ! is_array( $p ) || empty( $p['request_id'] ) || empty( $p['verifier'] ) || empty( $p['started'] ) ) {
			return null;
		}
		if ( time() > (int) $p['started'] + self::MAX_AGE ) {
			self::forget();
			return null;
		}
		return $p;
	}

	private static function forget() {
		delete_option( self::PENDING );
		wp_clear_scheduled_hook( self::CRON_POLL );
	}

	// ------------------------------------------------------------------------------------------ messages

	/** Every message the owner can be shown after pressing a button. Text only; the page escapes it. */
	public static function message( $code ) {
		$messages = array(
			'connected'      => __( 'Connected. Your site is linked to your Colchis account.', 'colchis-cookie-consent' ),
			'approved'       => __( 'Approved in the Colchis dashboard. Type the code it showed you and press “Link this site”.', 'colchis-cookie-consent' ),
			'refused'        => __( 'Nothing was linked and the request was deleted. To connect this site, press Connect and sign in with your own account.', 'colchis-cookie-consent' ),
			'bad_code'       => __( 'Type the 6-digit code that the Colchis dashboard showed you.', 'colchis-cookie-consent' ),
			'wrong_code'     => __( 'That is not the code the Colchis dashboard showed. Check it and try again. If you did not approve this connection yourself, press Cancel.', 'colchis-cookie-consent' ),
			'too_many_codes' => __( 'Too many wrong codes, so the request was deleted and nothing was linked. Press Connect to start again.', 'colchis-cookie-consent' ),
			'conflict'       => __( 'Colchis could not link the site to that account any more: the site may already belong to another account, or the approval was withdrawn. Press Connect to start again.', 'colchis-cookie-consent' ),
			'disconnected'   => __( 'Disconnected. The banner works on its own again and this plugin no longer contacts Colchis. The site stays in your Colchis dashboard until you remove it there.', 'colchis-cookie-consent' ),
			'cancelled'      => __( 'The connection was cancelled.', 'colchis-cookie-consent' ),
			'manual'         => __( 'Connected. Make sure this site is added in your Colchis dashboard, otherwise consents are not logged.', 'colchis-cookie-consent' ),
			'waiting'        => __( 'Colchis has not received your approval yet. Finish in the dashboard tab, then come back.', 'colchis-cookie-consent' ),
			'expired'        => __( 'That connection request has run out. Press Connect to start again.', 'colchis-cookie-consent' ),
			'already'        => __( 'This site is already connected.', 'colchis-cookie-consent' ),
			'https_required' => __( 'The automatic connection needs your site to open over https://. If your site cannot, add it in the Colchis dashboard by hand and use “I already added this site” under Help.', 'colchis-cookie-consent' ),
			'bad_url'        => __( 'This site’s address cannot be used for the automatic connection.', 'colchis-cookie-consent' ),
			'bad_domain'     => __( 'This site’s address is not a public website address, so it cannot be connected.', 'colchis-cookie-consent' ),
			'port'           => __( 'The automatic connection needs your site on the standard web port. Add it in the Colchis dashboard by hand and use “I already added this site” under Help.', 'colchis-cookie-consent' ),
			'subfolder'      => __( 'The automatic connection works for a WordPress that is the main address of a site (for example https://example.com). Add this site in the Colchis dashboard by hand and use “I already added this site” under Help.', 'colchis-cookie-consent' ),
			'unreachable'    => __( 'Could not reach the Colchis service from your server. Check that your server may make outgoing connections, then try again.', 'colchis-cookie-consent' ),
			'busy'           => __( 'Too many attempts. Please wait a few minutes and try again.', 'colchis-cookie-consent' ),
			'failed'         => __( 'The Colchis service gave an unexpected answer. Please try again later.', 'colchis-cookie-consent' ),
			'mismatch'       => __( 'The Colchis service connected a different site address than this one, so nothing was changed. Please try again.', 'colchis-cookie-consent' ),
		);
		return isset( $messages[ $code ] ) ? $messages[ $code ] : $messages['failed'];
	}

	/** Messages that are good news. Everything else is shown as a problem. */
	public static function is_good( $code ) {
		return in_array( $code, array( 'connected', 'approved', 'refused', 'disconnected', 'cancelled', 'manual', 'already' ), true );
	}

	private static function flash( $code ) {
		set_transient( self::FLASH . get_current_user_id(), (string) $code, 2 * MINUTE_IN_SECONDS );
	}

	/** The message left for this owner by the last button they pressed, once. */
	public static function take_flash() {
		$key  = self::FLASH . get_current_user_id();
		$code = get_transient( $key );
		if ( false === $code ) {
			return '';
		}
		delete_transient( $key );
		return is_string( $code ) ? $code : '';
	}

	// ------------------------------------------------------------------------------------------ the proof (public)

	/**
	 * The text of the proof for this label, or null when the label is not the one of the request that is waiting.
	 * Pure apart from noting that the service looked: it sends nothing, so it can be tested.
	 */
	public static function proof_for( $cid ) {
		if ( ! is_string( $cid ) || ! preg_match( '/^[a-f0-9]{32}$/', $cid ) ) {
			return null;
		}
		$p = get_option( self::PENDING, array() );
		// Once an account has approved, the proof is not needed again: nobody can fetch the nonce any more.
		if ( ! self::is_live( $p ) || self::is_approved( $p ) || ! hash_equals( (string) $p['cid'], $cid ) ) {
			return null;
		}
		$p['checked_at'] = time(); // lets the owner's page say "Colchis has looked at your site".
		update_option( self::PENDING, $p, false );
		return self::PROOF_PREFIX . $p['nonce'] . "\n";
	}

	/**
	 * The service asks this site "are you the one that started request <cid>?" by opening /?colchis_connect=<cid>.
	 * The answer is the nonce, a value only this plugin was given, and only while the request is waiting. Any other
	 * address, any other label, or no waiting request gets the ordinary page, and costs nothing: this runs on every
	 * page view, so it looks at the query string first and does nothing more when the argument is not there.
	 */
	public static function answer_challenge() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the Colchis service calls this address; it is not a form and carries no nonce. It is answered only for the secret label of a request this site started.
		if ( ! isset( $_GET[ self::QUERY ] ) || ! is_string( $_GET[ self::QUERY ] ) ) {
			return;
		}
		$cid = wp_unslash( $_GET[ self::QUERY ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- compared against an exact pattern in proof_for().
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'GET' !== $_SERVER['REQUEST_METHOD'] ) {
			return;
		}
		$proof = self::proof_for( $cid );
		if ( null === $proof ) {
			return;
		}

		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}
		nocache_headers();
		status_header( 200 );
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'X-Content-Type-Options: nosniff' );
		echo esc_html( $proof );
		exit;
	}

	// ------------------------------------------------------------------------------------------ talking to the service

	/**
	 * POST to the service with the plugin's usual care: JSON in, JSON out, no redirects followed, a short timeout.
	 * @return array|WP_Error array( status code, decoded body )
	 */
	private static function post( $path, array $body, $timeout = 15 ) {
		$response = wp_remote_post(
			self::endpoint( $path ),
			array(
				'timeout'     => $timeout,
				'redirection' => 0,
				'headers'     => array(
					'Content-Type' => 'application/json',
					'Accept'       => 'application/json',
				),
				'body'        => wp_json_encode( $body ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'unreachable', self::message( 'unreachable' ) );
		}
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		return array( (int) wp_remote_retrieve_response_code( $response ), is_array( $data ) ? $data : array() );
	}

	/**
	 * The reason code in an error answer of the service, if it gave one we know.
	 *
	 * @param int          $code  The HTTP status.
	 * @param array|string $data  The decoded answer.
	 * @param string[]     $extra Reasons that are also welcome here (the confirm step knows two more than the start step).
	 */
	private static function reason( $code, $data, $extra = array() ) {
		if ( 429 === $code ) {
			return 'busy';
		}
		$detail = isset( $data['detail'] ) ? $data['detail'] : null;
		if ( is_array( $detail ) && isset( $detail['code'] ) && is_string( $detail['code'] )
			&& in_array( $detail['code'], array_merge( array( 'https_required', 'bad_url', 'port', 'subfolder', 'bad_domain' ), $extra ), true ) ) {
			return $detail['code'];
		}
		return 'failed';
	}

	/**
	 * Step 1. Tells the service this site wants to connect.
	 *
	 * @return string|WP_Error The dashboard address to send the owner to, or why it did not work (the code is a message key).
	 */
	public static function start() {
		$verifier  = self::random_token();
		$challenge = self::b64url( hash( 'sha256', $verifier, true ) );

		$answer = self::post(
			'start',
			array(
				'site_url'       => home_url( '/' ),
				'challenge'      => $challenge,
				'return_url'     => self::page_url(),
				'plugin_version' => COLCHIS_CC_VERSION,
			)
		);
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		list( $code, $data ) = $answer;
		if ( 201 !== $code ) {
			$why = self::reason( $code, $data );
			return new WP_Error( $why, self::message( $why ) );
		}
		// Whatever the service says is checked before it is kept: these end up in a page and in a redirect.
		$ok = isset( $data['request_id'], $data['cid'], $data['nonce'], $data['domain'] )
			&& is_string( $data['request_id'] ) && preg_match( '/^[A-Za-z0-9_-]{43}$/', $data['request_id'] )
			&& is_string( $data['cid'] ) && preg_match( '/^[a-f0-9]{32}$/', $data['cid'] )
			&& is_string( $data['nonce'] ) && preg_match( '/^[A-Za-z0-9_-]{16,128}$/', $data['nonce'] )
			&& is_string( $data['domain'] ) && preg_match( '/^[a-z0-9.-]{3,253}$/', $data['domain'] );
		if ( ! $ok ) {
			return new WP_Error( 'failed', self::message( 'failed' ) );
		}

		$now     = time();
		$seconds = isset( $data['expires_in'] ) ? (int) $data['expires_in'] : 900;
		update_option(
			self::PENDING,
			array(
				'request_id' => $data['request_id'],
				'verifier'   => $verifier,
				'cid'        => $data['cid'],
				'nonce'      => $data['nonce'],
				'domain'     => $data['domain'],
				'started'    => $now,
				'expires'    => $now + max( 60, min( 3600, $seconds ) ),
				'user'       => get_current_user_id(),
			),
			false
		);
		// If the owner finishes in the dashboard and never comes back to this page, WP-Cron collects the answer.
		wp_clear_scheduled_hook( self::CRON_POLL );
		wp_schedule_single_event( $now + 60, self::CRON_POLL );

		return self::approve_url( $data['request_id'] );
	}

	/**
	 * Step 3. Asks the service what became of the request. It never connects the site by itself: when somebody has
	 * approved, the answer carries that account (shortened) and the administrator has to say yes (handle_confirm()).
	 * The one exception is a request that is already confirmed on the service (a "yes" whose answer got lost on the way).
	 *
	 * @return array{status:string,code?:string,account?:string} status: idle (nothing waiting), pending, approved,
	 *                                                          connected, expired or error.
	 */
	public static function check_pending() {
		$p = self::pending();
		if ( null === $p ) {
			return array( 'status' => 'idle' );
		}
		$answer = self::post(
			'complete',
			array(
				'request_id' => $p['request_id'],
				'verifier'   => $p['verifier'],
			)
		);
		if ( is_wp_error( $answer ) ) {
			return array( 'status' => 'error', 'code' => 'unreachable' );
		}
		list( $code, $data ) = $answer;
		if ( 404 === $code ) { // unknown or run out: the service says the same for both
			self::forget();
			return array( 'status' => 'expired' );
		}
		if ( 200 !== $code || empty( $data['status'] ) || ! is_string( $data['status'] ) ) {
			return array( 'status' => 'error', 'code' => self::reason( $code, $data ) );
		}
		if ( 'expired' === $data['status'] ) {
			self::forget();
			return array( 'status' => 'expired' );
		}
		if ( 'pending' === $data['status'] ) {
			if ( self::is_approved( $p ) ) { // the approving account has gone away: back to waiting for an approval
				unset( $p['approved_account'] );
				update_option( self::PENDING, $p, false );
			}
			return array( 'status' => 'pending' );
		}
		if ( 'approved' === $data['status'] ) {
			return self::remember_approval( $p, $data );
		}
		if ( 'connected' === $data['status'] ) {
			return self::finish( $p, $data );
		}
		return array( 'status' => 'error', 'code' => 'failed' );
	}

	/** Somebody approved. Keep which account (it is shown to the administrator), and stop waiting: a person decides now. */
	private static function remember_approval( array $p, array $data ) {
		$account = isset( $data['account'] ) && is_string( $data['account'] ) ? substr( sanitize_text_field( $data['account'] ), 0, 120 ) : '';
		$domain  = isset( $data['domain'] ) && is_string( $data['domain'] ) ? $data['domain'] : '';
		if ( '' === $account || $domain !== $p['domain'] ) {
			return array( 'status' => 'error', 'code' => 'failed' );
		}
		$p['approved_account'] = $account;
		if ( isset( $data['expires_in'] ) ) {
			$p['expires'] = time() + max( 60, min( 3600, (int) $data['expires_in'] ) );
		}
		update_option( self::PENDING, $p, false );
		wp_clear_scheduled_hook( self::CRON_POLL );
		return array( 'status' => 'approved', 'account' => $account );
	}

	/**
	 * The service says "connected". Check the answer is about this site, then switch the site over.
	 *
	 * @return array{status:string,code?:string,domain_id?:int,scan?:bool}
	 */
	private static function finish( array $p, array $data ) {
		$domain_id = isset( $data['domain_id'] ) ? (int) $data['domain_id'] : 0;
		if ( $domain_id < 1 || ! isset( $data['domain'] ) || $data['domain'] !== $p['domain'] ) {
			self::forget();
			return array( 'status' => 'error', 'code' => 'mismatch' );
		}
		Colchis_CC_Settings::set_connection( 'auto', $p['domain'], $domain_id );
		self::forget();
		// The site is registered and verified, so the banner scopes its cookie to the domain from now on, and the
		// server-side consent cookie has to do exactly the same (see Colchis_CC_Consent_Cookie).
		Colchis_CC_Consent_Cookie::set_scope( true );
		Colchis_CC_Consent_Cookie::schedule();
		delete_transient( 'colchis_cc_conn_' . md5( Colchis_CC_Settings::site_host() ) );
		// The settings the owner has in the dashboard, so that pages carry them from the first view on.
		Colchis_CC_Config::refresh();
		return array(
			'status'    => 'connected',
			'domain_id' => $domain_id,
			'scan'      => ! empty( $data['scan_started'] ),
		);
	}

	/** WP-Cron: look again a minute later while a request waits for an approval. */
	public static function poll() {
		$r = self::check_pending();
		if ( in_array( $r['status'], array( 'pending', 'error' ), true ) && null !== self::pending() ) {
			wp_schedule_single_event( time() + 60, self::CRON_POLL );
		}
	}

	/**
	 * Drops the request here and asks the service to delete it too, so that a link which got into other hands is dead.
	 * The service's answer does not matter: the request runs out by itself either way.
	 */
	public static function withdraw() {
		$p = self::pending();
		if ( null !== $p ) {
			self::post(
				'cancel',
				array(
					'request_id' => $p['request_id'],
					'verifier'   => $p['verifier'],
				),
				5
			);
		}
		self::forget();
	}

	/** Switches the site back to working on its own. The site stays in the owner's dashboard. */
	public static function disconnect() {
		Colchis_CC_Settings::clear_connection();
		self::forget();
		Colchis_CC_Consent_Cookie::set_scope( false );
		Colchis_CC_Consent_Cookie::schedule();
		Colchis_CC_Config::forget();
		delete_transient( 'colchis_cc_conn_' . md5( Colchis_CC_Settings::site_host() ) );
	}

	// ------------------------------------------------------------------------------------------ buttons (admin-post)

	private static function guard( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'colchis-cookie-consent' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $action );
	}

	private static function back( $code = '' ) {
		if ( '' !== $code ) {
			self::flash( $code );
		}
		wp_safe_redirect( self::page_url() );
		exit;
	}

	/** Connect: ask the service, then send the owner to the dashboard. */
	public static function handle_start() {
		self::guard( self::ACTION_START );
		if ( Colchis_CC_Settings::is_connected() ) {
			self::back( 'already' );
		}
		$result = self::start();
		if ( is_wp_error( $result ) ) {
			self::back( $result->get_error_code() );
		}
		// The destination is the fixed dashboard address plus the request id the service just made, never anything typed.
		wp_redirect( $result ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- the address is built from the fixed dashboard URL constant, see approve_url().
		exit;
	}

	/** Opens the dashboard's approval page again. The request id travels in the redirect only, never in this page's HTML. */
	public static function handle_resume() {
		self::guard( self::ACTION_RESUME );
		$p = self::pending();
		if ( null === $p || self::is_approved( $p ) ) {
			self::back();
		}
		wp_redirect( self::approve_url( $p['request_id'] ) ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- the address is built from the fixed dashboard URL constant, see approve_url().
		exit;
	}

	/** "Cancel" while waiting for an approval. */
	public static function handle_cancel() {
		self::guard( self::ACTION_CANCEL );
		self::withdraw();
		self::back( 'cancelled' );
	}

	/**
	 * "Link this site": the administrator has typed the code the approving browser was shown and says yes. Only now
	 * does the service create the verified site for that account. Then the administrator is taken to the dashboard.
	 */
	public static function handle_confirm() {
		self::guard( self::ACTION_CONFIRM );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce was checked by guard() above.
		$typed = isset( $_POST['colchis_cc_code'] ) && is_string( $_POST['colchis_cc_code'] ) ? sanitize_text_field( wp_unslash( $_POST['colchis_cc_code'] ) ) : '';
		$r     = self::confirm( $typed );
		if ( 'connected' !== $r['status'] ) {
			self::back( isset( $r['code'] ) ? $r['code'] : 'failed' );
		}
		self::flash( 'connected' ); // what the owner sees when they come back to this page
		wp_redirect( self::welcome_url( $r['domain_id'], $r['scan'] ) ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- the address is the fixed dashboard URL constant plus a number the answer was checked for, see welcome_url().
		exit;
	}

	/**
	 * The administrator's yes, sent to the service with the code he typed. The decision is the person's: this runs only
	 * from the button. Spaces and dashes in the code are ignored; anything but six digits is not even sent.
	 *
	 * @param string $typed What was typed into the code field.
	 * @return array{status:string,code?:string,domain_id?:int,scan?:bool} connected, or error with the message code.
	 */
	public static function confirm( $typed = '' ) {
		$p = self::pending();
		if ( null === $p || ! self::is_approved( $p ) ) {
			return array( 'status' => 'error', 'code' => 'expired' ); // nothing is waiting for a yes
		}
		$digits = preg_replace( '/\D+/', '', (string) $typed );
		if ( ! is_string( $digits ) || 6 !== strlen( $digits ) ) {
			return array( 'status' => 'error', 'code' => 'bad_code' ); // asked again; nothing was sent
		}
		$answer = self::post(
			'confirm',
			array(
				'request_id' => $p['request_id'],
				'verifier'   => $p['verifier'],
				'code'       => $digits,
			)
		);
		if ( is_wp_error( $answer ) ) {
			return array( 'status' => 'error', 'code' => 'unreachable' ); // the request stays: the administrator can press the button again
		}
		list( $code, $data ) = $answer;
		if ( 404 === $code || ( 200 === $code && isset( $data['status'] ) && 'expired' === $data['status'] ) ) {
			self::forget();
			return array( 'status' => 'error', 'code' => 'expired' );
		}
		$why = self::reason( $code, $data, array( 'wrong_code', 'too_many_codes' ) );
		if ( 403 === $code && 'wrong_code' === $why ) { // the request stays: the administrator can type it again
			return array( 'status' => 'error', 'code' => 'wrong_code' );
		}
		if ( 409 === $code && 'too_many_codes' === $why ) { // the service deleted the request after the last wrong code
			self::forget();
			return array( 'status' => 'error', 'code' => 'too_many_codes' );
		}
		if ( 409 === $code ) { // the site belongs to another account now, or the approval is gone: this request is of no use any more
			self::withdraw();
			return array( 'status' => 'error', 'code' => 'conflict' );
		}
		if ( 200 !== $code || empty( $data['status'] ) || 'connected' !== $data['status'] ) {
			// The two code reasons count only with their own status (handled above); anywhere else they are an odd answer.
			return array( 'status' => 'error', 'code' => in_array( $why, array( 'wrong_code', 'too_many_codes' ), true ) ? 'failed' : $why );
		}
		return self::finish( $p, $data );
	}

	/** "Cancel" after the approval: the administrator did not approve this himself, or has no code. Nothing is linked and the request is deleted. */
	public static function handle_decline() {
		self::guard( self::ACTION_DECLINE );
		self::withdraw();
		self::back( 'refused' );
	}

	/** For a site that cannot use the automatic way: the owner added it in the dashboard by hand. */
	public static function handle_manual() {
		self::guard( self::ACTION_MANUAL );
		if ( ! Colchis_CC_Settings::is_connected() ) {
			self::forget();
			Colchis_CC_Settings::set_connection( 'manual', Colchis_CC_Settings::site_host(), 0 );
			Colchis_CC_Consent_Cookie::schedule();
			Colchis_CC_Config::refresh();
		}
		self::back( 'manual' );
	}

	public static function handle_disconnect() {
		self::guard( self::ACTION_OFF );
		self::disconnect();
		self::back( 'disconnected' );
	}

	/** "Not now" on the hint about several sites. Remembered for this user. */
	public static function handle_hint() {
		self::guard( self::ACTION_HINT );
		update_user_meta( get_current_user_id(), 'colchis_cc_hint_sites', 1 );
		wp_safe_redirect( self::page_url() );
		exit;
	}

	/** The settings page asks every few seconds while it waits for the approval in the dashboard. */
	public static function ajax_status() {
		check_ajax_referer( self::AJAX_STATUS, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		$r = self::check_pending();
		// The page reloads when the answer is final (approved: it then shows who approved); the message is what it shows.
		if ( in_array( $r['status'], array( 'approved', 'connected', 'expired' ), true ) ) {
			self::flash( $r['status'] );
		}
		wp_send_json_success( array( 'status' => $r['status'] ) );
	}

	/** Runs when the settings page is opened, before anything is drawn: collects the result if the dashboard sent the owner back. */
	public static function on_page_load() {
		$code = self::handle_return();
		if ( '' !== $code ) {
			self::back( $code ); // shows the message once, on the page without the ?colchis_connect=done in its address
		}
	}

	/**
	 * The dashboard sent the owner back (?colchis_connect=done): ask the service for the result right away.
	 * Returns the message code to show, or '' when the owner did not come back from the dashboard.
	 */
	public static function handle_return() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only asks the service a question; the answer decides, and only a request this site started can be connected.
		if ( ! isset( $_GET[ self::QUERY ] ) || 'done' !== $_GET[ self::QUERY ] ) {
			return '';
		}
		$r = self::check_pending();
		switch ( $r['status'] ) {
			case 'connected':
				return 'connected';
			case 'approved':
				return 'approved';
			case 'pending':
				return 'waiting';
			case 'expired':
				return 'expired';
			case 'error':
				return isset( $r['code'] ) ? $r['code'] : 'failed';
		}
		return Colchis_CC_Settings::is_connected() ? 'already' : '';
	}
}
