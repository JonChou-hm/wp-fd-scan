<?php
/**
 * SiteLang commercial licensing client.
 *
 * This client contains customer-installation functionality only. License
 * issuance, plan configuration, provider credentials and owner operations live
 * in the separate SiteLang control plane.
 *
 * @package SiteLangWC
 */

namespace SiteLangWC;

defined( 'ABSPATH' ) || exit;

final class License_Manager {
	const DEFAULT_ENDPOINT = 'https://service.sitelang.pro/api/v1';
	const DEFAULT_STOREFRONT_URL = 'https://sitelang.pro';
	const HEARTBEAT_RECURRENCE = 'sitelang_every_ten_minutes';

	/** @var Languages */
	private $languages;

	public function __construct( Languages $languages ) {
		$this->languages = $languages;
	}

	/** Register customer-site hooks only. */
	public function init() {
		add_filter( 'wp_add_privacy_policy_content', array( $this, 'privacy_policy_content' ) );
		if ( $this->is_activated() && $this->has_service_consent() ) {
			$this->start_heartbeat_schedule();
		} else {
			wp_clear_scheduled_hook( 'sitelang_license_heartbeat' );
		}
		if ( is_admin() ) {
			add_action( 'admin_menu', array( $this, 'admin_menu' ), 30 );
			add_action( 'admin_init', array( $this, 'handle_admin_actions' ) );
			add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		}
	}

	/** Register a bounded validation interval for plan changes. */
	public function cron_schedules( $schedules ) {
		$schedules[ self::HEARTBEAT_RECURRENCE ] = array(
			'interval' => 10 * MINUTE_IN_SECONDS,
			'display'  => __( 'SiteLang ten-minute license validation', 'sitelang' ),
		);
		return $schedules;
	}

	public function privacy_policy_content( $content ) {
		$content .= '<h2>' . esc_html__( 'SiteLang', 'sitelang' ) . '</h2>';
		$content .= '<p>' . esc_html__( 'SiteLang stores language settings, translation mappings, and translated WordPress content on this site. Local language, manual translation, URL, switcher, SEO, sitemap, feed, menu, and XLIFF features do not require a SiteLang account.', 'sitelang' ) . '</p>';
		$content .= '<p>' . esc_html__( 'If an administrator connects a SiteLang account, the plugin sends the activation code, account email, site URL and name, plugin version, and a site identifier to service.sitelang.pro. Periodic service validation sends WordPress, WooCommerce and PHP versions, locale, language/content counts, queue counts, license revision, and safe status codes. These requests occur only after the administrator accepts the service disclosure. An administrator may separately request the public plan catalog; that request contains no site, account, or translation fields, although the service may receive ordinary network metadata such as the requesting server IP. Disconnecting sends an authenticated installation-release request without translation content, then clears local credentials and stops future validation; existing local content remains available.', 'sitelang' ) . '</p>';
		$content .= '<p>' . esc_html__( 'When an administrator requests managed AI translation, selected source text and translation instructions are sent to SiteLang and forwarded to OpenAI. SiteLang usage and completed-response records are scheduled for deletion after 30 days. Provider records, infrastructure logs, backups, and support records can follow different retention schedules. This plugin does not include source text in routine license heartbeats.', 'sitelang' ) . ' <a href="' . esc_url( 'https://sitelang.pro/privacy/' ) . '">' . esc_html__( 'SiteLang Privacy Policy', 'sitelang' ) . '</a>.</p>';
		return $content;
	}

	/** Replace the legacy daily event without creating duplicate heartbeat jobs. */
	private function ensure_heartbeat_schedule() {
		$event = wp_get_scheduled_event( 'sitelang_license_heartbeat' );
		if ( $event && self::HEARTBEAT_RECURRENCE === $event->schedule ) {
			return;
		}
		if ( $event ) {
			wp_clear_scheduled_hook( 'sitelang_license_heartbeat' );
		}
		$spread = defined( 'MINUTE_IN_SECONDS' ) ? wp_rand( -3 * MINUTE_IN_SECONDS, 3 * MINUTE_IN_SECONDS ) : 0;
		wp_schedule_event( time() + ( 10 * MINUTE_IN_SECONDS ) + $spread, self::HEARTBEAT_RECURRENCE, 'sitelang_license_heartbeat' );
	}

	/** Schedule validation only after an explicit, consented connection. */
	private function start_heartbeat_schedule() {
		add_filter( 'cron_schedules', array( $this, 'cron_schedules' ) );
		add_action( 'sitelang_license_heartbeat', array( $this, 'heartbeat' ) );
		$this->ensure_heartbeat_schedule();
	}

	/** Load the shared admin styling on the separate License submenu. */
	public function enqueue_admin_assets( $hook ) {
		if ( 'sitelang_page_sitelang-license' === $hook ) {
			wp_enqueue_style( 'sitelang-admin', SITELANG_URL . 'assets/css/admin.css', array(), SITELANG_VERSION );
			wp_enqueue_style( 'sitelang-admin-overview', SITELANG_URL . 'assets/css/admin-overview.css', array( 'sitelang-admin' ), (string) filemtime( SITELANG_PATH . 'assets/css/admin-overview.css' ) );
			wp_enqueue_style( 'sitelang-admin-brand', SITELANG_URL . 'assets/css/admin-brand.css', array( 'sitelang-admin-overview' ), (string) filemtime( SITELANG_PATH . 'assets/css/admin-brand.css' ) );
			wp_enqueue_style( 'sitelang-admin-design-system', SITELANG_URL . 'assets/css/admin-design-system.css', array( 'sitelang-admin-brand' ), (string) filemtime( SITELANG_PATH . 'assets/css/admin-design-system.css' ) );
			wp_enqueue_style( 'sitelang-license', SITELANG_URL . 'assets/css/license.css', array( 'sitelang-admin' ), SITELANG_VERSION );
			wp_enqueue_script( 'sitelang-license', SITELANG_URL . 'assets/js/license.js', array(), SITELANG_VERSION, true );
		}
	}

