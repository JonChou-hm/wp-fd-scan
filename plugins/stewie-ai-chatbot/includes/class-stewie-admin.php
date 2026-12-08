<?php
/**
 * Stewie settings screen.
 *
 * @package Stewie_AI_Chatbot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds the Settings -> Stewie screen.
 */
class Stewie_Admin {

	/**
	 * Settings page slug.
	 */
	const PAGE_SLUG = 'stewie-ai-chatbot';

	/**
	 * Registers WordPress hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_settings_page' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
	}

	/**
	 * Loads the branded admin stylesheet on the Stewie screen only.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 * @return void
	 */
	public static function enqueue_assets( $hook_suffix ) {
		if ( 'settings_page_' . self::PAGE_SLUG !== $hook_suffix ) {
			return;
		}

		wp_enqueue_style(
			'stewie-admin',
			plugins_url( 'assets/admin.css', STEWIE_PLUGIN_FILE ),
			array(),
			STEWIE_VERSION
		);
	}

	/**
	 * Adds the page below Settings.
	 *
	 * @return void
	 */
	public static function add_settings_page() {
		add_options_page(
			esc_html__( 'Stewie AI Agent', 'stewie-ai-chatbot' ),
			esc_html__( 'Stewie', 'stewie-ai-chatbot' ),
			'manage_options',
			self::PAGE_SLUG,
			array( __CLASS__, 'render_settings_page' )
		);
	}

	/**
	 * Registers the manual fallback setting.
	 *
	 * @return void
	 */
	public static function register_settings() {
		register_setting(
			'stewie_settings',
			STEWIE_COMPANY_ID_OPTION,
			array(
				'type'              => 'string',
				'sanitize_callback' => array( __CLASS__, 'sanitize_company_id' ),
				'default'           => '',
			)
		);
	}

	/**
	 * Sanitizes a manually entered company ID.
	 *
	 * @param mixed $value Submitted value.
	 * @return string
	 */
	public static function sanitize_company_id( $value ) {
		if ( ! is_string( $value ) ) {
			return '';
		}

		return trim( sanitize_text_field( $value ) );
	}

	/**
	 * Renders the company ID input.
	 *
	 * @return void
	 */
	public static function render_company_id_field() {
		$company_id = get_option( STEWIE_COMPANY_ID_OPTION, '' );
		?>
		<input
			type="text"
			class="regular-text stewie-admin__company-input"
			id="stewie_company_id"
			name="<?php echo esc_attr( STEWIE_COMPANY_ID_OPTION ); ?>"
			value="<?php echo esc_attr( $company_id ); ?>"
			autocomplete="off"
		/>
		<p class="description stewie-admin__field-help">
			<?php esc_html_e( 'Manual fallback: paste the company ID shown in Stewie Settings -> Install.', 'stewie-ai-chatbot' ); ?>
		</p>
		<?php
	}

	/**
	 * Renders the settings page.
	 *
	 * @return void
	 */
	public static function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$company_id  = get_option( STEWIE_COMPANY_ID_OPTION, '' );
		$company_id  = is_string( $company_id ) ? trim( $company_id ) : '';
		$connected   = '' !== $company_id;
		$origin      = stewie_get_origin();
		$install_url = $origin . '/dashboard/settings/install';
		$manage_url  = $origin . '/dashboard';
		$logo_url    = plugins_url( 'assets/stewie-mark.png', STEWIE_PLUGIN_FILE );
		$site_origin = stewie_get_site_origin();
		?>
		<div class="wrap stewie-admin">
			<div class="stewie-admin__shell">
				<header class="stewie-admin__hero">
					<div class="stewie-admin__logo-wrap" aria-hidden="true">
						<img
							class="stewie-admin__logo"
							src="<?php echo esc_url( $logo_url ); ?>"
							alt=""
							width="72"
							height="72"
						/>
					</div>
					<div class="stewie-admin__hero-copy">
						<p class="stewie-admin__eyebrow"><?php esc_html_e( 'Stewie for WordPress', 'stewie-ai-chatbot' ); ?></p>
						<h1><?php esc_html_e( 'Stewie AI Agent', 'stewie-ai-chatbot' ); ?></h1>
						<p><?php esc_html_e( 'Turn website visitors into useful conversations. Connect once, then manage your agent, knowledge, and leads in Stewie.', 'stewie-ai-chatbot' ); ?></p>
					</div>
					<a class="stewie-admin__brand-link" href="<?php echo esc_url( $origin ); ?>" target="_blank" rel="noopener noreferrer">
						<?php esc_html_e( 'Open Stewie', 'stewie-ai-chatbot' ); ?>
						<span aria-hidden="true">&nearr;</span>
					</a>
				</header>

