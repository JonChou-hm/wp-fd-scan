<?php
/**
 * Spam protection settings — rate limit, Akismet, Turnstile setup.
 *
 * @package SobiForms
 */

defined( 'ABSPATH' ) || exit;

/**
 * Site-wide anti-spam controls under Settings → Spam protection.
 */
class Sobiforms_Apps_Antispam {

	const OPTION_RATE_LIMIT = 'sobiforms_rate_limit_per_hour';

	const DEFAULT_RATE_LIMIT_PER_HOUR = 10;

	/**
	 * Register admin hooks.
	 */
	public static function init() {
		if ( ! is_admin() ) {
			return;
		}

		add_action( 'admin_init', array( __CLASS__, 'handle_save_settings' ) );
		add_action( 'wp_ajax_sobiforms_turnstile_test_keys', array( __CLASS__, 'ajax_test_turnstile_keys' ) );
		add_action( 'wp_ajax_sobiforms_spam_save_rate_limit', array( __CLASS__, 'ajax_save_rate_limit' ) );
		add_action( 'wp_ajax_sobiforms_spam_save_akismet', array( __CLASS__, 'ajax_save_akismet' ) );
		add_action( 'wp_ajax_sobiforms_spam_save_turnstile', array( __CLASS__, 'ajax_save_turnstile' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'maybe_enqueue_admin_script' ), 20 );
		add_action( 'admin_print_footer_scripts', array( __CLASS__, 'ensure_admin_script' ), 5 );
	}

	/**
	 * Section slugs for URL routing (overview + nested config pages).
	 *
	 * @return array<string, string>
	 */
	public static function get_drawer_tab_definitions() {
		return array(
			'overview'   => __( 'Overview', 'sobi-forms' ),
			'cloudflare' => __( 'Cloudflare Turnstile', 'sobi-forms' ),
			'akismet'    => __( 'Akismet', 'sobi-forms' ),
		);
	}

	/**
	 * Render spam protection settings (overview or Turnstile setup page).
	 */
	public static function render_settings() {
		$section = Sobiforms_Apps_Admin::get_drawer_tab( 'spam-protection' );

		// Legacy ?tab=akismet — settings live on the overview now.
		if ( 'akismet' === $section ) {
			$section = 'overview';
		}

		if ( 'cloudflare' === $section ) {
			self::render_turnstile_page();
			return;
		}

		self::render_overview();
	}

