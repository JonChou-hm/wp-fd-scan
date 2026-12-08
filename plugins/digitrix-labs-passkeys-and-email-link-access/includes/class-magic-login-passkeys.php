<?php
namespace DigitrixLabs\PasskeysEmailLinkAccess;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * FIDO2 / WebAuthn Passkeys Biometric Engine.
 */
class Passkeys {
	/**
	 * Singleton instance of this class.
	 *
	 * @var Passkeys
	 */
	private static $instance = null;

	/**
	 * Get the singleton instance.
	 *
	 * @return Passkeys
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
		// Hook into profile page to show Passkey Manager UI
		add_action( 'show_user_profile', array( $this, 'render_profile_passkey_manager' ) );
		add_action( 'edit_user_profile', array( $this, 'render_profile_passkey_manager' ) );

		// Register AJAX endpoints for Registration
		add_action( 'wp_ajax_dl_pe_access_register_args', array( $this, 'handle_ajax_register_args' ) );
		add_action( 'wp_ajax_dl_pe_access_register_verify', array( $this, 'handle_ajax_register_verify' ) );
		add_action( 'wp_ajax_dl_pe_access_delete_passkey', array( $this, 'handle_ajax_delete_passkey' ) );

		// Register AJAX endpoints for Login
		add_action( 'wp_ajax_nopriv_dl_pe_access_login_args', array( $this, 'handle_ajax_login_args' ) );
		add_action( 'wp_ajax_dl_pe_access_login_args', array( $this, 'handle_ajax_login_args' ) );
		add_action( 'wp_ajax_nopriv_dl_pe_access_login_verify', array( $this, 'handle_ajax_login_verify' ) );
		add_action( 'wp_ajax_dl_pe_access_login_verify', array( $this, 'handle_ajax_login_verify' ) );
	}

	/**
	 * Initialize the WebAuthn Helper.
	 *
	 * @return \lbuchs\WebAuthn\WebAuthn
	 */
	private function get_webauthn_client() {
		$rp_name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		
		// Get domain host from site URL (must not contain port or protocol)
		$rp_id = wp_parse_url( home_url(), PHP_URL_HOST );
		if ( 'localhost' === $rp_id ) {
			$rp_id = 'localhost';
		}

		// Instantiate WebAuthn with base64url encoding enabled to match frontend handler
		$webauthn = new \lbuchs\WebAuthn\WebAuthn( $rp_name, $rp_id, null, true );

		return $webauthn;
	}