	/** @return string */
	public function get_endpoint() {
		$constant = defined( 'SITELANG_LICENSE_SERVICE_URL' ) ? (string) SITELANG_LICENSE_SERVICE_URL : '';
		$legacy   = (string) get_option( 'sitelang_license_endpoint', '' );
		$value    = $constant ? $constant : $legacy;
		$value    = untrailingslashit( esc_url_raw( trim( $value ) ) );
		$host     = wp_parse_url( $value, PHP_URL_HOST );
		$local_host = in_array( strtolower( (string) $host ), array( '127.0.0.1', 'localhost', 'host.docker.internal' ), true );
		$local      = $constant && defined( 'WP_DEBUG' ) && WP_DEBUG && $local_host;
		$approved   = 'service.sitelang.pro' === strtolower( (string) $host ) && 'https' === strtolower( (string) wp_parse_url( $value, PHP_URL_SCHEME ) );
		if ( '' === $value || ( ! $approved && ! $local ) ) {
			return self::DEFAULT_ENDPOINT;
		}
		return $value;
	}

	/** Confirm the resolved service URL uses HTTPS (except an explicit debug-local endpoint). */
	private function has_verified_endpoint() {
		$endpoint = $this->get_endpoint();
		$scheme   = wp_parse_url( $endpoint, PHP_URL_SCHEME );
		$host     = wp_parse_url( $endpoint, PHP_URL_HOST );
		$local    = defined( 'SITELANG_LICENSE_SERVICE_URL' ) && defined( 'WP_DEBUG' ) && WP_DEBUG && in_array( strtolower( (string) $host ), array( '127.0.0.1', 'localhost', 'host.docker.internal' ), true );
		return ( 'https' === strtolower( (string) $scheme ) && 'service.sitelang.pro' === strtolower( (string) $host ) ) || $local;
	}

	/** @return array<string,mixed> */
	public function get_license() {
		$value = get_option( 'sitelang_license', array() );
		return is_array( $value ) ? $value : array();
	}

	/** Whether this installation has a currently accepted license record. */
	public function is_activated() {
		$license = $this->get_license();
		return ! empty( $license['active'] ) && in_array( (string) ( $license['status'] ?? '' ), array( 'active', 'grace' ), true );
	}

	public function has_service_consent() {
		return (bool) get_option( 'sitelang_service_consent', false );
	}

	/** Canonical public storefront home URL. */
	public function get_storefront_url() {
		return esc_url_raw( trailingslashit( self::DEFAULT_STOREFRONT_URL ) );
	}

	/** Backward-compatible helper; all plan/account links use the storefront home page. */
	public function get_pricing_url() {
		return $this->get_storefront_url();
	}

	/** @return string */
	public function get_plan_key() {
		$plan = $this->get_current_plan();
		return (string) $plan['slug'];
	}

	/** @return array<string,mixed> */
	public function get_current_plan() {
		$license = $this->get_license();
		$plan    = isset( $license['plan'] ) && is_array( $license['plan'] ) ? $license['plan'] : array();
		return array(
			'slug'     => sanitize_key( (string) ( $plan['slug'] ?? '' ) ),
			'label'    => sanitize_text_field( (string) ( $plan['name'] ?? __( 'Not activated', 'sitelang' ) ) ),
			'features' => isset( $license['features'] ) && is_array( $license['features'] ) ? array_map( 'sanitize_key', $license['features'] ) : array(),
			'models'   => isset( $plan['models'] ) && is_array( $plan['models'] ) ? array_map( 'sanitize_text_field', $plan['models'] ) : array(),
		);
	}

	/** Return only a masked identifier for admin read models. */
	public function get_license_id_for_display() {
		return $this->masked_license_id( (string) ( $this->get_license()['license_id'] ?? '' ) );
	}

	/** @param string $feature @return bool */
	public function has_feature( $feature ) {
		return Plugin::instance()->entitlements->allows( $feature );
	}

	/** @return bool */
	public function is_gateway_active() {
		$license = $this->get_license();
		return ! empty( $license['active'] )
			&& $this->has_service_consent()
			&& ! empty( $license['installation_id'] )
			&& ! empty( $license['site_token'] )
			&& in_array( (string) ( $license['status'] ?? '' ), array( 'active', 'grace' ), true )
			&& $this->within_offline_grace( $license )
			&& ( $this->has_feature( 'ai_translation' ) || $this->has_feature( 'ai_gateway' ) );
	}

	/** @param array<string,mixed> $license @return bool */
	private function within_offline_grace( array $license ) {
		$last_validated = absint( $license['last_validated'] ?? 0 );
		if ( ! $last_validated ) {
			return true;
		}
		$hours = max( 1, absint( $license['offline_grace_hours'] ?? 72 ) );
		return ( time() - $last_validated ) <= $hours * HOUR_IN_SECONDS;
	}

	public function is_online_grace_valid() {
		return $this->within_offline_grace( $this->get_license() );
	}

