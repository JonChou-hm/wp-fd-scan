<?php
/**
 * OTP login module.
 *
 * Was a standalone plugin (inboxy-otp-login). Merged in 2026-09 so a merchant
 * connects once instead of pasting the same Inboxy token into two plugins.
 * The class body is unchanged apart from two things: it uses the shared
 * Inboxy_Security (one token, one encryption key) instead of its own copy, and
 * its assets moved to assets/otp/ so admin.css and admin.js stop colliding
 * with the connector's.
 *
 * @package Inboxy_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * WhatsApp OTP phone login: the "WhatsApp login" settings tab, the setup and
 * connect/disconnect AJAX handlers, and the frontend popup (enqueue, render,
 * request/verify/complete) that lets a shopper log in or register with a
 * verified phone number instead of a password.
 */
final class Inboxy_OTP_Login {

	/**
	 * The single shared instance, created on first use.
	 *
	 * @var Inboxy_OTP_Login|null
	 */
	private static $instance = null;

	/**
	 * Get the single shared instance, creating it on first call.
	 *
	 * @return Inboxy_OTP_Login
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * WooCommerce is a hard dependency of this module: the settings tab lives
	 * under the WooCommerce menu and the frontend localizer calls
	 * wc_get_cart_url() / wc_get_checkout_url(). The plugin bootstrap already
	 * refuses to construct this class without WooCommerce and shows the one
	 * "requires WooCommerce" notice, so there is no second check here — the
	 * module used to carry its own copy, which could only ever produce a
	 * duplicate notice on a screen this class never reached.
	 */
	private function __construct() {
		// WP-SEC-003: keep the verified-phone marker in sync with billing_phone.
		Inboxy_OTP_User_Login::init_hooks();

		// Admin. The module has no menu entry of its own: it is the
		// "WhatsApp login" tab on the single Inboxy settings page. Two entries
		// under WooCommerce for one plugin is exactly the confusion the merge
		// set out to remove (STAB-WP-001).
		add_action( 'admin_enqueue_scripts', array( $this, 'admin_enqueue' ) );
		add_action( 'wp_ajax_inboxy_otp_admin_connect', array( $this, 'ajax_admin_connect' ) );
		add_action( 'wp_ajax_inboxy_otp_admin_setup', array( $this, 'ajax_admin_setup' ) );
		add_action( 'wp_ajax_inboxy_otp_admin_disconnect', array( $this, 'ajax_admin_disconnect' ) );
		add_action( 'wp_ajax_inboxy_otp_save_settings', array( $this, 'ajax_save_settings' ) );

		add_action( 'init', array( $this, 'register_surfaces' ), 11 );
	}

	/**
	 * Whether the merchant has finished OTP setup (template created, language chosen).
	 *
	 * @return bool True once ajax_admin_setup() has completed successfully.
	 */
	private function is_configured() {
		return get_option( 'inboxy_otp_configured', false );
	}

	// ===========================================
	// ADMIN MENU & PAGE
	// ===========================================

	/**
	 * Enqueue the admin CSS/JS for the "WhatsApp login" tab.
	 *
	 * @param string $hook Current admin page hook suffix, as passed by WordPress to admin_enqueue_scripts; compared against Inboxy_Admin::PAGE_HOOK and the active tab so assets load only on our tab.
	 */
	public function admin_enqueue( $hook ) {
		if ( Inboxy_Admin::PAGE_HOOK !== $hook || 'otp' !== Inboxy_Admin::current_tab() ) {
			return;
		}

		wp_enqueue_style(
			'inboxy-otp-admin',
			INBOXY_OTP_URL . 'assets/otp/admin.css',
			array(),
			INBOXY_OTP_VERSION
		);

		wp_enqueue_script(
			'inboxy-otp-admin',
			INBOXY_OTP_URL . 'assets/otp/admin.js',
			array( 'jquery' ),
			INBOXY_OTP_VERSION,
			true
		);

		wp_localize_script(
			'inboxy-otp-admin',
			'inboxyOtpAdmin',
			array(
				'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
				'nonce'         => wp_create_nonce( 'inboxy_otp_admin_nonce' ),
				'settingsNonce' => wp_create_nonce( 'inboxy_otp_settings' ),
				'i18n'          => self::admin_strings(),
			)
		);
	}

	/**
	 * Every sentence assets/otp/admin.js can show, in the admin's language.
	 *
	 * The script keeps an English fallback for each key, so a page served from
	 * a stale cache with an older localised object still says something.
	 *
	 * @return array<string, string>
	 */
	public static function admin_strings() {
		return array(
			'invalidToken'      => __( 'Please enter a valid API token.', 'inboxy-for-woocommerce' ),
			'connecting'        => __( 'Connecting...', 'inboxy-for-woocommerce' ),
			'connect'           => __( 'Connect', 'inboxy-for-woocommerce' ),
			/* translators: %s: the Inboxy company name the token belongs to. */
			'connectedTo'       => __( 'Connected to %s', 'inboxy-for-woocommerce' ),
			'connectionFailed'  => __( 'Connection failed.', 'inboxy-for-woocommerce' ),
			'network'           => __( 'Network error. Please try again.', 'inboxy-for-woocommerce' ),
			'activating'        => __( 'Activating...', 'inboxy-for-woocommerce' ),
			'activate'          => __( 'Activate OTP Login', 'inboxy-for-woocommerce' ),
			'setupFailed'       => __( 'Setup failed.', 'inboxy-for-woocommerce' ),
			'confirmTurnOff'    => __( 'Turn off WhatsApp login? Your store stays connected to Inboxy.', 'inboxy-for-woocommerce' ),
			'turningOff'        => __( 'Turning off...', 'inboxy-for-woocommerce' ),
			'turnOff'           => __( 'Turn off WhatsApp login', 'inboxy-for-woocommerce' ),
			'turnOffFailed'     => __( 'Failed to turn off WhatsApp login.', 'inboxy-for-woocommerce' ),
			'saving'            => __( 'Saving...', 'inboxy-for-woocommerce' ),
			'couldNotSave'      => __( 'Could not save.', 'inboxy-for-woocommerce' ),
			'couldNotSaveRetry' => __( 'Could not save. Please try again.', 'inboxy-for-woocommerce' ),
		);
	}