	/**
	 * Overview: rate limiting inline + Turnstile / Akismet.
	 */
	private static function render_overview() {
		$rate_limit    = self::get_rate_limit_per_hour();
		$akismet_ready = Sobiforms_Akismet::is_akismet_ready();
		$use_akismet   = (bool) get_option( Sobiforms_Akismet::OPTION_USE_AKISMET, 0 );

		?>
		<div class="sobiforms-apps-panel__content">
			<div class="sobiforms-app-settings-form" data-sobiforms-spam-overview data-sobiforms-spam-akismet>
				<?php
				Sobiforms_Apps_Admin::render_settings_section_open( __( 'Rate limiting', 'sobi-forms' ), 1 );
				Sobiforms_Apps_Admin::render_settings_field(
					__( 'Max submissions per visitor per hour', 'sobi-forms' ),
					static function () use ( $rate_limit ) {
						?>
						<input
							type="number"
							class="sobiforms-settings-input small-text"
							id="sobiforms_rate_limit_per_hour"
							data-sobiforms-spam-rate-limit
							value="<?php echo esc_attr( (string) $rate_limit ); ?>"
							min="0"
							max="1000"
							step="1"
						/>
						<?php
					},
					array(
						'for'  => 'sobiforms_rate_limit_per_hour',
						'hint' => __( 'Set to 0 to disable', 'sobi-forms' ),
					)
				);
				Sobiforms_Apps_Admin::render_settings_section_close();

				$turnstile_hint = self::get_turnstile_hint();

				Sobiforms_Apps_Admin::render_settings_section_open( __( 'Cloudflare Turnstile', 'sobi-forms' ), 1 );
				Sobiforms_Apps_Admin::render_settings_field(
					__( 'Turnstile', 'sobi-forms' ),
					static function () {
						?>
						<a
							href="<?php echo esc_url( self::settings_form_url( 'cloudflare' ) ); ?>"
							class="sobiforms-inbox-pro-nav-link"
							aria-label="<?php esc_attr_e( 'Cloudflare Turnstile settings', 'sobi-forms' ); ?>"
						>
							<?php Sobiforms_Admin_Icons::render( 'chevron-right', array( 'size' => 18 ) ); ?>
						</a>
						<?php
					},
					array(
						'hint' => $turnstile_hint,
					)
				);
				Sobiforms_Apps_Admin::render_settings_section_close();

				$akismet_hint = self::get_akismet_hint();

				if ( $akismet_ready ) {
					Sobiforms_Apps_Admin::render_settings_section_open( __( 'Akismet', 'sobi-forms' ), 1 );
					Sobiforms_Apps_Admin::render_settings_field(
						__( 'Akismet', 'sobi-forms' ),
						static function () use ( $use_akismet ) {
							?>
							<label class="sobiforms-admin-toggle" for="sobiforms_use_akismet">
								<input
									type="checkbox"
									id="sobiforms_use_akismet"
									data-sobiforms-spam-akismet-enabled
									value="1"
									<?php checked( $use_akismet ); ?>
								/>
								<span class="sobiforms-admin-toggle__track" aria-hidden="true">
									<span class="sobiforms-admin-toggle__thumb"></span>
								</span>
								<span class="screen-reader-text"><?php esc_html_e( 'Enable Akismet spam filtering', 'sobi-forms' ); ?></span>
							</label>
							<?php
						},
						array(
							'for'  => 'sobiforms_use_akismet',
							'hint' => $akismet_hint,
						)
					);
					Sobiforms_Apps_Admin::render_settings_section_close();
				} elseif ( class_exists( 'Akismet' ) ) {
					Sobiforms_Apps_Admin::render_settings_section_open( __( 'Akismet', 'sobi-forms' ), 1 );
					Sobiforms_Apps_Admin::render_settings_field(
						__( 'Akismet', 'sobi-forms' ),
						static function () {
							$configure_url = admin_url( 'admin.php?page=akismet-key-config' );
							?>
							<a
								href="<?php echo esc_url( $configure_url ); ?>"
								class="button button-secondary sobiforms-button"
							><?php esc_html_e( 'Configure', 'sobi-forms' ); ?></a>
							<?php
						},
						array(
							'hint' => $akismet_hint,
						)
					);
					Sobiforms_Apps_Admin::render_settings_section_close();
				} else {
					Sobiforms_Apps_Admin::render_settings_section_open( __( 'Akismet', 'sobi-forms' ), 1 );
					Sobiforms_Apps_Admin::render_settings_field(
						__( 'Akismet', 'sobi-forms' ),
						static function () {
							$install_url = admin_url( 'plugin-install.php?s=akismet&tab=search&type=term' );
							?>
							<a
								href="<?php echo esc_url( $install_url ); ?>"
								class="button button-secondary sobiforms-button"
							><?php esc_html_e( 'Install', 'sobi-forms' ); ?></a>
							<?php
						},
						array(
							'hint' => $akismet_hint,
						)
					);
					Sobiforms_Apps_Admin::render_settings_section_close();
				}
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * Shared Turnstile field hint.
	 *
	 * @return string
	 */
	private static function get_turnstile_hint() {
		return __( 'Protect forms with Cloudflare Turnstile', 'sobi-forms' );
	}

	/**
	 * Shared Akismet field hint.
	 *
	 * @return string
	 */
	private static function get_akismet_hint() {
		return __( 'Filter spam with Akismet', 'sobi-forms' );
	}

	/**
	 * Settings form action URL for a spam protection section.
	 *
	 * @param string $tab_slug Tab slug.
	 * @return string
	 */
	private static function settings_form_url( $tab_slug ) {
		return Sobiforms_Apps_Admin::page_url(
			array(
				'app' => 'spam-protection',
				'tab' => $tab_slug,
			)
		);
	}

	/**
	 * Cloudflare Turnstile setup page (keys, enable, verify).
	 */
	private static function render_turnstile_page() {
		$turnstile_configured = Sobiforms_Turnstile::is_configured();
		$turnstile_active     = Sobiforms_Turnstile::is_active();
		$turnstile_on         = (bool) get_option( Sobiforms_Turnstile::OPTION_ENABLED, 0 );
		$site_key             = Sobiforms_Turnstile::get_site_key();
		$secret_const         = defined( 'SOBIFORMS_TURNSTILE_SECRET' ) && is_string( SOBIFORMS_TURNSTILE_SECRET ) && '' !== SOBIFORMS_TURNSTILE_SECRET;
		$has_stored_secret    = Sobiforms_Turnstile::has_stored_secret();
		$turnstile_ui_state   = $turnstile_active ? 'active' : ( $turnstile_configured ? 'inactive' : 'setup' );
		$form_action          = self::settings_form_url( 'cloudflare' );
		?>
		<div class="sobiforms-apps-panel__content">
			<form
				method="post"
				action="<?php echo esc_url( $form_action ); ?>"
				id="sobiforms-spam-cloudflare-form"
				class="sobiforms-app-settings-form"
			>
				<?php wp_nonce_field( 'sobiforms_spam_protection_form' ); ?>
				<input type="hidden" name="sobiforms_spam_save_section" value="cloudflare" />

				<?php
				self::render_turnstile_section(
					$turnstile_ui_state,
					$turnstile_on,
					$site_key,
					$secret_const,
					$has_stored_secret
				);

				if ( 'setup' === $turnstile_ui_state ) {
					Sobiforms_Apps_Admin::render_settings_actions(
						static function () {
							?>
							<span class="sobiforms-settings-action-tip" id="sobiforms-turnstile-verify-enable-wrap">
								<?php
								submit_button(
									__( 'Verify & enable', 'sobi-forms' ),
									'primary',
									'sobiforms_save_spam_protection',
									false,
									array(
										'class' => 'sobiforms-button',
										'id'    => 'sobiforms-turnstile-verify-enable',
									)
								);
								?>
							</span>
							<?php
						}
					);
				}
				?>
			</form>
			<div id="sobiforms-turnstile-test-mount" class="sobiforms-turnstile-test-mount" aria-hidden="true"></div>
		</div>
		<?php
	}

	/**
	 * Turnstile section — setup, active/inactive summary, or key edit mode.
	 *
	 * @param string $ui_state          setup|active|inactive.
	 * @param bool   $turnstile_on      Whether the enabled option is on.
	 * @param string $site_key          Stored site key.
	 * @param bool   $secret_const      Secret from wp-config.
	 * @param bool   $has_stored_secret Whether a DB secret exists.
	 */
	private static function render_turnstile_section( $ui_state, $turnstile_on, $site_key, $secret_const, $has_stored_secret ) {
		$is_setup = 'setup' === $ui_state;

		Sobiforms_Apps_Admin::render_settings_section_open(
			$is_setup ? __( 'API Keys', 'sobi-forms' ) : __( 'Settings', 'sobi-forms' ),
			3,
			'',
			$is_setup
				? null
				: static function () {
					?>
					<span id="sobiforms-turnstile-edit-keys-wrap">
						<button
							type="button"
							class="sobiforms-settings-inline-link"
							id="sobiforms-turnstile-edit-keys"
						><?php esc_html_e( 'Update keys', 'sobi-forms' ); ?></button>
					</span>
					<span id="sobiforms-turnstile-verify-edit-wrap" hidden>
						<span class="sobiforms-settings-action-tip" id="sobiforms-turnstile-verify-edit-tip">
							<button
								type="button"
								class="sobiforms-settings-inline-link"
								id="sobiforms-turnstile-verify-edit"
								disabled
							><?php esc_html_e( 'Verify', 'sobi-forms' ); ?></button>
						</span>
						<?php echo ' ' . esc_html__( 'or', 'sobi-forms' ) . ' '; ?>
						<button
							type="button"
							class="sobiforms-settings-inline-link"
							id="sobiforms-turnstile-cancel-edit"
						><?php esc_html_e( 'Cancel', 'sobi-forms' ); ?></button>
					</span>
					<p
						class="sobiforms-turnstile-panel__feedback"
						id="sobiforms-turnstile-edit-feedback"
						role="status"
						aria-live="polite"
						hidden
					></p>
					<?php
				}
		);
		?>
		<div
			class="sobiforms-turnstile-panel"
			data-turnstile-state="<?php echo esc_attr( $ui_state ); ?>"
			data-turnstile-enabled="<?php echo $turnstile_on ? '1' : '0'; ?>"
			data-stored-site-key="<?php echo esc_attr( $site_key ); ?>"
			data-has-stored-secret="<?php echo $has_stored_secret ? '1' : '0'; ?>"
			data-secret-const="<?php echo $secret_const ? '1' : '0'; ?>"
		>
			<input type="hidden" name="sobiforms_turnstile_token" id="sobiforms_turnstile_token" value="" />

			<div class="sobiforms-turnstile-panel__view" data-turnstile-view="setup"<?php echo $is_setup ? '' : ' hidden'; ?>>
				<?php self::render_turnstile_key_fields( $site_key, $secret_const, $has_stored_secret, true, ! $is_setup ); ?>
			</div>

			<div class="sobiforms-turnstile-panel__view" data-turnstile-view="summary"<?php echo $is_setup ? ' hidden' : ''; ?>>
				<?php
				Sobiforms_Apps_Admin::render_settings_field(
					__( 'Turnstile', 'sobi-forms' ),
					static function () use ( $turnstile_on, $is_setup ) {
						?>
						<input type="hidden" name="sobiforms_turnstile_enabled" value="0"<?php disabled( $is_setup ); ?> />
						<label class="sobiforms-admin-toggle" for="sobiforms_turnstile_enabled">
							<input
								type="checkbox"
								id="sobiforms_turnstile_enabled"
								name="sobiforms_turnstile_enabled"
								value="1"
								data-sobiforms-spam-turnstile-enabled
								<?php checked( $turnstile_on ); ?>
								<?php disabled( $is_setup ); ?>
							/>
							<span class="sobiforms-admin-toggle__track" aria-hidden="true">
								<span class="sobiforms-admin-toggle__thumb"></span>
							</span>
							<span class="screen-reader-text"><?php esc_html_e( 'Enable Cloudflare Turnstile', 'sobi-forms' ); ?></span>
						</label>
						<?php
					},
					array(
						'for'  => 'sobiforms_turnstile_enabled',
						'hint' => self::get_turnstile_hint(),
					)
				);
				Sobiforms_Apps_Admin::render_settings_field(
					__( 'Site key', 'sobi-forms' ),
					static function () use ( $site_key, $is_setup ) {
						?>
						<p class="sobiforms-turnstile-panel__key-value"><?php echo esc_html( $site_key ); ?></p>
						<input
							type="hidden"
							id="sobiforms_turnstile_site_key_summary"
							name="sobiforms_turnstile_site_key"
							value="<?php echo esc_attr( $site_key ); ?>"
							<?php disabled( $is_setup ); ?>
						/>
						<?php
					}
				);
				Sobiforms_Apps_Admin::render_settings_field(
					__( 'Secret key', 'sobi-forms' ),
					static function () use ( $secret_const ) {
						?>
						<p class="sobiforms-turnstile-panel__key-value sobiforms-turnstile-panel__key-value--secret"><?php echo esc_html( Sobiforms_Turnstile::mask_stored_secret() ); ?></p>
						<?php
					},
					array(
						'hint' => $secret_const
							? __( 'Defined via SOBIFORMS_TURNSTILE_SECRET in wp-config.php.', 'sobi-forms' )
							: '',
					)
				);
				?>
			</div>

			<div class="sobiforms-turnstile-panel__view" data-turnstile-view="edit" hidden>
				<?php self::render_turnstile_key_fields( $site_key, $secret_const, $has_stored_secret, false, true ); ?>
			</div>
		</div>
		<?php
		Sobiforms_Apps_Admin::render_settings_section_close();
	}

	/**
	 * Site key + secret fields for Turnstile setup or edit views.
	 *
	 * @param string $site_key          Current site key.
	 * @param bool   $secret_const      Secret from wp-config.
	 * @param bool   $has_stored_secret Whether a DB secret exists.
	 * @param bool   $is_setup          First-time setup (no stored secret hint).
	 * @param bool   $fields_disabled   When true, inputs are not submitted with the form.
	 */
	private static function render_turnstile_key_fields( $site_key, $secret_const, $has_stored_secret, $is_setup, $fields_disabled = false ) {
		$site_key_id = $is_setup ? 'sobiforms_turnstile_site_key' : 'sobiforms_turnstile_site_key_edit';
		Sobiforms_Apps_Admin::render_settings_field(
			__( 'Site key', 'sobi-forms' ),
			static function () use ( $site_key, $site_key_id, $is_setup, $fields_disabled ) {
				?>
				<input
					type="text"
					class="sobiforms-settings-input regular-text sobiforms-turnstile-site-key-input"
					id="<?php echo esc_attr( $site_key_id ); ?>"
					<?php echo $is_setup ? 'name="sobiforms_turnstile_site_key"' : ''; ?>
					value="<?php echo esc_attr( $site_key ); ?>"
					autocomplete="off"
					data-sobiforms-turnstile-site-key
					<?php echo $fields_disabled ? ' disabled' : ''; ?>
				/>
				<?php
			},
			array( 'for' => $site_key_id )
		);
		Sobiforms_Apps_Admin::render_settings_field(
			__( 'Secret key', 'sobi-forms' ),
			static function () use ( $secret_const, $has_stored_secret, $is_setup, $fields_disabled ) {
				$secret_disabled = $fields_disabled || $secret_const;
				?>
				<input
					type="password"
					class="sobiforms-settings-input regular-text"
					id="<?php echo esc_attr( $is_setup ? 'sobiforms_turnstile_secret_key' : 'sobiforms_turnstile_secret_key_edit' ); ?>"
					name="sobiforms_turnstile_secret_key"
					value=""
					autocomplete="new-password"
					<?php echo $secret_disabled ? ' disabled' : ''; ?>
				/>
				<?php
			},
			array(
				'for'  => $is_setup ? 'sobiforms_turnstile_secret_key' : 'sobiforms_turnstile_secret_key_edit',
				'hint' => $secret_const
					? __( 'Secret is defined via SOBIFORMS_TURNSTILE_SECRET in wp-config.php.', 'sobi-forms' )
					: ( $has_stored_secret && ! $is_setup
						? __( 'Re-enter the secret key to verify your changes.', 'sobi-forms' )
						: '' ),
			)
		);
	}

	/**
	 * Configured rate limit (0–1000).
	 *
	 * @return int
	 */
	public static function get_rate_limit_per_hour() {
		$stored = get_option( self::OPTION_RATE_LIMIT, null );
		if ( null === $stored ) {
			return self::DEFAULT_RATE_LIMIT_PER_HOUR;
		}

		$limit = (int) $stored;
		if ( $limit < 0 ) {
			return 0;
		}
		if ( $limit > 1000 ) {
			return 1000;
		}

		return $limit;
	}

	/**
	 * @param int $value Raw admin input.
	 * @return int
	 */
	public static function sanitize_rate_limit( $value ) {
		$limit = (int) $value;
		if ( $limit < 0 ) {
			return 0;
		}
		if ( $limit > 1000 ) {
			return 1000;
		}

		return $limit;
	}

	/**
	 * Save spam protection settings from the drawer form.
	 */
	public static function handle_save_settings() {
		if ( empty( $_POST['sobiforms_save_spam_protection'] ) ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		check_admin_referer( 'sobiforms_spam_protection_form' );

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized via sanitize_key().
		$section = isset( $_POST['sobiforms_spam_save_section'] )
			? sanitize_key( wp_unslash( $_POST['sobiforms_spam_save_section'] ) )
			: '';

		$allowed_sections = array( 'cloudflare' );
		if ( ! in_array( $section, $allowed_sections, true ) ) {
			return;
		}

		if ( 'cloudflare' === $section ) {
			$turnstile_result = Sobiforms_Turnstile::save_from_post( $_POST );
			if ( empty( $turnstile_result['ok'] ) ) {
				set_transient(
					'sobiforms_spam_save_error',
					isset( $turnstile_result['message'] ) ? (string) $turnstile_result['message'] : __( 'Could not save Turnstile settings.', 'sobi-forms' ),
					30
				);

				wp_safe_redirect(
					add_query_arg(
						array(
							'page' => Sobiforms_Apps_Admin::PAGE_SLUG,
							'app'  => 'spam-protection',
							'tab'  => 'cloudflare',
						),
						admin_url( 'admin.php' )
					)
				);
				exit;
			}

			wp_safe_redirect(
				add_query_arg(
					array(
						'page'                  => Sobiforms_Apps_Admin::PAGE_SLUG,
						'app'                   => 'spam-protection',
						'tab'                   => 'cloudflare',
						'spam-protection-saved' => '1',
					),
					admin_url( 'admin.php' )
				)
			);
			exit;
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'                  => Sobiforms_Apps_Admin::PAGE_SLUG,
					'app'                   => 'spam-protection',
					'tab'                   => $section,
					'spam-protection-saved' => '1',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * AJAX: persist rate limit on blur / Enter.
	 */
	public static function ajax_save_rate_limit() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'sobi-forms' ) ), 403 );
		}