	public function verify_entitlements( array $snapshot, $site_token ) {
		$provided = isset( $snapshot['signature'] ) ? (string) $snapshot['signature'] : '';
		if ( '' === $provided || '' === (string) $site_token ) {
			return false;
		}
		unset( $snapshot['signature'] );
		$this->sort_recursive( $snapshot );
		$json = wp_json_encode( $snapshot, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		$expected = base64_encode( hash_hmac( 'sha256', (string) $json, (string) $site_token, true ) );
		return hash_equals( $expected, $provided );
	}

	private function sort_recursive( array &$value ) {
		foreach ( $value as &$child ) {
			if ( is_array( $child ) ) {
				$this->sort_recursive( $child );
			}
		}
		unset( $child );
		if ( array() !== $value && array_keys( $value ) !== range( 0, count( $value ) - 1 ) ) {
			ksort( $value, SORT_STRING );
		}
	}

	/**
	 * Sends the code once and persists only the returned installation identity.
	 *
	 * @param string $key Activation code.
	 * @param string $email Purchase account email.
	 * @return true|\WP_Error
	 */
	public function activate( $key, $email, $service_consent = false ) {
		$key = sanitize_text_field( (string) $key );
		$email = sanitize_email( (string) $email );
		if ( '' === $key ) {
			return new \WP_Error( 'sitelang_license_key_missing', __( 'Enter an activation code.', 'sitelang' ) );
		}
		if ( ! is_email( $email ) ) {
			return new \WP_Error( 'sitelang_license_email_missing', __( 'Enter the email address used for your SiteLang account or purchase.', 'sitelang' ) );
		}
		if ( ! $service_consent ) {
			return new \WP_Error( 'sitelang_service_consent_required', __( 'Review and accept the SiteLang service data disclosure before connecting an account.', 'sitelang' ) );
		}
		if ( ! $this->has_verified_endpoint() ) {
			return new \WP_Error( 'sitelang_license_service_unconfigured', __( 'This SiteLang build does not yet have a verified licensing service address. Contact SiteLang support; do not enter a server URL yourself.', 'sitelang' ) );
		}
		$response = wp_remote_post(
			$this->get_endpoint() . '/licenses/activate',
			array(
				'timeout' => 5,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( $this->site_identity() + array( 'code' => $key, 'email' => strtolower( $email ) ) ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return new \WP_Error( 'sitelang_license_unreachable', __( 'SiteLang could not reach the licensing service. Existing content remains available; try again shortly.', 'sitelang' ) );
		}
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( wp_remote_retrieve_response_code( $response ) >= 300 || empty( $data['data'] ) || ! is_array( $data['data'] ) ) {
			$message = is_array( $data ) && ! empty( $data['error']['message'] ) ? sanitize_text_field( (string) $data['error']['message'] ) : __( 'The activation code was not accepted.', 'sitelang' );
			return new \WP_Error( 'sitelang_license_activation_failed', $message );
		}
		$license = $this->normalize_license( $data['data'] );
		if ( empty( $license['site_token'] ) || empty( $license['installation_id'] ) ) {
			return new \WP_Error( 'sitelang_license_activation_incomplete', __( 'The licensing service returned an incomplete installation identity. Please contact SiteLang support.', 'sitelang' ) );
		}
		if ( ! $this->verify_entitlements( (array) ( $data['data']['entitlements'] ?? array() ), (string) $license['site_token'] ) ) {
			return new \WP_Error( 'sitelang_entitlements_invalid', __( 'The licensing service returned an invalid entitlement signature.', 'sitelang' ) );
		}
		$license['entitlements'] = $data['data']['entitlements'];
		update_option( 'sitelang_license', $license, false );
		update_option( 'sitelang_service_consent', time(), false );
		$this->start_heartbeat_schedule();
		return true;
	}

	/** @return true|\WP_Error */
	public function deactivate() {
		$license = $this->get_license();
		wp_clear_scheduled_hook( 'sitelang_license_heartbeat' );
		if ( empty( $license['installation_id'] ) || empty( $license['site_token'] ) ) {
			delete_option( 'sitelang_license' );
			delete_option( 'sitelang_service_consent' );
			return true;
		}
		$response = $this->authenticated_request( 'POST', '/installations/' . rawurlencode( (string) $license['installation_id'] ) . '/deactivate', array(), 5 );
		delete_option( 'sitelang_license' );
		delete_option( 'sitelang_service_consent' );
		if ( is_wp_error( $response ) ) {
			return new \WP_Error( 'sitelang_local_disconnect_complete', __( 'This site cleared its local SiteLang credentials and stopped service requests, but the service could not confirm release of the activation. The installation may remain assigned until SiteLang support or an owner releases it.', 'sitelang' ), $response->get_error_data() );
		}
		return true;
	}

	/** @param array<string,mixed> $body @param int $timeout @return array<string,mixed>|\WP_Error */
	public function proxy_request( array $body, $timeout = 90, $operation = 'translate_content' ) {
		if ( ! $this->is_gateway_active() ) {
			return new \WP_Error( 'sitelang_license_inactive', __( 'Managed AI is unavailable because this SiteLang installation is not active or its validation grace period has elapsed. Existing translated content is unaffected.', 'sitelang' ) );
		}
		$operation = isset( $body['sitelang_operation'] ) ? sanitize_key( (string) $body['sitelang_operation'] ) : sanitize_key( $operation );
		unset( $body['sitelang_operation'] );
		return $this->authenticated_request(
			'POST',
			'/gateway/translation-jobs',
			array(
				'operation'       => $operation,
				'model'           => sanitize_text_field( (string) ( $body['model'] ?? '' ) ),
				'request'         => $body,
				'idempotency_key' => hash( 'sha256', wp_json_encode( $body ) ),
			),
			max( 20, min( 120, absint( $timeout ) ) )
		);
	}

	/** Low-frequency validation/presence update. Never runs on frontend views. */
	public function heartbeat() {
		$license = $this->get_license();
		if ( empty( $license['installation_id'] ) || empty( $license['site_token'] ) ) {
			return new \WP_Error( 'sitelang_license_missing', __( 'This SiteLang installation is not activated.', 'sitelang' ) );
		}
		if ( ! $this->has_service_consent() ) {
			return new \WP_Error( 'sitelang_service_consent_required', __( 'Review and accept the SiteLang service data disclosure before refreshing this installation.', 'sitelang' ) );
		}
		$identity = $this->site_identity();
		$response = $this->authenticated_request( 'POST', '/installations/' . rawurlencode( (string) $license['installation_id'] ) . '/heartbeat', $identity + $this->telemetry_payload( $license ), 5, array( 'If-None-Match' => 'W/"sitelang-' . sanitize_text_field( (string) ( $license['license_id'] ?? '' ) ) . '-' . absint( $license['applied_revision'] ?? 0 ) . '"' ) );
		if ( is_wp_error( $response ) ) {
			$license['last_error_code'] = sanitize_key( $response->get_error_code() );
			$license['sync_state']      = 409 === absint( $response->get_error_data() ) ? 'site_moved' : 'stale';
			update_option( 'sitelang_license', $license, false );
			$status_code = absint( $response->get_error_data() );
			if ( in_array( $status_code, array( 401, 403 ), true ) ) {
				$license['status'] = 'revoked';
				$license['active'] = 0;
				$license['last_validated'] = time();
				update_option( 'sitelang_license', $license, false );
				wp_clear_scheduled_hook( 'sitelang_license_heartbeat' );
			}
			return $response;
		}
		if ( ! empty( $response['not_modified'] ) ) {
			$license['last_validated'] = time();
			$license['sync_state'] = 'active';
			$license['last_error_code'] = '';
			update_option( 'sitelang_license', $license, false );
			return true;
		}
		if ( empty( $response['data'] ) || ! is_array( $response['data'] ) ) {
			return new \WP_Error( 'sitelang_license_invalid_response', __( 'The licensing service returned an incomplete validation response.', 'sitelang' ) );
		}
		$data = $response['data'];
		$license['pending_commands'] = array_values( array_filter( array_map( 'sanitize_text_field', wp_list_pluck( (array) ( $data['commands'] ?? array() ), 'id' ) ) ) );
		$license['status']              = sanitize_key( (string) ( $data['license_status'] ?? $license['status'] ?? '' ) );
		$license['last_validated']      = time();
		$license['offline_grace_hours'] = max( 1, absint( $data['offline_grace_hours'] ?? $license['offline_grace_hours'] ?? 72 ) );
		if ( isset( $data['plan'] ) && is_array( $data['plan'] ) ) {
			$license['plan']     = $this->sanitize_plan( $data['plan'] );
			$license['features'] = $license['plan']['features'];
		}
		if ( ! empty( $data['entitlements'] ) && is_array( $data['entitlements'] ) && $this->verify_entitlements( $data['entitlements'], (string) $license['site_token'] ) ) {
			$incoming_revision = absint( $data['entitlements']['revision'] ?? 0 );
			$current_revision  = absint( $license['entitlements']['revision'] ?? 0 );
			if ( $incoming_revision >= $current_revision ) {
				$license['entitlements'] = $data['entitlements'];
				if ( array_key_exists( 'expires_at', $data['entitlements'] ) ) {
					$license['renewal_at'] = sanitize_text_field( (string) ( $data['entitlements']['expires_at'] ?? '' ) );
				}
				$license['sync_state']   = 'active';
				$license['last_error_code'] = '';
				$license['applied_revision'] = $incoming_revision;
			}
		}
		$license['active'] = in_array( $license['status'], array( 'active', 'grace' ), true ) ? 1 : 0;
		update_option( 'sitelang_license', $license, false );
		return true;
	}

	/** @param array<string,mixed> $license @return array<string,mixed> */
	private function telemetry_payload( array $license ) {
		$mapping = Plugin::instance()->mapping;
		$mapping_count = 0;
		foreach ( array( 'page', 'post', 'product' ) as $type ) {
			$mapping_count += (int) $mapping->count_originals_by_type( $type );
		}
		$queued = 0;
		if ( function_exists( 'as_get_scheduled_actions' ) && class_exists( '\\ActionScheduler_Store' ) ) {
			$actions = as_get_scheduled_actions( array( 'hook' => 'sitelang_process_translation_step', 'status' => \ActionScheduler_Store::STATUS_PENDING, 'per_page' => 1 ) );
			$queued = is_array( $actions ) ? count( $actions ) : 0;
		}
		return array(
			'wp_version'       => get_bloginfo( 'version' ),
			'wc_version'       => defined( 'WC_VERSION' ) ? WC_VERSION : null,
			'php_version'      => PHP_VERSION,
			'locale'           => function_exists( 'determine_locale' ) ? determine_locale() : get_locale(),
			'language_count'   => count( $this->languages->get_enabled_codes() ),
			'mapping_count'    => $mapping_count,
			'queued_jobs'      => $queued,
			'failed_jobs_24h'  => 0,
			'applied_revision' => absint( $license['applied_revision'] ?? ( $license['entitlements']['revision'] ?? 0 ) ),
			'last_error_code'  => sanitize_key( (string) ( $license['last_error_code'] ?? '' ) ),
			'acked_commands'   => array_values( array_filter( array_map( 'sanitize_text_field', (array) ( $license['pending_commands'] ?? array() ) ) ) ),
		);
	}

	public function admin_menu() {
		add_submenu_page( 'sitelang-wc', __( 'License', 'sitelang' ), __( 'License', 'sitelang' ), 'manage_options', 'sitelang-license', array( $this, 'render_admin_page' ) );
	}

	public function handle_admin_actions() {
		if ( ! current_user_can( 'manage_options' ) || empty( $_POST['sitelang_license_action'] ) ) {
			return;
		}
		$action = sanitize_key( wp_unslash( $_POST['sitelang_license_action'] ) );
		if ( 'activate_license' === $action ) {
			check_admin_referer( 'sitelang_license_activate' );
			$consent = isset( $_POST['sitelang_service_consent'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['sitelang_service_consent'] ) );
			$key     = isset( $_POST['license_key'] ) && is_string( $_POST['license_key'] ) ? sanitize_text_field( wp_unslash( $_POST['license_key'] ) ) : '';
			$email   = isset( $_POST['license_email'] ) && is_string( $_POST['license_email'] ) ? sanitize_email( wp_unslash( $_POST['license_email'] ) ) : '';
			$result  = $this->activate( $key, $email, $consent );
			$return_candidate = isset( $_POST['sitelang_return'] ) && is_string( $_POST['sitelang_return'] ) ? esc_url_raw( wp_unslash( $_POST['sitelang_return'] ) ) : '';
			$return  = $this->allowed_activation_return( $return_candidate );
			if ( ! is_wp_error( $result ) && $return ) {
				wp_safe_redirect( $return );
				exit;
			}
			$this->redirect_admin( is_wp_error( $result ) ? 'activation_failed' : 'activated', is_wp_error( $result ) ? $result->get_error_message() : '' );
		}
		if ( 'deactivate_license' === $action ) {
			check_admin_referer( 'sitelang_license_deactivate' );
			$result = $this->deactivate();
			$this->redirect_admin( is_wp_error( $result ) ? 'deactivation_failed' : 'deactivated', is_wp_error( $result ) ? $result->get_error_message() : '' );
		}
		if ( 'refresh_license' === $action ) {
			check_admin_referer( 'sitelang_license_refresh' );
			if ( ! $this->has_service_consent() ) {
				$consent = isset( $_POST['sitelang_service_consent'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['sitelang_service_consent'] ) );
				if ( ! $consent ) {
					$this->redirect_admin( 'refresh_failed', __( 'Review and accept the SiteLang service data disclosure before refreshing this installation.', 'sitelang' ) );
				}
				update_option( 'sitelang_service_consent', time(), false );
			}
			$this->start_heartbeat_schedule();
			$result = $this->heartbeat();
			$this->redirect_admin( is_wp_error( $result ) ? 'refresh_failed' : 'refreshed', is_wp_error( $result ) ? $result->get_error_message() : '' );
		}
		if ( 'load_plan_catalog' === $action ) {
			check_admin_referer( 'sitelang_load_plan_catalog' );
			$result = $this->load_public_plan_catalog();
			$this->redirect_admin( is_wp_error( $result ) ? 'catalog_failed' : 'catalog_loaded', is_wp_error( $result ) ? $result->get_error_message() : '' );
		}
	}

	/** Limit form return URLs to the local first-run setup screen. */
	private function allowed_activation_return( $candidate ) {
		$candidate = wp_validate_redirect( esc_url_raw( (string) $candidate ), '' );
		if ( '' === $candidate ) {
			return '';
		}
		$target = wp_parse_url( $candidate );
		$admin  = wp_parse_url( admin_url( 'admin.php' ) );
		$query  = array();
		if ( ! is_array( $target ) || ! is_array( $admin ) || empty( $target['path'] ) || $target['path'] !== $admin['path'] ) {
			return '';
		}
		if ( isset( $target['host'] ) && isset( $admin['host'] ) && strtolower( $target['host'] ) !== strtolower( $admin['host'] ) ) {
			return '';
		}
		if ( isset( $target['query'] ) ) {
			parse_str( $target['query'], $query );
		}
		return isset( $query['page'], $query['tab'] ) && 'sitelang-wc' === $query['page'] && 'setup' === $query['tab']
			? admin_url( 'admin.php?page=sitelang-wc&tab=setup' )
			: '';
	}

	/** Fetch the public plan list only after an administrator requests it. */
	private function load_public_plan_catalog() {
		$response = wp_remote_get( $this->get_endpoint() . '/plans', array( 'timeout' => 5, 'headers' => array( 'Accept' => 'application/json' ) ) );
		if ( is_wp_error( $response ) ) {
			return new \WP_Error( 'sitelang_plan_catalog_unavailable', __( 'The SiteLang plan catalog could not be reached. No site or account information was sent.', 'sitelang' ) );
		}
		if ( 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return new \WP_Error( 'sitelang_plan_catalog_unavailable', __( 'The SiteLang service did not return its public plan catalog.', 'sitelang' ) );
		}
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		$plans = $data['data']['plans'] ?? null;
		if ( ! is_array( $plans ) ) {
			return new \WP_Error( 'sitelang_plan_catalog_invalid', __( 'The SiteLang service returned an invalid plan catalog.', 'sitelang' ) );
		}
		$clean = array();
		foreach ( $plans as $plan ) {
			if ( ! is_array( $plan ) ) { continue; }
			$ai = isset( $plan['managed_ai'] ) && is_array( $plan['managed_ai'] ) ? $plan['managed_ai'] : array();
			$clean[] = array(
				'code' => sanitize_key( (string) ( $plan['code'] ?? '' ) ),
				'name' => sanitize_text_field( (string) ( $plan['name'] ?? '' ) ),
				'description' => sanitize_text_field( (string) ( $plan['description'] ?? '' ) ),
				'price_minor' => absint( $plan['price_minor'] ?? 0 ),
				'currency' => strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) ( $plan['currency'] ?? 'USD' ) ) ),
				'billing_period' => sanitize_key( (string) ( $plan['billing_period'] ?? 'month' ) ),
				'ai_included' => ! empty( $ai['included'] ),
				'ai_tokens' => absint( $ai['monthly_token_limit'] ?? 0 ),
				'ai_sites' => absint( $ai['connected_sites'] ?? 0 ),
				'ai_models' => array_values( array_filter( array_map( 'sanitize_text_field', (array) ( $ai['models'] ?? array() ) ) ) ),
			);
		}
		update_option( 'sitelang_managed_ai_plan_catalog', array( 'fetched_at' => time(), 'plans' => $clean ), false );
		return true;
	}