	/**
	 * Render the "WhatsApp login" tab body.
	 *
	 * Called by Inboxy_Admin, which has already drawn the page chrome and
	 * checked the capability. The check is repeated because this method is
	 * public and a future caller may not.
	 */
	public function render_settings_tab() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$configured   = $this->is_configured();
		$company_name = get_option( 'inboxy_otp_company_name', '' );
		$security     = new Inboxy_Security();
		$has_token    = $security->has_api_token();
		$token_prefix = get_option( 'inboxy_otp_token_prefix', '' );
		$settings     = Inboxy_OTP_Settings::get();

		?>
		<div class="inboxy-otp-admin">
			<?php if ( $configured ) : ?>
				<div class="inboxy-card inboxy-card-connected">
					<div class="inboxy-status-badge inboxy-status-active"><?php esc_html_e( 'Set up', 'inboxy-for-woocommerce' ); ?></div>
					<h2><?php esc_html_e( 'WhatsApp login', 'inboxy-for-woocommerce' ); ?></h2>
					<table class="inboxy-info-table">
						<tr>
							<th><?php esc_html_e( 'Company', 'inboxy-for-woocommerce' ); ?></th>
							<td><?php echo esc_html( $company_name ); ?></td>
						</tr>
						<tr>
							<th><?php esc_html_e( 'Token', 'inboxy-for-woocommerce' ); ?></th>
							<td><code><?php echo esc_html( $token_prefix ); ?>&hellip;</code></td>
						</tr>
					</table>
					<div class="inboxy-actions">
						<?php
						/*
						 * EC08-01: own ids. This tab used to reuse the store tab's
						 * `inboxy-disconnect-btn`, and assets/js/admin.js (loaded on
						 * every tab) bound that id to the full store disconnect, so
						 * one click here disconnected the whole store.
						 */
						?>
						<button type="button" id="inboxy-otp-disconnect-btn" class="button button-secondary">
							<?php esc_html_e( 'Turn off WhatsApp login', 'inboxy-for-woocommerce' ); ?>
						</button>
					</div>
				</div>

				<?php $this->render_settings_form( $settings ); ?>
			<?php else : ?>
				<!-- Setup Wizard -->
				<div class="inboxy-wizard">
					<!-- Step 1: API Token. STAB-WP-011: skipped when the store is
						already connected — one-click connect stores the same token
						this wizard would ask for, so asking again was a dead end. -->
					<div id="inboxy-step-token" class="inboxy-card"<?php echo $has_token ? ' style="display:none;"' : ''; ?>>
						<div class="inboxy-step-indicator"><?php echo esc_html( self::step_label( 1 ) ); ?></div>
						<h2><?php esc_html_e( 'Connect to Inboxy', 'inboxy-for-woocommerce' ); ?></h2>
						<p>
							<?php
							printf(
								/* translators: %s: a link labelled "Inboxy dashboard". */
								esc_html( __( 'Enter your Inboxy API token to connect your store. You can find it in your %s.', 'inboxy-for-woocommerce' ) ),
								'<a href="https://app.inboxy.chat/api" target="_blank" rel="noopener">' . esc_html( __( 'Inboxy dashboard', 'inboxy-for-woocommerce' ) ) . '</a>'
							);
							?>
						</p>

						<div class="inboxy-field">
							<label for="inboxy-otp-api-token"><?php esc_html_e( 'API Token', 'inboxy-for-woocommerce' ); ?></label>
							<input type="password" id="inboxy-otp-api-token" dir="ltr" placeholder="inboxy_xxxxxxxxxxxx" autocomplete="off" />
						</div>

						<div id="inboxy-token-error" class="inboxy-error" style="display:none;"></div>
						<div id="inboxy-token-success" class="inboxy-success-msg" style="display:none;"></div>

						<button type="button" id="inboxy-otp-connect-btn" class="button button-primary"><?php esc_html_e( 'Connect', 'inboxy-for-woocommerce' ); ?></button>
					</div>

					<!-- Step 2: Language -->
					<div id="inboxy-step-language" class="inboxy-card"<?php echo $has_token ? '' : ' style="display:none;"'; ?>>
						<div class="inboxy-step-indicator"><?php echo esc_html( self::step_label( 2 ) ); ?></div>
						<h2><?php esc_html_e( 'Choose OTP Language', 'inboxy-for-woocommerce' ); ?></h2>
						<p><?php esc_html_e( 'Select the language for the WhatsApp OTP message your customers will receive.', 'inboxy-for-woocommerce' ); ?></p>

						<?php // The two previews are the template text itself, so they stay in their own language. ?>
						<div class="inboxy-radio-group">
							<label class="inboxy-radio">
								<input type="radio" name="inboxy_language" value="en" checked />
								<span class="inboxy-radio-label"><?php esc_html_e( 'English', 'inboxy-for-woocommerce' ); ?></span>
								<span class="inboxy-radio-desc" lang="en" dir="ltr">Your verification code is {{code}}</span>
							</label>
							<label class="inboxy-radio">
								<input type="radio" name="inboxy_language" value="ar" />
								<span class="inboxy-radio-label"><?php esc_html_e( 'Arabic (العربية)', 'inboxy-for-woocommerce' ); ?></span>
								<span class="inboxy-radio-desc" lang="ar" dir="rtl">رمز التحقق الخاص بك هو {{code}}</span>
							</label>
						</div>

						<div id="inboxy-setup-error" class="inboxy-error" style="display:none;"></div>

						<button id="inboxy-setup-btn" class="button button-primary"><?php esc_html_e( 'Activate OTP Login', 'inboxy-for-woocommerce' ); ?></button>
					</div>

