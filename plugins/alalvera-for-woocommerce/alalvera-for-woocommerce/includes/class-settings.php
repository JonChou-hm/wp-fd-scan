<?php
/**
 * WooCommerce > Alalvera: Connect, Disconnect, Rotate, policy pages, status.
 *
 * Every change needs manage_options and a nonce, checked first. Seeing the
 * status needs manage_woocommerce only. Answers from our server choose among
 * fixed strings below; server text is never printed.
 *
 * @package Alalvera_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

final class Alalvera_WC_Settings {

	const PAGE_SLUG       = 'alalvera-wc';
	const PENDING_MAX_AGE = Alalvera_WC_Options::PENDING_MAX_AGE;

	/**
	 * Register the admin parts. Nothing here calls out.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_init', array( __CLASS__, 'privacy_text' ) );
		add_action( 'admin_post_alalvera_wc_connect', array( __CLASS__, 'handle_connect' ) );
		add_action( 'admin_post_alalvera_wc_return', array( __CLASS__, 'handle_return' ) );
		add_action( 'admin_post_alalvera_wc_disconnect', array( __CLASS__, 'handle_disconnect' ) );
		add_action( 'admin_post_alalvera_wc_rotate', array( __CLASS__, 'handle_rotate' ) );
		add_action( 'admin_post_alalvera_wc_save', array( __CLASS__, 'handle_save' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( ALALVERA_WC_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/* ---------- values ---------- */

	/**
	 * The policy page roles and their labels.
	 *
	 * @return array role => label
	 */
	public static function roles() {
		return array(
			'refund_returns' => __( 'Refund and returns policy', 'alalvera-for-woocommerce' ),
			'shipping'       => __( 'Shipping policy', 'alalvera-for-woocommerce' ),
			'terms'          => __( 'Terms and conditions', 'alalvera-for-woocommerce' ),
			'privacy'        => __( 'Privacy policy', 'alalvera-for-woocommerce' ),
		);
	}

	/**
	 * Pages WordPress and WooCommerce already know (rule R17). Nothing is
	 * preselected when an option is missing.
	 *
	 * @return array role => page id
	 */
	private static function default_pages() {
		$found = array(
			'terms'          => (int) get_option( 'woocommerce_terms_page_id', 0 ),
			'refund_returns' => (int) get_option( 'woocommerce_refund_returns_page_id', 0 ),
			'privacy'        => (int) get_option( 'wp_page_for_privacy_policy', 0 ),
		);
		return array_filter( $found );
	}

	/**
	 * The admin's choices: pages by role and the "prices differ" tick.
	 *
	 * @return array{pages:array,prices_differ:bool}
	 */
	public static function values() {
		$saved = Alalvera_WC_Options::get_array( Alalvera_WC_Options::SETTINGS );
		$pages = isset( $saved['pages'] ) && is_array( $saved['pages'] ) ? $saved['pages'] : self::default_pages();
		$clean = array();
		foreach ( array_keys( self::roles() ) as $role ) {
			if ( isset( $pages[ $role ] ) && (int) $pages[ $role ] > 0 ) {
				$clean[ $role ] = (int) $pages[ $role ];
			}
		}
		return array(
			'pages'         => $clean,
			'prices_differ' => ! empty( $saved['prices_differ'] ),
		);
	}

	/**
	 * Pages the admin may name: published, no password, not cart, checkout or account.
	 *
	 * @return array id => title
	 */
	private static function page_choices() {
		$blocked = array();
		foreach ( array( 'cart', 'checkout', 'myaccount' ) as $slug ) {
			if ( function_exists( 'wc_get_page_id' ) ) {
				$blocked[] = (int) wc_get_page_id( $slug );
			}
		}
		$pages = get_pages(
			array(
				'post_status' => 'publish',
				'number'      => 500,
			)
		);
		$out   = array();
		if ( ! is_array( $pages ) ) {
			return $out;
		}
		foreach ( $pages as $page ) {
			if ( '' !== (string) $page->post_password || in_array( (int) $page->ID, $blocked, true ) ) {
				continue;
			}
			if ( array_intersect( array_map( 'intval', (array) get_post_ancestors( $page ) ), $blocked ) ) {
				continue;
			}
			$out[ (int) $page->ID ] = (string) get_the_title( $page );
		}
		return $out;
	}

	/* ---------- admin plumbing ---------- */

	/**
	 * Add the page under WooCommerce.
	 */
	public static function menu() {
		add_submenu_page(
			'woocommerce',
			__( 'Alalvera', 'alalvera-for-woocommerce' ),
			__( 'Alalvera', 'alalvera-for-woocommerce' ),
			'manage_woocommerce',
			self::PAGE_SLUG,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Our own small stylesheet, on our page only.
	 *
	 * @param string $hook Admin page hook.
	 */
	public static function assets( $hook ) {
		if ( 'woocommerce_page_' . self::PAGE_SLUG !== $hook ) {
			return;
		}
		wp_enqueue_style( 'alalvera-wc-admin', plugins_url( 'assets/admin.css', ALALVERA_WC_FILE ), array(), ALALVERA_WC_VERSION );
	}

	/**
	 * A "Settings" link on the plugins list.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		$url = admin_url( 'admin.php?page=' . self::PAGE_SLUG );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'alalvera-for-woocommerce' ) . '</a>' );
		return $links;
	}

	/**
	 * Suggested text for the site's privacy policy.
	 */
	public static function privacy_text() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		wp_add_privacy_policy_content(
			__( 'Alalvera for WooCommerce', 'alalvera-for-woocommerce' ),
			wp_kses_post(
				'<p>' . __( 'After the store owner connects it, this plugin sends the store\'s public catalog facts (product names, addresses, prices, availability and links to chosen policy pages) to Alalvera at api.alalvera.net. It sends no orders, customers, e-mail addresses or stock quantities.', 'alalvera-for-woocommerce' ) . '</p>'
			)
		);
	}

	/**
	 * Redirect back to the settings page with a notice code, then stop.
	 *
	 * @param string $code Notice code.
	 */
	private static function back( $code ) {
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'           => self::PAGE_SLUG,
					'alalvera_notice' => $code,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/* ---------- handlers ---------- */

	/**
	 * Start Connect: make the keys, then send the admin to alalvera.net to approve.
	 */
	public static function handle_connect() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'alalvera-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'alalvera_wc_connect' );
		if ( 0 !== strpos( (string) home_url(), 'https://' ) ) {
			self::back( 'not_https' );
		}
		$state = Alalvera_WC_Keys::token();
		$pair  = Alalvera_WC_Keys::self_test() ? Alalvera_WC_Keys::generate() : null;
		if ( null === $pair || '' === $state ) {
			self::back( 'selftest_failed' );
		}
		$sealed = Alalvera_WC_Keys::seal( $pair['secret'] );
		if ( '' === $sealed ) {
			self::back( 'selftest_failed' );
		}
		$public = Alalvera_WC_Keys::b64url_encode( $pair['public'] );
		Alalvera_WC_Options::put(
			Alalvera_WC_Options::PENDING,
			array(
				'state_sha256' => hash( 'sha256', $state ),
				'sealed'       => $sealed,
				'public'       => $public,
				'user_id'      => get_current_user_id(),
				'home_url'     => (string) home_url(),
				'created_at'   => time(),
			)
		);
		// Nothing personal is in this address: a site address, a return address, a random value, a public key.
		$query = http_build_query(
			array(
				'v'      => 1,
				'site'   => (string) home_url(),
				'return' => admin_url( 'admin-post.php?action=alalvera_wc_return' ),
				'state'  => $state,
				'key'    => $public,
			),
			'',
			'&',
			PHP_QUERY_RFC3986
		);
		wp_redirect( self::connect_base() . '/connect/woocommerce?' . $query ); // phpcs:ignore WordPress.Security.SafeRedirect -- a fixed external host.
		exit;
	}

	/**
	 * The approval page's address. The wp-config constant ALALVERA_WC_SITE_BASE
	 * is for tests only and must be a secure address or a loopback one.
	 *
	 * @return string
	 */
	private static function connect_base() {
		return Alalvera_WC_Client::site_base();
	}

	/**
	 * Does a return belong to the connect that is waiting? The same user, not
	 * older than ten minutes (and not from the future), and the one-time state
	 * matches. Pure: it reads and writes nothing.
	 *
	 * @param array  $pending The pending option.
	 * @param string $state   The state from the return address.
	 * @param string $code    The code from the return address.
	 * @param int    $user_id The current user.
	 * @param int    $now     Unix time.
	 * @return bool
	 */
	public static function pending_matches( array $pending, $state, $code, $user_id, $now ) {
		return ! empty( $pending['state_sha256'] )
			&& isset( $pending['user_id'], $pending['created_at'], $pending['sealed'], $pending['public'], $pending['home_url'] )
			&& (int) $pending['user_id'] === (int) $user_id
			&& ! self::pending_expired( $pending, $now )
			&& (int) $pending['created_at'] - (int) $now <= 60
			&& is_string( $state ) && '' !== $state
			&& hash_equals( (string) $pending['state_sha256'], hash( 'sha256', $state ) )
			&& (bool) preg_match( '/^[A-Za-z0-9_-]{16,128}$/', (string) $code );
	}

	/**
	 * Is the pending connect older than its time? (Nothing pending is not expired.)
	 *
	 * @param array $pending The pending option.
	 * @param int   $now     Unix time.
	 * @return bool
	 */
	public static function pending_expired( array $pending, $now ) {
		return isset( $pending['created_at'] ) && ( (int) $now - (int) $pending['created_at'] ) > self::PENDING_MAX_AGE;
	}

	/**
	 * Read the exchange answer: a 201 with an integration id, a key id and a
	 * proof key (32 bytes). Null when anything is missing or malformed.
	 *
	 * @param array $res The client's answer.
	 * @return array|null integration_id, key_id and proof_key (raw bytes).
	 */
	public static function read_exchange( array $res ) {
		$data = isset( $res['data'] ) && is_array( $res['data'] ) ? $res['data'] : array();
		if ( empty( $res['ok'] ) || 201 !== (int) $res['status']
			|| empty( $data['integration_id'] ) || ! is_string( $data['integration_id'] ) || ! preg_match( '/^[A-Za-z0-9_-]{1,64}$/', $data['integration_id'] )
			|| empty( $data['key_id'] ) || ! is_string( $data['key_id'] ) || ! preg_match( '/^wk_[a-z0-9]{12}$/', $data['key_id'] ) ) {
			return null;
		}
		$proof_key = Alalvera_WC_Keys::read_proof_key( isset( $data['proof_key'] ) ? $data['proof_key'] : null );
		if ( false === $proof_key ) {
			return null;
		}
		return array(
			'integration_id' => $data['integration_id'],
			'key_id'         => $data['key_id'],
			'proof_key'      => $proof_key,
		);
	}

	/**
	 * Return leg of Connect: a GET that changes state, made safe by a one-time
	 * state bound to the user who started it.
	 */
	public static function handle_return() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'alalvera-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
		if ( ! headers_sent() ) {
			header( 'Referrer-Policy: no-referrer' );
		}
		// phpcs:disable WordPress.Security.NonceVerification -- the one-time state below is the proof.
		$code  = isset( $_GET['code'] ) ? preg_replace( '/[^A-Za-z0-9_-]/', '', sanitize_text_field( wp_unslash( $_GET['code'] ) ) ) : '';
		$state = isset( $_GET['state'] ) ? preg_replace( '/[^A-Za-z0-9_-]/', '', sanitize_text_field( wp_unslash( $_GET['state'] ) ) ) : '';
		// phpcs:enable
		$pending = Alalvera_WC_Options::get_array( Alalvera_WC_Options::PENDING );
		// The user, the age and the state are checked BEFORE the pending connect is touched, so a stray
		// or forged return cannot cancel a connect that is still waiting for its real return.
		$valid = self::pending_matches( $pending, $state, $code, get_current_user_id(), time() );
		if ( self::pending_expired( $pending, time() ) ) {
			Alalvera_WC_Options::remove( Alalvera_WC_Options::PENDING );
		}
		if ( ! $valid ) {
			self::back( 'connect_failed' );
		}
		// Single use: gone before the exchange is tried.
		Alalvera_WC_Options::remove( Alalvera_WC_Options::PENDING );
		$secret = Alalvera_WC_Keys::unseal( (string) $pending['sealed'] );
		if ( '' === $secret ) {
			self::back( 'connect_failed' );
		}
		$res = Alalvera_WC_Client::signed_with(
			'POST',
			'/v1/woocommerce/connect/exchange',
			Alalvera_WC_Serializer::exchange_body( $code, (string) $pending['home_url'], (string) $pending['public'] ),
			'new',
			$secret,
			0
		);
		$answer = self::read_exchange( $res );
		if ( null === $answer ) {
			self::back( 'connect_failed' );
		}
		$proof_sealed = Alalvera_WC_Keys::seal( $answer['proof_key'] );
		if ( '' === $proof_sealed ) {
			self::back( 'connect_failed' );
		}
		Alalvera_WC_Options::put(
			Alalvera_WC_Options::LINK,
			array(
				'integration_id' => $answer['integration_id'],
				'key_id'         => $answer['key_id'],
				'proof_sealed'   => $proof_sealed,
				'public'         => (string) $pending['public'],
				'sealed'         => (string) $pending['sealed'],
				'site_url'       => (string) $pending['home_url'],
				'home_hash'      => hash( 'sha256', (string) $pending['home_url'] ),
				'connected_at'   => time(),
				'connected_by'   => (int) $pending['user_id'],
			)
		);
		Alalvera_WC_Options::put( Alalvera_WC_Options::CONNECTED, '1' );
		Alalvera_WC_Options::state_merge(
			array(
				'run'           => null,
				'last_error'    => '',
				'backoff'       => array(),
				'full_needed'   => true,
			)
		);
		Alalvera_WC_Sync::ensure_schedules();
		self::back( 'connected' );
	}

	/**
	 * Disconnect: a signed disconnect (best effort), then the key is deleted here.
	 */
	public static function handle_disconnect() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'alalvera-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'alalvera_wc_disconnect' );
		// A copy of the site (another address) never speaks for the original.
		if ( '' === Alalvera_WC_Client::link_problem() ) {
			Alalvera_WC_Client::signed( 'POST', '/v1/woocommerce/disconnect', Alalvera_WC_Serializer::empty_body(), array( 'timeout' => 5 ) );
		}
		Alalvera_WC_Sync::local_disconnect( '' );
		self::back( 'disconnected' );
	}

	/**
	 * Rotate the key.
	 */
	public static function handle_rotate() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'alalvera-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'alalvera_wc_rotate' );
		self::back( 'ok' === Alalvera_WC_Sync::rotate() ? 'rotated' : 'rotate_failed' );
	}

	/**
	 * Save the policy pages and the "prices differ" tick.
	 */
	public static function handle_save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'alalvera-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'alalvera_wc_save' );
		$before  = self::values();
		$choices = self::page_choices();
		$posted  = isset( $_POST['alalvera_pages'] ) && is_array( $_POST['alalvera_pages'] ) ? wp_unslash( $_POST['alalvera_pages'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value is absint-ed and checked against the allowed pages below.
		$pages   = array();
		foreach ( array_keys( self::roles() ) as $role ) {
			$id = isset( $posted[ $role ] ) ? absint( $posted[ $role ] ) : 0;
			if ( $id > 0 && isset( $choices[ $id ] ) ) {
				$pages[ $role ] = $id;
			}
		}
		$differ = isset( $_POST['alalvera_prices_differ'] );
		Alalvera_WC_Options::put(
			Alalvera_WC_Options::SETTINGS,
			array(
				'pages'         => $pages,
				'prices_differ' => $differ,
			)
		);
		if ( $differ !== $before['prices_differ'] ) {
			Alalvera_WC_Sync::request_full();
		} elseif ( $pages !== $before['pages'] ) {
			Alalvera_WC_Sync::request_check_soon();
		}
		self::back( 'saved' );
	}

	/* ---------- the page ---------- */

	/**
	 * A fixed message for a notice code.
	 *
	 * @param string $code Notice code.
	 * @return array|null array(class, text) or null.
	 */
	private static function notice( $code ) {
		$map = array(
			'connected'       => array( 'success', __( 'Connected. The first full read starts in a minute.', 'alalvera-for-woocommerce' ) ),
			'connect_failed'  => array( 'error', __( 'The connection could not be completed. Click Connect to try again.', 'alalvera-for-woocommerce' ) ),
			'not_https'       => array( 'error', __( 'Your site address must start with https to connect.', 'alalvera-for-woocommerce' ) ),
			'selftest_failed' => array( 'error', __( 'This server cannot make the signing keys needed to connect (the sodium functions are missing or too slow).', 'alalvera-for-woocommerce' ) ),
			'disconnected'    => array( 'success', __( 'Disconnected. The key was deleted from this site.', 'alalvera-for-woocommerce' ) ),
			'rotated'         => array( 'success', __( 'A new key is in use.', 'alalvera-for-woocommerce' ) ),
			'rotate_failed'   => array( 'error', __( 'The key could not be changed. The old key is still in use; try again later.', 'alalvera-for-woocommerce' ) ),
			'saved'           => array( 'success', __( 'Saved.', 'alalvera-for-woocommerce' ) ),
		);
		return isset( $map[ $code ] ) ? $map[ $code ] : null;
	}

	/**
	 * A fixed sentence for an error code (never server text).
	 *
	 * @param string $code Error code.
	 * @return string
	 */
	public static function error_text( $code ) {
		switch ( $code ) {
			case '':
				return '';
			case 'site_changed':
				return __( 'The site address changed since connecting (a copy or a move). Nothing is sent. Disconnect and connect again.', 'alalvera-for-woocommerce' );
			case 'unauthorized':
			case 'key_unreadable':
				return __( 'Alalvera does not accept this site\'s key. Disconnect and connect again.', 'alalvera-for-woocommerce' );
			case 'payment_required':
				return __( 'Your Alalvera plan does not include store connections right now.', 'alalvera-for-woocommerce' );
			case 'organization_deleting':
				return __( 'The Alalvera account is being deleted. Nothing is sent.', 'alalvera-for-woocommerce' );
			case 'site_unverified':
				return __( 'Alalvera could not yet reach this site to check the connection. Make sure the site is public and not behind a firewall or bot check.', 'alalvera-for-woocommerce' );
			case 'held':
			case 'sender_conflict':
				return __( 'Alalvera paused this connection and asked the site to confirm it. If you copied or restored this site, disconnect and connect again.', 'alalvera-for-woocommerce' );
			case 'plugin_outdated':
				return __( 'This plugin version is too old. Please update it.', 'alalvera-for-woocommerce' );
			case 'not_available':
				return __( 'Alalvera store connections are switched off for now.', 'alalvera-for-woocommerce' );
			case 'rate_limited':
				return __( 'Alalvera asked this site to slow down. It will try again later.', 'alalvera-for-woocommerce' );
			case 'unreachable':
			case 'transport':
				return __( 'Alalvera could not be reached. It will try again later.', 'alalvera-for-woocommerce' );
			case 'disconnected':
				return __( 'This connection was ended from the Alalvera dashboard.', 'alalvera-for-woocommerce' );
			case 'clock_skew':
				return __( 'This server\'s clock is wrong by more than five minutes. Please correct it.', 'alalvera-for-woocommerce' );
			default:
				return __( 'The last read did not finish. It will try again later.', 'alalvera-for-woocommerce' );
		}
	}

	/**
	 * Print a row of the status table.
	 *
	 * @param string $label Label.
	 * @param string $value Value.
	 */
	private static function row( $label, $value ) {
		echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . esc_html( $value ) . '</td></tr>';
	}

	/**
	 * Open a form that posts to admin-post.php.
	 *
	 * @param string $action Action name (also the nonce action).
	 */
	private static function form_open( $action ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '" />';
		wp_nonce_field( $action );
	}

	/**
	 * Draw the page.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to see this page.', 'alalvera-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
		$can   = current_user_can( 'manage_options' );
		$state = Alalvera_WC_Options::get_array( Alalvera_WC_Options::STATE );
		$link  = Alalvera_WC_Options::get_array( Alalvera_WC_Options::LINK );
		$conn  = Alalvera_WC_Options::connected();

		echo '<div class="wrap alalvera-wc">';
		echo '<h1>' . esc_html__( 'Alalvera', 'alalvera-for-woocommerce' ) . '</h1>';

		$code = isset( $_GET['alalvera_notice'] ) ? sanitize_key( wp_unslash( $_GET['alalvera_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- only picks a fixed message.
		$note = self::notice( $code );
		if ( null !== $note ) {
			echo '<div class="notice notice-' . esc_attr( $note[0] ) . '"><p>' . esc_html( $note[1] ) . '</p></div>';
		}
		if ( Alalvera_WC_Client::override_active() ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'Test mode: ALALVERA_WC_API_BASE is set in wp-config.php, so this site talks to another address than api.alalvera.net.', 'alalvera-for-woocommerce' ) . '</p></div>';
		}
		if ( Alalvera_WC_Client::site_override_active() ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'Test mode: ALALVERA_WC_SITE_BASE is set in wp-config.php, so Connect sends you to another address than alalvera.net.', 'alalvera-for-woocommerce' ) . '</p></div>';
		}

		echo '<p>' . esc_html__( 'Alalvera keeps continuous, independent watch over what your store\'s AI chatbot tells customers, against your store\'s own public facts. This plugin shows Alalvera your catalog: product names, links, prices and availability.', 'alalvera-for-woocommerce' ) . '</p>';
		echo '<p>' . esc_html__( 'It never sends orders, customers, e-mail addresses or stock quantities. Nothing is sent until you click Connect.', 'alalvera-for-woocommerce' ) . '</p>';

		echo '<h2>' . esc_html__( 'Status', 'alalvera-for-woocommerce' ) . '</h2>';
		echo '<table class="widefat striped alalvera-wc-status"><tbody>';
		self::row( __( 'Connection', 'alalvera-for-woocommerce' ), $conn ? __( 'Connected', 'alalvera-for-woocommerce' ) : __( 'Not connected', 'alalvera-for-woocommerce' ) );
		if ( $conn ) {
			self::row( __( 'Site', 'alalvera-for-woocommerce' ), isset( $link['site_url'] ) ? (string) $link['site_url'] : '' );
			self::row( __( 'Key id', 'alalvera-for-woocommerce' ), isset( $link['key_id'] ) ? (string) $link['key_id'] : '' );
			self::row( __( 'Key fingerprint', 'alalvera-for-woocommerce' ), Alalvera_WC_Keys::fingerprint( isset( $link['public'] ) ? (string) $link['public'] : '' ) );
			$ok = isset( $state['last_ok_at'] ) ? (int) $state['last_ok_at'] : 0;
			self::row( __( 'Last finished read', 'alalvera-for-woocommerce' ), $ok > 0 ? wp_date( 'Y-m-d H:i', $ok ) : __( 'None yet', 'alalvera-for-woocommerce' ) );
			if ( ! empty( $state['last_counts'] ) && is_array( $state['last_counts'] ) ) {
				$counts = $state['last_counts'];
				self::row(
					__( 'Products in the last read', 'alalvera-for-woocommerce' ),
					sprintf(
						/* translators: 1: number sent, 2: number that could not be read */
						__( '%1$d sent, %2$d could not be read', 'alalvera-for-woocommerce' ),
						isset( $counts['sent'] ) ? (int) $counts['sent'] : 0,
						isset( $counts['unreadable'] ) ? (int) $counts['unreadable'] : 0
					)
				);
			}
			$err = isset( $state['last_error'] ) ? (string) $state['last_error'] : '';
			if ( '' !== $err ) {
				self::row( __( 'Last problem', 'alalvera-for-woocommerce' ), self::error_text( $err ) );
			}
		} elseif ( ! empty( $state['last_error'] ) ) {
			self::row( __( 'Last problem', 'alalvera-for-woocommerce' ), self::error_text( (string) $state['last_error'] ) );
		}
		echo '</tbody></table>';

		if ( ! $can ) {
			echo '<p>' . esc_html__( 'Only an administrator can connect, change or disconnect.', 'alalvera-for-woocommerce' ) . '</p>';
			echo '</div>';
			return;
		}

		if ( ! $conn ) {
			echo '<h2>' . esc_html__( 'Connect', 'alalvera-for-woocommerce' ) . '</h2>';
			echo '<p>' . esc_html__( 'You will sign in at alalvera.net and approve this site. Your site must be public so Alalvera can check the connection.', 'alalvera-for-woocommerce' ) . '</p>';
			self::form_open( 'alalvera_wc_connect' );
			submit_button( __( 'Connect to Alalvera', 'alalvera-for-woocommerce' ), 'primary', 'submit', false );
			echo '</form>';
			echo '</div>';
			return;
		}

		echo '<h2>' . esc_html__( 'What to share', 'alalvera-for-woocommerce' ) . '</h2>';
		$values  = self::values();
		$choices = self::page_choices();
		self::form_open( 'alalvera_wc_save' );
		echo '<p>' . esc_html__( 'Name your policy pages. Alalvera reads them from your public site; the plugin only tells it where they are and when they changed.', 'alalvera-for-woocommerce' ) . '</p>';
		echo '<table class="form-table" role="presentation"><tbody>';
		foreach ( self::roles() as $role => $label ) {
			$current = isset( $values['pages'][ $role ] ) ? (int) $values['pages'][ $role ] : 0;
			echo '<tr><th scope="row"><label for="alalvera-page-' . esc_attr( $role ) . '">' . esc_html( $label ) . '</label></th><td>';
			echo '<select id="alalvera-page-' . esc_attr( $role ) . '" name="alalvera_pages[' . esc_attr( $role ) . ']">';
			echo '<option value="0">' . esc_html__( 'None', 'alalvera-for-woocommerce' ) . '</option>';
			foreach ( $choices as $id => $title ) {
				echo '<option value="' . esc_attr( (string) $id ) . '"' . selected( $current, $id, false ) . '>' . esc_html( $title ) . '</option>';
			}
			echo '</select></td></tr>';
		}
		echo '</tbody></table>';
		echo '<p><label><input type="checkbox" name="alalvera_prices_differ" value="1"' . checked( $values['prices_differ'], true, false ) . ' /> ';
		echo esc_html__( 'My store shows different prices or currencies to different visitors', 'alalvera-for-woocommerce' ) . '</label></p>';
		echo '<p class="description">' . esc_html__( 'If ticked, Alalvera does not judge prices from this plugin, because there is no single price to compare.', 'alalvera-for-woocommerce' ) . '</p>';
		submit_button( __( 'Save', 'alalvera-for-woocommerce' ), 'secondary', 'submit', false );
		echo '</form>';

		echo '<h2>' . esc_html__( 'Key and connection', 'alalvera-for-woocommerce' ) . '</h2>';
		echo '<p>' . esc_html__( 'Rotating makes a new signing key for this site. Disconnect deletes the key from this site and tells Alalvera to stop.', 'alalvera-for-woocommerce' ) . '</p>';
		self::form_open( 'alalvera_wc_rotate' );
		submit_button( __( 'Rotate key', 'alalvera-for-woocommerce' ), 'secondary', 'submit', false );
		echo '</form>';
		echo '<br />';
		self::form_open( 'alalvera_wc_disconnect' );
		submit_button( __( 'Disconnect', 'alalvera-for-woocommerce' ), 'delete', 'submit', false );
		echo '</form>';
		echo '</div>';
	}
}