				<section class="stewie-admin__card" aria-labelledby="stewie-connection-title">
					<div class="stewie-admin__card-header">
						<div>
							<p class="stewie-admin__eyebrow"><?php esc_html_e( 'Connection', 'stewie-ai-chatbot' ); ?></p>
							<h2 id="stewie-connection-title">
								<?php
								if ( $connected ) {
									esc_html_e( 'Your agent is connected', 'stewie-ai-chatbot' );
								} else {
									esc_html_e( 'Connect this website', 'stewie-ai-chatbot' );
								}
								?>
							</h2>
						</div>
						<span class="stewie-admin__status <?php echo esc_attr( $connected ? 'is-connected' : 'is-disconnected' ); ?>">
							<span class="stewie-admin__status-dot" aria-hidden="true"></span>
							<?php
							if ( $connected ) {
								esc_html_e( 'Connected', 'stewie-ai-chatbot' );
							} else {
								esc_html_e( 'Not connected', 'stewie-ai-chatbot' );
							}
							?>
						</span>
					</div>

					<?php if ( $connected ) : ?>
						<p class="stewie-admin__card-copy">
							<?php esc_html_e( 'Stewie is installed on this site. Manage its appearance, answers, conversations, and handoff from your Stewie workspace.', 'stewie-ai-chatbot' ); ?>
						</p>
						<div class="stewie-admin__details">
							<div>
								<span><?php esc_html_e( 'Website', 'stewie-ai-chatbot' ); ?></span>
								<code><?php echo esc_html( $site_origin ); ?></code>
							</div>
							<div>
								<span><?php esc_html_e( 'Company ID', 'stewie-ai-chatbot' ); ?></span>
								<code><?php echo esc_html( $company_id ); ?></code>
							</div>
						</div>
						<div class="stewie-admin__actions">
							<a class="button stewie-admin__button stewie-admin__button--primary" href="<?php echo esc_url( $manage_url ); ?>" target="_blank" rel="noopener noreferrer">
								<?php esc_html_e( 'Manage agent in Stewie', 'stewie-ai-chatbot' ); ?>
								<span aria-hidden="true">&nearr;</span>
							</a>
							<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
								<input type="hidden" name="action" value="stewie_disconnect" />
								<?php wp_nonce_field( 'stewie_disconnect' ); ?>
								<button class="button stewie-admin__button stewie-admin__button--secondary" type="submit">
									<?php esc_html_e( 'Disconnect', 'stewie-ai-chatbot' ); ?>
								</button>
							</form>
						</div>
						<p class="stewie-admin__fine-print">
							<?php
							printf(
								/* translators: %s: Link to Stewie installation settings. */
								wp_kses_post( __( 'Disconnecting stops the widget here but keeps this website in Stewie. To use the slot for another website, replace this entry under <a href="%s" target="_blank" rel="noopener noreferrer">Settings -> Install</a>.', 'stewie-ai-chatbot' ) ),
								esc_url( $install_url )
							);
							?>
						</p>
					<?php else : ?>
						<p class="stewie-admin__card-copy">
							<?php esc_html_e( 'Approve this site in your Stewie workspace. We will add its HTTPS origin to your allowed websites and finish setup automatically.', 'stewie-ai-chatbot' ); ?>
						</p>
						<div class="stewie-admin__site-row">
							<span><?php esc_html_e( 'Website', 'stewie-ai-chatbot' ); ?></span>
							<code><?php echo esc_html( $site_origin ); ?></code>
						</div>
						<form class="stewie-admin__connect-form" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
							<input type="hidden" name="action" value="stewie_connect_start" />
							<?php wp_nonce_field( 'stewie_connect_start' ); ?>
							<button class="button stewie-admin__button stewie-admin__button--primary" type="submit">
								<?php esc_html_e( 'Connect to Stewie', 'stewie-ai-chatbot' ); ?>
								<span aria-hidden="true">&rarr;</span>
							</button>
						</form>
						<p class="stewie-admin__fine-print">
							<?php esc_html_e( 'You may need to sign in to Stewie. A public HTTPS website is required.', 'stewie-ai-chatbot' ); ?>
						</p>
					<?php endif; ?>
				</section>

				<details class="stewie-admin__advanced">
					<summary>
						<span>
							<strong><?php esc_html_e( 'Manual setup', 'stewie-ai-chatbot' ); ?></strong>
							<small><?php esc_html_e( 'Use a company ID if the automatic connection is unavailable.', 'stewie-ai-chatbot' ); ?></small>
						</span>
						<span class="stewie-admin__chevron" aria-hidden="true"></span>
					</summary>
					<div class="stewie-admin__advanced-body">
						<form action="options.php" method="post">
							<?php settings_fields( 'stewie_settings' ); ?>
							<label for="stewie_company_id"><?php esc_html_e( 'Company ID', 'stewie-ai-chatbot' ); ?></label>
							<?php self::render_company_id_field(); ?>
							<button class="button stewie-admin__button stewie-admin__button--secondary" type="submit">
								<?php esc_html_e( 'Save company ID', 'stewie-ai-chatbot' ); ?>
							</button>
						</form>
					</div>
				</details>

				<div class="stewie-admin__security-note">
					<span class="dashicons dashicons-shield-alt" aria-hidden="true"></span>
					<p>
						<strong><?php esc_html_e( 'Secure by design.', 'stewie-ai-chatbot' ); ?></strong>
						<?php esc_html_e( 'WordPress stores only your public company ID. Agent management stays in Stewie.', 'stewie-ai-chatbot' ); ?>
					</p>
				</div>
			</div>
		</div>
		<?php
	}
}
