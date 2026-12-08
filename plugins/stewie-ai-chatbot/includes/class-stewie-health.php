<?php
/**
 * Stewie connection health check.
 *
 * @package Stewie_AI_Chatbot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Checks the saved company ID and this site's allowlist coverage.
 */
class Stewie_Health {

	/**
	 * Health result for the current settings request.
	 *
	 * @var string|null
	 */
	private static $status = null;

	/**
	 * Registers WordPress hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'load-settings_page_' . Stewie_Admin::PAGE_SLUG, array( __CLASS__, 'check_health' ) );
		add_action( 'admin_notices', array( __CLASS__, 'render_notice' ) );
		add_action( 'update_option_' . STEWIE_COMPANY_ID_OPTION, array( __CLASS__, 'clear_cache' ), 10, 0 );
		add_action( 'add_option_' . STEWIE_COMPANY_ID_OPTION, array( __CLASS__, 'clear_cache' ), 10, 0 );
	}

	/**
	 * Runs or retrieves the hourly health check.
	 *
	 * @return void
	 */
	public static function check_health() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$company_id = get_option( STEWIE_COMPANY_ID_OPTION, '' );
		if ( ! is_string( $company_id ) || '' === trim( $company_id ) ) {
			return;
		}

		$company_id   = trim( $company_id );
		$transient_key = self::transient_key( $company_id );
		$cached        = get_transient( $transient_key );

		if ( is_string( $cached ) && in_array( $cached, self::known_statuses(), true ) ) {
			self::$status = $cached;
			return;
		}

		$site_origin = stewie_get_site_origin();
		$health_url  = add_query_arg(
			'co',
			$company_id,
			stewie_get_origin() . '/api/inline-config'
		);
		$response    = wp_remote_get(
			$health_url,
			array(
				'headers' => array( 'Origin' => $site_origin ),
				'timeout' => 10,
			)
		);

		if ( is_wp_error( $response ) ) {
			self::$status = 'unavailable';
		} else {
			$allowed_origin = wp_remote_retrieve_header( $response, 'access-control-allow-origin' );

			if ( ! is_string( $allowed_origin ) || '' === trim( $allowed_origin ) ) {
				self::$status = 'domain_not_allowed';
			} else {
				$data = json_decode( wp_remote_retrieve_body( $response ), true );

				if ( is_array( $data ) && isset( $data['disabled'] ) && true === $data['disabled'] ) {
					self::$status = 'disabled';
				} elseif ( is_array( $data ) && isset( $data['disabled'] ) && false === $data['disabled'] ) {
					self::$status = 'healthy';
				} else {
					self::$status = 'unavailable';
				}
			}
		}

		set_transient( $transient_key, self::$status, HOUR_IN_SECONDS );
	}

	/**
	 * Deletes the cached check for the currently saved company ID.
	 *
	 * @return void
	 */
	public static function clear_cache() {
		$company_id = get_option( STEWIE_COMPANY_ID_OPTION, '' );

		if ( is_string( $company_id ) && '' !== trim( $company_id ) ) {
			delete_transient( self::transient_key( trim( $company_id ) ) );
		}
	}

	/**
	 * Renders an advisory health notice on the Stewie settings screen.
	 *
	 * @return void
	 */
	public static function render_notice() {
		$screen = get_current_screen();
		if ( ! $screen || 'settings_page_' . Stewie_Admin::PAGE_SLUG !== $screen->id ) {
			return;
		}

		if ( 'domain_not_allowed' === self::$status ) {
			$install_url = stewie_get_origin() . '/dashboard/settings/install';
			?>
			<div class="notice notice-warning">
				<p>
					<?php
					printf(
						/* translators: %s: Link to Stewie installation settings. */
						wp_kses_post( __( 'This site is not on the Stewie allowed-websites list. Add it in <a href="%s" target="_blank" rel="noopener noreferrer">Settings -> Install</a>.', 'stewie-ai-chatbot' ) ),
						esc_url( $install_url )
					);
					?>
				</p>
			</div>
			<?php
		} elseif ( 'disabled' === self::$status ) {
			?>
			<div class="notice notice-warning">
				<p>
					<?php esc_html_e( 'Stewie returned a disabled widget for this company ID. The widget may be turned off, expired, or the ID may be unknown.', 'stewie-ai-chatbot' ); ?>
				</p>
			</div>
			<?php
		} elseif ( 'unavailable' === self::$status ) {
			?>
			<div class="notice notice-warning">
				<p>
					<?php esc_html_e( 'Stewie widget health could not be checked right now. The saved connection will continue to load.', 'stewie-ai-chatbot' ); ?>
				</p>
			</div>
			<?php
		}
	}

	/**
	 * Returns all cacheable health states.
	 *
	 * @return string[]
	 */
	private static function known_statuses() {
		return array( 'healthy', 'domain_not_allowed', 'disabled', 'unavailable' );
	}

	/**
	 * Builds a bounded transient key for a company, site, and Stewie origin.
	 *
	 * @param string $company_id Company ID.
	 * @return string
	 */
	private static function transient_key( $company_id ) {
		$context = $company_id . '|' . stewie_get_site_origin() . '|' . stewie_get_origin();

		return STEWIE_HEALTH_TRANSIENT_PREFIX . md5( $context );
	}
}
