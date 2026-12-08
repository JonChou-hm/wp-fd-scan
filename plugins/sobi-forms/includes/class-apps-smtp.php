<?php
/**
 * SMTP app — settings UI and handlers under Apps.
 *
 * @package SobiForms
 */

defined( 'ABSPATH' ) || exit;

/**
 * SMTP add-on settings (moved from Resources → Email).
 */
class Sobiforms_Apps_Smtp {

	/**
	 * Register admin hooks for SMTP app.
	 */
	public static function init() {
		if ( ! is_admin() ) {
			return;
		}

		add_action( 'admin_init', array( __CLASS__, 'handle_save_settings' ) );
		add_action( 'admin_init', array( __CLASS__, 'redirect_legacy_configure' ) );
		add_action( 'wp_ajax_sobiforms_smtp_test_connection', array( __CLASS__, 'ajax_test_connection' ) );
		add_action( 'wp_ajax_sobiforms_smtp_test_email', array( __CLASS__, 'ajax_test_email' ) );
		add_action( 'wp_ajax_sobiforms_smtp_retry_mail', array( __CLASS__, 'ajax_retry_mail' ) );
		add_action( 'wp_ajax_sobiforms_smtp_save_enable', array( __CLASS__, 'ajax_save_enable' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'maybe_enqueue_admin_script' ), 20 );
		add_action( 'admin_print_footer_scripts', array( __CLASS__, 'ensure_admin_script' ), 5 );
	}

	/**
	 * Whether the current screen is SMTP app settings.
	 *
	 * @return bool
	 */
	public static function is_settings_screen() {
		return Sobiforms_Apps_Admin::is_settings_screen();
	}

