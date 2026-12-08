<?php
/**
 * Connect handshake, manual credentials and disconnect (connect-protocol.md §2).
 *
 * @package DisputeGuard\WooCommerce
 */

namespace DisputeGuard\WooCommerce\Connect;

use DisputeGuard\WooCommerce\Admin\Notices;
use DisputeGuard\WooCommerce\Api\Client;
use DisputeGuard\WooCommerce\Api\Response;
use DisputeGuard\WooCommerce\Config;
use DisputeGuard\WooCommerce\Logger;
use DisputeGuard\WooCommerce\Settings;
use DisputeGuard\WooCommerce\Support\InstallSource;
use DisputeGuard\WooCommerce\Sync\Queue;

defined( 'ABSPATH' ) || exit;

/**
 * Handshake:
 *
 * 1. "Connect" (admin-post, nonce) stores a random per-user `state` and redirects to
 *    {app}/connect/woocommerce?site_url&site_name&return_url&state, plus utm_source and utm_medium
 *    when the plugin knows where the store found it (Support\InstallSource), so the sign-up is credited there.
 * 2. DisputeGuard redirects back to the settings page with ?code&state.
 * 3. We verify state, POST /connect/exchange, store token + signing secret (autoload = no) and
 *    PATCH /source with our callback URL, capabilities and versions.
 */
class ConnectController {

	const STATE_TRANSIENT = 'disputeguard_connect_state_';
	const STATE_TTL       = 900;
	const REGISTER_HOOK   = 'disputeguard_register_source';
	const STATUS_CACHE    = 'disputeguard_source_status';

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * API client.
	 *
	 * @var Client
	 */
	private $client;

	/**
	 * Notices.
	 *
	 * @var Notices
	 */
	private $notices;

	/**
	 * Queue.
	 *
	 * @var Queue
	 */
	private $queue;

