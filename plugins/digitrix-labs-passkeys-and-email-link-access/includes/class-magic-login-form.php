<?php
namespace DigitrixLabs\PasskeysEmailLinkAccess;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Frontend and Login Page Form Handler.
 */
class Form {
	/**
	 * Singleton instance of this class.
	 *
	 * @var Form
	 */
	private static $instance = null;

	/**
	 * Get the singleton instance.
	 *
	 * @return Form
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
		// Enqueue scripts and styles for frontend
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );

		// Register shortcode
		add_shortcode( 'digitrix_passkeys_email_login_form', array( $this, 'render_shortcode_form' ) );

		// Integrate with default wp-login.php
		add_action( 'login_enqueue_scripts', array( $this, 'enqueue_login_assets' ) );
		add_action( 'login_form', array( $this, 'integrate_login_page' ) );
		add_filter( 'login_message', array( $this, 'display_login_messages' ) );
	}

	/**
	 * Enqueue assets for frontend pages (shortcodes).
	 */
	public function enqueue_assets() {
		$settings = get_option( 'digitrix_labs_pe_access_settings', array() );
		$enabled  = isset( $settings['enabled'] ) ? $settings['enabled'] : '1';

		if ( '1' !== $enabled ) {
			return;
		}

		wp_enqueue_style(
			'dl-pe-access-public',
			DIGITRIX_LABS_PE_ACCESS_URL . 'public/css/public-style.css',
			array(),
			DIGITRIX_LABS_PE_ACCESS_VERSION
		);

		wp_enqueue_script(
			'dl-pe-access-public',
			DIGITRIX_LABS_PE_ACCESS_URL . 'public/js/public-script.js',
			array( 'jquery' ),
			DIGITRIX_LABS_PE_ACCESS_VERSION,
			true
		);

		wp_localize_script( 'dl-pe-access-public', 'dl_pe_access_vars', array(
			'ajax_url'     => admin_url( 'admin-ajax.php' ),
			'nonce'        => wp_create_nonce( 'dl_pe_access_action' ),
			'sending_text' => __( 'Sending link...', 'digitrix-labs-passkeys-and-email-link-access' )
		) );
	}

	/**
	 * Enqueue assets specifically for wp-login.php page.
	 */
	public function enqueue_login_assets() {
		$settings           = get_option( 'digitrix_labs_pe_access_settings', array() );
		$enabled            = isset( $settings['enabled'] ) ? $settings['enabled'] : '1';
		$integrate_wp_login = isset( $settings['integrate_wp_login'] ) ? $settings['integrate_wp_login'] : '1';

		if ( '1' !== $enabled || '1' !== $integrate_wp_login ) {
			return;
		}

		// Enqueue our same public assets on login screen
		wp_enqueue_style(
			'dl-pe-access-public',
			DIGITRIX_LABS_PE_ACCESS_URL . 'public/css/public-style.css',
			array(),
			DIGITRIX_LABS_PE_ACCESS_VERSION
		);

		wp_enqueue_script(
			'dl-pe-access-public',
			DIGITRIX_LABS_PE_ACCESS_URL . 'public/js/public-script.js',
			array( 'jquery' ),
			DIGITRIX_LABS_PE_ACCESS_VERSION,
			true
		);

		wp_localize_script( 'dl-pe-access-public', 'dl_pe_access_vars', array(
			'ajax_url'     => admin_url( 'admin-ajax.php' ),
			'nonce'        => wp_create_nonce( 'dl_pe_access_action' ),
			'sending_text' => __( 'Sending link...', 'digitrix-labs-passkeys-and-email-link-access' )
		) );

		// Enqueue Passkey Biometric scripts if enabled
		$enable_passkeys = isset( $settings['enable_passkeys'] ) ? $settings['enable_passkeys'] : '0';
		if ( '1' === $enable_passkeys ) {
			wp_enqueue_script(
				'dl-pe-access-webauthn',
				DIGITRIX_LABS_PE_ACCESS_URL . 'public/js/webauthn-handler.js',
				array( 'jquery' ),
				DIGITRIX_LABS_PE_ACCESS_VERSION,
				true
			);

			wp_localize_script( 'dl-pe-access-webauthn', 'dl_pe_access_passkeys_vars', array(
				'ajax_url'    => admin_url( 'admin-ajax.php' ),
				'login_nonce' => wp_create_nonce( 'dl_passkeys_login_nonce' )
			) );
		}
	}

