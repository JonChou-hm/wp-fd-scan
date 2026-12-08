<?php
namespace DigitrixLabs\PasskeysEmailLinkAccess;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Authentication and Token Management Engine.
 */
class Auth {
	/**
	 * Singleton instance of this class.
	 *
	 * @var Auth
	 */
	private static $instance = null;

	/**
	 * Get the singleton instance.
	 *
	 * @return Auth
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		// Listen for the magic link login trigger
		add_action( 'init', array( $this, 'handle_pe_access_login' ) );

		// Register AJAX endpoints
		add_action( 'wp_ajax_nopriv_dl_pe_access_request', array( $this, 'handle_ajax_request' ) );
		add_action( 'wp_ajax_dl_pe_access_request', array( $this, 'handle_ajax_request' ) );

		// Hook into login authentication flow to optionally block password logins by role
		add_filter( 'authenticate', array( $this, 'block_password_login' ), 30, 3 );
	}

	/**
	 * Handles AJAX request to send a magic login link.
	 */
	public function handle_ajax_request() {
		// 1. Verify CSRF Nonce
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'dl_pe_access_action' ) ) {
			wp_send_json_error( array(
				'message' => __( 'Security verification failed. Please refresh the page and try again.', 'digitrix-labs-passkeys-and-email-link-access' )
			) );
		}

		$settings = get_option( 'digitrix_labs_pe_access_settings', array() );
		$enabled  = isset( $settings['enabled'] ) ? $settings['enabled'] : '1';

		if ( '1' !== $enabled ) {
			wp_send_json_error( array(
				'message' => __( 'Passwordless login is currently disabled by the administrator.', 'digitrix-labs-passkeys-and-email-link-access' )
			) );
		}

		// 2. Honeypot check (if enabled)
		$enable_honeypot = isset( $settings['enable_honeypot'] ) ? $settings['enable_honeypot'] : '1';
		if ( '1' === $enable_honeypot ) {
			// If our honeypot field is filled, it's a bot.
			if ( ! empty( $_POST['dl_pe_access_username_hp'] ) ) {
				// Simulate success to trick the bot
				sleep( 1 );
				wp_send_json_success( array(
					'message' => __( 'A secure login link has been sent to your email. Please check your inbox.', 'digitrix-labs-passkeys-and-email-link-access' )
				) );
			}
		}

		// 3. Validate user identifier input
		if ( empty( $_POST['user_login'] ) ) {
			wp_send_json_error( array(
				'message' => __( 'Please enter your username or email address.', 'digitrix-labs-passkeys-and-email-link-access' )
			) );
		}

		$user_login = sanitize_text_field( wp_unslash( $_POST['user_login'] ) );
		$result     = $this->send_magic_link( $user_login );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array(
				'message' => $result->get_error_message()
			) );
		}

		wp_send_json_success( array(
			'message' => __( 'A secure login link has been sent to your email. Please check your inbox.', 'digitrix-labs-passkeys-and-email-link-access' )
		) );
	}

	/**
	 * Send magic login link to the user.
	 *
	 * @param string $user_identifier Username or Email.
	 * @return true|\WP_Error
	 */
	public function send_magic_link( $user_identifier ) {
		$settings = get_option( 'digitrix_labs_pe_access_settings', array() );

		// 1. Fetch user by email or login
		$user = null;
		if ( is_email( $user_identifier ) ) {
			$user = get_user_by( 'email', $user_identifier );
		} else {
			$user = get_user_by( 'login', $user_identifier );
		}

		// Verify user exists
		if ( ! $user || ! ( $user instanceof \WP_User ) ) {
			return new \WP_Error( 'invalid_user', __( 'No user account found with that username or email address.', 'digitrix-labs-passkeys-and-email-link-access' ) );
		}

		$ip = $this->get_user_ip();

		// 1.5 Hourly Request Limits / Brute-force protection
		$hourly_limit   = isset( $settings['hourly_limit'] ) ? intval( $settings['hourly_limit'] ) : 5;
		$block_duration = isset( $settings['block_duration'] ) ? intval( $settings['block_duration'] ) : 24;

		if ( $hourly_limit > 0 ) {
			$block_key = 'dl_pe_access_block_' . md5( $ip );
			$is_blocked = get_transient( $block_key );
			if ( $is_blocked ) {
				$remaining_lock = $is_blocked - time();
				if ( $remaining_lock > 0 ) {
					$hours = ceil( $remaining_lock / HOUR_IN_SECONDS );
					return new \WP_Error(
						'blocked',
						sprintf(
							/* translators: %d: number of hours */
							__( 'Too many login requests. Your IP has been temporarily blocked. Please try again in %d hours.', 'digitrix-labs-passkeys-and-email-link-access' ),
							$hours
						)
					);
				}
			}

			// Check request count
			$count_key = 'dl_pe_access_req_count_' . md5( $ip );
			$req_count = intval( get_transient( $count_key ) );
			
			if ( $req_count >= $hourly_limit ) {
				// Block IP
				$lock_expiry = time() + ( $block_duration * HOUR_IN_SECONDS );
				set_transient( $block_key, $lock_expiry, $block_duration * HOUR_IN_SECONDS );
				delete_transient( $count_key );
				return new \WP_Error( 'blocked', __( 'Too many login requests. Your IP has been temporarily blocked.', 'digitrix-labs-passkeys-and-email-link-access' ) );
			}

			// Increment request count
			if ( $req_count > 0 ) {
				set_transient( $count_key, $req_count + 1, 1 * HOUR_IN_SECONDS );
			} else {
				set_transient( $count_key, 1, 1 * HOUR_IN_SECONDS );
			}
		}

		// 2. Throttling / Rate-Limiting check
		$throttle_time = isset( $settings['throttle'] ) ? intval( $settings['throttle'] ) : 60; // default 60s
		
		if ( $throttle_time > 0 ) {
			// Unique keys for IP and User ID to prevent spamming
			$ip_key   = 'dl_pe_access_throttle_ip_' . md5( $ip );
			$user_key = 'dl_pe_access_throttle_user_' . $user->ID;

			$ip_throttled   = get_transient( $ip_key );
			$user_throttled = get_transient( $user_key );

			if ( $ip_throttled || $user_throttled ) {
				$remaining = $ip_throttled ? $ip_throttled - time() : ($user_throttled ? $user_throttled - time() : 0);
				if ( $remaining > 0 ) {
					return new \WP_Error(
						'throttled',
						sprintf(
							/* translators: %d: number of seconds */
							__( 'You are requesting login links too frequently. Please wait %d seconds.', 'digitrix-labs-passkeys-and-email-link-access' ),
							$remaining
						)
					);
				}
			}
		}

		// 3. Generate Cryptographically Secure Token
		$raw_token = bin2hex( random_bytes( 16 ) ); // 32 chars long hex
		$hashed_token = hash( 'sha256', $raw_token );

		// 4. Save token to Transient (One-time use, limited lifespan)
		$expiration_mins = isset( $settings['expiration'] ) ? intval( $settings['expiration'] ) : 10;
		$expiration_secs = $expiration_mins * MINUTE_IN_SECONDS;

		$transient_data = array(
			'user_id' => $user->ID,
			'ip'      => $ip,
			'time'    => time(),
		);

		set_transient( 'dl_pe_access_token_' . $hashed_token, $transient_data, $expiration_secs );

		// 5. Apply throttling transient
		if ( $throttle_time > 0 ) {
			$release_time = time() + $throttle_time;
			set_transient( $ip_key, $release_time, $throttle_time );
			set_transient( $user_key, $release_time, $throttle_time );
		}

		// 6. Build login link
		$login_url = add_query_arg( 'dl_pe_access_token', $raw_token, wp_login_url() );

		// Allow hooks to modify the login URL
		$login_url = apply_filters( 'digitrix_labs_pe_access_redirect_link', $login_url, $raw_token, $user );

		// 7. Send the Email
		$defaults        = class_exists( '\DigitrixLabs\PasskeysEmailLinkAccess\Settings' ) ? \DigitrixLabs\PasskeysEmailLinkAccess\Settings::get_default_settings() : array();
		$default_subject = isset( $defaults['email_subject'] ) ? $defaults['email_subject'] : __( 'Your Secure Login Link', 'digitrix-labs-passkeys-and-email-link-access' );
		$default_body    = isset( $defaults['email_body'] ) ? $defaults['email_body'] : '';

		$email_subject = ! empty( $settings['email_subject'] ) ? $settings['email_subject'] : $default_subject;
		$email_body    = ! empty( $settings['email_body'] ) ? $settings['email_body'] : $default_body;

		// Replace Placeholders
		$placeholders = array(
			'{login_link}'       => esc_url( $login_url ),
			'{site_name}'        => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'{expiration_time}'  => $expiration_mins,
			'{user_login}'       => $user->user_login,
			'{display_name}'     => $user->display_name,
		);

		$subject = str_replace( array_keys( $placeholders ), array_values( $placeholders ), $email_subject );
		$message = str_replace( array_keys( $placeholders ), array_values( $placeholders ), $email_body );

		$headers = array(
			'Content-Type: text/html; charset=UTF-8',
		);

		// Allow filtering of headers, subject, and message
		$headers = apply_filters( 'digitrix_labs_pe_access_email_headers', $headers, $user );
		$subject = apply_filters( 'digitrix_labs_pe_access_email_subject', $subject, $user );
		$message = apply_filters( 'digitrix_labs_pe_access_email_message', $message, $user );

		// Capture exact wp_mail failure reason if any
		$mail_error = null;
		$capture_error = function( $error ) use ( &$mail_error ) {
			if ( is_wp_error( $error ) ) {
				$mail_error = $error->get_error_message();
			}
		};
		add_action( 'wp_mail_failed', $capture_error );

		// Set From headers via standard WordPress filters to be highly compatible
		add_filter( 'wp_mail_from', array( $this, 'get_mail_from_email' ) );
		add_filter( 'wp_mail_from_name', array( $this, 'get_mail_from_name' ) );

		$mail_sent = wp_mail( $user->user_email, $subject, $message, $headers );

		remove_filter( 'wp_mail_from', array( $this, 'get_mail_from_email' ) );
		remove_filter( 'wp_mail_from_name', array( $this, 'get_mail_from_name' ) );
		remove_action( 'wp_mail_failed', $capture_error );

		if ( ! $mail_sent ) {
			// Log error if debug is on
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				error_log( 'Digitrix Labs Passkeys and Email Link Access: Failed to send email to ' . $user->user_email . '. Reason: ' . $mail_error );
			}
			
			$error_message = __( 'Could not send the email. Please contact the site administrator or try again later.', 'digitrix-labs-passkeys-and-email-link-access' );
			if ( ! empty( $mail_error ) ) {
				$error_message .= ' (' . esc_html( $mail_error ) . ')';
			}
			
			return new \WP_Error( 'email_failed', $error_message );
		}

		return true;
	}

	/**
	 * Intercepts request to check if magic token is present and valid.
	 */
	public function handle_pe_access_login() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['dl_pe_access_token'] ) ) {
			return;
		}

		// Disable caching for the login request
		nocache_headers();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$raw_token = sanitize_text_field( wp_unslash( $_GET['dl_pe_access_token'] ) );
		$hashed_token = hash( 'sha256', $raw_token );
		
		$transient_key = 'dl_pe_access_token_' . $hashed_token;
		$token_data    = get_transient( $transient_key );

		if ( ! $token_data || ! is_array( $token_data ) || ! isset( $token_data['user_id'] ) ) {
			// Invalid or expired token
			wp_safe_redirect( add_query_arg( 'dl-pe-access-error', 'expired', wp_login_url() ) );
			exit;
		}

		$user_id = intval( $token_data['user_id'] );
		$user    = get_userdata( $user_id );

		if ( ! $user ) {
			wp_safe_redirect( add_query_arg( 'dl-pe-access-error', 'invalid_user', wp_login_url() ) );
			exit;
		}

		// Token is valid! Log the user in.
		
		// 1. Delete token immediately so it cannot be used again
		delete_transient( $transient_key );

		// 2. Set the current user and auth cookie
		wp_clear_auth_cookie();
		wp_set_current_user( $user_id );
		wp_set_auth_cookie( $user_id, true ); // Remember me is enabled by default for magic login links

		// 3. Fire WordPress standard login hook
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		do_action( 'wp_login', $user->user_login, $user );

		// 4. Determine redirect URL using role redirects or default settings
		$redirect_url = $this->resolve_redirect_url( $user );

		// Allow filters to alter redirect URL
		$redirect_url = apply_filters( 'digitrix_labs_pe_access_redirect_url', $redirect_url, $user );

		wp_safe_redirect( $redirect_url );
		exit;
	}

	/**
	 * Get the helper IP address of the user.
	 *
	 * @return string
	 */
	private function get_user_ip() {
		$ip = '127.0.0.1';

		if ( ! empty( $_SERVER['HTTP_CLIENT_IP'] ) ) {
			$ip = sanitize_text_field( wp_unslash( $_SERVER['HTTP_CLIENT_IP'] ) );
		} elseif ( ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
			// In case of multiple proxies, grab the first one
			$ip_list = explode( ',', sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) );
			$ip = trim( $ip_list[0] );
		} elseif ( ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
			$ip = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
		}

		return sanitize_text_field( $ip );
	}

	/**
	 * Get From email address for wp_mail.
	 */
	public function get_mail_from_email( $default ) {
		$admin_email = get_option( 'admin_email' );
		if ( ! empty( $admin_email ) && is_email( $admin_email ) ) {
			// Ensure we don't use localhost email domains on live server which causes blocks
			if ( strpos( $admin_email, 'localhost' ) === false ) {
				return $admin_email;
			}
		}
		return $default;
	}

	/**
	 * Get From name for wp_mail.
	 */
	public function get_mail_from_name( $default ) {
		$site_name = get_bloginfo( 'name' );
		return ! empty( $site_name ) ? wp_specialchars_decode( $site_name, ENT_QUOTES ) : $default;
	}

	/**
	 * Resolve redirect URL based on user roles and settings.
	 *
	 * @param \WP_User $user The user object.
	 * @return string Redirect URL.
	 */
	public function resolve_redirect_url( $user ) {
		$settings = get_option( 'digitrix_labs_pe_access_settings', array() );
		$role_redirects = isset( $settings['role_redirects'] ) ? $settings['role_redirects'] : array();

		if ( ! empty( $user->roles ) && is_array( $user->roles ) ) {
			foreach ( $user->roles as $role ) {
				if ( ! empty( $role_redirects[ $role ] ) ) {
					return esc_url_raw( $role_redirects[ $role ] );
				}
			}
		}

		$redirect_url = isset( $settings['redirect_url'] ) ? trim( $settings['redirect_url'] ) : '';
		if ( empty( $redirect_url ) ) {
			$redirect_url = admin_url();
		}

		return $redirect_url;
	}

	/**
	 * Block standard password login for users whose role is restricted in settings.
	 *
	 * @param \WP_User|\WP_Error $user     User object or error.
	 * @param string             $username Username.
	 * @param string             $password Password.
	 * @return \WP_User|\WP_Error
	 */
	public function block_password_login( $user, $username, $password ) {
		// Only check if we have authenticated a valid user object
		if ( ! ( $user instanceof \WP_User ) ) {
			return $user;
		}

		$settings = get_option( 'digitrix_labs_pe_access_settings', array() );
		$disable_passwords = isset( $settings['disable_passwords'] ) ? $settings['disable_passwords'] : array();

		if ( ! empty( $user->roles ) && is_array( $user->roles ) ) {
			foreach ( $user->roles as $role ) {
				if ( isset( $disable_passwords[ $role ] ) && '1' === $disable_passwords[ $role ] ) {
					return new \WP_Error(
						'password_disabled',
						__( 'Password login is disabled for your role. Please use Magic Link or Passkey.', 'digitrix-labs-passkeys-and-email-link-access' )
					);
				}
			}
		}

		return $user;
	}
}
