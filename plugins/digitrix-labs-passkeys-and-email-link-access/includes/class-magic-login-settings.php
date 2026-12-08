<?php
namespace DigitrixLabs\PasskeysEmailLinkAccess;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Admin Settings Dashboard Page.
 */
class Settings {
	/**
	 * Singleton instance of this class.
	 *
	 * @var Settings
	 */
	private static $instance = null;

	/**
	 * Get the singleton instance.
	 *
	 * @return Settings
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Get the default settings for the plugin.
	 *
	 * @return array
	 */
	public static function get_default_settings() {
		return array(
			'enabled'            => '1',
			'integrate_wp_login' => '1',
			'expiration'         => '10',
			'throttle'           => '60',
			'redirect_url'       => admin_url(),
			'enable_honeypot'    => '1',
			'enable_passkeys'    => '0',
			'hourly_limit'       => '5',
			'block_duration'     => '24',
			'role_redirects'     => array(),
			'disable_passwords'  => array(),
			'email_subject'      => __( 'Your Secure Login Link for {site_name}', 'digitrix-labs-passkeys-and-email-link-access' ),
			'email_body'         => sprintf(
				"<div style=\"font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 20px; border: 1px solid #e2e8f0; border-radius: 8px; background-color: #ffffff;\">\n" .
				"  <h2 style=\"color: #1a202c; margin-top: 0;\">%s</h2>\n" .
				"  <p style=\"color: #4a5568; font-size: 16px; line-height: 1.5;\">%s</p>\n" .
				"  <div style=\"text-align: center; margin: 30px 0;\">\n" .
				"    <a href=\"{login_link}\" style=\"background-color: #4f46e5; color: #ffffff; padding: 12px 24px; text-decoration: none; border-radius: 6px; font-weight: bold; display: inline-block; font-size: 16px;\">%s</a>\n" .
				"  </div>\n" .
				"  <p style=\"color: #718096; font-size: 14px; line-height: 1.5;\">%s {expiration_time} %s</p>\n" .
				"  <hr style=\"border: 0; border-top: 1px solid #e2e8f0; margin: 20px 0;\">\n" .
				"  <p style=\"color: #a0aec0; font-size: 12px; text-align: center;\">%s</p>\n" .
				"</div>",
				esc_html__( 'Hello!', 'digitrix-labs-passkeys-and-email-link-access' ),
				esc_html__( 'You requested a passwordless login link to access your account. Click the button below to log in instantly. This link is valid for one use only.', 'digitrix-labs-passkeys-and-email-link-access' ),
				esc_html__( 'Log In Instantly', 'digitrix-labs-passkeys-and-email-link-access' ),
				esc_html__( 'Note: This link will expire in', 'digitrix-labs-passkeys-and-email-link-access' ),
				esc_html__( 'minutes for security reasons. If you did not request this link, please ignore this email.', 'digitrix-labs-passkeys-and-email-link-access' ),
				esc_html__( 'This is an automated security message. Please do not reply.', 'digitrix-labs-passkeys-and-email-link-access' )
			),
		);
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		add_action( 'admin_menu', array( $this, 'add_settings_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_filter( 'plugin_action_links_' . DIGITRIX_LABS_PE_ACCESS_BASENAME, array( $this, 'add_plugin_action_links' ) );
	}

	/**
	 * Add plugin action links in the Plugins list table.
	 *
	 * @param array $links Existing links.
	 * @return array Modified links.
	 */
	public function add_plugin_action_links( $links ) {
		$settings_link = sprintf(
			'<a href="%s">%s</a>',
			admin_url( 'options-general.php?page=dl-pe-access' ),
			__( 'Settings', 'digitrix-labs-passkeys-and-email-link-access' )
		);
		array_unshift( $links, $settings_link );
		return $links;
	}

	/**
	 * Register Settings Page.
	 */
	public function add_settings_page() {
		add_options_page(
			__( 'Passkeys & Email Link Settings', 'digitrix-labs-passkeys-and-email-link-access' ),
			__( 'Passkeys & Email Link', 'digitrix-labs-passkeys-and-email-link-access' ),
			'manage_options',
			'dl-pe-access',
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Enqueue Admin Styles.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_admin_assets( $hook ) {
		if ( 'settings_page_dl-pe-access' !== $hook ) {
			return;
		}

		wp_enqueue_style(
			'dl-pe-access-admin',
			DIGITRIX_LABS_PE_ACCESS_URL . 'admin/css/admin-style.css',
			array(),
			DIGITRIX_LABS_PE_ACCESS_VERSION
		);

		wp_enqueue_script(
			'dl-pe-access-admin-js',
			DIGITRIX_LABS_PE_ACCESS_URL . 'admin/js/admin-script.js',
			array( 'jquery' ),
			DIGITRIX_LABS_PE_ACCESS_VERSION,
			true
		);
	}

	/**
	 * Register settings using the Options API.
	 */
	public function register_settings() {
		register_setting(
			'digitrix_labs_pe_access_settings_group',
			'digitrix_labs_pe_access_settings',
			array(
				'sanitize_callback' => array( $this, 'sanitize_settings' )
			)
		);
	}

	/**
	 * Sanitize options.
	 *
	 * @param array $input Input data.
	 * @return array Sanitized data.
	 */
	public function sanitize_settings( $input ) {
		$sanitized = array();

		$sanitized['enabled']            = isset( $input['enabled'] ) && '1' === $input['enabled'] ? '1' : '0';
		$sanitized['integrate_wp_login'] = isset( $input['integrate_wp_login'] ) && '1' === $input['integrate_wp_login'] ? '1' : '0';
		$sanitized['expiration']         = isset( $input['expiration'] ) ? max( 1, intval( $input['expiration'] ) ) : 10;
		$sanitized['throttle']           = isset( $input['throttle'] ) ? max( 0, intval( $input['throttle'] ) ) : 60;
		$sanitized['redirect_url']       = isset( $input['redirect_url'] ) ? esc_url_raw( trim( $input['redirect_url'] ) ) : '';
		$sanitized['enable_honeypot']    = isset( $input['enable_honeypot'] ) && '1' === $input['enable_honeypot'] ? '1' : '0';
		$sanitized['enable_passkeys']     = isset( $input['enable_passkeys'] ) && '1' === $input['enable_passkeys'] ? '1' : '0';

		$sanitized['hourly_limit']       = isset( $input['hourly_limit'] ) ? max( 0, intval( $input['hourly_limit'] ) ) : 5;
		$sanitized['block_duration']     = isset( $input['block_duration'] ) ? max( 1, intval( $input['block_duration'] ) ) : 24;

		// Role Redirects
		$sanitized['role_redirects'] = array();
		if ( isset( $input['role_redirects'] ) && is_array( $input['role_redirects'] ) ) {
			foreach ( $input['role_redirects'] as $role => $url ) {
				$sanitized['role_redirects'][ sanitize_key( $role ) ] = esc_url_raw( trim( $url ) );
			}
		}

		// Disable Passwords by Role
		$sanitized['disable_passwords'] = array();
		if ( isset( $input['disable_passwords'] ) && is_array( $input['disable_passwords'] ) ) {
			foreach ( $input['disable_passwords'] as $role => $val ) {
				$sanitized['disable_passwords'][ sanitize_key( $role ) ] = '1' === $val ? '1' : '0';
			}
		}

		$sanitized['email_subject']   = isset( $input['email_subject'] ) ? sanitize_text_field( $input['email_subject'] ) : '';
		$sanitized['email_body']      = isset( $input['email_body'] ) ? wp_kses_post( $input['email_body'] ) : '';

		return $sanitized;
	}

	/**
	 * Render settings page with a premium dashboard aesthetic.
	 */
	public function render_settings_page() {
		$options = get_option( 'digitrix_labs_pe_access_settings', array() );

		// Set default fallback values
		$enabled            = isset( $options['enabled'] ) ? $options['enabled'] : '1';
		$integrate_wp_login = isset( $options['integrate_wp_login'] ) ? $options['integrate_wp_login'] : '1';
		$expiration         = isset( $options['expiration'] ) ? $options['expiration'] : '10';
		$throttle           = isset( $options['throttle'] ) ? $options['throttle'] : '60';
		$redirect_url       = isset( $options['redirect_url'] ) ? $options['redirect_url'] : admin_url();
		$enable_honeypot    = isset( $options['enable_honeypot'] ) ? $options['enable_honeypot'] : '1';
		$enable_passkeys    = isset( $options['enable_passkeys'] ) ? $options['enable_passkeys'] : '0';

		$hourly_limit       = isset( $options['hourly_limit'] ) ? $options['hourly_limit'] : '5';
		$block_duration     = isset( $options['block_duration'] ) ? $options['block_duration'] : '24';
		$role_redirects     = isset( $options['role_redirects'] ) ? $options['role_redirects'] : array();
		$disable_passwords  = isset( $options['disable_passwords'] ) ? $options['disable_passwords'] : array();

		$defaults        = self::get_default_settings();
		$email_subject   = ! empty( $options['email_subject'] ) ? $options['email_subject'] : $defaults['email_subject'];
		$email_body      = ! empty( $options['email_body'] ) ? $options['email_body'] : $defaults['email_body'];
		?>
		<div class="wrap dl-pe-access-settings-wrap">
			<div class="dl-pe-access-header">
				<div class="dl-pe-access-brand">
					<span class="dl-pe-access-logo">⚡</span>
					<div>
						<h1><?php esc_html_e( 'Digitrix Labs Passkeys and Email Link Access', 'digitrix-labs-passkeys-and-email-link-access' ); ?></h1>
						<p class="dl-pe-access-subtitle"><?php esc_html_e( 'Configure your professional-grade passwordless authentication settings.', 'digitrix-labs-passkeys-and-email-link-access' ); ?></p>
					</div>
				</div>
				<div class="dl-pe-access-version">v<?php echo esc_html( DIGITRIX_LABS_PE_ACCESS_VERSION ); ?></div>
			</div>

			<div class="dl-pe-access-dashboard">
				<!-- Sidebar Navigation -->
				<div class="dl-pe-access-sidebar">
					<button class="dl-pe-access-tab-btn active" data-tab="general">
						<span class="dashicons dashicons-admin-generic"></span> <?php esc_html_e( 'General Settings', 'digitrix-labs-passkeys-and-email-link-access' ); ?>
					</button>
					<button class="dl-pe-access-tab-btn" data-tab="email">
						<span class="dashicons dashicons-email-alt"></span> <?php esc_html_e( 'Email Template', 'digitrix-labs-passkeys-and-email-link-access' ); ?>
					</button>
					<button class="dl-pe-access-tab-btn" data-tab="redirects">
						<span class="dashicons dashicons-admin-links"></span> <?php esc_html_e( 'Role Redirects', 'digitrix-labs-passkeys-and-email-link-access' ); ?>
					</button>
					<button class="dl-pe-access-tab-btn" data-tab="security">
						<span class="dashicons dashicons-shield"></span> <?php esc_html_e( 'Security & Limits', 'digitrix-labs-passkeys-and-email-link-access' ); ?>
					</button>
					<button class="dl-pe-access-tab-btn" data-tab="help">
						<span class="dashicons dashicons-editor-help"></span> <?php esc_html_e( 'Shortcode & Help', 'digitrix-labs-passkeys-and-email-link-access' ); ?>
					</button>
				</div>

				<!-- Settings Form -->
				<div class="dl-pe-access-content">
					<form method="post" action="options.php">
						<?php settings_fields( 'digitrix_labs_pe_access_settings_group' ); ?>

						<!-- Tab: General Settings -->
						<div id="tab-general" class="dl-pe-access-tab-content active">
							<div class="dl-pe-access-card">
								<h2><?php esc_html_e( 'General Settings', 'digitrix-labs-passkeys-and-email-link-access' ); ?></h2>
								<p class="card-desc"><?php esc_html_e( 'Enable email link authorization and control token security details.', 'digitrix-labs-passkeys-and-email-link-access' ); ?></p>

								<!-- Enabled Toggle -->
								<div class="dl-pe-access-field-group">
									<div class="dl-pe-access-label-column">
										<label for="dl-pe-access-enabled"><?php esc_html_e( 'Enable Passkeys & Email Link Access', 'digitrix-labs-passkeys-and-email-link-access' ); ?></label>
										<span class="field-help"><?php esc_html_e( 'Turn passwordless login on or off for the entire site.', 'digitrix-labs-passkeys-and-email-link-access' ); ?></span>
									</div>
									<div class="dl-pe-access-input-column">
										<label class="dl-pe-access-switch">
											<input type="checkbox" id="dl-pe-access-enabled" name="digitrix_labs_pe_access_settings[enabled]" value="1" <?php checked( $enabled, '1' ); ?>>
											<span class="dl-pe-access-slider"></span>
										</label>
									</div>
								</div>

								<!-- Integrate wp-login Toggle -->
								<div class="dl-pe-access-field-group">
									<div class="dl-pe-access-label-column">
										<label for="dl-pe-access-integrate-wp-login"><?php esc_html_e( 'Show on Login Page', 'digitrix-labs-passkeys-and-email-link-access' ); ?></label>
										<span class="field-help"><?php esc_html_e( 'Display the magic link toggle option directly on the standard WordPress login page.', 'digitrix-labs-passkeys-and-email-link-access' ); ?></span>
									</div>
									<div class="dl-pe-access-input-column">
										<label class="dl-pe-access-switch">
											<input type="checkbox" id="dl-pe-access-integrate-wp-login" name="digitrix_labs_pe_access_settings[integrate_wp_login]" value="1" <?php checked( $integrate_wp_login, '1' ); ?>>
											<span class="dl-pe-access-slider"></span>
										</label>
									</div>
								</div>

								<!-- Expiration Duration -->
								<div class="dl-pe-access-field-group">
									<div class="dl-pe-access-label-column">
										<label for="dl-pe-access-expiration"><?php esc_html_e( 'Link Expiration Lifespan', 'digitrix-labs-passkeys-and-email-link-access' ); ?></label>
										<span class="field-help"><?php esc_html_e( 'Set the time frame in minutes that a login link remains valid.', 'digitrix-labs-passkeys-and-email-link-access' ); ?></span>
									</div>
									<div class="dl-pe-access-input-column">
										<select id="dl-pe-access-expiration" name="digitrix_labs_pe_access_settings[expiration]" class="dl-pe-access-select">
											<option value="5" <?php selected( $expiration, '5' ); ?>><?php esc_html_e( '5 Minutes', 'digitrix-labs-passkeys-and-email-link-access' ); ?></option>
											<option value="10" <?php selected( $expiration, '10' ); ?>><?php esc_html_e( '10 Minutes', 'digitrix-labs-passkeys-and-email-link-access' ); ?></option>
											<option value="15" <?php selected( $expiration, '15' ); ?>><?php esc_html_e( '15 Minutes', 'digitrix-labs-passkeys-and-email-link-access' ); ?></option>
											<option value="30" <?php selected( $expiration, '30' ); ?>><?php esc_html_e( '30 Minutes', 'digitrix-labs-passkeys-and-email-link-access' ); ?></option>
											<option value="60" <?php selected( $expiration, '60' ); ?>><?php esc_html_e( '1 Hour', 'digitrix-labs-passkeys-and-email-link-access' ); ?></option>
										</select>
									</div>
								</div>

								<!-- Request Throttling -->
								<div class="dl-pe-access-field-group">
									<div class="dl-pe-access-label-column">
										<label for="dl-pe-access-throttle"><?php esc_html_e( 'Login Request Throttling', 'digitrix-labs-passkeys-and-email-link-access' ); ?></label>
										<span class="field-help"><?php esc_html_e( 'Prevent brute-force email spamming by limiting request intervals.', 'digitrix-labs-passkeys-and-email-link-access' ); ?></span>
									</div>
									<div class="dl-pe-access-input-column">
										<select id="dl-pe-access-throttle" name="digitrix_labs_pe_access_settings[throttle]" class="dl-pe-access-select">
											<option value="0" <?php selected( $throttle, '0' ); ?>><?php esc_html_e( 'No Throttling', 'digitrix-labs-passkeys-and-email-link-access' ); ?></option>
											<option value="30" <?php selected( $throttle, '30' ); ?>><?php esc_html_e( '30 Seconds', 'digitrix-labs-passkeys-and-email-link-access' ); ?></option>
											<option value="60" <?php selected( $throttle, '60' ); ?>><?php esc_html_e( '60 Seconds', 'digitrix-labs-passkeys-and-email-link-access' ); ?></option>
											<option value="120" <?php selected( $throttle, '120' ); ?>><?php esc_html_e( '2 Minutes', 'digitrix-labs-passkeys-and-email-link-access' ); ?></option>
											<option value="300" <?php selected( $throttle, '300' ); ?>><?php esc_html_e( '5 Minutes', 'digitrix-labs-passkeys-and-email-link-access' ); ?></option>
										</select>
									</div>
								</div>

								<!-- Redirect URL -->
								<div class="dl-pe-access-field-group">
									<div class="dl-pe-access-label-column">
										<label for="dl-pe-access-redirect-url"><?php esc_html_e( 'Redirect After Login', 'digitrix-labs-passkeys-and-email-link-access' ); ?></label>
										<span class="field-help"><?php esc_html_e( 'Enter the URL users are redirected to after clicking their login link.', 'digitrix-labs-passkeys-and-email-link-access' ); ?></span>
									</div>
									<div class="dl-pe-access-input-column">
										<input type="text" id="dl-pe-access-redirect-url" name="digitrix_labs_pe_access_settings[redirect_url]" value="<?php echo esc_attr( $redirect_url ); ?>" class="dl-pe-access-input-text">
									</div>
								</div>

								<!-- Honeypot Protection -->
								<div class="dl-pe-access-field-group">
									<div class="dl-pe-access-label-column">
										<label for="dl-pe-access-honeypot"><?php esc_html_e( 'Honeypot Anti-Spam Protection', 'digitrix-labs-passkeys-and-email-link-access' ); ?></label>
										<span class="field-help"><?php esc_html_e( 'Block automated spam bots without forcing annoying CAPTCHAs.', 'digitrix-labs-passkeys-and-email-link-access' ); ?></span>
									</div>
									<div class="dl-pe-access-input-column">
										<label class="dl-pe-access-switch">
											<input type="checkbox" id="dl-pe-access-honeypot" name="digitrix_labs_pe_access_settings[enable_honeypot]" value="1" <?php checked( $enable_honeypot, '1' ); ?>>
											<span class="dl-pe-access-slider"></span>
										</label>
									</div>
								</div>

								<!-- Passkeys/Biometric Toggle -->
								<div class="dl-pe-access-field-group">
									<div class="dl-pe-access-label-column">
										<label for="dl-pe-access-passkeys"><?php esc_html_e( 'Enable Biometric Passkeys', 'digitrix-labs-passkeys-and-email-link-access' ); ?></label>
										<span class="field-help"><?php esc_html_e( 'Allow users to register and login using their device fingerprint or face ID.', 'digitrix-labs-passkeys-and-email-link-access' ); ?></span>
									</div>
									<div class="dl-pe-access-input-column">
										<label class="dl-pe-access-switch">
											<input type="checkbox" id="dl-pe-access-passkeys" name="digitrix_labs_pe_access_settings[enable_passkeys]" value="1" <?php checked( $enable_passkeys, '1' ); ?>>
											<span class="dl-pe-access-slider"></span>
										</label>
									</div>
								</div>
							</div>
						</div>

						<!-- Tab: Email Template -->
						<div id="tab-email" class="dl-pe-access-tab-content">
							<div class="dl-pe-access-card">
								<h2><?php esc_html_e( 'Email Template Customization', 'digitrix-labs-passkeys-and-email-link-access' ); ?></h2>
								<p class="card-desc"><?php esc_html_e( 'Customize the design and content of the magic link email sent to users.', 'digitrix-labs-passkeys-and-email-link-access' ); ?></p>

								<!-- Subject Line -->
								<div class="dl-pe-access-field-group">
									<div class="dl-pe-access-label-column">
										<label for="dl-pe-access-subject"><?php esc_html_e( 'Email Subject', 'digitrix-labs-passkeys-and-email-link-access' ); ?></label>
										<span class="field-help"><?php esc_html_e( 'The subject heading in the user\'s inbox.', 'digitrix-labs-passkeys-and-email-link-access' ); ?></span>
									</div>
									<div class="dl-pe-access-input-column">
										<input type="text" id="dl-pe-access-subject" name="digitrix_labs_pe_access_settings[email_subject]" value="<?php echo esc_attr( $email_subject ); ?>" class="dl-pe-access-input-text" style="width: 100%;">
									</div>
								</div>

								<!-- HTML Body -->
								<div class="dl-pe-access-field-group">
									<div class="dl-pe-access-label-column">
										<label for="dl-pe-access-body"><?php esc_html_e( 'Email Body (HTML Supported)', 'digitrix-labs-passkeys-and-email-link-access' ); ?></label>
										<span class="field-help"><?php esc_html_e( 'Customize the rich email structure. Make sure to include placeholder tags.', 'digitrix-labs-passkeys-and-email-link-access' ); ?></span>
									</div>
									<div class="dl-pe-access-input-column">
										<textarea id="dl-pe-access-body" name="digitrix_labs_pe_access_settings[email_body]" class="dl-pe-access-textarea" rows="12"><?php echo esc_textarea( $email_body ); ?></textarea>
									</div>
								</div>

								<!-- Placeholders Guide -->
								<div class="dl-pe-access-placeholders-guide">
									<h3><?php esc_html_e( 'Available Custom Placeholders', 'digitrix-labs-passkeys-and-email-link-access' ); ?></h3>
									<p><?php esc_html_e( 'You can copy and paste these tags into your subject line and email body template:', 'digitrix-labs-passkeys-and-email-link-access' ); ?></p>
									<table class="placeholders-table">
										<tr>
											<td><code>{login_link}</code></td>
											<td><?php esc_html_e( 'The secure URL button link that will automatically log the user in.', 'digitrix-labs-passkeys-and-email-link-access' ); ?></td>
										</tr>
										<tr>
											<td><code>{site_name}</code></td>
											<td><?php esc_html_e( 'Your WordPress website title.', 'digitrix-labs-passkeys-and-email-link-access' ); ?></td>
										</tr>
										<tr>
											<td><code>{expiration_time}</code></td>
											<td><?php esc_html_e( 'The numeric lifespan of the link (e.g. 10).', 'digitrix-labs-passkeys-and-email-link-access' ); ?></td>
										</tr>
										<tr>
											<td><code>{user_login}</code></td>
											<td><?php esc_html_e( 'The username of the requesting account.', 'digitrix-labs-passkeys-and-email-link-access' ); ?></td>
										</tr>
										<tr>
											<td><code>{display_name}</code></td>
											<td><?php esc_html_e( 'The display name of the user.', 'digitrix-labs-passkeys-and-email-link-access' ); ?></td>
										</tr>
									</table>
								</div>
							</div>
						</div>

						<!-- Tab: Role Redirects -->
						<div id="tab-redirects" class="dl-pe-access-tab-content">
							<div class="dl-pe-access-card">
								<h2><?php esc_html_e( 'Role-Based Redirect Settings', 'digitrix-labs-passkeys-and-email-link-access' ); ?></h2>
								<p class="card-desc"><?php esc_html_e( 'Configure custom landing page URLs for users based on their user roles.', 'digitrix-labs-passkeys-and-email-link-access' ); ?></p>
								
								<?php
								$roles = wp_roles()->get_names();
								foreach ( $roles as $role_key => $role_name ) :
									$current_val = isset( $role_redirects[ $role_key ] ) ? $role_redirects[ $role_key ] : '';
									?>
									<div class="dl-pe-access-field-group">
										<div class="dl-pe-access-label-column">
											<label><?php echo esc_html( $role_name ); ?> (<code><?php echo esc_html( $role_key ); ?></code>)</label>
											<span class="field-help"><?php
												/* translators: %s: role name */
												printf( esc_html__( 'Redirect URL for users with %s role.', 'digitrix-labs-passkeys-and-email-link-access' ), esc_html( $role_name ) );
											?></span>
										</div>
										<div class="dl-pe-access-input-column">
											<input type="text" name="digitrix_labs_pe_access_settings[role_redirects][<?php echo esc_attr( $role_key ); ?>]" value="<?php echo esc_attr( $current_val ); ?>" class="dl-pe-access-input-text" placeholder="<?php echo esc_url( home_url( '/' ) ); ?>">
										</div>
									</div>
								<?php endforeach; ?>
							</div>
						</div>

						<!-- Tab: Security & Limits -->
						<div id="tab-security" class="dl-pe-access-tab-content">
							<div class="dl-pe-access-card">
								<h2><?php esc_html_e( 'Disable Passwords by Role', 'digitrix-labs-passkeys-and-email-link-access' ); ?></h2>
								<p class="card-desc"><?php esc_html_e( 'Force specific user roles to use passwordless logins (Magic Link or Passkey) by locking standard password fields.', 'digitrix-labs-passkeys-and-email-link-access' ); ?></p>

								<?php foreach ( $roles as $role_key => $role_name ) : 
									$is_disabled = isset( $disable_passwords[ $role_key ] ) && '1' === $disable_passwords[ $role_key ] ? '1' : '0';
									?>
									<div class="dl-pe-access-field-group">
										<div class="dl-pe-access-label-column">
											<label for="dl-pe-access-disable-pw-<?php echo esc_attr( $role_key ); ?>"><?php
												/* translators: %s: role name */
												printf( esc_html__( 'Disable Password Login for %s', 'digitrix-labs-passkeys-and-email-link-access' ), esc_html( $role_name ) );
											?></label>
											<span class="field-help"><?php
												/* translators: %s: role name */
												printf( esc_html__( 'If enabled, users with the %s role cannot authenticate using passwords.', 'digitrix-labs-passkeys-and-email-link-access' ), esc_html( $role_name ) );
											?></span>
										</div>
										<div class="dl-pe-access-input-column">
											<label class="dl-pe-access-switch">
												<input type="checkbox" id="dl-pe-access-disable-pw-<?php echo esc_attr( $role_key ); ?>" name="digitrix_labs_pe_access_settings[disable_passwords][<?php echo esc_attr( $role_key ); ?>]" value="1" <?php checked( $is_disabled, '1' ); ?>>
												<span class="dl-pe-access-slider"></span>
											</label>
										</div>
									</div>
								<?php endforeach; ?>
							</div>

							<div class="dl-pe-access-card">
								<h2><?php esc_html_e( 'Brute-Force & Email Link Rate Limits', 'digitrix-labs-passkeys-and-email-link-access' ); ?></h2>
								<p class="card-desc"><?php esc_html_e( 'Secure your mail system by limiting the number of email link login requests allowed from a single client.', 'digitrix-labs-passkeys-and-email-link-access' ); ?></p>

								<!-- Hourly Limit -->
								<div class="dl-pe-access-field-group">
									<div class="dl-pe-access-label-column">
										<label for="dl-pe-access-hourly-limit"><?php esc_html_e( 'Hourly Request Limit', 'digitrix-labs-passkeys-and-email-link-access' ); ?></label>
										<span class="field-help"><?php esc_html_e( 'Maximum email link login requests permitted per hour per client IP.', 'digitrix-labs-passkeys-and-email-link-access' ); ?></span>
									</div>
									<div class="dl-pe-access-input-column">
										<select id="dl-pe-access-hourly-limit" name="digitrix_labs_pe_access_settings[hourly_limit]" class="dl-pe-access-select">
											<option value="0" <?php selected( $hourly_limit, '0' ); ?>><?php esc_html_e( 'No Limit', 'digitrix-labs-passkeys-and-email-link-access' ); ?></option>
											<option value="3" <?php selected( $hourly_limit, '3' ); ?>><?php esc_html_e( '3 Requests', 'digitrix-labs-passkeys-and-email-link-access' ); ?></option>
											<option value="5" <?php selected( $hourly_limit, '5' ); ?>><?php esc_html_e( '5 Requests', 'digitrix-labs-passkeys-and-email-link-access' ); ?></option>
											<option value="10" <?php selected( $hourly_limit, '10' ); ?>><?php esc_html_e( '10 Requests', 'digitrix-labs-passkeys-and-email-link-access' ); ?></option>
											<option value="20" <?php selected( $hourly_limit, '20' ); ?>><?php esc_html_e( '20 Requests', 'digitrix-labs-passkeys-and-email-link-access' ); ?></option>
										</select>
									</div>
								</div>

								<!-- Lockout Duration -->
								<div class="dl-pe-access-field-group">
									<div class="dl-pe-access-label-column">
										<label for="dl-pe-access-block-duration"><?php esc_html_e( 'Lockout Duration', 'digitrix-labs-passkeys-and-email-link-access' ); ?></label>
										<span class="field-help"><?php esc_html_e( 'Length of time a blocked IP is barred from requesting new links.', 'digitrix-labs-passkeys-and-email-link-access' ); ?></span>
									</div>
									<div class="dl-pe-access-input-column">
										<select id="dl-pe-access-block-duration" name="digitrix_labs_pe_access_settings[block_duration]" class="dl-pe-access-select">
											<option value="1" <?php selected( $block_duration, '1' ); ?>><?php esc_html_e( '1 Hour', 'digitrix-labs-passkeys-and-email-link-access' ); ?></option>
											<option value="4" <?php selected( $block_duration, '4' ); ?>><?php esc_html_e( '4 Hours', 'digitrix-labs-passkeys-and-email-link-access' ); ?></option>
											<option value="12" <?php selected( $block_duration, '12' ); ?>><?php esc_html_e( '12 Hours', 'digitrix-labs-passkeys-and-email-link-access' ); ?></option>
											<option value="24" <?php selected( $block_duration, '24' ); ?>><?php esc_html_e( '24 Hours', 'digitrix-labs-passkeys-and-email-link-access' ); ?></option>
											<option value="48" <?php selected( $block_duration, '48' ); ?>><?php esc_html_e( '48 Hours', 'digitrix-labs-passkeys-and-email-link-access' ); ?></option>
										</select>
									</div>
								</div>
							</div>
						</div>

						<!-- Tab: Help & Docs -->
						<div id="tab-help" class="dl-pe-access-tab-content">
							<div class="dl-pe-access-card">
								<h2><?php esc_html_e( 'Shortcode & Documentation', 'digitrix-labs-passkeys-and-email-link-access' ); ?></h2>
								<p class="card-desc"><?php esc_html_e( 'Integrate Passkeys and Email Link Access anywhere on your site\'s frontend.', 'digitrix-labs-passkeys-and-email-link-access' ); ?></p>

								<div class="dl-pe-access-docs-section">
									<h3><?php esc_html_e( 'About the Plugin', 'digitrix-labs-passkeys-and-email-link-access' ); ?></h3>
									<p><?php esc_html_e( 'Digitrix Labs Passkeys and Email Link Access is a professional-grade, secure, passwordless authentication plugin. It allows users to log in securely without entering standard passwords, utilizing two robust methods:', 'digitrix-labs-passkeys-and-email-link-access' ); ?></p>
									<ul style="list-style-type: disc; margin-left: 20px; margin-bottom: 20px; color: #4a5568; line-height: 1.5;">
										<li><strong><?php esc_html_e( 'Email Login Links:', 'digitrix-labs-passkeys-and-email-link-access' ); ?></strong> <?php esc_html_e( 'Single-use, time-limited secure links sent directly to the user\'s email inbox.', 'digitrix-labs-passkeys-and-email-link-access' ); ?></li>
										<li><strong><?php esc_html_e( 'Biometric Passkeys:', 'digitrix-labs-passkeys-and-email-link-access' ); ?></strong> <?php esc_html_e( 'Modern, high-security device authentication (Fingerprint, TouchID, FaceID, or Windows Hello) utilizing secure WebAuthn FIDO2 standards.', 'digitrix-labs-passkeys-and-email-link-access' ); ?></li>
									</ul>
								</div>

								<hr class="docs-divider">

								<div class="dl-pe-access-docs-section">
									<h3><?php esc_html_e( 'Frontend Shortcode Form', 'digitrix-labs-passkeys-and-email-link-access' ); ?></h3>
									<p><?php esc_html_e( 'To display the premium AJAX passwordless login request form on any page, post, or widget, paste the following shortcode:', 'digitrix-labs-passkeys-and-email-link-access' ); ?></p>
									<div class="code-box">
										<code>[digitrix_passkeys_email_login_form]</code>
									</div>
									<p class="field-help"><?php esc_html_e( 'Note: The form will render only to logged-out visitors. Logged-in users will see a message letting them know they are already logged in.', 'digitrix-labs-passkeys-and-email-link-access' ); ?></p>
								</div>

								<hr class="docs-divider">

								<div class="dl-pe-access-docs-section">
									<h3><?php esc_html_e( 'wp-login.php Integration', 'digitrix-labs-passkeys-and-email-link-access' ); ?></h3>
									<p><?php esc_html_e( 'The plugin automatically adds a toggle link below the standard WordPress login form. Users can click this link to swap the standard form fields for our AJAX-based Magic Link field without leaving the page.', 'digitrix-labs-passkeys-and-email-link-access' ); ?></p>
								</div>
							</div>
						</div>

						<!-- Custom Save Button -->
						<div class="dl-pe-access-submit-section">
							<?php submit_button( __( 'Save Dashboard Settings', 'digitrix-labs-passkeys-and-email-link-access' ), 'primary dl-pe-access-admin-submit-btn' ); ?>
						</div>
					</form>
				</div>
			</div>
		</div>
		<?php
	}
}