	/**
	 * Renders Passkey Biometric Management UI on the user's WordPress profile page.
	 *
	 * @param \WP_User $user Current user object.
	 */
	public function render_profile_passkey_manager( $user ) {
		$settings = get_option( 'digitrix_labs_pe_access_settings', array() );
		$enabled  = isset( $settings['enable_passkeys'] ) ? $settings['enable_passkeys'] : '0';

		if ( '1' !== $enabled ) {
			return;
		}

		// Enqueue scripts specifically on profile page
		wp_enqueue_script(
			'dl-pe-access-webauthn',
			DIGITRIX_LABS_PE_ACCESS_URL . 'public/js/webauthn-handler.js',
			array( 'jquery' ),
			DIGITRIX_LABS_PE_ACCESS_VERSION,
			true
		);

		wp_localize_script( 'dl-pe-access-webauthn', 'dl_pe_access_passkeys_vars', array(
			'ajax_url'       => admin_url( 'admin-ajax.php' ),
			'register_nonce' => wp_create_nonce( 'dl_passkeys_register_nonce' )
		) );

		$passkeys = get_user_meta( $user->ID, '_digitrix_labs_pe_access_passkeys', true );
		if ( ! is_array( $passkeys ) ) {
			$passkeys = array();
		}
		?>
		<hr>
		<h2><?php esc_html_e( 'Passwordless Biometric Login (Passkeys)', 'digitrix-labs-passkeys-and-email-link-access' ); ?></h2>
		<table class="form-table">
			<tr>
				<th><label><?php esc_html_e( 'Registered Passkeys', 'digitrix-labs-passkeys-and-email-link-access' ); ?></label></th>
				<td>
					<?php if ( ! empty( $passkeys ) ) : ?>
						<table class="widefat fixed striped" id="dl-pe-access-passkeys-list-table" style="max-width: 600px; margin-bottom: 15px;">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Key Name', 'digitrix-labs-passkeys-and-email-link-access' ); ?></th>
									<th><?php esc_html_e( 'Added On', 'digitrix-labs-passkeys-and-email-link-access' ); ?></th>
									<th style="width: 80px; text-align: center;"><?php esc_html_e( 'Action', 'digitrix-labs-passkeys-and-email-link-access' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $passkeys as $index => $key ) : ?>
									<tr>
										<td><strong><?php echo esc_html( $key['name'] ); ?></strong></td>
										<td><?php echo esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $key['added'] ) ); ?></td>
										<td style="text-align: center;">
											<button type="button" class="button button-link-delete dl-pe-access-delete-passkey" data-id="<?php echo esc_attr( $index ); ?>">
												<?php esc_html_e( 'Delete', 'digitrix-labs-passkeys-and-email-link-access' ); ?>
											</button>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					<?php else : ?>
						<p><?php esc_html_e( 'No Passkeys (Fingerprint / Face ID) registered yet.', 'digitrix-labs-passkeys-and-email-link-access' ); ?></p>
					<?php endif; ?>

					<div style="max-width: 450px; display: flex; gap: 10px; margin-top: 15px;">
						<input type="text" id="dl-pe-access-passkey-name" class="regular-text" style="width: 60%; margin: 0;" placeholder="<?php esc_attr_e( 'e.g., My Office Laptop', 'digitrix-labs-passkeys-and-email-link-access' ); ?>">
						<button type="button" class="button button-primary" id="dl-pe-access-register-passkey-btn">
							<?php esc_html_e( 'Register New Passkey', 'digitrix-labs-passkeys-and-email-link-access' ); ?>
						</button>
					</div>
					<div id="dl-pe-access-passkeys-status" style="margin-top: 10px; font-weight: 600; display: none;"></div>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * AJAX handler to generate registration parameters for WebAuthn API.
	 */
	public function handle_ajax_register_args() {
		check_ajax_referer( 'dl_passkeys_register_nonce', 'nonce' );

		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => __( 'You must be logged in to register a Passkey.', 'digitrix-labs-passkeys-and-email-link-access' ) ) );
		}

		$user = wp_get_current_user();
		$webauthn = $this->get_webauthn_client();

		// Fetch existing registered credential IDs to exclude them from being registered again
		$passkeys = get_user_meta( $user->ID, '_digitrix_labs_pe_access_passkeys', true );
		$exclude_ids = array();
		if ( is_array( $passkeys ) ) {
			foreach ( $passkeys as $key ) {
				$exclude_ids[] = hex2bin( $key['id'] );
			}
		}

		try {
			// Generate challenge arguments
			$args = $webauthn->getCreateArgs(
				$user->ID,
				$user->user_email,
				$user->display_name,
				20, // Timeout seconds
				'preferred', // Require resident key (changed from false to enable discoverable/usernameless credentials)
				'discouraged', // User verification
				false, // Cross-platform authenticator only (set false to support both security keys and hardware Hello/TouchID)
				$exclude_ids
			);

			// Save registration challenge as a hex string in DB transient for this user (expires in 10 minutes)
			$challenge = $webauthn->getChallenge();
			set_transient( 'dl_pe_access_reg_challenge_' . $user->ID, bin2hex( $challenge->getBinaryString() ), 10 * MINUTE_IN_SECONDS );

			wp_send_json_success( array( 'options' => $args ) );

		} catch ( \Exception $e ) {
			wp_send_json_error( array( 'message' => $e->getMessage() ) );
		}
	}

	/**
	 * AJAX handler to verify registration signature and save credentials.
	 */
	public function handle_ajax_register_verify() {
		check_ajax_referer( 'dl_passkeys_register_nonce', 'nonce' );

		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => __( 'You must be logged in to verify registration.', 'digitrix-labs-passkeys-and-email-link-access' ) ) );
		}

		$user = wp_get_current_user();
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$response_json = isset( $_POST['response'] ) ? json_decode( wp_unslash( $_POST['response'] ), true ) : null;
		$key_name = isset( $_POST['name'] ) && ! empty( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : __( 'My Passkey', 'digitrix-labs-passkeys-and-email-link-access' );

		if ( empty( $response_json ) || ! is_array( $response_json ) ) {
			wp_send_json_error( array( 'message' => __( 'Empty or invalid verification response received.', 'digitrix-labs-passkeys-and-email-link-access' ) ) );
		}

		$challenge_hex = get_transient( 'dl_pe_access_reg_challenge_' . $user->ID );
		delete_transient( 'dl_pe_access_reg_challenge_' . $user->ID ); // delete immediately

		if ( ! $challenge_hex ) {
			wp_send_json_error( array( 'message' => __( 'Registration challenge has expired. Please try again.', 'digitrix-labs-passkeys-and-email-link-access' ) ) );
		}

		$challenge = new \lbuchs\WebAuthn\Binary\ByteBuffer( hex2bin( $challenge_hex ) );

		try {
			$webauthn = $this->get_webauthn_client();

			$clientDataJSON = \lbuchs\WebAuthn\Binary\ByteBuffer::fromBase64Url( $response_json['response']['clientDataJSON'] )->getBinaryString();
			$attestationObject = \lbuchs\WebAuthn\Binary\ByteBuffer::fromBase64Url( $response_json['response']['attestationObject'] )->getBinaryString();
			
			// Process and verify the payload from the client
			$data = $webauthn->processCreate( $clientDataJSON, $attestationObject, $challenge, false, true, false, false );

			if ( ! $data ) {
				throw new \Exception( __( 'Attestation verification failed.', 'digitrix-labs-passkeys-and-email-link-access' ) );
			}

			// Store registered credential in user meta
			$passkeys = get_user_meta( $user->ID, '_digitrix_labs_pe_access_passkeys', true );
			if ( ! is_array( $passkeys ) ) {
				$passkeys = array();
			}

			$passkeys[] = array(
				'id'         => bin2hex( $data->credentialId ),
				'public_key' => $data->credentialPublicKey,
				'name'       => $key_name,
				'added'      => time(),
				'counter'    => $data->signatureCounter
			);

			update_user_meta( $user->ID, '_digitrix_labs_pe_access_passkeys', $passkeys );

			wp_send_json_success( array( 'message' => __( 'Passkey registered successfully!', 'digitrix-labs-passkeys-and-email-link-access' ) ) );

		} catch ( \Exception $e ) {
			wp_send_json_error( array( 'message' => $e->getMessage() ) );
		}
	}

	/**
	 * AJAX handler to delete registered Passkey.
	 */
	public function handle_ajax_delete_passkey() {
		check_ajax_referer( 'dl_passkeys_register_nonce', 'nonce' );

		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => __( 'You must be logged in to delete a Passkey.', 'digitrix-labs-passkeys-and-email-link-access' ) ) );
		}

		$user = wp_get_current_user();
		$key_id = isset( $_POST['key_id'] ) ? intval( $_POST['key_id'] ) : -1;

		$passkeys = get_user_meta( $user->ID, '_digitrix_labs_pe_access_passkeys', true );
		if ( is_array( $passkeys ) && isset( $passkeys[ $key_id ] ) ) {
			unset( $passkeys[ $key_id ] );
			// Re-index array
			$passkeys = array_values( $passkeys );
			update_user_meta( $user->ID, '_digitrix_labs_pe_access_passkeys', $passkeys );
			wp_send_json_success();
		}

		wp_send_json_error( array( 'message' => __( 'Passkey not found.', 'digitrix-labs-passkeys-and-email-link-access' ) ) );
	}

	/**
	 * AJAX handler to fetch allowed credential IDs and login challenge.
	 */
	public function handle_ajax_login_args() {
		check_ajax_referer( 'dl_passkeys_login_nonce', 'nonce' );

		$settings = get_option( 'digitrix_labs_pe_access_settings', array() );
		$enabled  = isset( $settings['enable_passkeys'] ) ? $settings['enable_passkeys'] : '0';

		if ( '1' !== $enabled ) {
			wp_send_json_error( array( 'message' => __( 'Biometric login is currently disabled.', 'digitrix-labs-passkeys-and-email-link-access' ) ) );
		}

		$allowed_ids = array();
		$user_identifier = ! empty( $_POST['user_login'] ) ? sanitize_text_field( wp_unslash( $_POST['user_login'] ) ) : '';

		if ( ! empty( $user_identifier ) ) {
			$user = null;
			if ( is_email( $user_identifier ) ) {
				$user = get_user_by( 'email', $user_identifier );
			} else {
				$user = get_user_by( 'login', $user_identifier );
			}

			if ( ! $user || ! ( $user instanceof \WP_User ) ) {
				wp_send_json_error( array( 'message' => __( 'No user account found associated with that email or username.', 'digitrix-labs-passkeys-and-email-link-access' ) ) );
			}

			$passkeys = get_user_meta( $user->ID, '_digitrix_labs_pe_access_passkeys', true );
			if ( empty( $passkeys ) || ! is_array( $passkeys ) ) {
				wp_send_json_error( array( 'message' => __( 'No biometric Passkeys registered for this account. Please register a key first from your profile page.', 'digitrix-labs-passkeys-and-email-link-access' ) ) );
			}

			foreach ( $passkeys as $key ) {
				$allowed_ids[] = hex2bin( $key['id'] );
			}
		}

		try {
			$webauthn = $this->get_webauthn_client();

			// Generate request options challenge
			$args = $webauthn->getGetArgs(
				$allowed_ids,
				20, // Timeout
				true, // allowUsb
				true, // allowNfc
				true, // allowBle
				true, // allowHybrid
				true, // allowInternal
				'discouraged' // requireUserVerification
			);

			// Generate a unique token for the login request session to map challenge securely
			$login_token = wp_generate_password( 24, false );
			$challenge = $webauthn->getChallenge();
			set_transient( 'dl_pe_access_login_challenge_' . $login_token, bin2hex( $challenge->getBinaryString() ), 5 * MINUTE_IN_SECONDS );

			wp_send_json_success( array(
				'options'     => $args,
				'login_token' => $login_token
			) );

		} catch ( \Exception $e ) {
			wp_send_json_error( array( 'message' => $e->getMessage() ) );
		}
	}

	/**
	 * AJAX handler to verify authentication signature and log the user in.
	 */
	public function handle_ajax_login_verify() {
		check_ajax_referer( 'dl_passkeys_login_nonce', 'nonce' );

		if ( empty( $_POST['response'] ) || empty( $_POST['login_token'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Required fields are missing.', 'digitrix-labs-passkeys-and-email-link-access' ) ) );
		}

		$login_token = sanitize_key( wp_unslash( $_POST['login_token'] ) );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$assertion = isset( $_POST['response'] ) ? json_decode( wp_unslash( $_POST['response'] ), true ) : null;

		if ( empty( $assertion ) || ! is_array( $assertion ) || ! isset( $assertion['rawId'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Malformed biometric response.', 'digitrix-labs-passkeys-and-email-link-access' ) ) );
		}

		// Retrieve login challenge by login token
		$challenge_hex = get_transient( 'dl_pe_access_login_challenge_' . $login_token );
		delete_transient( 'dl_pe_access_login_challenge_' . $login_token ); // delete immediately

		if ( ! $challenge_hex ) {
			wp_send_json_error( array( 'message' => __( 'Authentication challenge has expired. Please try again.', 'digitrix-labs-passkeys-and-email-link-access' ) ) );
		}

		$challenge = new \lbuchs\WebAuthn\Binary\ByteBuffer( hex2bin( $challenge_hex ) );

		try {
			$assertion_id_bin = \lbuchs\WebAuthn\Binary\ByteBuffer::fromBase64Url( $assertion['rawId'] )->getBinaryString();
			$assertion_id_hex = bin2hex( $assertion_id_bin );
		} catch ( \Exception $e ) {
			wp_send_json_error( array( 'message' => __( 'Invalid credential format.', 'digitrix-labs-passkeys-and-email-link-access' ) ) );
		}

		// Identify the user based on the credential ID
		global $wpdb;
		$meta_results = $wpdb->get_results( $wpdb->prepare(
			"SELECT user_id, meta_value FROM $wpdb->usermeta WHERE meta_key = '_digitrix_labs_pe_access_passkeys' AND meta_value LIKE %s",
			'%' . $assertion_id_hex . '%'
		) );

		$user = null;
		$matched_key = null;
		$matched_index = -1;

		foreach ( $meta_results as $row ) {
			$keys = maybe_unserialize( $row->meta_value );
			if ( is_array( $keys ) ) {
				foreach ( $keys as $index => $key ) {
					if ( isset( $key['id'] ) && $key['id'] === $assertion_id_hex ) {
						$user = get_user_by( 'id', $row->user_id );
						$matched_key = $key;
						$matched_index = $index;
						break 2;
					}
				}
			}
		}

		if ( ! $user || ! $matched_key ) {
			wp_send_json_error( array( 'message' => __( 'Credentials did not match any stored Passkeys.', 'digitrix-labs-passkeys-and-email-link-access' ) ) );
		}

		try {
			$webauthn = $this->get_webauthn_client();

			$clientDataJSON = \lbuchs\WebAuthn\Binary\ByteBuffer::fromBase64Url( $assertion['response']['clientDataJSON'] )->getBinaryString();
			$authenticatorData = \lbuchs\WebAuthn\Binary\ByteBuffer::fromBase64Url( $assertion['response']['authenticatorData'] )->getBinaryString();
			$signature = \lbuchs\WebAuthn\Binary\ByteBuffer::fromBase64Url( $assertion['response']['signature'] )->getBinaryString();

			// Verify signature cryptographically using public key and challenge
			// We pass null instead of $matched_key['counter'] to disable the signature counter check.
			// This allows synced/cloned passkeys (like Google Password Manager or Apple iCloud Keychain)
			// to work seamlessly across multiple devices without getting blocked by out-of-sync counters.
			$new_counter = $webauthn->processGet(
				$clientDataJSON,
				$authenticatorData,
				$signature,
				$matched_key['public_key'],
				$challenge,
				null, // Disable signature counter validation
				false, // Disable mandatory user verification check
				true  // Check user presence
			);

			// Signature is valid! Update the counter in db
			$passkeys = get_user_meta( $user->ID, '_digitrix_labs_pe_access_passkeys', true );
			if ( is_array( $passkeys ) && isset( $passkeys[ $matched_index ] ) ) {
				$passkeys[ $matched_index ]['counter'] = $new_counter;
				update_user_meta( $user->ID, '_digitrix_labs_pe_access_passkeys', $passkeys );
			}

			// Authenticate the user session
			wp_clear_auth_cookie();
			wp_set_current_user( $user->ID );
			wp_set_auth_cookie( $user->ID, true );
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
			do_action( 'wp_login', $user->user_login, $user );

			// Determine Redirect URL
			$redirect_url = admin_url();
			if ( class_exists( '\DigitrixLabs\PasskeysEmailLinkAccess\Auth' ) ) {
				$auth_class = \DigitrixLabs\PasskeysEmailLinkAccess\Auth::get_instance();
				if ( method_exists( $auth_class, 'resolve_redirect_url' ) ) {
					$redirect_url = $auth_class->resolve_redirect_url( $user );
				}
			}

			wp_send_json_success( array(
				'message'      => __( 'Logged in successfully!', 'digitrix-labs-passkeys-and-email-link-access' ),
				'redirect_url' => esc_url_raw( $redirect_url )
			) );

		} catch ( \Exception $e ) {
			wp_send_json_error( array( 'message' => $e->getMessage() ) );
		}
	}
}