	public function render_admin_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage this license.', 'sitelang' ) );
		}
		$license = $this->get_license();
		$notice  = isset( $_GET['sitelang_license_notice'] ) ? sanitize_key( wp_unslash( $_GET['sitelang_license_notice'] ) ) : '';
		$message = isset( $_GET['sitelang_license_message'] ) ? sanitize_text_field( wp_unslash( $_GET['sitelang_license_message'] ) ) : '';
		$active  = $this->is_activated();
		?>
		<div class="wrap sitelang-admin sitelang-license-page sitelang-app-shell sitelang-app-shell--overview">
		<h1 class="screen-reader-text"><?php esc_html_e( 'SiteLang license', 'sitelang' ); ?></h1>
		<header class="sitelang-product-header"><a class="sitelang-product-brand" href="<?php echo esc_url( admin_url( 'admin.php?page=sitelang-wc' ) ); ?>"><img src="<?php echo esc_url( SITELANG_URL . 'assets/images/sitelang-header-logo.svg' ); ?>" alt="SiteLang" /></a><?php Plugin::instance()->admin->render_section_navigation( 'license' ); ?></header>
		<main class="sitelang-workspace sitelang-reference-page">
		<header class="sitelang-reference-page-heading"><div><span><?php esc_html_e( 'SiteLang workspace', 'sitelang' ); ?></span><h2><?php esc_html_e( 'Managed AI service', 'sitelang' ); ?></h2><p><?php esc_html_e( 'Local translations work without an account. Connect an account here only to use the paid managed AI service.', 'sitelang' ); ?></p></div></header>
		<?php if ( $notice ) : ?><div class="notice <?php echo esc_attr( in_array( $notice, array( 'activation_failed', 'deactivation_failed', 'refresh_failed', 'catalog_failed' ), true ) ? 'notice-error' : 'notice-success' ); ?> inline" role="status"><p><?php echo esc_html( $message ?: ( 'activated' === $notice ? __( 'This WordPress site is activated.', 'sitelang' ) : ( 'refreshed' === $notice ? __( 'The current plan and signed entitlements were refreshed from SiteLang.', 'sitelang' ) : ( 'catalog_loaded' === $notice ? __( 'Current plans loaded from SiteLang.', 'sitelang' ) : __( 'This WordPress site is deactivated.', 'sitelang' ) ) ) ) ); ?></p></div><?php endif; ?>
		<?php if ( ! $active ) : ?><section class="sitelang-panel"><h2><?php esc_html_e( 'Connect managed AI', 'sitelang' ); ?></h2><p><?php esc_html_e( 'Account connection is optional and only enables the hosted AI service. All local plugin features work without activation.', 'sitelang' ); ?></p><?php $this->render_activation_form( 'sitelang-license-dialog' ); ?></section><?php endif; ?>
		<section class="sitelang-panel sitelang-license-status"><p class="sitelang-lead"><?php esc_html_e( 'Subscriptions apply only to managed AI. Local SiteLang translations and features remain free and unlimited on every plan.', 'sitelang' ); ?></p>
		<table class="widefat striped sitelang-license-table"><tbody><tr><th><?php esc_html_e( 'Status', 'sitelang' ); ?></th><td><?php echo esc_html( $active ? __( 'Active', 'sitelang' ) : __( 'Not activated', 'sitelang' ) ); ?></td></tr><tr><th><?php esc_html_e( 'Plan', 'sitelang' ); ?></th><td><?php echo esc_html( $this->get_current_plan()['label'] ); ?></td></tr><tr><th><?php esc_html_e( 'License identifier', 'sitelang' ); ?></th><td><?php echo esc_html( $this->masked_license_id( (string) ( $license['license_id'] ?? '' ) ) ?: '—' ); ?></td></tr><tr><th><?php esc_html_e( 'Access ends', 'sitelang' ); ?></th><td><?php echo esc_html( sanitize_text_field( (string) ( $license['renewal_at'] ?? '—' ) ) ); ?></td></tr></tbody></table>
		<?php if ( $active ) : ?><form method="post" class="sitelang-license-refresh-form"><?php wp_nonce_field( 'sitelang_license_refresh' ); ?><input type="hidden" name="sitelang_license_action" value="refresh_license" /><?php if ( ! $this->has_service_consent() ) : ?><label class="sitelang-service-consent"><input type="checkbox" name="sitelang_service_consent" value="1" required /> <?php esc_html_e( 'I authorize SiteLang to send this site’s URL, name, software versions, locale, language/content counts, queue counts, license revision, and safe status codes to service.sitelang.pro for plan validation. No translation content is sent in this request.', 'sitelang' ); ?></label><?php endif; ?><button class="button" type="submit"><?php esc_html_e( 'Refresh plan now', 'sitelang' ); ?></button><span class="description"><?php esc_html_e( 'Automatic validation runs every ten minutes. Use this after an owner changes the plan configuration.', 'sitelang' ); ?></span></form><?php endif; ?>
		</section>
		<?php if ( $active && 'free' === $this->get_plan_key() ) : ?>
			<section class="sitelang-panel sitelang-license-upgrade"><div><h2><?php esc_html_e( 'Need more managed AI capacity?', 'sitelang' ); ?></h2><p><?php esc_html_e( 'Choose a paid managed AI plan on the SiteLang store. Local languages, manual translations, and saved content remain available on every plan.', 'sitelang' ); ?></p></div><?php $pricing_url = $this->get_pricing_url(); if ( $pricing_url ) : ?><a class="button button-primary" href="<?php echo esc_url( $pricing_url ); ?>"><?php esc_html_e( 'View AI plans', 'sitelang' ); ?></a><?php else : ?><button class="button" disabled title="<?php esc_attr_e( 'The SiteLang storefront is not configured for this build.', 'sitelang' ); ?>"><?php esc_html_e( 'View AI plans', 'sitelang' ); ?></button><?php endif; ?></section>
		<?php endif; ?>
		<?php $catalog = get_option( 'sitelang_managed_ai_plan_catalog', array() ); ?>
		<section class="sitelang-panel"><h2><?php esc_html_e( 'Managed AI plans', 'sitelang' ); ?></h2><p><?php esc_html_e( 'Load plan details from the same catalog shown in the SiteLang account and owner dashboard. This public request sends no site, account, or content fields; the service may receive ordinary network metadata such as your server IP.', 'sitelang' ); ?></p><form method="post"><?php wp_nonce_field( 'sitelang_load_plan_catalog' ); ?><input type="hidden" name="sitelang_license_action" value="load_plan_catalog" /><button class="button" type="submit"><?php esc_html_e( 'Load current plans', 'sitelang' ); ?></button></form>
			<?php /* translators: %s is the date and time when the public plan catalog was fetched. */ ?>
			<?php if ( ! empty( $catalog['plans'] ) && is_array( $catalog['plans'] ) ) : ?><p class="description"><?php echo esc_html( sprintf( __( 'Catalog fetched %s.', 'sitelang' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), absint( $catalog['fetched_at'] ?? 0 ) ) ) ); ?></p><table class="widefat striped sitelang-license-catalog-table"><thead><tr><th><?php esc_html_e( 'Plan', 'sitelang' ); ?></th><th><?php esc_html_e( 'Price', 'sitelang' ); ?></th><th><?php esc_html_e( 'Auto translation allowance', 'sitelang' ); ?></th></tr></thead><tbody><?php foreach ( $catalog['plans'] as $plan ) : ?><tr><td><strong><?php echo esc_html( $plan['name'] ); ?></strong><br /><?php echo esc_html( $plan['description'] ); ?></td><td><?php echo esc_html( number_format_i18n( $plan['price_minor'] / 100, 2 ) . ' ' . $plan['currency'] . ' / ' . $plan['billing_period'] ); ?></td><td><?php echo esc_html( $plan['ai_included'] ? number_format_i18n( $plan['ai_tokens'] ) . ' tokens/month · ' . number_format_i18n( $plan['ai_sites'] ) . ' connected sites' : __( 'Not included', 'sitelang' ) ); ?></td></tr><?php endforeach; ?></tbody></table><?php endif; ?>
		<?php $storefront_url = $this->get_storefront_url(); if ( $storefront_url ) : ?><p><a href="<?php echo esc_url( $storefront_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open account and checkout options', 'sitelang' ); ?></a></p><?php endif; ?>
		</section>
		<?php if ( $active ) : ?>
			<section class="sitelang-panel sitelang-license-actions">
				<h2><?php esc_html_e( 'Activate another plan', 'sitelang' ); ?></h2>
				<p><?php esc_html_e( 'Purchased a different tier? Enter the email and code issued for that purchase. Only a service-verified code changes your plan.', 'sitelang' ); ?></p>
				<?php $this->render_activation_form( 'sitelang-license-change' ); ?>
				<hr />
				<h2><?php esc_html_e( 'Deactivate this installation', 'sitelang' ); ?></h2>
				<p><?php esc_html_e( 'Deactivation releases this website without deleting translated content.', 'sitelang' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=sitelang-license' ) ); ?>"><?php wp_nonce_field( 'sitelang_license_deactivate' ); ?><input type="hidden" name="sitelang_license_action" value="deactivate_license" /><button class="button"><?php esc_html_e( 'Deactivate this site', 'sitelang' ); ?></button></form>
			</section>
		<?php endif; ?>
		</main></div>
		<?php
	}

	/** Keep the activation prompt visible on SiteLang screens until activated. */
	public function render_activation_dialog( $notice = '', $message = '' ) {
		if ( $this->is_activated() ) {
			return;
		}
		?>
		<div class="sitelang-license-overlay">
			<div class="sitelang-license-dialog" role="dialog" aria-modal="true" aria-labelledby="sitelang-license-dialog-title" aria-describedby="sitelang-license-dialog-description">
				<span class="sitelang-license-dialog__mark" aria-hidden="true">SL</span>
				<h2 id="sitelang-license-dialog-title"><?php esc_html_e( 'Activate SiteLang', 'sitelang' ); ?></h2>
		<p id="sitelang-license-dialog-description"><?php esc_html_e( 'Connect an account only to use managed AI translation. Local languages, manual translations, translated URLs, and saved content work without an account.', 'sitelang' ); ?></p>
				<?php if ( 'activation_failed' === $notice && $message ) : ?><p class="sitelang-license-dialog__error" role="alert"><?php echo esc_html( $message ); ?></p><?php endif; ?>
				<?php if ( current_user_can( 'manage_options' ) ) : ?>
					<?php $this->render_activation_form( 'sitelang-license-dialog' ); ?>
				<?php else : ?>
					<p class="sitelang-license-dialog__error"><?php esc_html_e( 'A WordPress administrator must activate SiteLang for this website.', 'sitelang' ); ?></p>
				<?php endif; ?>
				<p class="sitelang-license-dialog__footer"><?php $pricing_url = $this->get_pricing_url(); if ( $pricing_url ) : ?><a href="<?php echo esc_url( $pricing_url ); ?>"><?php esc_html_e( 'View plans', 'sitelang' ); ?></a><?php endif; ?><a href="<?php echo esc_url( admin_url( 'index.php' ) ); ?>"><?php esc_html_e( 'Back to WordPress', 'sitelang' ); ?></a></p>
			</div>
		</div>
		<?php
	}

	/** Shared activation form for first activation and later plan changes. */
	public function render_activation_form( $id, $return_url = '' ) {
		?>
		<form class="sitelang-license-form" method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=sitelang-license' ) ); ?>">
			<input type="hidden" name="sitelang_license_action" value="activate_license" />
			<?php if ( $return_url ) : ?><input type="hidden" name="sitelang_return" value="<?php echo esc_attr( esc_url_raw( $return_url ) ); ?>" /><?php endif; ?>
			<?php wp_nonce_field( 'sitelang_license_activate' ); ?>
			<label for="<?php echo esc_attr( $id . '-email' ); ?>"><?php esc_html_e( 'Purchase email', 'sitelang' ); ?></label>
			<input id="<?php echo esc_attr( $id . '-email' ); ?>" name="license_email" type="email" autocomplete="email" required <?php echo 'sitelang-license-dialog' === $id ? 'autofocus' : ''; ?> />
			<label for="<?php echo esc_attr( $id . '-key' ); ?>"><?php esc_html_e( 'Activation code', 'sitelang' ); ?></label>
			<input id="<?php echo esc_attr( $id . '-key' ); ?>" name="license_key" type="password" autocomplete="off" required />
			<label class="sitelang-service-consent"><input type="checkbox" name="sitelang_service_consent" value="1" required /> <?php esc_html_e( 'I authorize SiteLang to send my activation code, account email, site URL and name, plugin version, and a site identifier to service.sitelang.pro to activate and manage this installation. Periodic validation sends software versions, locale, language/content counts, queue counts, and safe status codes. SiteLang retains license and operational records. Managed AI sends selected translation content through SiteLang to OpenAI; content is not included in routine heartbeat data.', 'sitelang' ); ?></label>
			<p class="description"><?php esc_html_e( 'SiteLang schedules deletion of completed AI response records after 30 days. Other operational, backup, and provider records can follow different schedules. Review the service policies before connecting:', 'sitelang' ); ?> <a href="https://sitelang.pro/terms/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Terms of Sale', 'sitelang' ); ?></a> · <a href="https://sitelang.pro/privacy/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Privacy Policy', 'sitelang' ); ?></a>.</p>
			<button class="button button-primary" type="submit"><?php esc_html_e( 'Activate license', 'sitelang' ); ?></button>
		</form>
		<?php
	}

	/** @return array<string,mixed> */
	private function site_identity() {
		$site_url = untrailingslashit( home_url( '/' ) );
		return array( 'site_url' => home_url( '/' ), 'site_name' => get_bloginfo( 'name' ), 'plugin_version' => SITELANG_VERSION, 'site_hash' => hash( 'sha256', $site_url ) );
	}

	/** @param string $method @param string $path @param array<string,mixed> $body @param int $timeout @return array<string,mixed>|\WP_Error */
	private function authenticated_request( $method, $path, array $body, $timeout, array $extra_headers = array() ) {
		$license = $this->get_license();
		if ( empty( $license['installation_id'] ) || empty( $license['site_token'] ) ) {
			return new \WP_Error( 'sitelang_license_missing', __( 'This SiteLang installation is not activated.', 'sitelang' ) );
		}
		$headers = array_merge( array( 'Content-Type' => 'application/json', 'X-SiteLang-Installation' => (string) $license['installation_id'], 'X-SiteLang-Token' => (string) $license['site_token'] ), $extra_headers );
		$response = wp_remote_request( $this->get_endpoint() . $path, array( 'method' => $method, 'timeout' => $timeout, 'headers' => $headers, 'body' => empty( $body ) ? null : wp_json_encode( $body ) ) );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		$status = (int) wp_remote_retrieve_response_code( $response );
		if ( 304 === $status ) {
			return array( 'not_modified' => true );
		}
		if ( $status >= 300 || ! is_array( $data ) ) {
			$message = is_array( $data ) && ! empty( $data['error']['message'] ) ? sanitize_text_field( (string) $data['error']['message'] ) : __( 'The SiteLang service rejected this request.', 'sitelang' );
			return new \WP_Error( 'sitelang_license_service_failed', $message, $status );
		}
		return $data;
	}

	/** @param array<string,mixed> $license @return array<string,mixed> */
	private function normalize_license( array $license ) {
		$plan = isset( $license['plan'] ) && is_array( $license['plan'] ) ? $this->sanitize_plan( $license['plan'] ) : array();
		return array( 'active' => 1, 'status' => sanitize_key( (string) ( $license['status'] ?? 'active' ) ), 'license_id' => sanitize_text_field( (string) ( $license['license_id'] ?? '' ) ), 'installation_id' => sanitize_text_field( (string) ( $license['installation_id'] ?? '' ) ), 'site_token' => sanitize_text_field( (string) ( $license['site_token'] ?? '' ) ), 'plan' => $plan, 'features' => (array) ( $plan['features'] ?? array() ), 'renewal_at' => sanitize_text_field( (string) ( $license['renewal_at'] ?? '' ) ), 'offline_grace_hours' => max( 1, absint( $license['offline_grace_hours'] ?? 72 ) ), 'last_validated' => time() );
	}

	/** @param array<string,mixed> $plan @return array<string,mixed> */
	private function sanitize_plan( array $plan ) {
		return array( 'slug' => sanitize_key( (string) ( $plan['slug'] ?? '' ) ), 'name' => sanitize_text_field( (string) ( $plan['name'] ?? '' ) ), 'features' => isset( $plan['features'] ) && is_array( $plan['features'] ) ? array_values( array_map( 'sanitize_key', $plan['features'] ) ) : array(), 'models' => isset( $plan['models'] ) && is_array( $plan['models'] ) ? array_values( array_map( 'sanitize_text_field', $plan['models'] ) ) : array() );
	}

	/** @param string $notice @param string $message */
	private function redirect_admin( $notice, $message = '' ) {
		$url = add_query_arg( array_filter( array( 'page' => 'sitelang-license', 'sitelang_license_notice' => sanitize_key( $notice ), 'sitelang_license_message' => $message ? rawurlencode( $message ) : '' ) ), admin_url( 'admin.php' ) );
		wp_safe_redirect( $url );
		exit;
	}

	/** @param string $value @return string */
	private function masked_license_id( $value ) {
		if ( strlen( $value ) < 9 ) {
			return '';
		}
		return substr( $value, 0, 4 ) . str_repeat( '•', max( 4, strlen( $value ) - 8 ) ) . substr( $value, -4 );
	}
}