					<!-- Step 3: Done -->
					<div id="inboxy-step-done" class="inboxy-card" style="display:none;">
						<div class="inboxy-done-icon">
							<svg width="48" height="48" viewBox="0 0 24 24" fill="none">
								<circle cx="12" cy="12" r="10" fill="#6366f1"/>
								<path d="M7 12l3 3 7-7" stroke="#fff" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/>
							</svg>
						</div>
						<h2><?php esc_html_e( 'OTP Login is Active!', 'inboxy-for-woocommerce' ); ?></h2>
						<p id="inboxy-setup-status" class="inboxy-success-msg" style="display:none;"></p>
						<p><?php esc_html_e( 'Your customers will now be asked to verify their phone via WhatsApp before adding products to their cart.', 'inboxy-for-woocommerce' ); ?></p>
						<p><a href="<?php echo esc_url( self::shop_url() ); ?>" target="_blank" class="button button-primary"><?php esc_html_e( 'Test on your store', 'inboxy-for-woocommerce' ); ?></a></p>
					</div>
				</div>
			<?php endif; ?>

		</div>
		<?php
	}

	/**
	 * "Step 1 of 2" for the setup wizard, in the admin's language.
	 *
	 * @param int $step The step being shown.
	 * @return string
	 */
	private static function step_label( $step ) {
		return sprintf(
			/* translators: 1: the current setup step, 2: how many steps there are. */
			__( 'Step %1$d of %2$d', 'inboxy-for-woocommerce' ),
			$step,
			2
		);
	}

	/**
	 * The storefront's shop page, where a merchant can try the login popup.
	 *
	 * WooCommerce's own page, not `/shop/`: an Arabic store's shop page is
	 * often `/المتجر/`, and a store can use any slug.
	 *
	 * @return string
	 */
	private static function shop_url() {
		$url = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : '';
		return $url ? $url : home_url( '/' );
	}

	// ===========================================
	// ADMIN AJAX HANDLERS
	// ===========================================

	/**
	 * AJAX: validate and store the merchant's Inboxy API token (setup step 1).
	 */
	public function ajax_admin_connect() {
		check_ajax_referer( 'inboxy_otp_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'inboxy-for-woocommerce' ) ) );
		}

		$token    = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
		$security = new Inboxy_Security();

		if ( ! $security->validate_token_format( $token ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid token format.', 'inboxy-for-woocommerce' ) ) );
		}

		// Validate token with Inboxy API.
		$api    = new Inboxy_OTP_Api( $token );
		$result = $api->validate_token();

		if ( empty( $result['valid'] ) ) {
			$msg = isset( $result['error'] ) ? $result['error'] : __( 'Invalid token.', 'inboxy-for-woocommerce' );
			wp_send_json_error( array( 'message' => $msg ) );
		}

		// Store token.
		$security->store_api_token( $token );
		$company_name = isset( $result['company']['name'] ) ? $result['company']['name'] : 'Unknown';
		update_option( 'inboxy_otp_company_name', $company_name );
		update_option( 'inboxy_otp_token_prefix', substr( $token, 0, 12 ) );

		wp_send_json_success(
			array(
				/* translators: %s: the Inboxy company name the token belongs to. */
				'message'     => sprintf( __( 'Connected to %s', 'inboxy-for-woocommerce' ), $company_name ),
				'companyName' => $company_name,
			)
		);
	}

	/**
	 * AJAX: create the WhatsApp OTP template at Inboxy and mark setup complete
	 * (setup step 2).
	 */
	public function ajax_admin_setup() {
		check_ajax_referer( 'inboxy_otp_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'inboxy-for-woocommerce' ) ) );
		}

		$language = isset( $_POST['language'] ) ? sanitize_text_field( wp_unslash( $_POST['language'] ) ) : 'en';
		if ( ! in_array( $language, array( 'en', 'ar' ), true ) ) {
			$language = 'en';
		}

		$api    = new Inboxy_OTP_Api();
		$result = $api->setup_otp( $language );

		if ( empty( $result['success'] ) ) {
			// EC-06: say what Meta's refusal means and what to do about it,
			// not only the sentence Meta used.
			wp_send_json_error( array( 'message' => Inboxy_OTP_Errors::merchant_message( $result ) ) );
		}

		// A template Meta has not approved cannot deliver a code. Say so, and
		// do not call WhatsApp login "activated" when it was rejected.
		$status  = isset( $result['templateStatus'] ) ? (string) $result['templateStatus'] : '';
		$outcome = Inboxy_OTP_Errors::template_outcome( $status );
		if ( null !== $outcome && ! $outcome['ok'] ) {
			wp_send_json_error(
				array(
					'message'        => $outcome['message'],
					'templateStatus' => $status,
				)
			);
		}

		update_option( 'inboxy_otp_language', $language );
		update_option( 'inboxy_otp_configured', true );

		wp_send_json_success(
			array(
				'message'        => null !== $outcome ? $outcome['message'] : __( 'WhatsApp login is set up.', 'inboxy-for-woocommerce' ),
				'templateStatus' => $status,
			)
		);
	}

	/**
	 * The mode/placement form (STAB-WP-004).
	 *
	 * Shown only once the module is set up, because every control on it is
	 * meaningless before a WhatsApp template exists to deliver a code.
	 *
	 * @param array $settings Validated OTP settings.
	 * @return void
	 */
	private function render_settings_form( array $settings ) {
		?>
		<div class="inboxy-card">
			<div class="inboxy-card-header">
				<h2><?php esc_html_e( 'When shoppers are asked to log in', 'inboxy-for-woocommerce' ); ?></h2>
			</div>
			<div class="inboxy-card-body">
				<form id="inboxy-otp-settings-form">
					<label class="inboxy-sharing-row" for="inboxy-otp-enabled">
						<input type="checkbox" id="inboxy-otp-enabled" name="enabled" value="1" <?php checked( $settings['enabled'] ); ?> />
						<span class="inboxy-sharing-text">
							<strong><?php esc_html_e( 'Offer WhatsApp login on my storefront', 'inboxy-for-woocommerce' ); ?></strong>
							<span class="inboxy-sharing-desc"><?php esc_html_e( 'Shoppers sign in with a phone number and a code on WhatsApp, instead of a password.', 'inboxy-for-woocommerce' ); ?></span>
						</span>
					</label>

					<fieldset class="inboxy-fieldset">
						<legend><?php esc_html_e( 'Show the login popup', 'inboxy-for-woocommerce' ); ?></legend>
						<?php foreach ( Inboxy_OTP_Settings::modes() as $value => $mode ) : ?>
							<label class="inboxy-sharing-row" for="inboxy-otp-mode-<?php echo esc_attr( $value ); ?>">
								<input
									type="radio"
									id="inboxy-otp-mode-<?php echo esc_attr( $value ); ?>"
									name="mode"
									value="<?php echo esc_attr( $value ); ?>"
									<?php checked( $settings['mode'], $value ); ?>
								/>
								<span class="inboxy-sharing-text">
									<strong><?php echo esc_html( $mode['label'] ); ?></strong>
									<span class="inboxy-sharing-desc"><?php echo esc_html( $mode['desc'] ); ?></span>
								</span>
							</label>
						<?php endforeach; ?>
					</fieldset>

					<div class="inboxy-otp-mode-detail" data-inboxy-otp-mode-detail="site_open">
						<p class="inboxy-field">
							<label for="inboxy-otp-delay"><?php esc_html_e( 'Wait this long before showing it (seconds)', 'inboxy-for-woocommerce' ); ?></label>
							<input
								type="number"
								id="inboxy-otp-delay"
								name="delay_seconds"
								min="0"
								max="<?php echo esc_attr( (string) Inboxy_OTP_Settings::MAX_DELAY ); ?>"
								value="<?php echo esc_attr( (string) $settings['delay_seconds'] ); ?>"
							/>
						</p>

						<fieldset class="inboxy-fieldset">
							<legend><?php esc_html_e( 'On which pages', 'inboxy-for-woocommerce' ); ?></legend>
							<?php foreach ( Inboxy_OTP_Settings::page_choices() as $value => $label ) : ?>
								<label class="inboxy-sharing-row" for="inboxy-otp-page-<?php echo esc_attr( $value ); ?>">
									<input
										type="checkbox"
										id="inboxy-otp-page-<?php echo esc_attr( $value ); ?>"
										name="pages[]"
										value="<?php echo esc_attr( $value ); ?>"
										<?php checked( in_array( $value, $settings['pages'], true ) ); ?>
									/>
									<span class="inboxy-sharing-text"><strong><?php echo esc_html( $label ); ?></strong></span>
								</label>
							<?php endforeach; ?>
						</fieldset>
					</div>

					<label class="inboxy-sharing-row" for="inboxy-otp-skippable">
						<input type="checkbox" id="inboxy-otp-skippable" name="skippable" value="1" <?php checked( $settings['skippable'] ); ?> />
						<span class="inboxy-sharing-text">
							<strong><?php esc_html_e( 'Let shoppers continue without logging in', 'inboxy-for-woocommerce' ); ?></strong>
							<span class="inboxy-sharing-desc"><?php esc_html_e( 'Strongly recommended. A shopper who cannot get past the popup leaves, and you see the lost order without ever seeing the cause.', 'inboxy-for-woocommerce' ); ?></span>
						</span>
					</label>

					<p class="inboxy-field">
						<label for="inboxy-otp-language"><?php esc_html_e( 'Language of the WhatsApp code', 'inboxy-for-woocommerce' ); ?></label>
						<select id="inboxy-otp-language" name="language">
							<option value="auto" <?php selected( $settings['language'], 'auto' ); ?>>
								<?php esc_html_e( 'Follow the site language', 'inboxy-for-woocommerce' ); ?>
							</option>
							<option value="ar" <?php selected( $settings['language'], 'ar' ); ?>>
								<?php esc_html_e( 'Arabic', 'inboxy-for-woocommerce' ); ?>
							</option>
							<option value="en" <?php selected( $settings['language'], 'en' ); ?>>
								<?php esc_html_e( 'English', 'inboxy-for-woocommerce' ); ?>
							</option>
						</select>
					</p>

					<p class="inboxy-field">
						<label for="inboxy-otp-button-text"><?php esc_html_e( 'Button text', 'inboxy-for-woocommerce' ); ?></label>
						<input
							type="text"
							id="inboxy-otp-button-text"
							name="button_text"
							maxlength="60"
							class="regular-text"
							placeholder="<?php echo esc_attr( Inboxy_OTP_Settings::button_text( array( 'button_text' => '' ) ) ); ?>"
							value="<?php echo esc_attr( $settings['button_text'] ); ?>"
						/>
					</p>

					<div class="inboxy-sharing-actions">
						<button type="submit" class="button button-primary" id="inboxy-save-otp">
							<?php esc_html_e( 'Save WhatsApp login settings', 'inboxy-for-woocommerce' ); ?>
						</button>
						<span class="inboxy-sharing-status" id="inboxy-otp-status" role="status" aria-live="polite"></span>
					</div>
				</form>

				<p class="inboxy-sharing-note">
					<?php
					printf(
						/* translators: %s: the [inboxy_otp_login] shortcode, shown literally. */
						esc_html__( 'A “Login with WhatsApp” button is added to your My Account sign-in form in every mode. Put one anywhere else with the shortcode %s.', 'inboxy-for-woocommerce' ),
						'<code>[inboxy_otp_login]</code>'
					);
					?>
				</p>
			</div>
		</div>
		<?php
	}

	/**
	 * Register the shortcode, the My Account button and the checkout gate.
	 *
	 * @return void
	 */
	public function register_surfaces() {
		if ( ! $this->is_configured() ) {
			return;
		}
		$settings = Inboxy_OTP_Settings::get();
		Inboxy_OTP_Surfaces::init( $settings );
		if ( ! $settings['enabled'] ) {
			return;
		}

		add_action( 'woocommerce_account_dashboard', array( 'Inboxy_OTP_Account_Phone', 'render' ) );
		add_action( 'template_redirect', array( 'Inboxy_OTP_Account_Phone', 'handle' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_footer', array( $this, 'render_popup' ) );
		add_action( 'wp_ajax_nopriv_inboxy_otp_request', array( $this, 'ajax_otp_request' ) );
		add_action( 'wp_ajax_nopriv_inboxy_otp_verify', array( $this, 'ajax_otp_verify' ) );
		add_action( 'wp_ajax_nopriv_inboxy_otp_complete', array( $this, 'ajax_otp_complete' ) );
	}

	/**
	 * AJAX: save the OTP login settings (STAB-WP-004).
	 *
	 * @return void
	 */
	public function ajax_save_settings() {
		check_ajax_referer( 'inboxy_otp_settings', 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'inboxy-for-woocommerce' ) ) );
		}

		// Every field is validated field-by-field inside
		// Inboxy_OTP_Settings::validate(); this only strips slashes and
		// control characters before that runs.
		$raw = isset( $_POST['settings'] ) && is_array( $_POST['settings'] )
			? map_deep( wp_unslash( $_POST['settings'] ), 'sanitize_text_field' )
			: array();

		$saved = Inboxy_OTP_Settings::save( $raw );

		// A merchant enabling this without a WhatsApp template in place would
		// see a popup that cannot deliver a code. Say so rather than let them
		// find out from a shopper.
		if ( $saved['enabled'] && ! $this->is_configured() ) {
			wp_send_json_success(
				array(
					'message'  => __( 'Settings saved, but WhatsApp login is not set up yet. Finish the setup above first.', 'inboxy-for-woocommerce' ),
					'ready'    => false,
					'settings' => $saved,
				)
			);
		}

		wp_send_json_success(
			array(
				'message'  => __( 'WhatsApp login settings saved.', 'inboxy-for-woocommerce' ),
				'ready'    => true,
				'settings' => $saved,
			)
		);
	}

	/**
	 * AJAX: turn WhatsApp login off and forget its setup.
	 *
	 * EC08-01: clears only the OTP module's own options. The API token is the
	 * one the store connection uses too (`inboxy2_api_token_encrypted`), so it
	 * is deleted only when no store is connected, i.e. when the OTP wizard was
	 * the only thing that ever stored it. Deleting it while connected left a
	 * plugin that said "Connected" with no token: carts, order confirmation,
	 * recipes and the widget refresh all failed.
	 */
	public function ajax_admin_disconnect() {
		check_ajax_referer( 'inboxy_otp_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'inboxy-for-woocommerce' ) ) );
		}

		if ( ! Inboxy_Options::get( 'inboxy2_connected', false ) ) {
			$security = new Inboxy_Security();
			$security->delete_api_token();
		}
		self::forget_setup();

		wp_send_json_success( array( 'message' => 'Disconnected.' ) );
	}

	/**
	 * Forget the WhatsApp login setup, which turns the storefront login off.
	 *
	 * Also called by the store Disconnect: that deletes the one API token the
	 * login uses, and a login left "configured" without it kept showing
	 * shoppers a popup whose every code request failed.
	 *
	 * @return void
	 */
	public static function forget_setup() {
		delete_option( 'inboxy_otp_configured' );
		delete_option( 'inboxy_otp_company_name' );
		delete_option( 'inboxy_otp_language' );
		delete_option( 'inboxy_otp_token_prefix' );
	}

	// ===========================================
	// FRONTEND: ENQUEUE ASSETS
	// ===========================================

	/**
	 * Enqueue the popup's CSS/JS wherever the current mode could open it.
	 *
	 * The old version hard-coded five WooCommerce pages, which was right for
	 * the one mode that existed and wrong for every other: a `manual` shortcode
	 * on an About page, or a checkout gate, would have had no script.
	 * `Inboxy_OTP_Settings::should_load()` owns that decision now.
	 */
	public function enqueue_assets() {
		$settings = Inboxy_OTP_Settings::get();

		if ( ! Inboxy_OTP_Settings::should_load( $settings ) ) {
			return;
		}

		wp_enqueue_style(
			'inboxy-otp-popup',
			INBOXY_OTP_URL . 'assets/otp/otp-popup.css',
			array(),
			INBOXY_OTP_VERSION
		);

		wp_enqueue_script(
			'inboxy-otp-popup',
			INBOXY_OTP_URL . 'assets/otp/otp-popup.js',
			array( 'jquery' ),
			INBOXY_OTP_VERSION,
			true
		);

		// Detect default country from WooCommerce settings.
		$default_country = 'EG';
		if ( function_exists( 'WC' ) ) {
			$wc_country = WC()->countries->get_base_country();
			if ( $wc_country ) {
				$default_country = $wc_country;
			}
		}

		wp_localize_script(
			'inboxy-otp-popup',
			'inboxyOtp',
			array(
				'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
				'nonce'          => wp_create_nonce( 'inboxy_otp_nonce' ),
				'cartUrl'        => wc_get_cart_url(),
				'checkoutUrl'    => wc_get_checkout_url(),
				'defaultCountry' => $default_country,
				// STAB-WP-004. The script carries ONE intercept implementation
				// and reads which one to arm from here, rather than four copies
				// of the same code behind four flags.
				'mode'           => $settings['mode'],
				'skippable'      => $settings['skippable'],
				'delaySeconds'   => $settings['delay_seconds'],
				'i18n'           => self::popup_strings(),
				'countryNames'   => self::country_names(),
			)
		);
	}

	/**
	 * Every sentence assets/otp/otp-popup.js can show a shopper, in the
	 * storefront's language. The script keeps an English fallback per key.
	 *
	 * @return array<string, string>
	 */
	public static function popup_strings() {
		return array(
			'skip'          => __( 'Continue without logging in', 'inboxy-for-woocommerce' ),
			'invalidPhone'  => __( 'Please enter a valid phone number.', 'inboxy-for-woocommerce' ),
			'sendFailed'    => __( 'Failed to send OTP.', 'inboxy-for-woocommerce' ),
			'network'       => __( 'Network error. Please try again.', 'inboxy-for-woocommerce' ),
			'invalidCode'   => __( 'Invalid code.', 'inboxy-for-woocommerce' ),
			'nameRequired'  => __( 'Please enter your name.', 'inboxy-for-woocommerce' ),
			'createFailed'  => __( 'Failed to create account.', 'inboxy-for-woocommerce' ),
			'loggedInTitle' => __( 'Logged In!', 'inboxy-for-woocommerce' ),
			'loggedInMsg'   => __( 'You are now logged in.', 'inboxy-for-woocommerce' ),
			'welcome'       => __( 'Welcome!', 'inboxy-for-woocommerce' ),
			'addingToCart'  => __( 'Adding item to your cart...', 'inboxy-for-woocommerce' ),
			/* translators: %s: minutes and seconds left, for example 0:59. */
			'resendIn'      => __( 'You can ask for another code in %s', 'inboxy-for-woocommerce' ),
			'noResults'     => __( 'No results', 'inboxy-for-woocommerce' ),
		);
	}

	/**
	 * Country names for the phone field's country picker, keyed by ISO code.
	 *
	 * WooCommerce already ships them translated, so the picker reads «السعودية»
	 * on an Arabic store without this plugin carrying its own list. Empty on an
	 * English site: the script's built-in English names are the same, and the
	 * list is ~8 KB on every page the popup loads on.
	 *
	 * @return array<string, string>
	 */
	public static function country_names() {
		$locale = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
		if ( 0 === strpos( (string) $locale, 'en' ) || ! function_exists( 'WC' ) || ! WC()->countries ) {
			return array();
		}

		$names = array();
		foreach ( WC()->countries->get_countries() as $code => $name ) {
			// WooCommerce keeps a few as entities (`&#197;land Islands`); the
			// script inserts names as text, so decode them here once.
			$names[ $code ] = html_entity_decode( wp_strip_all_tags( $name ), ENT_QUOTES, 'UTF-8' );
		}
		return $names;
	}

	// ===========================================
	// FRONTEND: RENDER POPUP HTML
	// ===========================================

	/**
	 * Print the OTP popup markup in wp_footer on pages where enqueue_assets()
	 * loaded its script, so the frontend JS has a container to show/hide.
	 */
	public function render_popup() {
		if ( ! Inboxy_OTP_Settings::should_load() ) {
			return;
		}

		?>
		<div id="inboxy-otp-overlay">
			<div class="inboxy-otp-popup">

				<!-- Step 1: Phone -->
				<div id="iotp-step-phone">
					<div class="iotp-header">
						<span class="iotp-header-title">
							<svg class="iotp-logo" width="20" height="20" viewBox="0 0 24 24" fill="none">
								<rect width="24" height="24" rx="6" fill="#6366f1"/>
								<path d="M7 12l3 3 7-7" stroke="#fff" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/>
							</svg>
							<?php esc_html_e( 'Login to Continue', 'inboxy-for-woocommerce' ); ?>
						</span>
						<span class="iotp-close" role="button" tabindex="0" aria-label="<?php echo esc_attr( __( 'Close', 'inboxy-for-woocommerce' ) ); ?>">
							<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
						</span>
					</div>
					<div class="iotp-body">
						<div class="iotp-wa-badge">
							<svg viewBox="0 0 24 24"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347z"/></svg>
						</div>
						<div class="iotp-title"><?php esc_html_e( 'Verify Your Phone', 'inboxy-for-woocommerce' ); ?></div>
						<div class="iotp-desc"><?php esc_html_e( "We'll send a verification code to your WhatsApp to log you in", 'inboxy-for-woocommerce' ); ?></div>

						<div class="iotp-phone-field">
							<div class="iotp-country-select" id="iotp-country-select">
								<span class="iotp-country-flag" id="iotp-country-flag"></span>
								<span class="iotp-country-code" id="iotp-country-code"></span>
								<svg class="iotp-country-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
							</div>
							<input type="tel" id="iotp-phone" class="iotp-phone-input" dir="ltr" placeholder="<?php echo esc_attr( __( 'Phone number', 'inboxy-for-woocommerce' ) ); ?>" maxlength="15" autocomplete="tel-national" />
						</div>

						<!-- Country Dropdown -->
						<div id="iotp-country-dropdown" class="iotp-country-dropdown" style="display:none;">
							<input type="text" id="iotp-country-search" class="iotp-country-search" placeholder="<?php echo esc_attr( __( 'Search country...', 'inboxy-for-woocommerce' ) ); ?>" autocomplete="off" />
							<div id="iotp-country-list" class="iotp-country-list"></div>
						</div>

						<div id="iotp-phone-error" class="iotp-error" style="display:none;"></div>

						<button id="iotp-send-btn" class="iotp-btn" type="button">
							<span class="iotp-btn-label"><?php esc_html_e( 'Send Code via WhatsApp', 'inboxy-for-woocommerce' ); ?></span>
						</button>

						<?php // STAB-WP-004. Shown or hidden by the script, from the merchant's `skippable` setting. ?>
						<button id="iotp-skip" class="iotp-skip" type="button" style="display:none;">
							<?php esc_html_e( 'Continue without logging in', 'inboxy-for-woocommerce' ); ?>
						</button>
					</div>

				</div>

				<!-- Step 2: OTP Code -->
				<div id="iotp-step-verify" style="display:none;">
					<div class="iotp-header">
						<span class="iotp-header-title"><?php esc_html_e( 'Verify Code', 'inboxy-for-woocommerce' ); ?></span>
						<span class="iotp-close" role="button" tabindex="0" aria-label="<?php echo esc_attr( __( 'Close', 'inboxy-for-woocommerce' ) ); ?>">
							<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
						</span>
					</div>
					<div class="iotp-body">
						<div class="iotp-title"><?php esc_html_e( 'Enter the Code', 'inboxy-for-woocommerce' ); ?></div>
						<div class="iotp-sent-info">
							<span class="iotp-desc" style="margin-bottom:0;"><?php esc_html_e( 'Code sent to', 'inboxy-for-woocommerce' ); ?> </span>
							<?php // An international number reads +966 … on an Arabic page too. ?>
							<span id="iotp-phone-display" class="iotp-sent-phone" dir="ltr"></span>
							<span class="iotp-change-link" id="iotp-change-phone"><?php esc_html_e( 'Change', 'inboxy-for-woocommerce' ); ?></span>
						</div>

						<div class="iotp-digits-container">
							<div class="iotp-digits" id="iotp-digits">
								<input type="text" class="iotp-digit" maxlength="1" inputmode="numeric" data-index="0" autocomplete="one-time-code" />
								<input type="text" class="iotp-digit" maxlength="1" inputmode="numeric" data-index="1" />
								<input type="text" class="iotp-digit" maxlength="1" inputmode="numeric" data-index="2" />
								<input type="text" class="iotp-digit" maxlength="1" inputmode="numeric" data-index="3" />
								<input type="text" class="iotp-digit" maxlength="1" inputmode="numeric" data-index="4" />
								<input type="text" class="iotp-digit" maxlength="1" inputmode="numeric" data-index="5" />
							</div>
							<div class="iotp-spinner-overlay" id="iotp-spinner">
								<div class="iotp-spinner-circle"></div>
								<span class="iotp-spinner-text"><?php esc_html_e( 'Verifying...', 'inboxy-for-woocommerce' ); ?></span>
							</div>
						</div>

						<div id="iotp-verify-error" class="iotp-error" style="display:none;"></div>

						<div class="iotp-footer">
							<div class="iotp-timer"><span id="iotp-countdown"></span></div>
							<span class="iotp-resend" id="iotp-resend" style="display:none;"><?php esc_html_e( 'Send another code', 'inboxy-for-woocommerce' ); ?></span>
						</div>
					</div>
				</div>

				<!-- Step 3: Name (new users) -->
				<div id="iotp-step-name" style="display:none;">
					<div class="iotp-header">
						<span class="iotp-header-title"><?php esc_html_e( 'Almost Done', 'inboxy-for-woocommerce' ); ?></span>
						<span class="iotp-close" role="button" tabindex="0" aria-label="<?php echo esc_attr( __( 'Close', 'inboxy-for-woocommerce' ) ); ?>">
							<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
						</span>
					</div>
					<div class="iotp-body">
						<div class="iotp-wa-badge">
							<svg viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12" fill="none" stroke="#fff" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
						</div>
						<div class="iotp-title"><?php esc_html_e( 'Tell Us Your Name', 'inboxy-for-woocommerce' ); ?></div>
						<div class="iotp-desc"><?php esc_html_e( 'Your phone is verified! Enter your name to create your account.', 'inboxy-for-woocommerce' ); ?></div>

						<div class="iotp-name-field">
							<input type="text" id="iotp-name" class="iotp-name-input" placeholder="<?php echo esc_attr( __( 'Your full name', 'inboxy-for-woocommerce' ) ); ?>" maxlength="100" autocomplete="name" />
						</div>

						<div id="iotp-name-error" class="iotp-error" style="display:none;"></div>

						<button id="iotp-complete-btn" class="iotp-btn" type="button">
							<span class="iotp-btn-label"><?php esc_html_e( 'Create Account', 'inboxy-for-woocommerce' ); ?></span>
						</button>
					</div>
				</div>

				<!-- Step 4: Success + Cart Actions -->
				<div id="iotp-step-success" class="iotp-success">
					<div class="iotp-success-check">
						<svg viewBox="0 0 24 24"><polyline points="6 12 10 16 18 8"/></svg>
					</div>
					<div class="iotp-success-title" id="iotp-success-title"><?php esc_html_e( 'Welcome!', 'inboxy-for-woocommerce' ); ?></div>
					<div class="iotp-success-msg" id="iotp-success-msg"><?php esc_html_e( 'Adding item to your cart...', 'inboxy-for-woocommerce' ); ?></div>
					<div class="iotp-success-actions" id="iotp-success-actions" style="display:none;">
						<a id="iotp-go-checkout" href="<?php echo esc_url( wc_get_checkout_url() ); ?>" class="iotp-btn iotp-btn-checkout">
							<span class="iotp-btn-label"><?php esc_html_e( 'Checkout', 'inboxy-for-woocommerce' ); ?></span>
						</a>
						<button id="iotp-continue-shopping" class="iotp-btn iotp-btn-continue" type="button">
							<span class="iotp-btn-label"><?php esc_html_e( 'Continue Shopping', 'inboxy-for-woocommerce' ); ?></span>
						</button>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	// ===========================================
	// FRONTEND AJAX HANDLERS
	// ===========================================

	/**
	 * AJAX (nopriv): send a WhatsApp OTP to the shopper's phone number.
	 */
	public function ajax_otp_request() {
		check_ajax_referer( 'inboxy_otp_nonce', 'nonce' );

		$phone = isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : '';

		if ( ! preg_match( '/^\+?[1-9][0-9]{7,14}$/D', $phone ) ) {
			wp_send_json_error( array( 'message' => __( 'Please enter a valid phone number.', 'inboxy-for-woocommerce' ) ) );
		}

		// WP-SEC-001: local throttle (per-phone + per-IP) before any upstream send.
		$throttle = new Inboxy_OTP_Throttle();
		if ( ! $throttle->allow_send( $phone ) ) {
			wp_send_json_error( array( 'message' => __( 'Too many attempts. Please try again later.', 'inboxy-for-woocommerce' ) ) );
		}

		$api    = new Inboxy_OTP_Api();
		$result = $api->send_otp( $phone );

		if ( ! empty( $result['success'] ) ) {
			wp_send_json_success( array( 'message' => isset( $result['message'] ) ? $result['message'] : 'OTP sent successfully.' ) );
		} else {
			// EC-06: a shopper is never shown the merchant's configuration
			// problem (plan, switched off, template not approved).
			wp_send_json_error( array( 'message' => Inboxy_OTP_Errors::shopper_send_message( $result ) ) );
		}
	}

	/**
	 * AJAX (nopriv): verify the OTP code and either log the shopper into their
	 * matching account or issue a short-lived ticket so ajax_otp_complete()
	 * can register a new one.
	 */
	public function ajax_otp_verify() {
		check_ajax_referer( 'inboxy_otp_nonce', 'nonce' );

		$phone = isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : '';
		$code  = isset( $_POST['code'] ) ? sanitize_text_field( wp_unslash( $_POST['code'] ) ) : '';

		if ( ! preg_match( '/^\+?[1-9][0-9]{7,14}$/D', $phone ) || ! preg_match( '/^[0-9]{6}$/D', $code ) ) {
			wp_send_json_error( array( 'message' => __( 'Phone and code are required.', 'inboxy-for-woocommerce' ) ) );
		}

		// WP-SEC-001: local throttle (per-phone + per-IP) caps brute-force attempts.
		$throttle = new Inboxy_OTP_Throttle();
		if ( ! $throttle->allow_verify( $phone ) ) {
			wp_send_json_error( array( 'message' => __( 'Too many attempts. Please try again later.', 'inboxy-for-woocommerce' ) ) );
		}

		$api    = new Inboxy_OTP_Api();
		$result = $api->verify_otp( $phone, $code );

		if ( empty( $result['success'] ) ) {
			// STAB-WP-020: never WordPress's transport error text.
			wp_send_json_error( array( 'message' => Inboxy_OTP_Errors::shopper_verify_message( $result ) ) );
		}

		// OTP verified — check if user exists.
		$login = new Inboxy_OTP_User_Login();
		$user  = $login->find_user_by_phone( $phone );

		if ( is_wp_error( $user ) ) {
			wp_send_json_error( array( 'message' => __( 'Please sign in through My Account or contact the store for help.', 'inboxy-for-woocommerce' ) ) );
		}

		if ( $user ) {
			// WP-SEC-002: login_user() refuses any role outside customer/subscriber.
			// Generic failure — do not reveal that a privileged account matched.
			if ( ! $login->login_user( $user ) ) {
				wp_send_json_error( array( 'message' => __( 'Please sign in through My Account or contact the store for help.', 'inboxy-for-woocommerce' ) ) );
			}
			wp_send_json_success(
				array(
					'message'   => __( 'Login successful!', 'inboxy-for-woocommerce' ),
					'logged_in' => true,
				)
			);
		}

		if ( ! Inboxy_OTP_User_Login::registration_allowed() ) {
			wp_send_json_error( array( 'message' => __( 'Please sign in through My Account or contact the store for help.', 'inboxy-for-woocommerce' ) ) );
		}

		// New user — ask for name.
		// Return a short-lived, one-time proof. The completion endpoint must
		// never trust a phone number merely because the browser has a nonce.
		$ticket = wp_generate_password( 48, false, false );
		set_transient(
			'inboxy_otp_verified_' . hash( 'sha256', $ticket ),
			preg_replace( '/\D/', '', $phone ),
			10 * MINUTE_IN_SECONDS
		);
		wp_send_json_success(
			array(
				'needs_name'         => true,
				'verificationTicket' => $ticket,
				'message'            => __( 'Please enter your name.', 'inboxy-for-woocommerce' ),
			)
		);
	}

	/**
	 * AJAX (nopriv): register the new shopper account whose phone was proven
	 * by ajax_otp_verify(), consuming that verification ticket exactly once.
	 */
	public function ajax_otp_complete() {
		check_ajax_referer( 'inboxy_otp_nonce', 'nonce' );

		$phone  = isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : '';
		$name   = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		$ticket = isset( $_POST['verification_ticket'] )
			? sanitize_text_field( wp_unslash( $_POST['verification_ticket'] ) )
			: '';

		if ( empty( $phone ) || empty( $name ) || empty( $ticket ) ) {
			wp_send_json_error( array( 'message' => __( 'Verified phone and name are required.', 'inboxy-for-woocommerce' ) ) );
		}

		$ticket_key       = 'inboxy_otp_verified_' . hash( 'sha256', $ticket );
		$verified_phone   = get_transient( $ticket_key );
		$normalized_phone = preg_replace( '/\D/', '', $phone );
		if ( ! is_string( $verified_phone ) || ! hash_equals( $verified_phone, $normalized_phone ) || ! delete_transient( $ticket_key ) ) {
			wp_send_json_error( array( 'message' => __( 'Verification expired. Please request a new code.', 'inboxy-for-woocommerce' ) ) );
		}

		$login = new Inboxy_OTP_User_Login();
		$user  = $login->enrol_verified_phone( $normalized_phone, $name );

		if ( is_wp_error( $user ) ) {
			wp_send_json_error( array( 'message' => __( 'Please sign in through My Account or contact the store for help.', 'inboxy-for-woocommerce' ) ) );
		}

		// WP-SEC-002: role gate also applies here (defense in depth — freshly
		// created users are plain customers and always pass).
		if ( ! $login->login_user( $user ) ) {
			wp_send_json_error( array( 'message' => __( 'Please sign in through My Account or contact the store for help.', 'inboxy-for-woocommerce' ) ) );
		}
		wp_send_json_success(
			array(
				'message'   => __( 'Account created!', 'inboxy-for-woocommerce' ),
				'logged_in' => true,
			)
		);
	}
}
