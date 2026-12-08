<?php

namespace SoftTent\TodoX\Api\Controllers;

defined( 'ABSPATH' ) || exit;

use SoftTent\TodoX\Abstracts\RestApi;
use SoftTent\TodoX\Helpers\Keys;
use SoftTent\TodoX\Notifications\Mailer;

/**
 * REST controller for plugin settings.
 *
 * Routes:
 *   GET  /todox/v1/settings
 *   PUT  /todox/v1/settings
 *   POST /todox/v1/settings/test-email
 *
 * @since 0.1.0
 */
class SettingsController extends RestApi {

	protected $base = 'settings';

	/**
	 * Placeholder returned instead of the stored SMTP password. When the
	 * client sends it back unchanged, the stored password is preserved.
	 */
	private const PASSWORD_MASK = '********';

	public function routes(): void {
		register_rest_route(
            $this->namespace, '/' . $this->base, [
				[
					'methods' => 'GET',
					'callback' => [ $this, 'index' ],
					'permission_callback' => [ $this, 'is_admin' ],
				],
				[
					'methods' => 'PUT',
					'callback' => [ $this, 'update' ],
					'permission_callback' => [ $this, 'is_admin' ],
				],
			]
        );

		register_rest_route(
            $this->namespace, '/' . $this->base . '/test-email', [
				[
					'methods' => 'POST',
					'callback' => [ $this, 'test_email' ],
					'permission_callback' => [ $this, 'is_admin' ],
				],
			]
        );
	}

	private function defaults(): array {
		return [
			'tasks_per_page'         => 25,
			'keep_data_on_uninstall' => true,
			'live_chat_support'      => true,
			'email_notifications'    => true,
			'smtp_enabled'           => false,
			'smtp_host'              => '',
			'smtp_port'              => 587,
			'smtp_encryption'        => 'tls',
			'smtp_username'          => '',
			'smtp_password'          => '',
			'smtp_from_email'        => '',
			'smtp_from_name'         => '',
		];
	}

	public function index( \WP_REST_Request $_request ): \WP_REST_Response {
		return $this->ok( $this->mask_password( array_merge( $this->defaults(), get_option( Keys::SETTINGS, [] ) ) ) );
	}

	public function update( \WP_REST_Request $req ): \WP_REST_Response {
		$params   = $req->get_params();
		$settings = array_merge( $this->defaults(), get_option( Keys::SETTINGS, [] ) );

		$bool_keys = [ 'email_notifications', 'keep_data_on_uninstall', 'live_chat_support', 'smtp_enabled' ];

		$allowed = apply_filters(
            'st_todox_allowed_settings_keys', [
				'date_format',
				'week_start',
				'tasks_per_page',
				'default_priority',
				'email_notifications',
				'keep_data_on_uninstall',
				'live_chat_support',
				'smtp_enabled',
				'smtp_host',
				'smtp_port',
				'smtp_encryption',
				'smtp_username',
				'smtp_password',
				'smtp_from_email',
				'smtp_from_name',
			]
        );

		foreach ( $allowed as $key ) {
			if ( ! array_key_exists( $key, $params ) ) {
				continue;
			}

			if ( in_array( $key, $bool_keys, true ) ) {
				$settings[ $key ] = (bool) filter_var( $params[ $key ], FILTER_VALIDATE_BOOLEAN );
				continue;
			}

			switch ( $key ) {
				case 'tasks_per_page':
					$per_page             = (int) $params[ $key ];
					$settings[ $key ] = ( $per_page >= 5 && $per_page <= 100 ) ? $per_page : 25;
					break;
				case 'smtp_port':
					$port                 = (int) $params[ $key ];
					$settings[ $key ] = ( $port >= 1 && $port <= 65535 ) ? $port : 587;
					break;
				case 'smtp_encryption':
					$value                = sanitize_text_field( $params[ $key ] );
					$settings[ $key ] = in_array( $value, [ 'none', 'ssl', 'tls' ], true ) ? $value : 'tls';
					break;
				case 'smtp_from_email':
					$settings[ $key ] = sanitize_email( $params[ $key ] );
					break;
				case 'smtp_password':
					$value = (string) $params[ $key ];
					// The mask means "unchanged" — keep the stored password.
					if ( self::PASSWORD_MASK !== $value ) {
						$settings[ $key ] = sanitize_text_field( $value );
					}
					break;
				default:
					$settings[ $key ] = sanitize_text_field( $params[ $key ] );
			}
		}

		update_option( Keys::SETTINGS, $settings );

		return $this->ok( $this->mask_password( $settings ), esc_html__( 'Settings saved.', 'softtent-todox' ) );
	}

	/**
	 * Send a test email using the current (saved) mail configuration.
	 *
	 * @since 0.2.0
	 */
	public function test_email( \WP_REST_Request $req ): \WP_REST_Response {
		$to = sanitize_email( (string) ( $req->get_param( 'email' ) ?? '' ) );

		if ( ! $to ) {
			$user = wp_get_current_user();
			$to   = (string) $user->user_email;
		}

		if ( ! is_email( $to ) ) {
			return $this->error( esc_html__( 'Please provide a valid email address.', 'softtent-todox' ) );
		}

		$mailer = new Mailer();

		$sent = $mailer->send(
			$to,
			esc_html__( 'TodoX test email', 'softtent-todox' ),
			esc_html__( 'This is a test email from TodoX. Your email configuration is working correctly.', 'softtent-todox' )
		);

		if ( ! $sent ) {
			$reason = $mailer->last_error();

			return $this->error(
				$reason
					/* translators: %s: mail error message. */
					? sprintf( esc_html__( 'Test email failed: %s', 'softtent-todox' ), $reason )
					: esc_html__( 'Test email failed. Please check your SMTP settings.', 'softtent-todox' ),
				500
			);
		}

		/* translators: %s: recipient email address. */
		return $this->ok( null, sprintf( esc_html__( 'Test email sent to %s.', 'softtent-todox' ), $to ) );
	}

	/**
	 * Replace the stored SMTP password with a mask before output.
	 *
	 * @param array<string, mixed> $settings Settings array.
	 * @return array<string, mixed>
	 */
	private function mask_password( array $settings ): array {
		if ( ! empty( $settings['smtp_password'] ) ) {
			$settings['smtp_password'] = self::PASSWORD_MASK;
		}

		return $settings;
	}
}
