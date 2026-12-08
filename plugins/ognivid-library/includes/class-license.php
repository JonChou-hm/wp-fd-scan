<?php
/**
 * License page and communication with the OGNIVID license server (EDD Software Licensing).
 *
 * @package OgnividLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores and checks the optional license key that unlocks Pro templates.
 */
final class Ognivid_Lib_License {

	const OPT_KEY    = 'ognivid_lib_license_key';
	const OPT_STATUS = 'ognivid_lib_license_status';
	const OPT_DATA   = 'ognivid_lib_license_data';
	const OPT_ERROR  = 'ognivid_lib_license_error';
	const RECHECK    = 'ognivid_lib_license_checked';
	const PAGE       = 'ognivid-library';

	/**
	 * Register admin hooks.
	 */
	public static function init() {
		if ( ! is_admin() ) {
			return;
		}
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_ognivid_lib_license', array( __CLASS__, 'handle_form' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_recheck' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( OGNIVID_LIB_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/* ------------------------------------------------------------------ */

	/**
	 * Saved license key.
	 *
	 * @return string
	 */
	public static function get_key() {
		return trim( (string) get_option( self::OPT_KEY, '' ) );
	}

	/**
	 * Last known license status.
	 *
	 * @return string
	 */
	public static function get_status() {
		return (string) get_option( self::OPT_STATUS, '' );
	}

	/**
	 * Whether Pro templates are unlocked.
	 *
	 * @return bool
	 */
	public static function is_valid() {
		return 'valid' === self::get_status();
	}

	/**
	 * Admin page URL.
	 *
	 * @return string
	 */
	public static function page_url() {
		return admin_url( 'admin.php?page=' . self::PAGE );
	}

	/**
	 * Product page where a license can be bought.
	 *
	 * @return string
	 */
	public static function product_url() {
		return OGNIVID_LIB_STORE_URL . '/downloads/ognivid-library/';
	}

	/* ------------------------------------------------------------------ */

	/**
	 * Admin menu entry.
	 */
	public static function menu() {
		add_menu_page(
			'OGNIVID Library',
			'OGNIVID Library',
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'render_page' ),
			'dashicons-layout',
			58
		);
	}

	/**
	 * Styles for the OGNIVID Library admin page only.
	 *
	 * @param string $hook_suffix Current admin page.
	 */
	public static function enqueue( $hook_suffix ) {
		if ( 'toplevel_page_' . self::PAGE !== $hook_suffix ) {
			return;
		}
		wp_enqueue_style( 'ognivid-lib-admin', OGNIVID_LIB_URL . 'assets/admin.css', array(), OGNIVID_LIB_VERSION );
	}

	/**
	 * "Settings" link on the Plugins screen.
	 *
	 * @param array $links Action links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Settings', 'ognivid-library' ) . '</a>' );
		return $links;
	}

	/**
	 * Show a notice only when a saved license stopped working, and only on the Plugins screen.
	 */
	public static function notice() {
		if ( ! current_user_can( 'manage_options' ) || '' === self::get_key() || self::is_valid() ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'plugins' !== $screen->id ) {
			return;
		}
		printf(
			'<div class="notice notice-warning is-dismissible"><p><strong>OGNIVID Library:</strong> %s <a href="%s">%s</a></p></div>',
			esc_html__( 'your license key is not active, so Pro templates are locked. Free templates still work.', 'ognivid-library' ),
			esc_url( self::page_url() ),
			esc_html__( 'Check license', 'ognivid-library' )
		);
	}

	/* ------------------------------------------------------------------ */
	/* License server calls                                                 */
	/* ------------------------------------------------------------------ */

	/**
	 * Call the license server.
	 *
	 * @param string $action  activate_license, check_license or deactivate_license.
	 * @param string $license License key.
	 * @return array{ok:bool,data:?object,error:string}
	 */
	private static function api( $action, $license ) {
		$response = wp_remote_post(
			OGNIVID_LIB_STORE_URL,
			array(
				'timeout' => 20,
				'body'    => array(
					'edd_action' => $action,
					'license'    => $license,
					'item_id'    => OGNIVID_LIB_ITEM_ID,
					'item_name'  => rawurlencode( OGNIVID_LIB_ITEM_NAME ),
					'url'        => home_url(),
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'ok'    => false,
				'data'  => null,
				'error' => __( 'Could not connect to the OGNIVID license server.', 'ognivid-library' ) . ' (' . $response->get_error_message() . ')',
			);
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ) );
		if ( 200 !== $code || ! is_object( $data ) ) {
			return array(
				'ok'    => false,
				'data'  => null,
				/* translators: %d: HTTP status code */
				'error' => sprintf( __( 'The license server returned an error (HTTP %d).', 'ognivid-library' ), $code ),
			);
		}
		return array(
			'ok'    => true,
			'data'  => $data,
			'error' => '',
		);
	}

	/**
	 * Human readable message for a license status.
	 *
	 * @param string      $status License status.
	 * @param object|null $data   Server response.
	 * @return string
	 */
	public static function status_message( $status, $data = null ) {
		switch ( $status ) {
			case 'valid':
				return '';
			case 'expired':
				$date = ( $data && ! empty( $data->expires ) ) ? date_i18n( get_option( 'date_format' ), strtotime( $data->expires ) ) : '';
				/* translators: %s: expiry date */
				return trim( sprintf( __( 'The license expired %s. Renew it in My Account to unlock Pro templates again.', 'ognivid-library' ), $date ) );
			case 'revoked':
			case 'disabled':
				return __( 'This license has been disabled.', 'ognivid-library' );
			case 'missing':
				return __( 'This is a Pro template. Activate a license key to insert it.', 'ognivid-library' );
			case 'invalid':
				return __( 'The license key is not valid.', 'ognivid-library' );
			case 'inactive':
			case 'site_inactive':
				return __( 'The license is not active on this website yet.', 'ognivid-library' );
			case 'item_name_mismatch':
			case 'invalid_item_id':
				return __( 'This license key is not for OGNIVID Library.', 'ognivid-library' );
			case 'no_activations_left':
				return __( 'This license has reached its website limit. Deactivate it on another website first.', 'ognivid-library' );
			default:
				return __( 'Something went wrong. Please try again.', 'ognivid-library' );
		}
	}

	/**
	 * Save the server's answer.
	 *
	 * @param object $data Server response.
	 * @return string Status.
	 */
	private static function store_result( $data ) {
		$status = isset( $data->license ) ? sanitize_key( $data->license ) : 'invalid';
		if ( isset( $data->error ) && ! empty( $data->error ) ) {
			$status = sanitize_key( $data->error );
		}
		update_option( self::OPT_STATUS, $status, false );
		update_option(
			self::OPT_DATA,
			array(
				'expires'          => isset( $data->expires ) ? sanitize_text_field( (string) $data->expires ) : '',
				'license_limit'    => isset( $data->license_limit ) ? (int) $data->license_limit : 0,
				'site_count'       => isset( $data->site_count ) ? (int) $data->site_count : 0,
				'activations_left' => isset( $data->activations_left ) ? sanitize_text_field( (string) $data->activations_left ) : '',
				'customer_name'    => isset( $data->customer_name ) ? sanitize_text_field( (string) $data->customer_name ) : '',
			),
			false
		);
		$msg = self::status_message( $status, $data );
		if ( $msg ) {
			update_option( self::OPT_ERROR, $msg, false );
		} else {
			delete_option( self::OPT_ERROR );
		}
		update_option( self::RECHECK, time(), false );
		return $status;
	}

	/**
	 * Activate a license on this site.
	 *
	 * @param string $license License key.
	 */
	public static function activate( $license ) {
		$res = self::api( 'activate_license', $license );
		if ( ! $res['ok'] ) {
			update_option( self::OPT_ERROR, $res['error'], false );
			return;
		}
		update_option( self::OPT_KEY, $license, false );
		self::store_result( $res['data'] );
	}

	/**
	 * Update the status from the template server's answer
	 * (for example after the license was disabled in My Account).
	 *
	 * @param string $status License status.
	 */
	public static function apply_server_status( $status ) {
		$status = sanitize_key( (string) $status );
		$known  = array( 'invalid', 'invalid_item_id', 'item_name_mismatch', 'expired', 'disabled', 'inactive', 'site_inactive', 'revoked', 'missing' );
		if ( ! in_array( $status, $known, true ) ) {
			return;
		}
		update_option( self::OPT_STATUS, $status, false );
		update_option( self::OPT_ERROR, self::status_message( $status ), false );
		update_option( self::RECHECK, time(), false );
	}

	/**
	 * Deactivate the license on this site and forget it.
	 */
	public static function deactivate() {
		$license = self::get_key();
		if ( '' !== $license ) {
			$res = self::api( 'deactivate_license', $license );
			if ( ! $res['ok'] ) {
				update_option( self::OPT_ERROR, $res['error'], false );
				return;
			}
		}
		foreach ( array( self::OPT_KEY, self::OPT_STATUS, self::OPT_DATA, self::OPT_ERROR, self::RECHECK ) as $opt ) {
			delete_option( $opt );
		}
	}

	/**
	 * Re-check the license with the server.
	 * Every 6 hours in wp-admin; every minute on the OGNIVID Library page.
	 */
	public static function maybe_recheck() {
		$license = self::get_key();
		if ( '' === $license || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$on_page  = isset( $_GET['page'] ) && self::PAGE === sanitize_key( wp_unslash( $_GET['page'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only page check.
		$interval = $on_page ? MINUTE_IN_SECONDS : 6 * HOUR_IN_SECONDS;
		if ( time() - (int) get_option( self::RECHECK, 0 ) < $interval ) {
			return;
		}
		update_option( self::RECHECK, time(), false ); // Avoid repeated checks while the server is down.
		$res = self::api( 'check_license', $license );
		if ( $res['ok'] ) {
			self::store_result( $res['data'] );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Form                                                                 */
	/* ------------------------------------------------------------------ */

	/**
	 * Handle the license form.
	 */
	public static function handle_form() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Access denied.', 'ognivid-library' ), 403 );
		}
		check_admin_referer( 'ognivid_lib_license' );

		$do = isset( $_POST['ognivid_do'] ) ? sanitize_key( wp_unslash( $_POST['ognivid_do'] ) ) : '';
		if ( 'activate' === $do ) {
			$license = isset( $_POST['license_key'] ) ? sanitize_text_field( wp_unslash( $_POST['license_key'] ) ) : '';
			$license = trim( $license );
			if ( '' === $license ) {
				update_option( self::OPT_ERROR, __( 'Please enter a license key.', 'ognivid-library' ), false );
			} else {
				self::activate( $license );
			}
		} elseif ( 'deactivate' === $do ) {
			self::deactivate();
		} elseif ( 'recheck' === $do ) {
			delete_option( self::RECHECK );
			self::maybe_recheck();
		}

		wp_safe_redirect( self::page_url() );
		exit;
	}

	/**
	 * License key with the middle hidden.
	 *
	 * @return string
	 */
	private static function masked_key() {
		$key = self::get_key();
		$len = strlen( $key );
		if ( $len <= 8 ) {
			return str_repeat( '•', $len );
		}
		return substr( $key, 0, 4 ) . str_repeat( '•', $len - 8 ) . substr( $key, -4 );
	}

	/**
	 * Admin page.
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$key    = self::get_key();
		$status = self::get_status();
		$data   = (array) get_option( self::OPT_DATA, array() );
		$error  = (string) get_option( self::OPT_ERROR, '' );
		$labels = array(
			'valid'         => array( __( 'Active', 'ognivid-library' ), 'ok' ),
			'expired'       => array( __( 'Expired', 'ognivid-library' ), 'bad' ),
			'site_inactive' => array( __( 'Not active on this website', 'ognivid-library' ), 'warn' ),
			'inactive'      => array( __( 'Not active', 'ognivid-library' ), 'warn' ),
			'disabled'      => array( __( 'Disabled', 'ognivid-library' ), 'bad' ),
			'revoked'       => array( __( 'Disabled', 'ognivid-library' ), 'bad' ),
		);
		$label  = $labels[ $status ] ?? array( __( 'Not valid', 'ognivid-library' ), 'bad' );
		?>
		<div class="wrap ognivid-lib-license">
			<h1>OGNIVID Library</h1>

			<?php if ( $error ) : ?>
				<div class="notice notice-error inline"><p><?php echo esc_html( $error ); ?></p></div>
			<?php endif; ?>

			<div class="card">
				<h2><?php esc_html_e( 'How to use the templates', 'ognivid-library' ); ?></h2>
				<ol>
					<li><?php esc_html_e( 'Edit a page with Elementor.', 'ognivid-library' ); ?></li>
					<li><?php esc_html_e( 'Click the green OGNIVID button in the "Drag widget here" area.', 'ognivid-library' ); ?></li>
					<li><?php esc_html_e( 'Pick a template, click it to preview, then click Insert.', 'ognivid-library' ); ?></li>
				</ol>
				<p><?php esc_html_e( 'Templates marked Free can be inserted without a license. Templates marked Pro need an active license key.', 'ognivid-library' ); ?></p>
			</div>

			<div class="card">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="ognivid_lib_license">
					<?php wp_nonce_field( 'ognivid_lib_license' ); ?>

					<?php if ( '' === $key ) : ?>
						<h2><?php esc_html_e( 'Unlock Pro templates (optional)', 'ognivid-library' ); ?></h2>
						<p><?php esc_html_e( 'Enter your license key to unlock all Pro templates in the Elementor editor.', 'ognivid-library' ); ?></p>
						<ol>
							<li>
								<?php
								printf(
									/* translators: 1: product page URL, 2: My Account URL */
									wp_kses_post( __( '<a href="%1$s" target="_blank" rel="noopener">Get a license</a> or sign in to <a href="%2$s" target="_blank" rel="noopener">My Account</a> on OGNIVID.', 'ognivid-library' ) ),
									esc_url( self::product_url() ),
									esc_url( OGNIVID_LIB_STORE_URL . '/account/' )
								);
								?>
							</li>
							<li><?php esc_html_e( 'Copy your OGNIVID Library license key.', 'ognivid-library' ); ?></li>
							<li><?php esc_html_e( 'Paste it below and click Activate.', 'ognivid-library' ); ?></li>
						</ol>
						<div class="ognivid-row">
							<input type="text" name="license_key" class="regular-text code" autocomplete="off" placeholder="<?php esc_attr_e( 'License key', 'ognivid-library' ); ?>">
							<button type="submit" name="ognivid_do" value="activate" class="button button-primary"><?php esc_html_e( 'Activate', 'ognivid-library' ); ?></button>
						</div>
						<p class="description">
							<?php
							printf(
								/* translators: %s: privacy policy URL */
								wp_kses_post( __( 'Activating sends your license key and this website\'s address to assets.ognivid.com. See the <a href="%s" target="_blank" rel="noopener">Privacy Policy</a>.', 'ognivid-library' ) ),
								esc_url( OGNIVID_LIB_STORE_URL . '/privacy-policy/' )
							);
							?>
						</p>
					<?php else : ?>
						<h2><?php esc_html_e( 'License status', 'ognivid-library' ); ?>:
							<span class="ognivid-status ognivid-status--<?php echo esc_attr( $label[1] ); ?>"><?php echo esc_html( $label[0] ); ?></span>
						</h2>
						<dl>
							<dt><?php esc_html_e( 'License key', 'ognivid-library' ); ?></dt>
							<dd><code><?php echo esc_html( self::masked_key() ); ?></code></dd>
							<?php if ( ! empty( $data['customer_name'] ) ) : ?>
								<dt><?php esc_html_e( 'Owner', 'ognivid-library' ); ?></dt>
								<dd><?php echo esc_html( $data['customer_name'] ); ?></dd>
							<?php endif; ?>
							<dt><?php esc_html_e( 'Valid until', 'ognivid-library' ); ?></dt>
							<dd>
								<?php
								if ( empty( $data['expires'] ) ) {
									echo '—';
								} elseif ( 'lifetime' === $data['expires'] ) {
									esc_html_e( 'Lifetime', 'ognivid-library' );
								} else {
									echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $data['expires'] ) ) );
								}
								?>
							</dd>
							<dt><?php esc_html_e( 'Websites', 'ognivid-library' ); ?></dt>
							<dd>
								<?php
								if ( empty( $data['license_limit'] ) ) {
									/* translators: %d: number of sites */
									printf( esc_html__( '%d in use (unlimited)', 'ognivid-library' ), (int) ( $data['site_count'] ?? 0 ) );
								} else {
									/* translators: 1: used sites, 2: limit */
									printf( esc_html__( '%1$d of %2$d', 'ognivid-library' ), (int) $data['site_count'], (int) $data['license_limit'] );
								}
								?>
							</dd>
						</dl>
						<div class="ognivid-row">
							<?php if ( in_array( $status, array( 'site_inactive', 'inactive' ), true ) ) : ?>
								<input type="hidden" name="license_key" value="<?php echo esc_attr( $key ); ?>">
								<button type="submit" name="ognivid_do" value="activate" class="button button-primary"><?php esc_html_e( 'Activate on this website', 'ognivid-library' ); ?></button>
							<?php endif; ?>
							<button type="submit" name="ognivid_do" value="recheck" class="button"><?php esc_html_e( 'Check again', 'ognivid-library' ); ?></button>
							<button type="submit" name="ognivid_do" value="deactivate" class="button button-link-delete"><?php esc_html_e( 'Deactivate / change license', 'ognivid-library' ); ?></button>
							<a class="button button-link" href="<?php echo esc_url( OGNIVID_LIB_STORE_URL . '/account/' ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'My Account', 'ognivid-library' ); ?></a>
						</div>
					<?php endif; ?>
				</form>
			</div>
		</div>
		<?php
	}
}