	/**
	 * Logger.
	 *
	 * @var Logger
	 */
	private $logger;

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Settings.
	 * @param Client   $client   Client.
	 * @param Notices  $notices  Notices.
	 * @param Queue    $queue    Queue.
	 * @param Logger   $logger   Logger.
	 */
	public function __construct( Settings $settings, Client $client, Notices $notices, Queue $queue, Logger $logger ) {
		$this->settings = $settings;
		$this->client   = $client;
		$this->notices  = $notices;
		$this->queue    = $queue;
		$this->logger   = $logger;
	}

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'admin_post_disputeguard_connect', array( $this, 'start' ) );
		add_action( 'admin_post_disputeguard_manual_connect', array( $this, 'manual_connect' ) );
		add_action( 'admin_post_disputeguard_disconnect', array( $this, 'disconnect' ) );
		add_action( 'admin_init', array( $this, 'maybe_handle_return' ) );
		add_filter( 'allowed_redirect_hosts', array( $this, 'allow_app_host' ) );
		add_action( self::REGISTER_HOOK, array( $this, 'register_source' ) );
	}

	/**
	 * Allow wp_safe_redirect() to the DisputeGuard app.
	 *
	 * @param string[] $hosts Allowed hosts.
	 * @return string[]
	 */
	public function allow_app_host( $hosts ) {
		$host = Config::app_host();
		if ( '' !== $host ) {
			$hosts[] = $host;
		}
		return $hosts;
	}

	/**
	 * Step 1: redirect the merchant to DisputeGuard.
	 */
	public function start(): void {
		$this->guard( 'disputeguard_connect' );
		$this->require_consent();

		$state = wp_generate_password( 40, false, false );
		set_transient( self::STATE_TRANSIENT . get_current_user_id(), $state, self::STATE_TTL );

		$url = Config::connect_url(
			array_merge(
				array(
					'site_url'   => home_url( '/' ),
					'site_name'  => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
					'return_url' => Config::settings_url(),
					'state'      => $state,
				),
				InstallSource::utm_params()
			)
		);

		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Step 2/3: handle ?code&state on the settings page.
	 */
	public function maybe_handle_return(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- `state` is the CSRF token for this flow.
		if ( ! isset( $_GET['page'], $_GET['code'], $_GET['state'] ) || Config::ADMIN_PAGE_SLUG !== $_GET['page'] ) {
			return;
		}
		if ( ! current_user_can( Config::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to connect DisputeGuard.', 'disputeguard' ), 403 );
		}

		$code  = sanitize_text_field( wp_unslash( $_GET['code'] ) );
		$state = sanitize_text_field( wp_unslash( $_GET['state'] ) );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$key      = self::STATE_TRANSIENT . get_current_user_id();
		$expected = get_transient( $key );
		delete_transient( $key );

		if ( ! is_string( $expected ) || '' === $expected || ! hash_equals( $expected, $state ) ) {
			$this->notices->add( 'error', __( 'The DisputeGuard connection request expired or was not started from this site. Please try again.', 'disputeguard' ) );
			$this->redirect_to_settings();
		}

		$response = $this->client->exchange_code( $code );
		$data     = $response->data();

		if ( ! $response->ok() || empty( $data['token'] ) || empty( $data['signing_secret'] ) ) {
			$this->notices->add(
				'error',
				/* translators: %s: error returned by DisputeGuard. */
				sprintf( __( 'DisputeGuard could not complete the connection: %s', 'disputeguard' ), $response->ok() ? __( 'incomplete credentials returned.', 'disputeguard' ) : $response->summary() )
			);
			$this->redirect_to_settings();
		}

		$this->settings->save_credentials( (string) $data['token'], (string) $data['signing_secret'] );
		if ( isset( $data['source'] ) && is_array( $data['source'] ) ) {
			$this->settings->save_source( $data['source'] );
		}

		$this->after_connect();
		$this->redirect_to_settings();
	}

	/**
	 * Advanced: paste a source token and signing secret created in the dashboard.
	 */
	public function manual_connect(): void {
		$this->guard( 'disputeguard_manual_connect' );
		$this->require_consent();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in guard().
		$token  = isset( $_POST['disputeguard_token'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['disputeguard_token'] ) ) ) : '';
		$secret = isset( $_POST['disputeguard_signing_secret'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['disputeguard_signing_secret'] ) ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( ! preg_match( '/^dg_(live|test)_[A-Za-z0-9_\-]+$/', $token ) ) {
			$this->notices->add( 'error', __( 'That does not look like a DisputeGuard source token (it should start with dg_live_ or dg_test_).', 'disputeguard' ) );
			$this->redirect_to_settings();
		}
		if ( ! preg_match( '/^whsec_[A-Za-z0-9_\-]+$/', $secret ) ) {
			$this->notices->add( 'error', __( 'That does not look like a DisputeGuard signing secret (it should start with whsec_).', 'disputeguard' ) );
			$this->redirect_to_settings();
		}

		$response = $this->client->get_source( $token );
		if ( ! $response->ok() ) {
			/* translators: %s: error returned by DisputeGuard. */
			$this->notices->add( 'error', sprintf( __( 'DisputeGuard rejected the token: %s', 'disputeguard' ), $response->summary() ) );
			$this->redirect_to_settings();
		}

		$this->settings->save_credentials( $token, $secret );
		$this->settings->save_source( $response->data() );
		$this->after_connect();
		$this->redirect_to_settings();
	}

	/**
	 * Disconnect: detach the callback URL (best effort), forget credentials, cancel queued jobs.
	 */
	public function disconnect(): void {
		$this->guard( 'disputeguard_disconnect' );

		if ( $this->settings->is_connected() ) {
			$this->client->update_source( array( 'callback_url' => null ) );
		}

		$this->settings->clear_credentials();
		$this->queue->cancel_all();
		$this->logger->info( 'Disconnected from DisputeGuard.' );
		$this->notices->add( 'success', __( 'Disconnected from DisputeGuard. Store data is no longer being sent.', 'disputeguard' ) );
		$this->redirect_to_settings();
	}

	/**
	 * PATCH /source with this store's callback URL, capabilities and versions.
	 */
	public function register_source(): Response {
		$response = $this->client->update_source( self::source_attributes() );
		if ( $response->ok() ) {
			$this->settings->save_source( $response->data() );
			delete_transient( self::STATUS_CACHE );
		}
		return $response;
	}

	/**
	 * SourceUpdate payload.
	 *
	 * @return array<string, mixed>
	 */
	public static function source_attributes(): array {
		$attributes = array(
			'name'             => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'callback_url'     => Config::callback_url(),
			'capabilities'     => array( 'orders', 'events', 'runtime_evidence' ),
			'platform_version' => defined( 'WC_VERSION' ) ? (string) WC_VERSION : '',
			'plugin_version'   => Config::version(),
		);

		/**
		 * Filters the attributes sent with PATCH /source.
		 *
		 * @param array $attributes SourceUpdate.
		 */
		return (array) apply_filters( 'disputeguard_source_attributes', $attributes );
	}

	/**
	 * Connection status via GET /source, cached for five minutes.
	 *
	 * @param bool $force Bypass the cache.
	 * @return array{ok: bool, source: array, error: string, checked_at: int}
	 */
	public function status( bool $force = false ): array {
		if ( ! $this->settings->is_connected() ) {
			return array(
				'ok'         => false,
				'source'     => array(),
				'error'      => '',
				'checked_at' => 0,
			);
		}

		$cached = $force ? false : get_transient( self::STATUS_CACHE );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$response = $this->client->get_source();
		$status   = array(
			'ok'         => $response->ok(),
			'source'     => $response->ok() ? $response->data() : $this->settings->source(),
			'error'      => $response->ok() ? '' : $response->summary(),
			'checked_at' => time(),
		);
		if ( $response->ok() ) {
			$this->settings->save_source( $response->data() );
		}

		set_transient( self::STATUS_CACHE, $status, 5 * MINUTE_IN_SECONDS );
		return $status;
	}

	/**
	 * Shared post-connect steps.
	 */
	private function after_connect(): void {
		delete_transient( self::STATUS_CACHE );
		$response = $this->register_source();

		if ( $response->ok() ) {
			$this->notices->add( 'success', __( 'Connected to DisputeGuard. New orders and activity will now sync automatically. Run a backfill to sync the last 180 days of orders.', 'disputeguard' ) );
		} else {
			$this->notices->add(
				'warning',
				/* translators: %s: error returned by DisputeGuard. */
				sprintf( __( 'Connected, but the callback URL could not be registered (%s). Runtime evidence requests may not reach this store until this succeeds; use "Refresh status" to retry.', 'disputeguard' ), $response->summary() )
			);
		}
	}

	/**
	 * Nothing leaves the store until a store manager ticks the consent box (wordpress.org guideline 7):
	 * without it, stop with a notice; with it, record who agreed and when.
	 */
	private function require_consent(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard().
		$agreed = isset( $_POST['disputeguard_consent'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['disputeguard_consent'] ) );
		if ( ! $agreed ) {
			$this->notices->add( 'error', __( 'Tick the box to agree to send this store\'s data to DisputeGuard, then connect again.', 'disputeguard' ) );
			$this->redirect_to_settings();
		}
		$this->settings->record_consent( get_current_user_id() );
	}

	/**
	 * Capability + nonce check for admin-post actions.
	 *
	 * @param string $action Nonce action.
	 */
	private function guard( string $action ): void {
		if ( ! current_user_can( Config::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to manage DisputeGuard.', 'disputeguard' ), 403 );
		}
		check_admin_referer( $action );
	}

	/**
	 * Redirect to the settings page and stop.
	 */
	private function redirect_to_settings(): void {
		wp_safe_redirect( Config::settings_url() );
		exit;
	}
}