	/**
	 * Legacy ?configure=smtp → SMTP detail page.
	 */
	public static function redirect_legacy_configure() {
		if ( ! Sobiforms_Apps_Admin::is_settings_screen() ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Admin screen routing only.
		$configure = isset( $_GET['configure'] ) ? sanitize_key( wp_unslash( $_GET['configure'] ) ) : '';
		$app       = isset( $_GET['app'] ) ? sanitize_key( wp_unslash( $_GET['app'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( 'smtp' !== $configure || '' !== $app ) {
			return;
		}

		wp_safe_redirect( Sobiforms_Apps_Admin::page_url( array( 'app' => 'smtp' ) ) );
		exit;
	}

	/**
	 * Render SMTP — enable (when configured), setup form, then logs.
	 */
	public static function render_settings() {
		if ( Sobiforms_Smtp::is_configured() ) {
			self::render_enable_form();
		}
		self::render_setup_form();
		if ( Sobiforms_Smtp::is_configured() ) {
			self::render_logs();
		}
	}

	/**
	 * Enable toggle once SMTP credentials are saved.
	 */
	private static function render_enable_form() {
		$account = Sobiforms_Smtp::get_primary_account();
		?>
		<div class="sobiforms-apps-panel__content" data-sobiforms-smtp-enable>
			<?php
			Sobiforms_Apps_Admin::render_settings_section_open( '', 1 );
			Sobiforms_Apps_Admin::render_settings_field(
				__( 'Custom SMTP', 'sobi-forms' ),
				static function () use ( $account ) {
					?>
					<label class="sobiforms-admin-toggle" for="sobiforms_smtp_enabled">
						<input
							type="checkbox"
							id="sobiforms_smtp_enabled"
							name="sobiforms_smtp_enabled"
							value="1"
							data-sobiforms-smtp-enable-toggle
							<?php checked( ! empty( $account['enabled'] ) ); ?>
						/>
						<span class="sobiforms-admin-toggle__track" aria-hidden="true">
							<span class="sobiforms-admin-toggle__thumb"></span>
						</span>
						<span class="screen-reader-text"><?php esc_html_e( 'Enable Custom SMTP', 'sobi-forms' ); ?></span>
					</label>
					<?php
				},
				array(
					'for'  => 'sobiforms_smtp_enabled',
					'hint' => __( 'Send email over SMTP', 'sobi-forms' ),
				)
			);
			Sobiforms_Apps_Admin::render_settings_section_close();
			?>
		</div>
		<?php
	}

	/**
	 * Setup form on the SMTP settings page: connection + sender, then save.
	 * Configured accounts show a read-only summary with an Update link.
	 */
	private static function render_setup_form() {
		$account         = Sobiforms_Smtp::get_primary_account();
		$password_const  = defined( 'SOBIFORMS_SMTP_PASSWORD' ) && is_string( SOBIFORMS_SMTP_PASSWORD ) && '' !== SOBIFORMS_SMTP_PASSWORD;
		$has_stored_pass = Sobiforms_Smtp::has_stored_password( $account );
		$is_configured   = Sobiforms_Smtp::is_configured();
		$form_action     = Sobiforms_Apps_Admin::page_url( array( 'app' => 'smtp' ) );
		$host            = trim( (string) ( $account['host'] ?? '' ) );
		$can_test        = '' !== $host && ( $password_const || $has_stored_pass );
		$test_tooltip    = '';
		if ( ! $can_test ) {
			$test_tooltip = '' === $host
				? __( 'Enter an SMTP host first.', 'sobi-forms' )
				: __( 'Enter an SMTP password first.', 'sobi-forms' );
		}
		?>
		<div class="sobiforms-apps-panel__content">
			<form
				method="post"
				action="<?php echo esc_url( $form_action ); ?>"
				id="sobiforms-smtp-form"
				class="sobiforms-app-settings-form"
				data-sobiforms-smtp-setup
				data-smtp-configured="<?php echo $is_configured ? '1' : '0'; ?>"
			>
				<?php wp_nonce_field( 'sobiforms_smtp_form' ); ?>

				<?php if ( $is_configured ) : ?>
					<div data-sobiforms-smtp-view="setup-summary">
						<?php
						Sobiforms_Apps_Admin::render_settings_section_open(
							__( 'Server Settings', 'sobi-forms' ),
							5,
							'',
							static function () {
								?>
								<span id="sobiforms-smtp-update-setup-wrap">
									<button
										type="button"
										class="sobiforms-settings-inline-link"
										id="sobiforms-smtp-update-setup"
									><?php esc_html_e( 'Update', 'sobi-forms' ); ?></button>
								</span>
								<?php
							}
						);
						self::render_summary_connection_fields( $account, $password_const, $has_stored_pass );
						Sobiforms_Apps_Admin::render_settings_section_close();
						?>
					</div>
				<?php endif; ?>

				<div data-sobiforms-smtp-view="setup-edit" data-sobiforms-smtp-step="connection"<?php echo $is_configured ? ' hidden' : ''; ?>>
					<?php
					Sobiforms_Apps_Admin::render_settings_section_open(
						__( 'Server Settings', 'sobi-forms' ),
						5,
						'',
						$is_configured
							? static function () {
								?>
								<span id="sobiforms-smtp-cancel-setup-wrap">
									<button
										type="button"
										class="sobiforms-settings-inline-link"
										id="sobiforms-smtp-cancel-setup"
									><?php esc_html_e( 'Cancel', 'sobi-forms' ); ?></button>
								</span>
								<?php
							}
							: null
					);
					self::render_connection_fields( $account, $password_const, $has_stored_pass );
					Sobiforms_Apps_Admin::render_settings_section_close();

					Sobiforms_Apps_Admin::render_settings_actions(
						static function () use ( $can_test, $test_tooltip ) {
							?>
							<span class="sobiforms-settings-action-tip" id="sobiforms-smtp-test-connection-wrap"<?php echo '' !== $test_tooltip ? ' data-tooltip="' . esc_attr( $test_tooltip ) . '"' : ''; ?>>
								<button
									type="button"
									class="button button-primary sobiforms-button"
									id="sobiforms-smtp-test-connection"
									aria-disabled="<?php echo $can_test ? 'false' : 'true'; ?>"
								><?php esc_html_e( 'Test & save', 'sobi-forms' ); ?></button>
							</span>
							<?php
						}
					);
					?>
				</div>

				<?php if ( $is_configured ) : ?>
					<div data-sobiforms-smtp-view="sender-summary">
						<?php
						Sobiforms_Apps_Admin::render_settings_section_open(
							__( 'Sender Details', 'sobi-forms' ),
							2,
							'',
							static function () {
								?>
								<span id="sobiforms-smtp-update-sender-wrap">
									<button
										type="button"
										class="sobiforms-settings-inline-link"
										id="sobiforms-smtp-update-sender"
									><?php esc_html_e( 'Update', 'sobi-forms' ); ?></button>
								</span>
								<?php
							}
						);
						self::render_summary_sender_fields( $account );
						Sobiforms_Apps_Admin::render_settings_section_close();
						?>
					</div>
				<?php endif; ?>

				<div data-sobiforms-smtp-view="sender-edit" data-sobiforms-smtp-step="sender"<?php echo $is_configured ? ' hidden' : ''; ?>>
					<?php
					Sobiforms_Apps_Admin::render_settings_section_open(
						__( 'Sender Details', 'sobi-forms' ),
						2,
						'',
						$is_configured
							? static function () {
								?>
								<span id="sobiforms-smtp-cancel-sender-wrap">
									<button
										type="button"
										class="sobiforms-settings-inline-link"
										id="sobiforms-smtp-cancel-sender"
									><?php esc_html_e( 'Cancel', 'sobi-forms' ); ?></button>
								</span>
								<?php
							}
							: null
					);
					self::render_sender_fields( $account );
					Sobiforms_Apps_Admin::render_settings_section_close();

					Sobiforms_Apps_Admin::render_settings_actions(
						static function () {
							?>
							<span class="sobiforms-settings-action-tip" id="sobiforms-smtp-test-email-wrap">
								<button
									type="button"
									class="button button-primary sobiforms-button"
									id="sobiforms-smtp-test-email"
								><?php esc_html_e( 'Send test & save', 'sobi-forms' ); ?></button>
							</span>
							<?php
						}
					);
					?>
				</div>
			</form>
		</div>
		<?php
	}

	/**
	 * Read-only connection values (configured summary).
	 *
	 * @param array<string, mixed> $account         Account row.
	 * @param bool                 $password_const  Password from wp-config.
	 * @param bool                 $has_stored_pass DB password present.
	 */
	private static function render_summary_connection_fields( $account, $password_const, $has_stored_pass ) {
		$encryption       = (string) ( $account['encryption'] ?? 'tls' );
		$password_display = $password_const
			? __( 'Set in wp-config.php', 'sobi-forms' )
			: ( $has_stored_pass ? str_repeat( '•', 16 ) : '—' );

		$fields = array(
			array(
				'label' => __( 'Host', 'sobi-forms' ),
				'value' => (string) ( $account['host'] ?? '' ),
			),
			array(
				'label' => __( 'Port', 'sobi-forms' ),
				'value' => (string) ( $account['port'] ?? '' ),
			),
			array(
				'label' => __( 'Encryption', 'sobi-forms' ),
				'value' => self::encryption_label( $encryption ),
			),
			array(
				'label' => __( 'Username', 'sobi-forms' ),
				'value' => (string) ( $account['username'] ?? '' ),
			),
			array(
				'label' => __( 'Password', 'sobi-forms' ),
				'value' => $password_display,
				'mask'  => ! $password_const && $has_stored_pass,
			),
		);

		self::render_summary_value_fields( $fields );
	}

	/**
	 * Read-only sender values (configured summary).
	 *
	 * @param array<string, mixed> $account Account row.
	 */
	private static function render_summary_sender_fields( $account ) {
		self::render_summary_value_fields(
			array(
				array(
					'label' => __( 'From email', 'sobi-forms' ),
					'value' => (string) ( $account['from_email'] ?? '' ),
				),
				array(
					'label' => __( 'From name', 'sobi-forms' ),
					'value' => (string) ( $account['from_name'] ?? '' ),
				),
			)
		);
	}

	/**
	 * @param array<int, array{label: string, value: string, mask?: bool}> $fields Summary rows.
	 */
	private static function render_summary_value_fields( $fields ) {
		foreach ( $fields as $field ) {
			$value = '' !== $field['value'] ? $field['value'] : '—';
			$mask  = ! empty( $field['mask'] );
			Sobiforms_Apps_Admin::render_settings_field(
				$field['label'],
				static function () use ( $value, $mask ) {
					?>
					<p class="sobiforms-settings-value<?php echo $mask ? ' sobiforms-settings-value--mask' : ''; ?>"><?php echo esc_html( $value ); ?></p>
					<?php
				}
			);
		}
	}

	/**
	 * @param string $encryption Encryption slug.
	 * @return string
	 */
	private static function encryption_label( $encryption ) {
		switch ( $encryption ) {
			case 'ssl':
				return __( 'SSL', 'sobi-forms' );
			case 'none':
				return __( 'None', 'sobi-forms' );
			default:
				return __( 'TLS', 'sobi-forms' );
		}
	}

	/**
	 * Editable connection fields (host → password).
	 *
	 * @param array<string, mixed> $account         Account row.
	 * @param bool                 $password_const  Password from wp-config.
	 * @param bool                 $has_stored_pass DB password present.
	 */
	private static function render_connection_fields( $account, $password_const, $has_stored_pass ) {
		Sobiforms_Apps_Admin::render_settings_field(
			__( 'Host', 'sobi-forms' ),
			static function () use ( $account ) {
				?>
				<input type="text" class="sobiforms-settings-input regular-text" id="sobiforms_smtp_host" name="sobiforms_smtp_host" value="<?php echo esc_attr( $account['host'] ?? '' ); ?>" placeholder="smtp.example.com" autocomplete="off" data-sobiforms-smtp-connection-field data-sobiforms-smtp-snapshot />
				<?php
			},
			array( 'for' => 'sobiforms_smtp_host' )
		);
		Sobiforms_Apps_Admin::render_settings_field(
			__( 'Port', 'sobi-forms' ),
			static function () use ( $account ) {
				?>
				<input type="number" class="sobiforms-settings-input small-text" id="sobiforms_smtp_port" name="sobiforms_smtp_port" value="<?php echo esc_attr( (string) ( $account['port'] ?? 587 ) ); ?>" min="1" max="65535" step="1" data-sobiforms-smtp-connection-field data-sobiforms-smtp-snapshot />
				<?php
			},
			array( 'for' => 'sobiforms_smtp_port' )
		);
		Sobiforms_Apps_Admin::render_settings_field(
			__( 'Encryption', 'sobi-forms' ),
			static function () use ( $account ) {
				$encryption = (string) ( $account['encryption'] ?? 'tls' );
				if ( ! in_array( $encryption, array( 'tls', 'ssl', 'none' ), true ) ) {
					$encryption = 'tls';
				}
				?>
				<input
					type="hidden"
					id="sobiforms_smtp_encryption"
					name="sobiforms_smtp_encryption"
					value="<?php echo esc_attr( $encryption ); ?>"
					data-sobiforms-smtp-connection-field
					data-sobiforms-smtp-snapshot
				/>
				<div
					class="sobiforms-segmented"
					role="radiogroup"
					aria-label="<?php esc_attr_e( 'Encryption', 'sobi-forms' ); ?>"
					data-sobiforms-segmented="encryption"
				>
					<?php
					$options = array(
						'tls'  => __( 'TLS', 'sobi-forms' ),
						'ssl'  => __( 'SSL', 'sobi-forms' ),
						'none' => __( 'None', 'sobi-forms' ),
					);
					foreach ( $options as $value => $label ) :
						$active = $encryption === $value;
						?>
						<button
							type="button"
							role="radio"
							class="sobiforms-segmented__tab<?php echo $active ? ' is-active' : ''; ?>"
							aria-checked="<?php echo $active ? 'true' : 'false'; ?>"
							data-value="<?php echo esc_attr( $value ); ?>"
						>
							<?php echo esc_html( $label ); ?>
						</button>
					<?php endforeach; ?>
				</div>
				<?php
			}
		);
		Sobiforms_Apps_Admin::render_settings_field(
			__( 'Username', 'sobi-forms' ),
			static function () use ( $account ) {
				?>
				<input type="text" class="sobiforms-settings-input regular-text" id="sobiforms_smtp_username" name="sobiforms_smtp_username" value="<?php echo esc_attr( $account['username'] ?? '' ); ?>" autocomplete="off" data-sobiforms-smtp-connection-field data-sobiforms-smtp-snapshot />
				<?php
			},
			array( 'for' => 'sobiforms_smtp_username' )
		);
		Sobiforms_Apps_Admin::render_settings_field(
			__( 'Password', 'sobi-forms' ),
			static function () use ( $password_const, $has_stored_pass ) {
				self::render_password_field( $password_const, $has_stored_pass );
			},
			array(
				'for'         => $password_const ? '' : 'sobiforms_smtp_password',
				'hint'        => $password_const
					? __( 'The value is read from wp-config.php at send time. Remove the constant to manage the password here.', 'sobi-forms' )
					: ( $has_stored_pass
						? __( 'Leave blank to keep your current password', 'sobi-forms' )
						: '' ),
				'label_after' => static function () use ( $password_const ) {
					self::render_password_status( $password_const );
				},
			)
		);
	}

	/**
	 * Editable sender fields.
	 *
	 * @param array<string, mixed> $account Account row.
	 */
	private static function render_sender_fields( $account ) {
		Sobiforms_Apps_Admin::render_settings_field(
			__( 'From email', 'sobi-forms' ),
			static function () use ( $account ) {
				?>
				<input type="email" class="sobiforms-settings-input regular-text" id="sobiforms_smtp_from_email" name="sobiforms_smtp_from_email" value="<?php echo esc_attr( $account['from_email'] ?? '' ); ?>" data-sobiforms-smtp-sender-field data-sobiforms-smtp-snapshot />
				<?php
			},
			array(
				'for'  => 'sobiforms_smtp_from_email',
				'hint' => __( 'Use an address your SMTP provider allows — often the same as your username', 'sobi-forms' ),
			)
		);
		Sobiforms_Apps_Admin::render_settings_field(
			__( 'From name', 'sobi-forms' ),
			static function () use ( $account ) {
				?>
				<input type="text" class="sobiforms-settings-input regular-text" id="sobiforms_smtp_from_name" name="sobiforms_smtp_from_name" value="<?php echo esc_attr( $account['from_name'] ?? '' ); ?>" data-sobiforms-smtp-sender-field data-sobiforms-smtp-snapshot />
				<?php
			},
			array( 'for' => 'sobiforms_smtp_from_name' )
		);
	}

	/**
	 * Failed delivery list with Retry.
	 */
	private static function render_logs() {
		$logs = Sobiforms_Mail_Log::list_recent();
		?>
		<div class="sobiforms-apps-panel__content sobiforms-apps-logs sobiforms-apps-logs--smtp">
			<?php Sobiforms_Apps_Admin::render_settings_section_open( __( 'Logs', 'sobi-forms' ), 0 ); ?>
			<?php if ( empty( $logs ) ) : ?>
				<?php Sobiforms_Apps_Admin::render_apps_logs_empty( __( 'No delivery errors yet.', 'sobi-forms' ) ); ?>
			<?php else : ?>
				<?php
				Sobiforms_Apps_Admin::render_apps_logs_table_start(
					array(
						array( 'label' => __( 'When', 'sobi-forms' ) ),
						array( 'label' => __( 'Error', 'sobi-forms' ) ),
						array( 'label' => __( 'Type', 'sobi-forms' ) ),
						array( 'label' => __( 'Form', 'sobi-forms' ) ),
						array( 'label' => __( 'Submission', 'sobi-forms' ) ),
						array(
							'label'         => __( 'Action', 'sobi-forms' ),
							'screen_reader' => true,
						),
					)
				);
				foreach ( $logs as $row ) {
					self::render_log_row( $row );
				}
				Sobiforms_Apps_Admin::render_apps_logs_table_end();
				?>
			<?php endif; ?>
			<?php Sobiforms_Apps_Admin::render_settings_section_close(); ?>
		</div>
		<?php
	}

	/**
	 * Single row in the SMTP Logs table.
	 *
	 * @param array<string, mixed> $row Log row with optional form_title.
	 */
	private static function render_log_row( $row ) {
		$is_resolved   = Sobiforms_Mail_Log::STATUS_RESOLVED === ( $row['status'] ?? '' );
		$row_class     = 'sobiforms-apps-logs__row' . ( $is_resolved ? ' is-resolved' : '' );
		$mail_type     = (string) ( $row['mail_type'] ?? 'notification' );
		$error_code    = (string) ( $row['error_code'] ?? 'unknown' );
		$error_message = (string) ( $row['error_message'] ?? '' );
		$form_title    = (string) ( $row['form_title'] ?? '' );
		if ( '' === $form_title ) {
			$form_title = '#' . absint( $row['form_id'] ?? 0 );
		}
		$submission_id = absint( $row['submission_id'] ?? 0 );
		$recipient     = (string) ( $row['recipient'] ?? '' );
		$error_title   = $error_message;
		if ( '' !== $recipient ) {
			$error_title = '' !== $error_title
				? $error_title . "\n" . $recipient
				: $recipient;
		}
		?>
		<tr class="<?php echo esc_attr( $row_class ); ?>">
			<?php Sobiforms_Apps_Admin::render_apps_log_when_cell( (string) ( $row['created_at'] ?? '' ) ); ?>
			<td class="sobiforms-apps-logs__error">
				<?php if ( $is_resolved ) : ?>
					<span class="sobiforms-apps-logs__status-resolved"><?php esc_html_e( 'Resolved', 'sobi-forms' ); ?></span>
				<?php else : ?>
					<code class="sobiforms-smtp-log-code" title="<?php echo esc_attr( $error_title ); ?>"><?php echo esc_html( $error_code ); ?></code>
					<?php if ( '' !== $error_title ) : ?>
						<span class="screen-reader-text"><?php echo esc_html( $error_title ); ?></span>
					<?php endif; ?>
				<?php endif; ?>
			</td>
			<td>
				<span class="sobiforms-smtp-logs__type sobiforms-smtp-logs__type--<?php echo esc_attr( $mail_type ); ?>">
					<?php echo esc_html( Sobiforms_Mail_Log::mail_type_label( $mail_type ) ); ?>
				</span>
			</td>
			<td><?php echo esc_html( $form_title ); ?></td>
			<td class="sobiforms-smtp-logs__submission">
				<?php if ( $submission_id > 0 ) : ?>
					<a href="<?php echo esc_url( self::submission_detail_url( $submission_id ) ); ?>"><?php esc_html_e( 'View', 'sobi-forms' ); ?></a>
				<?php else : ?>
					<span aria-hidden="true">—</span>
					<span class="screen-reader-text"><?php esc_html_e( 'No stored submission', 'sobi-forms' ); ?></span>
				<?php endif; ?>
			</td>
			<td class="sobiforms-apps-logs__action">
				<?php if ( ! $is_resolved ) : ?>
					<button
						type="button"
						class="sobiforms-settings-inline-link sobiforms-smtp-log-retry"
						data-log-id="<?php echo esc_attr( (string) absint( $row['id'] ?? 0 ) ); ?>"
					><?php esc_html_e( 'Retry', 'sobi-forms' ); ?></button>
				<?php else : ?>
					<span aria-hidden="true">—</span>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	/**
	 * Inbox detail URL for a log row submission link.
	 *
	 * @param int $submission_id Submission ID.
	 * @return string
	 */
	private static function submission_detail_url( $submission_id ) {
		return add_query_arg(
			array(
				'page'                    => 'sobiforms-submissions',
				'sobiforms_submission_id' => absint( $submission_id ),
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * SMTP password status when set via wp-config.
	 *
	 * @param bool $password_const Whether SOBIFORMS_SMTP_PASSWORD is defined.
	 */
	private static function render_password_status( $password_const ) {
		if ( ! $password_const ) {
			return;
		}
		?>
		<div class="sobiforms-smtp-password-status sobiforms-smtp-password-status--constant" role="status">
			<span class="dashicons dashicons-lock" aria-hidden="true"></span>
			<?php esc_html_e( 'Password set in wp-config.php', 'sobi-forms' ); ?>
			<code>SOBIFORMS_SMTP_PASSWORD</code>
		</div>
		<?php
	}

	/**
	 * SMTP password field (or empty when set via wp-config).
	 *
	 * @param bool $password_const  Whether SOBIFORMS_SMTP_PASSWORD is defined.
	 * @param bool $has_stored_pass Whether a password is saved in the database.
	 */
	private static function render_password_field( $password_const, $has_stored_pass ) {
		if ( $password_const ) {
			return;
		}
		?>
		<input
			type="password"
			class="sobiforms-settings-input regular-text"
			id="sobiforms_smtp_password"
			name="sobiforms_smtp_password"
			value=""
			autocomplete="new-password"
			placeholder="<?php echo esc_attr( $has_stored_pass ? __( 'New password', 'sobi-forms' ) : __( 'SMTP password or app key', 'sobi-forms' ) ); ?>"
			data-sobiforms-smtp-connection-field
			data-sobiforms-smtp-snapshot
		/>
		<?php
	}

	/**
	 * Save SMTP settings from Apps → SMTP setup form.
	 */
	public static function handle_save_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( empty( $_POST['sobiforms_save_smtp'] ) ) {
			return;
		}

		check_admin_referer( 'sobiforms_smtp_form' );

		$input        = Sobiforms_Smtp::parse_post_input( $_POST );
		$new_password = Sobiforms_Smtp::plain_password_from_post( $_POST );
		$existing     = Sobiforms_Smtp::get_primary_account();

		// Setup form has no enable toggle — keep the current enabled state.
		$input['enabled'] = ! empty( $existing['enabled'] );

		Sobiforms_Smtp::save_account( $input, $new_password );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'       => Sobiforms_Apps_Admin::PAGE_SLUG,
					'app'        => 'smtp',
					'smtp-saved' => '1',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * AJAX: toggle Custom SMTP enabled state.
	 */
	public static function ajax_save_enable() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'sobi-forms' ) ), 403 );
		}

		check_ajax_referer( 'sobiforms_smtp_ajax', 'nonce' );

		$existing = Sobiforms_Smtp::get_primary_account();
		$enabled  = ! empty( $_POST['enabled'] );

		Sobiforms_Smtp::save_account(
			array(
				'enabled'    => $enabled,
				'host'       => $existing['host'] ?? '',
				'port'       => $existing['port'] ?? 587,
				'encryption' => $existing['encryption'] ?? 'tls',
				'username'   => $existing['username'] ?? '',
				'from_email' => $existing['from_email'] ?? '',
				'from_name'  => $existing['from_name'] ?? '',
			),
			''
		);

		$account = Sobiforms_Smtp::get_primary_account();

		wp_send_json_success(
			array(
				'enabled' => ! empty( $account['enabled'] ),
				'message' => ! empty( $account['enabled'] )
					? __( 'Custom SMTP enabled.', 'sobi-forms' )
					: __( 'Custom SMTP disabled.', 'sobi-forms' ),
			)
		);
	}

	/**
	 * AJAX: verify SMTP credentials (no email sent).
	 */
	public static function ajax_test_connection() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'sobi-forms' ) ), 403 );
		}

		check_ajax_referer( 'sobiforms_smtp_ajax', 'nonce' );

		$result = self::run_connection_test( $_POST );
		if ( ! empty( $result['ok'] ) ) {
			wp_send_json_success( array( 'message' => $result['message'] ) );
		}

		wp_send_json_error( array( 'message' => $result['message'] ) );
	}

	/**
	 * AJAX: send SMTP test email to the current admin user.
	 */
	public static function ajax_test_email() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'sobi-forms' ) ), 403 );
		}

		check_ajax_referer( 'sobiforms_smtp_ajax', 'nonce' );

		$result = self::run_test_email( $_POST );
		if ( ! empty( $result['ok'] ) ) {
			wp_send_json_success( array( 'message' => $result['message'] ) );
		}

		wp_send_json_error( array( 'message' => $result['message'] ) );
	}

	/**
	 * AJAX: resend a failed email from its stored snapshot.
	 */
	public static function ajax_retry_mail() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'sobi-forms' ) ), 403 );
		}

		check_ajax_referer( 'sobiforms_smtp_ajax', 'nonce' );

		$log_id = isset( $_POST['log_id'] ) ? absint( wp_unslash( $_POST['log_id'] ) ) : 0;
		$row    = Sobiforms_Mail_Log::get_for_retry( $log_id );

		if ( ! $row || Sobiforms_Mail_Log::STATUS_RESOLVED === ( $row['status'] ?? '' ) ) {
			wp_send_json_error( array( 'message' => __( 'Log entry not found.', 'sobi-forms' ) ) );
		}

		$sent = Sobiforms_Mail::send(
			(string) ( $row['recipient'] ?? '' ),
			(string) ( $row['subject'] ?? '' ),
			(string) ( $row['body'] ?? '' ),
			$row['headers_array'] ?? array()
		);

		if ( $sent ) {
			Sobiforms_Mail_Log::mark_resolved( $log_id );
			if ( 'notification' === ( $row['mail_type'] ?? '' ) && ! empty( $row['submission_id'] ) ) {
				Sobiforms_Submission_Store::update_mail_status( (int) $row['submission_id'], 'sent' );
			}
			wp_send_json_success( array( 'message' => __( 'Email sent.', 'sobi-forms' ) ) );
		}

		$error = Sobiforms_Mail::get_last_error();
		Sobiforms_Mail_Log::update_on_retry_failure( $log_id, $error );

		wp_send_json_error(
			array(
				'message' => '' !== $error ? $error : __( 'Retry failed.', 'sobi-forms' ),
			)
		);
	}

	/**
	 * @param array<string, mixed> $source Request fields (typically $_POST).
	 * @return array{ok:bool,message:string}
	 */
	private static function run_connection_test( $source ) {
		$account = Sobiforms_Smtp::account_from_request( $source );
		if ( ! Sobiforms_Smtp::is_connection_testable( $account ) ) {
			return array(
				'ok'      => false,
				'message' => __( 'SMTP host and password are required to test the connection.', 'sobi-forms' ),
			);
		}

		if ( Sobiforms_Mail::verify_connection( $account ) ) {
			return array(
				'ok'      => true,
				'message' => __( 'SMTP connection successful. Credentials accepted.', 'sobi-forms' ),
			);
		}

		$error = Sobiforms_Mail::get_last_error();
		return array(
			'ok'      => false,
			'message' => '' !== $error ? $error : __( 'SMTP connection failed.', 'sobi-forms' ),
		);
	}

	/**
	 * @param array<string, mixed> $source Request fields (typically $_POST).
	 * @return array{ok:bool,message:string}
	 */
	private static function run_test_email( $source ) {
		$user = wp_get_current_user();
		$to   = sanitize_email( $user->user_email );
		if ( ! is_email( $to ) ) {
			return array(
				'ok'      => false,
				'message' => __( 'Your user account has no valid email address.', 'sobi-forms' ),
			);
		}

		$account = Sobiforms_Smtp::account_from_request( $source );
		if ( ! Sobiforms_Smtp::is_connection_testable( $account ) ) {
			return array(
				'ok'      => false,
				'message' => __( 'Enter SMTP host and password before sending a test email.', 'sobi-forms' ),
			);
		}

		$from_email = sanitize_email( $account['from_email'] ?? '' );
		if ( ! is_email( $from_email ) ) {
			return array(
				'ok'      => false,
				'message' => __( 'A valid From email is required to send a test email.', 'sobi-forms' ),
			);
		}

		if ( ! Sobiforms_Smtp::is_account_configured( $account ) ) {
			return array(
				'ok'      => false,
				'message' => __( 'Complete SMTP setup before sending a test email.', 'sobi-forms' ),
			);
		}

		$display_name = Sobiforms_Branding::get_display_name();
		$subject      = sprintf(
			/* translators: %s: plugin display name */
			__( '[%s] SMTP test', 'sobi-forms' ),
			$display_name
		);
		$body         = '<p>' . esc_html(
			sprintf(
				/* translators: %s: plugin display name */
				__( 'This is a test email from %s. Your SMTP settings are working.', 'sobi-forms' ),
				$display_name
			)
		) . '</p>';
		$sent    = Sobiforms_Mail::send_with_account( $account, $to, $subject, $body );

		if ( $sent ) {
			return array(
				'ok'      => true,
				/* translators: %s: recipient email address */
				'message' => sprintf( __( 'Test email sent to %s.', 'sobi-forms' ), $to ),
			);
		}

		$error = Sobiforms_Mail::get_last_error();
		return array(
			'ok'      => false,
			'message' => '' !== $error ? $error : __( 'Test email failed.', 'sobi-forms' ),
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function get_script_config() {
		$user      = wp_get_current_user();
		$recipient = sanitize_email( $user->user_email );

		return array(
			'ajaxUrl'           => admin_url( 'admin-ajax.php' ),
			'nonce'             => wp_create_nonce( 'sobiforms_smtp_ajax' ),
			'hasStoredPassword' => Sobiforms_Smtp::has_stored_password(),
			'passwordConst'     => defined( 'SOBIFORMS_SMTP_PASSWORD' ) && is_string( SOBIFORMS_SMTP_PASSWORD ) && '' !== SOBIFORMS_SMTP_PASSWORD,
			'isConfigured'      => Sobiforms_Smtp::is_configured(),
			'testEmailTooltip'  => is_email( $recipient )
				? sprintf(
					/* translators: %s: WordPress admin user email address */
					__( 'An email will be sent to %s.', 'sobi-forms' ),
					$recipient
				)
				: '',
			'i18n'              => array(
				'saved'            => __( 'Custom SMTP settings saved.', 'sobi-forms' ),
				'saveFailed'       => __( 'Save failed', 'sobi-forms' ),
				'missingHost'      => __( 'Enter an SMTP host first.', 'sobi-forms' ),
				'missingPassword'  => __( 'Enter an SMTP password first.', 'sobi-forms' ),
				'missingFromEmail' => __( 'Enter a valid From email first.', 'sobi-forms' ),
				'connection'       => array(
					'idle'    => __( 'Test & save', 'sobi-forms' ),
					'loading' => __( 'Testing connection…', 'sobi-forms' ),
					'success' => __( 'Connection OK', 'sobi-forms' ),
					'failed'  => __( 'Connection failed', 'sobi-forms' ),
					'network' => __( 'Request failed — try again', 'sobi-forms' ),
				),
				'email'            => array(
					'idle'    => __( 'Send test & save', 'sobi-forms' ),
					'loading' => __( 'Sending test email…', 'sobi-forms' ),
					'success' => __( 'Email sent', 'sobi-forms' ),
					'failed'  => __( 'Email failed', 'sobi-forms' ),
					'network' => __( 'Request failed — try again', 'sobi-forms' ),
				),
				'retry'            => array(
					'idle'    => __( 'Retry', 'sobi-forms' ),
					'loading' => __( 'Retrying…', 'sobi-forms' ),
					'success' => __( 'Sent', 'sobi-forms' ),
					'failed'  => __( 'Retry failed', 'sobi-forms' ),
					'network' => __( 'Request failed — try again', 'sobi-forms' ),
				),
				'resolved'   => __( 'Resolved', 'sobi-forms' ),
			),
		);
	}

	/**
	 * Enqueue SMTP admin script on the settings screen.
	 *
	 * @param string $hook Admin page hook.
	 */
	public static function maybe_enqueue_admin_script() {
		if ( self::is_settings_screen() ) {
			self::enqueue_admin_script();
		}
	}

	/**
	 * Enqueue SMTP test script + localized config.
	 */
	public static function enqueue_admin_script() {
		if ( ! wp_script_is( 'sobiforms-admin-smtp', 'registered' ) ) {
			wp_register_script(
				'sobiforms-admin-smtp',
				SOBIFORMS_URL . 'assets/js/admin-smtp.js',
				array(),
				SOBIFORMS_VERSION,
				true
			);
		}

		wp_enqueue_script( 'sobiforms-admin-smtp' );
		wp_localize_script( 'sobiforms-admin-smtp', 'sobiformsSmtp', self::get_script_config() );
	}

	/**
	 * Footer fallback when admin_enqueue_scripts missed the Apps SMTP screen.
	 */
	public static function ensure_admin_script() {
		if ( ! self::is_settings_screen() ) {
			return;
		}

		if ( ! wp_script_is( 'sobiforms-admin-smtp', 'registered' ) ) {
			wp_register_script(
				'sobiforms-admin-smtp',
				SOBIFORMS_URL . 'assets/js/admin-smtp.js',
				array(),
				SOBIFORMS_VERSION,
				true
			);
		}

		if ( ! wp_script_is( 'sobiforms-admin-smtp', 'enqueued' ) ) {
			wp_enqueue_script( 'sobiforms-admin-smtp' );
		}

		wp_localize_script( 'sobiforms-admin-smtp', 'sobiformsSmtp', self::get_script_config() );
	}
}
