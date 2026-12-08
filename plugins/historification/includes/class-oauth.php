<?php
/**
 * Network connection actions. The connect button asks the backend for an
 * authorize URL and redirects the browser there; the backend handles the
 * callback and redirects back to our settings page with a status flag.
 *
 * @package Historification
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Historification_OAuth {

	/** @var Historification_Api_Client */
	private $api;

	const PLATFORMS = array( 'youtube', 'instagram', 'facebook' );

	public function __construct( Historification_Api_Client $api ) {
		$this->api = $api;
		add_action( 'admin_post_historification_connect', array( $this, 'handle_connect' ) );
		add_action( 'admin_post_historification_disconnect', array( $this, 'handle_disconnect' ) );
		add_action( 'admin_post_historification_choose_page', array( $this, 'handle_choose_page' ) );
		add_action( 'admin_post_historification_enable_meta', array( $this, 'handle_enable_meta' ) );
	}

	private function settings_url() {
		return admin_url( 'admin.php?page=' . Historification_Settings::PAGE_SLUG );
	}

	public function handle_connect() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'historification' ) );
		}
		$platform = isset( $_GET['platform'] ) ? sanitize_key( wp_unslash( $_GET['platform'] ) ) : '';
		check_admin_referer( 'historification_connect_' . $platform );

		if ( ! in_array( $platform, self::PLATFORMS, true ) ) {
			wp_safe_redirect( add_query_arg( 'historification_error', 'unsupported_platform', $this->settings_url() ) );
			exit;
		}

		$result = $this->api->oauth_start( $platform, $this->settings_url() );
		if ( is_wp_error( $result ) || empty( $result['authorize_url'] ) ) {
			$code = is_wp_error( $result ) ? $result->get_error_code() : 'start_failed';
			wp_safe_redirect( add_query_arg( 'historification_error', $code, $this->settings_url() ) );
			exit;
		}

		// Off to the platform's consent screen (external URL — not wp_safe_redirect).
		wp_redirect( esc_url_raw( $result['authorize_url'] ) ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
		exit;
	}

	public function handle_disconnect() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'historification' ) );
		}
		$platform = isset( $_GET['platform'] ) ? sanitize_key( wp_unslash( $_GET['platform'] ) ) : '';
		check_admin_referer( 'historification_disconnect_' . $platform );

		$result = $this->api->oauth_revoke( $platform );
		$flag   = is_wp_error( $result ) ? array( 'historification_error' => $result->get_error_code() )
		                                 : array( 'historification_notice' => 'disconnected_' . $platform );
		wp_safe_redirect( add_query_arg( $flag, $this->settings_url() ) );
		exit;
	}

	/**
	 * The account a platform is connected to, from the backend status payload.
	 *
	 * @param array|mixed $status Decoded /v1/oauth/status response.
	 * @param string      $slug   Platform slug.
	 * @return array{name:string,id:string}
	 */
	public static function account_for( $status, $slug ) {
		$acct = ( is_array( $status ) && isset( $status['accounts'][ $slug ] ) )
			? $status['accounts'][ $slug ]
			: array();
		return array(
			'name'        => isset( $acct['name'] ) ? (string) $acct['name'] : '',
			'id'          => isset( $acct['id'] ) ? (string) $acct['id'] : '',
			// How many OTHER websites publish to this same account.
			'other_sites' => isset( $acct['other_sites'] ) ? (int) $acct['other_sites'] : 0,
			// True once the customer has chosen the Page for this connection.
			'page_locked' => ! empty( $acct['page_locked'] ),
		);
	}

	/**
	 * Is the "which Page?" question still unanswered for this connection?
	 *
	 * Asked until it is answered -- closing the browser on the popup must not
	 * leave a site quietly publishing to a Page nobody picked -- and never
	 * again afterwards, because changing the destination of a live site should
	 * cost a deliberate disconnect and reconnect.
	 *
	 * @param array|mixed $status Decoded /v1/oauth/status response.
	 * @return bool
	 */
	public static function page_choice_pending( $status ) {
		if ( count( self::page_choices( $status ) ) < 2 ) {
			return false;
		}
		foreach ( array( 'facebook', 'instagram' ) as $slug ) {
			$acct = self::account_for( $status, $slug );
			if ( '' !== $acct['id'] && ! $acct['page_locked'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Can this Meta network be switched on without signing in to Meta again?
	 *
	 * True when the OTHER Meta network is connected: one consent screen covers
	 * both, so the login is already on file and the Page already chosen.
	 *
	 * @param array|mixed $status Decoded /v1/oauth/status response.
	 * @param string      $slug   facebook|instagram.
	 * @return bool
	 */
	public static function can_add_without_login( $status, $slug ) {
		$other = ( 'facebook' === $slug ) ? 'instagram' : 'facebook';
		if ( ! in_array( $slug, array( 'facebook', 'instagram' ), true ) ) {
			return false;
		}
		$mine  = self::account_for( $status, $slug );
		$their = self::account_for( $status, $other );
		return '' === $mine['id'] && '' !== $their['id'];
	}

	/** Switch on the other Meta network, reusing the stored Meta login. */
	public function handle_enable_meta() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'historification' ) );
		}
		$platform = isset( $_GET['platform'] ) ? sanitize_key( wp_unslash( $_GET['platform'] ) ) : '';
		check_admin_referer( 'historification_enable_meta_' . $platform );

		$res = $this->api->enable_meta_platform( $platform );
		if ( is_wp_error( $res ) ) {
			wp_safe_redirect( add_query_arg( 'historification_error', $res->get_error_code(), $this->settings_url() ) );
			exit;
		}
		wp_safe_redirect( add_query_arg( 'historification_connected', $platform, $this->settings_url() ) );
		exit;
	}

	/**
	 * Nonce-protected URL that switches a Meta network on in place.
	 *
	 * @param string $platform Network slug.
	 * @return string
	 */
	public static function enable_url( $platform ) {
		return wp_nonce_url(
			admin_url( 'admin-post.php?action=historification_enable_meta&platform=' . rawurlencode( $platform ) ),
			'historification_enable_meta_' . $platform
		);
	}

	/**
	 * What stops, and what does not, when this network is disconnected.
	 *
	 * Facebook and Instagram used to come and go together; now they do not, so
	 * the confirmation has to say so rather than let the customer assume.
	 *
	 * @param array|mixed $status Decoded /v1/oauth/status response.
	 * @param string      $slug   Network slug.
	 * @return string Plain text for a browser confirm().
	 */
	public static function disconnect_warning( $status, $slug ) {
		$acct  = self::account_for( $status, $slug );
		$lines = array();
		$lines[] = sprintf(
			/* translators: 1: network name, 2: the account it posts to */
			__( 'Disconnect %1$s (%2$s)?', 'historification' ),
			ucfirst( $slug ),
			'' !== $acct['name'] ? $acct['name'] : __( 'this account', 'historification' )
		);
		$lines[] = '';
		$lines[] = __( 'This website will stop publishing there. Nothing already published is removed.', 'historification' );

		$other = ( 'facebook' === $slug ) ? 'instagram' : ( 'instagram' === $slug ? 'facebook' : '' );
		if ( '' !== $other ) {
			$oacct = self::account_for( $status, $other );
			if ( '' !== $oacct['id'] ) {
				$lines[] = '';
				$lines[] = sprintf(
					/* translators: %s: the other network's name */
					__( '%s stays connected and keeps publishing.', 'historification' ),
					ucfirst( $other )
				);
			}
		}
		return implode( "
", $lines );
	}

	/**
	 * The Facebook Pages this connection may publish to.
	 *
	 * Meta's permission screen grants ACCESS to Pages; it never asks which one a
	 * website should post to. With more than one granted, the customer has to be
	 * asked, or they get whichever Page the Graph API happened to list first.
	 *
	 * @param array|mixed $status Decoded /v1/oauth/status response.
	 * @return array<int,array{id:string,name:string}>
	 */
	public static function page_choices( $status ) {
		$acct = ( is_array( $status ) && isset( $status['accounts']['facebook']['choices'] ) )
			? $status['accounts']['facebook']['choices']
			: array();
		$out = array();
		foreach ( (array) $acct as $choice ) {
			if ( empty( $choice['id'] ) ) {
				continue;
			}
			$out[] = array(
				'id'   => (string) $choice['id'],
				'name' => isset( $choice['name'] ) ? (string) $choice['name'] : (string) $choice['id'],
			);
		}
		return $out;
	}

	/** Switch which Page this site publishes to. */
	public function handle_choose_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'historification' ) );
		}
		check_admin_referer( 'historification_choose_page' );
		$page_id = isset( $_POST['page_id'] ) ? sanitize_text_field( wp_unslash( $_POST['page_id'] ) ) : '';
		if ( '' === $page_id ) {
			wp_safe_redirect( add_query_arg( 'historification_error', 'page_id_required', $this->settings_url() ) );
			exit;
		}
		$res = $this->api->choose_meta_page( $page_id );
		if ( is_wp_error( $res ) ) {
			wp_safe_redirect( add_query_arg( 'historification_error', $res->get_error_code(), $this->settings_url() ) );
			exit;
		}
		$name = isset( $res['page']['name'] ) ? $res['page']['name'] : '';
		wp_safe_redirect( add_query_arg( array(
			'historification_notice' => 'page_changed',
			'hsf_page'               => rawurlencode( $name ),
		), $this->settings_url() ) );
		exit;
	}

	/**
	 * The confirmation shown just before a customer leaves for the network's
	 * consent screen.
	 *
	 * Plain text: it is used in a browser confirm(), which renders no markup.
	 *
	 * @param string $platform Network slug.
	 * @return string
	 */
	public static function connect_warning( $platform ) {
		$host    = wp_parse_url( home_url(), PHP_URL_HOST );
		$is_meta = in_array( $platform, array( 'facebook', 'instagram' ), true );

		$lines = array();
		$lines[] = sprintf(
			/* translators: 1: network name, 2: this website's domain */
			__( 'You are about to connect %1$s for %2$s.', 'historification' ),
			ucfirst( $platform ),
			$host
		);
		$lines[] = '';
		if ( $is_meta ) {
			$lines[] = __( 'On the next screen, choose the Facebook Page you want this website to publish to, and check it before confirming.', 'historification' );
			$lines[] = '';
			$lines[] = __( 'If Meta offers to continue with your previous settings, select “Edit settings” rather than “Continue”. Continuing reuses the Page you selected last time, which may belong to a different website — in which case your content would be published under the wrong brand.', 'historification' );
		} else {
			$lines[] = __( 'On the next screen, check which account you are signing in with before confirming. Everything this website publishes will go to the channel you select.', 'historification' );
		}
		$lines[] = '';
		$lines[] = __( 'Continue?', 'historification' );

		return implode( "\n", $lines );
	}

	/** Option holding the account id this site last published to, per platform. */
	const OPT_LAST_ACCOUNT = 'historification_last_account';

	/**
	 * Note which account each platform now points at, and report any that
	 * CHANGED since we last looked.
	 *
	 * A reconnect that quietly swaps the brand is the failure this is here to
	 * catch: Meta offers to "continue with your previous settings", and on a
	 * second website those settings belong to the first one.
	 *
	 * @param array|mixed $status Decoded /v1/oauth/status response.
	 * @return array<string,array{from:string,to:string}> Platform => change.
	 */
	public static function note_accounts( $status ) {
		$seen    = get_option( self::OPT_LAST_ACCOUNT, array() );
		$seen    = is_array( $seen ) ? $seen : array();
		$changed = array();
		$next    = $seen;

		foreach ( self::PLATFORMS as $slug ) {
			$acct = self::account_for( $status, $slug );
			if ( '' === $acct['id'] ) {
				continue; // Not connected — leave the remembered value alone.
			}
			$before = isset( $seen[ $slug ]['id'] ) ? (string) $seen[ $slug ]['id'] : '';
			if ( '' !== $before && $before !== $acct['id'] ) {
				$changed[ $slug ] = array(
					'from' => isset( $seen[ $slug ]['name'] ) ? (string) $seen[ $slug ]['name'] : $before,
					'to'   => '' !== $acct['name'] ? $acct['name'] : $acct['id'],
				);
			}
			$next[ $slug ] = array( 'id' => $acct['id'], 'name' => $acct['name'] );
		}

		if ( $next !== $seen ) {
			update_option( self::OPT_LAST_ACCOUNT, $next, false );
		}
		return $changed;
	}

	/**
	 * Platforms whose account is also publishing for another website.
	 *
	 * @param array|mixed $status Decoded /v1/oauth/status response.
	 * @return string[] Platform slugs.
	 */
	public static function shared_accounts( $status ) {
		$out = array();
		foreach ( self::PLATFORMS as $slug ) {
			$acct = self::account_for( $status, $slug );
			if ( '' !== $acct['id'] && $acct['other_sites'] > 0 ) {
				$out[] = $slug;
			}
		}
		return $out;
	}

	/**
	 * Build a nonce-protected connect URL for a platform.
	 *
	 * @param string $platform Network slug.
	 * @return string
	 */
	public static function connect_url( $platform ) {
		return wp_nonce_url(
			admin_url( 'admin-post.php?action=historification_connect&platform=' . rawurlencode( $platform ) ),
			'historification_connect_' . $platform
		);
	}

	/**
	 * Build a nonce-protected disconnect URL for a platform.
	 *
	 * @param string $platform Network slug.
	 * @return string
	 */
	public static function disconnect_url( $platform ) {
		return wp_nonce_url(
			admin_url( 'admin-post.php?action=historification_disconnect&platform=' . rawurlencode( $platform ) ),
			'historification_disconnect_' . $platform
		);
	}
}
