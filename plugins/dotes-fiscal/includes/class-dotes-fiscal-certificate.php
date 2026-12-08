<?php
/**
 * The A1 certificate of the store: upload, storage, password and status.
 *
 * Password (decision D3): the DOTES_NFE_CERT_SENHA constant, when defined in
 * wp-config.php, always wins. Otherwise the password is kept encrypted with
 * sodium_crypto_secretbox, under a key derived from the AUTH_KEY and
 * SECURE_AUTH_KEY salts. If the salts change, the password simply has to be
 * typed again. The password is never logged, e-mailed, exported or printed.
 *
 * @package DotesFiscal
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Certificate of the store.
 */
class Dotes_Fiscal_Certificate {

	const OPTION          = 'dotes_fiscal_certificate';
	const PASSWORD_OPTION = 'dotes_fiscal_certificate_password';
	const MAX_SIZE        = 102400;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_post_dotes_fiscal_certificate_upload', array( __CLASS__, 'handle_upload' ) );
		add_action( 'admin_post_dotes_fiscal_certificate_password', array( __CLASS__, 'handle_password' ) );
		add_action( 'admin_post_dotes_fiscal_certificate_remove', array( __CLASS__, 'handle_remove' ) );
		add_action( 'admin_post_dotes_fiscal_vault_check', array( __CLASS__, 'handle_vault_check' ) );
	}

	/**
	 * Stored data of the certificate (no password), or null.
	 *
	 * @return array<string,mixed>|null
	 */
	public static function stored() {
		$data = get_option( self::OPTION );
		return is_array( $data ) && ! empty( $data['file'] ) ? $data : null;
	}

	/**
	 * Absolute path of the certificate file ('' when there is none).
	 *
	 * @return string
	 */
	public static function path() {
		$data = self::stored();
		if ( ! $data ) {
			return '';
		}
		$path = Dotes_Fiscal_Vault::dir() . '/' . basename( (string) $data['file'] );
		return is_file( $path ) ? $path : '';
	}

	/**
	 * Whether the password comes from the DOTES_NFE_CERT_SENHA constant.
	 *
	 * @return bool
	 */
	public static function password_from_constant() {
		return defined( 'DOTES_NFE_CERT_SENHA' );
	}

	/**
	 * Encryption key derived from the salts of wp-config.php.
	 *
	 * @return string
	 */
	private static function key() {
		$salt = ( defined( 'AUTH_KEY' ) ? AUTH_KEY : '' ) . ( defined( 'SECURE_AUTH_KEY' ) ? SECURE_AUTH_KEY : '' );
		return hash_hkdf( 'sha256', $salt, 32, 'dotes-fiscal-certificado' );
	}

	/**
	 * Encrypts the password (random nonce kept with the ciphertext, base64).
	 *
	 * @param string $password Password.
	 * @return string
	 */
	public static function encrypt( $password ) {
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		return base64_encode( $nonce . sodium_crypto_secretbox( (string) $password, $nonce, self::key() ) );
	}

	/**
	 * Decrypts a stored password; null when it does not open (salts changed).
	 *
	 * @param string $stored Stored value.
	 * @return string|null
	 */
	public static function decrypt( $stored ) {
		$raw = base64_decode( (string) $stored, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Stored ciphertext.
		if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return null;
		}
		try {
			$plain = sodium_crypto_secretbox_open( substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), self::key() );
		} catch ( Exception $e ) {
			return null;
		}
		return false === $plain ? null : $plain;
	}

	/**
	 * Password of the certificate: the constant, else the stored one; null when unknown.
	 *
	 * @return string|null
	 */
	public static function password() {
		if ( self::password_from_constant() ) {
			return (string) constant( 'DOTES_NFE_CERT_SENHA' );
		}
		$stored = get_option( self::PASSWORD_OPTION, '' );
		return '' === $stored ? null : self::decrypt( $stored );
	}

	/**
	 * Current status of the certificate.
	 *
	 * State: "none", "missing_file", "password_needed", "expired" or "valid".
	 *
	 * @return array<string,mixed>
	 */
	public static function status() {
		$data = self::stored();
		if ( ! $data ) {
			return array( 'state' => 'none' );
		}
		$days  = Dotes_Fiscal_Certificate_Reader::days_left( (int) $data['valid_to'] );
		$state = 'valid';
		if ( '' === self::path() ) {
			$state = 'missing_file';
		} elseif ( (int) $data['valid_to'] < time() ) {
			$state = 'expired';
		} elseif ( null === self::password() ) {
			$state = 'password_needed';
		}
		return array_merge(
			$data,
			array(
				'state'     => $state,
				'days_left' => max( 0, $days ),
			)
		);
	}

	/**
	 * Public summary (API): holder, CNPJ, expiry in ISO 8601 and days left.
	 *
	 * @return array{holder:string,cnpj:string,valid_until:string,days_left:int}|null
	 */
	public static function info() {
		$status = self::status();
		if ( 'none' === $status['state'] ) {
			return null;
		}
		return array(
			'holder'      => (string) $status['holder'],
			'cnpj'        => (string) $status['cnpj'],
			'valid_until' => gmdate( 'c', (int) $status['valid_to'] ),
			'days_left'   => (int) $status['days_left'],
		);
	}

	/**
	 * Message for the plugin page after a redirect.
	 *
	 * @param string $type    success, error, warning or info.
	 * @param string $message Message.
	 */
	public static function flash( $type, $message ) {
		$key   = 'dotes_fiscal_flash_' . get_current_user_id();
		$queue = get_transient( $key );
		$queue = is_array( $queue ) ? $queue : array();

		$queue[] = array( $type, $message );
		set_transient( $key, $queue, 300 );
	}

	/**
	 * Messages waiting for the current user (removed once read).
	 *
	 * @return array<int,array{0:string,1:string}>
	 */
	public static function take_flash() {
		$key   = 'dotes_fiscal_flash_' . get_current_user_id();
		$queue = get_transient( $key );
		delete_transient( $key );
		return is_array( $queue ) ? $queue : array();
	}

	/**
	 * Stops when the user cannot manage the plugin.
	 */
	private static function guard() {
		if ( ! current_user_can( dotes_fiscal_capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'dotes-fiscal' ), 403 );
		}
	}

	/**
	 * Back to the Certificate tab.
	 */
	private static function back() {
		wp_safe_redirect( dotes_fiscal_page_url( 'certificate' ) );
		exit;
	}

	/**
	 * Upload of a new certificate.
	 */
	public static function handle_upload() {
		self::guard();
		check_admin_referer( 'dotes_fiscal_certificate_upload' );

		$file = isset( $_FILES['dotes_fiscal_pfx'] ) && is_array( $_FILES['dotes_fiscal_pfx'] ) ? $_FILES['dotes_fiscal_pfx'] : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only the temporary path and the name are used, both checked below.
		$name = isset( $file['name'] ) ? sanitize_file_name( wp_unslash( $file['name'] ) ) : '';
		$tmp  = isset( $file['tmp_name'] ) ? (string) $file['tmp_name'] : '';

		if ( empty( $file ) || UPLOAD_ERR_OK !== (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) || '' === $tmp || ! is_uploaded_file( $tmp ) ) {
			self::flash( 'error', __( 'Choose the certificate file (.pfx or .p12) to upload.', 'dotes-fiscal' ) );
			self::back();
		}
		if ( ! preg_match( '/\.(pfx|p12)$/i', $name ) || (int) $file['size'] > self::MAX_SIZE ) {
			self::flash( 'error', __( 'The file must be an A1 certificate with the .pfx or .p12 extension (a few kilobytes).', 'dotes-fiscal' ) );
			self::back();
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- A password is used as typed (sanitizing would change it); it is never printed or stored in clear text.
		$typed    = isset( $_POST['dotes_fiscal_password'] ) ? (string) wp_unslash( $_POST['dotes_fiscal_password'] ) : '';
		$password = self::password_from_constant() ? (string) constant( 'DOTES_NFE_CERT_SENHA' ) : $typed;
		$contents = (string) Dotes_Fiscal_Vault::fs()->get_contents( $tmp );

		$info = Dotes_Fiscal_Certificate_Reader::read( $contents, $password );
		if ( is_wp_error( $info ) ) {
			$message = $info->get_error_message();
			if ( 'password' === $info->get_error_code() && self::password_from_constant() ) {
				$message .= ' ' . __( 'The password used is the one of the DOTES_NFE_CERT_SENHA constant in wp-config.php.', 'dotes-fiscal' );
			}
			self::flash( 'error', $message );
			self::back();
		}

		if ( $info['valid_to'] < time() ) {
			/* translators: %s: expiry date. */
			self::flash( 'error', sprintf( __( 'This certificate expired on %s. Renew it with your certificate authority and upload the new file.', 'dotes-fiscal' ), wp_date( get_option( 'date_format' ), $info['valid_to'] ) ) );
			self::back();
		}

		$store_cnpj = (string) Dotes_Fiscal_Settings::get( 'cnpj' );
		if ( '' !== $store_cnpj && '' !== $info['cnpj'] && $store_cnpj !== $info['cnpj'] ) {
			if ( substr( $store_cnpj, 0, 8 ) !== substr( $info['cnpj'], 0, 8 ) ) {
				/* translators: 1: CNPJ of the certificate, 2: CNPJ of the store. */
				self::flash( 'error', sprintf( __( 'This certificate belongs to CNPJ %1$s, but the store CNPJ in Settings is %2$s. Upload the certificate of the store company, or correct the CNPJ in Settings first.', 'dotes-fiscal' ), dotes_fiscal_format_cnpj( $info['cnpj'] ), dotes_fiscal_format_cnpj( $store_cnpj ) ) );
				self::back();
			}
			/* translators: 1: CNPJ of the certificate, 2: CNPJ of the store. */
			self::flash( 'warning', sprintf( __( 'The certificate is of CNPJ %1$s and the store CNPJ is %2$s: same company, another establishment. SEFAZ accepts it, but confirm with your accountant.', 'dotes-fiscal' ), dotes_fiscal_format_cnpj( $info['cnpj'] ), dotes_fiscal_format_cnpj( $store_cnpj ) ) );
		}

		$converted = '' !== $info['converted'];
		if ( $converted ) {
			// Saved as converted: the original cipher (RC2-40) is refused by the OpenSSL of this server.
			$contents = $info['converted'];
		}
		unset( $info['converted'] );

		if ( ! self::save_file( $contents, $info ) ) {
			self::flash( 'error', __( 'The certificate is valid, but the private folder is not writable. Check the permissions of the folder shown below.', 'dotes-fiscal' ) );
			self::back();
		}

		if ( ! self::password_from_constant() ) {
			update_option( self::PASSWORD_OPTION, self::encrypt( $password ), false );
		}

		if ( '' === $store_cnpj && '' !== $info['cnpj'] ) {
			$settings = Dotes_Fiscal_Settings::get_all();

			$settings['cnpj']       = $info['cnpj'];
			$settings['legal_name'] = '' !== $settings['legal_name'] ? $settings['legal_name'] : $info['holder'];
			update_option( Dotes_Fiscal_Settings::OPTION, $settings );
		}

		Dotes_Fiscal_Vault::check();
		if ( $converted ) {
			self::flash( 'warning', __( 'This certificate came with an old cipher (RC2-40) that the OpenSSL of this server refuses. It was converted to AES automatically, with the same password, and that is the copy kept here. Your original file was not changed.', 'dotes-fiscal' ) );
		}
		self::flash( 'success', __( 'Certificate saved. It was read successfully.', 'dotes-fiscal' ) );
		self::back();
	}

	/**
	 * Writes the file with a random name and removes the previous one.
	 *
	 * @param string $contents File contents.
	 * @param array  $info     Data read from the certificate.
	 * @return bool
	 */
	private static function save_file( $contents, $info ) {
		if ( ! Dotes_Fiscal_Vault::prepare() ) {
			return false;
		}
		$name = Dotes_Fiscal_Vault::FILE_PREFIX . strtolower( wp_generate_password( 24, false ) ) . '.pfx';
		$path = Dotes_Fiscal_Vault::dir() . '/' . $name;
		if ( ! Dotes_Fiscal_Vault::fs()->put_contents( $path, $contents, 0640 ) ) {
			return false;
		}

		$previous = self::stored();
		if ( $previous ) {
			$old = Dotes_Fiscal_Vault::dir() . '/' . basename( (string) $previous['file'] );
			if ( $old !== $path && is_file( $old ) ) {
				wp_delete_file( $old );
			}
		}

		update_option(
			self::OPTION,
			array_merge(
				$info,
				array(
					'file'     => $name,
					'uploaded' => time(),
				)
			),
			false
		);
		return true;
	}

	/**
	 * New password for the stored certificate (after the salts changed, for example).
	 */
	public static function handle_password() {
		self::guard();
		check_admin_referer( 'dotes_fiscal_certificate_password' );
		$path = self::path();
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- A password is used as typed; it is never printed or stored in clear text.
		$typed = isset( $_POST['dotes_fiscal_password'] ) ? (string) wp_unslash( $_POST['dotes_fiscal_password'] ) : '';

		if ( '' === $path || self::password_from_constant() ) {
			self::back();
		}
		$info = Dotes_Fiscal_Certificate_Reader::read( (string) Dotes_Fiscal_Vault::fs()->get_contents( $path ), $typed );
		if ( is_wp_error( $info ) ) {
			self::flash( 'error', $info->get_error_message() );
			self::back();
		}
		if ( '' !== $info['converted'] ) {
			// Kept with the old cipher (site moved to a server with OpenSSL 3): replace it with the AES copy.
			Dotes_Fiscal_Vault::fs()->put_contents( $path, $info['converted'], 0640 );
		}
		update_option( self::PASSWORD_OPTION, self::encrypt( $typed ), false );
		self::flash( 'success', __( 'Password saved. The certificate opens with it.', 'dotes-fiscal' ) );
		self::back();
	}

	/**
	 * Removes the certificate and its password.
	 */
	public static function handle_remove() {
		self::guard();
		check_admin_referer( 'dotes_fiscal_certificate_remove' );
		self::remove();
		self::flash( 'success', __( 'Certificate removed from the site.', 'dotes-fiscal' ) );
		self::back();
	}

	/**
	 * Deletes the certificate file, its data and the password.
	 */
	public static function remove() {
		$path = self::path();
		if ( '' !== $path ) {
			wp_delete_file( $path );
		}
		delete_option( self::OPTION );
		delete_option( self::PASSWORD_OPTION );
	}

	/**
	 * Checks the private folder again.
	 */
	public static function handle_vault_check() {
		self::guard();
		check_admin_referer( 'dotes_fiscal_vault_check' );
		Dotes_Fiscal_Vault::prepare();
		Dotes_Fiscal_Vault::check();
		self::back();
	}
}