	/**
	 * Renders frontend Magic Login form via shortcode [digitrix_passkeys_email_login_form].
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string Form HTML.
	 */
	public function render_shortcode_form( $atts ) {
		$settings = get_option( 'digitrix_labs_pe_access_settings', array() );
		$enabled  = isset( $settings['enabled'] ) ? $settings['enabled'] : '1';

		if ( '1' !== $enabled ) {
			return '<div class="dl-pe-access-error-notice">' . esc_html__( 'Passwordless login is currently disabled.', 'digitrix-labs-passkeys-and-email-link-access' ) . '</div>';
		}

		// Check if user is already logged in
		if ( is_user_logged_in() ) {
			$current_user = wp_get_current_user();
			return sprintf(
				'<div class="dl-pe-access-logged-in-notice">%s <strong>%s</strong>. <a href="%s">%s</a></div>',
				esc_html__( 'You are already logged in as', 'digitrix-labs-passkeys-and-email-link-access' ),
				esc_html( $current_user->display_name ),
				esc_url( wp_logout_url( get_permalink() ) ),
				esc_html__( 'Log out', 'digitrix-labs-passkeys-and-email-link-access' )
			);
		}

		// Build Form HTML
		ob_start();
		?>
		<div class="dl-pe-access-form-container">
			<form class="dl-pe-access-request-form" method="post">
				<div class="dl-pe-access-form-group">
					<label for="dl-pe-access-user-login-sc" class="dl-pe-access-label"><?php esc_html_e( 'Username or Email Address', 'digitrix-labs-passkeys-and-email-link-access' ); ?></label>
					<input type="text" name="user_login" id="dl-pe-access-user-login-sc" class="dl-pe-access-input" required placeholder="<?php esc_attr_e( 'e.g. john@example.com', 'digitrix-labs-passkeys-and-email-link-access' ); ?>">
				</div>

				<!-- Honeypot anti-spam check (Hidden field) -->
				<?php if ( isset( $settings['enable_honeypot'] ) && '1' === $settings['enable_honeypot'] ) : ?>
					<div class="dl-pe-access-hp-container" style="position: absolute; left: -9999px; top: -9999px;">
						<label for="dl_pe_access_username_hp_sc">Leave this field blank</label>
						<input type="text" name="dl_pe_access_username_hp" id="dl_pe_access_username_hp_sc" tabindex="-1" autocomplete="off" />
					</div>
				<?php endif; ?>

				<button type="submit" class="dl-pe-access-submit-btn">
					<span class="dl-pe-access-btn-text"><?php esc_html_e( 'Send Secure Login Link', 'digitrix-labs-passkeys-and-email-link-access' ); ?></span>
					<span class="dl-pe-access-spinner" style="display: none;"></span>
				</button>

				<div class="dl-pe-access-response-message" style="display: none;"></div>
			</form>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Modifies the standard wp-login.php form to inject Magic Login triggers.
	 */
	public function integrate_login_page() {
		$settings           = get_option( 'digitrix_labs_pe_access_settings', array() );
		$enabled            = isset( $settings['enabled'] ) ? $settings['enabled'] : '1';
		$integrate_wp_login = isset( $settings['integrate_wp_login'] ) ? $settings['integrate_wp_login'] : '1';

		if ( '1' !== $enabled || '1' !== $integrate_wp_login ) {
			return;
		}

		// Output HTML triggers to allow toggling between password and magic login modes
		?>
		<div id="dl-pe-access-login-toggle-container">
			<a href="#" id="dl-pe-access-toggle-link" data-mode="magic">
				<span class="dashicons dashicons-email"></span> <?php esc_html_e( 'Log in with Email Link', 'digitrix-labs-passkeys-and-email-link-access' ); ?>
			</a>
		</div>

		<?php
		// Output Passkey Login Button if enabled
		$enable_passkeys = isset( $settings['enable_passkeys'] ) ? $settings['enable_passkeys'] : '0';
		if ( '1' === $enable_passkeys ) :
			?>
			<button type="button" id="dl-pe-access-passkey-login-btn" class="button button-secondary button-large" style="display: none; width: 100%; margin-top: 10px; justify-content: center; align-items: center; gap: 8px;">
				<span class="dashicons dashicons-admin-network" style="margin: 0; line-height: 1.8;"></span>
				<span class="dl-pe-access-btn-text"><?php esc_html_e( 'Log in with Passkey', 'digitrix-labs-passkeys-and-email-link-access' ); ?></span>
				<span class="dl-pe-access-spinner" style="display: none; border-color: rgba(0,0,0,0.1); border-top-color: #3b82f6; width: 15px; height: 15px; margin-left: 8px;"></span>
			</button>
			<div id="dl-pe-access-passkey-response" style="display: none; margin-top: 10px; margin-bottom: 10px; padding: 10px; border-radius: 4px; font-weight: 500; font-size: 13px; line-height: 1.4; text-align: center;"></div>
			<?php
		endif;
		?>

		<!-- Hidden template for AJAX-based Magic Login form in wp-login.php page -->
		<div id="dl-pe-access-login-form-fields" style="display: none;">
			<div class="dl-pe-access-form-group">
				<label for="dl-pe-access-user-login-wp"><?php esc_html_e( 'Username or Email Address', 'digitrix-labs-passkeys-and-email-link-access' ); ?></label>
				<input type="text" name="user_login" id="dl-pe-access-user-login-wp" class="input" size="20" placeholder="<?php esc_attr_e( 'e.g. john@example.com', 'digitrix-labs-passkeys-and-email-link-access' ); ?>">
			</div>

			<!-- Honeypot anti-spam check (Hidden field) -->
			<?php if ( isset( $settings['enable_honeypot'] ) && '1' === $settings['enable_honeypot'] ) : ?>
				<div style="position: absolute; left: -9999px; top: -9999px;">
					<input type="text" name="dl_pe_access_username_hp" id="dl_pe_access_username_hp_wp" tabindex="-1" autocomplete="off" />
				</div>
			<?php endif; ?>

			<p class="submit">
				<button type="submit" id="dl-pe-access-wp-submit" class="button button-primary button-large">
					<span class="dl-pe-access-btn-text"><?php esc_html_e( 'Send Secure Link', 'digitrix-labs-passkeys-and-email-link-access' ); ?></span>
					<span class="dl-pe-access-spinner" style="display: none;"></span>
				</button>
			</p>
			<div class="clear"></div>

			<div class="dl-pe-access-response-message" style="display: none; margin-top: 15px; clear: both;"></div>
		</div>
		<?php
	}

	/**
	 * Display custom error or success messages on the WordPress login screen.
	 *
	 * @param string $message Existing message.
	 * @return string Modified message.
	 */
	public function display_login_messages( $message ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['dl-pe-access-error'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$error_type = sanitize_text_field( wp_unslash( $_GET['dl-pe-access-error'] ) );
			$error_text = __( 'An unknown error occurred. Please try again.', 'digitrix-labs-passkeys-and-email-link-access' );

			if ( 'expired' === $error_type ) {
				$error_text = __( 'Your secure login link is invalid or has expired. Please request a new one.', 'digitrix-labs-passkeys-and-email-link-access' );
			} elseif ( 'invalid_user' === $error_type ) {
				$error_text = __( 'No user account found associated with that login link.', 'digitrix-labs-passkeys-and-email-link-access' );
			}

			$message .= sprintf(
				'<div id="login_error" class="notice notice-error"><p>%s</p></div>',
				esc_html( $error_text )
			);
		}

		return $message;
	}
}