		check_ajax_referer( 'sobiforms_antispam_ajax', 'nonce' );

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized via sanitize_rate_limit().
		$raw   = isset( $_POST['rate_limit'] ) ? wp_unslash( $_POST['rate_limit'] ) : '';
		$limit = self::sanitize_rate_limit( $raw );
		update_option( self::OPTION_RATE_LIMIT, $limit, false );

		wp_send_json_success(
			array(
				'rate_limit' => $limit,
			)
		);
	}

	/**
	 * AJAX: persist Enable Akismet toggle.
	 */
	public static function ajax_save_akismet() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'sobi-forms' ) ), 403 );
		}

		check_ajax_referer( 'sobiforms_antispam_ajax', 'nonce' );

		if ( ! Sobiforms_Akismet::is_akismet_ready() ) {
			wp_send_json_error( array( 'message' => __( 'Akismet is not ready.', 'sobi-forms' ) ), 400 );
		}

		$enabled = ! empty( $_POST['enabled'] );
		update_option( Sobiforms_Akismet::OPTION_USE_AKISMET, $enabled ? 1 : 0, false );

		wp_send_json_success(
			array(
				'enabled' => $enabled,
			)
		);
	}

	/**
	 * AJAX: persist Enable Turnstile toggle (keys already configured).
	 */
	public static function ajax_save_turnstile() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'sobi-forms' ) ), 403 );
		}

		check_ajax_referer( 'sobiforms_antispam_ajax', 'nonce' );

		if ( ! Sobiforms_Turnstile::is_configured() ) {
			wp_send_json_error( array( 'message' => __( 'Configure Turnstile keys first.', 'sobi-forms' ) ), 400 );
		}

		$enabled = ! empty( $_POST['enabled'] );
		update_option( Sobiforms_Turnstile::OPTION_ENABLED, $enabled ? 1 : 0, false );

		wp_send_json_success(
			array(
				'enabled' => $enabled,
			)
		);
	}

	/**
	 * AJAX: verify Turnstile site key + secret with a client-generated token.
	 */
	public static function ajax_test_turnstile_keys() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'sobi-forms' ) ), 403 );
		}

		check_ajax_referer( 'sobiforms_antispam_ajax', 'nonce' );

		$result = Sobiforms_Turnstile::run_keys_test( $_POST );
		if ( ! empty( $result['ok'] ) ) {
			wp_send_json_success( array( 'message' => $result['message'] ) );
		}

		wp_send_json_error( array( 'message' => $result['message'] ) );
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function get_script_config() {
		return array(
			'ajaxUrl'          => admin_url( 'admin-ajax.php' ),
			'nonce'            => wp_create_nonce( 'sobiforms_antispam_ajax' ),
			'hasStoredSecret'  => Sobiforms_Turnstile::has_stored_secret(),
			'secretConst'      => defined( 'SOBIFORMS_TURNSTILE_SECRET' ) && is_string( SOBIFORMS_TURNSTILE_SECRET ) && '' !== SOBIFORMS_TURNSTILE_SECRET,
			'turnstileScript'  => Sobiforms_Turnstile::get_api_script_url(),
			'i18n'             => array(
				'saved'      => __( 'Spam protection settings saved.', 'sobi-forms' ),
				'saveFailed' => __( 'Could not save settings. Please try again.', 'sobi-forms' ),
				'keys'       => array(
					'verifyEnable'     => __( 'Verify & enable', 'sobi-forms' ),
					'verify'           => __( 'Verify', 'sobi-forms' ),
					'loading'          => __( 'Verifying keys…', 'sobi-forms' ),
					'success'          => __( 'Keys verified', 'sobi-forms' ),
					'failed'           => __( 'Keys invalid', 'sobi-forms' ),
					'network'          => __( 'Request failed — try again', 'sobi-forms' ),
					'missingKeys'      => __( 'Enter site and secret keys.', 'sobi-forms' ),
					'turnstileLoad'    => __( 'Could not load Turnstile. Check your connection.', 'sobi-forms' ),
					'turnstileExecute' => __( 'Turnstile could not complete. Try again.', 'sobi-forms' ),
					'turnstileInsecure' => __( 'Turnstile requires HTTPS.', 'sobi-forms' ),
					'turnstileConfig'  => __( 'Turnstile configuration error. Check the site key and that this site hostname is allowed in Cloudflare.', 'sobi-forms' ),
					'turnstileTimeout' => __( 'Turnstile timed out. Try again.', 'sobi-forms' ),
					'setupSaveBlocked' => __( 'Use Verify & enable to save Turnstile keys.', 'sobi-forms' ),
					'editSaveBlocked'  => __( 'Verify your new keys before saving.', 'sobi-forms' ),
				),
			),
		);
	}

	/**
	 * Enqueue anti-spam admin script on the settings screen.
	 *
	 * @param string $hook Admin page hook.
	 */
	public static function maybe_enqueue_admin_script( $hook ) {
		if ( self::is_settings_screen() ) {
			self::enqueue_admin_script();
		}
	}

	/**
	 * Enqueue Turnstile key test script + localized config.
	 */
	public static function enqueue_admin_script() {
		self::register_admin_script();
		wp_enqueue_script( 'sobiforms-admin-antispam' );
		wp_localize_script( 'sobiforms-admin-antispam', 'sobiformsAntispam', self::get_script_config() );
	}

	/**
	 * Footer fallback when admin_enqueue_scripts missed the Apps screen.
	 */
	public static function ensure_admin_script() {
		if ( ! self::is_settings_screen() ) {
			return;
		}

		self::register_admin_script();

		if ( ! wp_script_is( 'sobiforms-admin-antispam', 'enqueued' ) ) {
			wp_enqueue_script( 'sobiforms-admin-antispam' );
		}

		wp_localize_script( 'sobiforms-admin-antispam', 'sobiformsAntispam', self::get_script_config() );
	}

	/**
	 * Register admin anti-spam script handle (idempotent).
	 */
	private static function register_admin_script() {
		if ( wp_script_is( 'sobiforms-admin-antispam', 'registered' ) ) {
			return;
		}

		wp_register_script(
			'sobiforms-admin-antispam',
			SOBIFORMS_URL . 'assets/js/admin-antispam.js',
			array( 'sobiforms-admin-apps' ),
			SOBIFORMS_VERSION,
			true
		);
	}

	/**
	 * Whether the current screen is the Settings page.
	 *
	 * @return bool
	 */
	private static function is_settings_screen() {
		return Sobiforms_Apps_Admin::is_settings_screen();
	}
}
