<?php
/**
 * Mailchimp integration settings drawer.
 *
 * @package SobiForms
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings → Automations → Mailchimp (Setup form + Logs).
 */
class Sobiforms_Apps_Mailchimp {

	/**
	 * Register admin hooks.
	 */
	public static function init() {
		if ( ! is_admin() ) {
			return;
		}

		add_action( 'admin_init', array( __CLASS__, 'handle_save_settings' ) );
		add_action( 'admin_init', array( __CLASS__, 'redirect_legacy_configure' ) );
		add_action( 'wp_ajax_sobiforms_mailchimp_test_connection', array( __CLASS__, 'ajax_test_connection' ) );
		add_action( 'wp_ajax_sobiforms_mailchimp_disconnect', array( __CLASS__, 'ajax_disconnect' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'maybe_enqueue_admin_script' ), 20 );
		add_action( 'admin_print_footer_scripts', array( __CLASS__, 'ensure_admin_script' ), 5 );
	}

	/**
	 * Legacy ?configure=mailchimp → Mailchimp detail page.
	 */
	public static function redirect_legacy_configure() {
		if ( ! Sobiforms_Apps_Admin::is_settings_screen() ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Admin screen routing only.
		$configure = isset( $_GET['configure'] ) ? sanitize_key( wp_unslash( $_GET['configure'] ) ) : '';
		$app       = isset( $_GET['app'] ) ? sanitize_key( wp_unslash( $_GET['app'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( 'mailchimp' !== $configure || '' !== $app ) {
			return;
		}

		wp_safe_redirect( Sobiforms_Apps_Admin::page_url( array( 'app' => 'mailchimp' ) ) );
		exit;
	}

	/**
	 * Disconnect CTA for the settings header (DB key only).
	 */
	public static function render_disconnect_button() {
		$key_const      = defined( 'SOBIFORMS_MAILCHIMP_API_KEY' ) && is_string( SOBIFORMS_MAILCHIMP_API_KEY ) && '' !== SOBIFORMS_MAILCHIMP_API_KEY;
		$can_disconnect = Sobiforms_Mailchimp::has_database_key() && ! $key_const;
		if ( ! $can_disconnect ) {
			return;
		}
		?>
		<button
			type="button"
			class="button button-secondary sobiforms-button"
			id="sobiforms-mailchimp-disconnect"
		><?php esc_html_e( 'Disconnect', 'sobi-forms' ); ?></button>
		<?php
	}

	/**
	 * Render Mailchimp — setup form, then logs when configured.
	 */
	public static function render_settings() {
		self::render_setup_form();
		if ( Sobiforms_Mailchimp::is_configured() ) {
			self::render_logs_tab();
		}
	}

	/**
	 * API key setup form on the Mailchimp settings page.
	 */
	private static function render_setup_form() {
		$has_key       = Sobiforms_Mailchimp::has_stored_key();
		$key_const     = defined( 'SOBIFORMS_MAILCHIMP_API_KEY' ) && is_string( SOBIFORMS_MAILCHIMP_API_KEY ) && '' !== SOBIFORMS_MAILCHIMP_API_KEY;
		$masked        = Sobiforms_Mailchimp::mask_stored_key();
		$is_configured = $has_key || $key_const;
		$form_action   = Sobiforms_Apps_Admin::page_url( array( 'app' => 'mailchimp' ) );
		$can_test = $is_configured;

		$api_key_hints = array();
		if ( $key_const ) {
			$api_key_hints[] = __( 'API key is set via SOBIFORMS_MAILCHIMP_API_KEY in wp-config.php.', 'sobi-forms' );
		} elseif ( $has_key ) {
			$api_key_hints[] = __( 'Leave blank to keep the current key.', 'sobi-forms' );
		}

		$summary_value = $key_const
			? __( 'Set in wp-config.php', 'sobi-forms' )
			: ( $has_key ? $masked : '—' );

		?>
		<div class="sobiforms-apps-panel__content">
			<form
				method="post"
				action="<?php echo esc_url( $form_action ); ?>"
				id="sobiforms-mailchimp-form"
				class="sobiforms-app-settings-form"
				data-mailchimp-configured="<?php echo $is_configured ? '1' : '0'; ?>"
			>
				<?php wp_nonce_field( 'sobiforms_mailchimp_settings' ); ?>

				<?php if ( $is_configured ) : ?>
					<div data-sobiforms-mailchimp-view="summary">
						<?php
						Sobiforms_Apps_Admin::render_settings_section_open(
							__( 'API Credentials', 'sobi-forms' ),
							1,
							'',
							static function () {
								?>
								<span id="sobiforms-mailchimp-update-wrap">
									<button
										type="button"
										class="sobiforms-settings-inline-link"
										id="sobiforms-mailchimp-update"
									><?php esc_html_e( 'Update', 'sobi-forms' ); ?></button>
								</span>
								<?php
							}
						);
						Sobiforms_Apps_Admin::render_settings_field(
							__( 'API key', 'sobi-forms' ),
							static function () use ( $summary_value, $key_const, $has_key ) {
								?>
								<p class="sobiforms-settings-value<?php echo ( ! $key_const && $has_key ) ? ' sobiforms-settings-value--mask' : ''; ?>"><?php echo esc_html( $summary_value ); ?></p>
								<?php
							}
						);
						Sobiforms_Apps_Admin::render_settings_section_close();
						?>
					</div>
				<?php endif; ?>

				<div data-sobiforms-mailchimp-view="edit"<?php echo $is_configured ? ' hidden' : ''; ?>>
					<?php
					Sobiforms_Apps_Admin::render_settings_section_open(
						__( 'API Credentials', 'sobi-forms' ),
						1,
						'',
						$is_configured
							? static function () {
								?>
								<span id="sobiforms-mailchimp-cancel-edit-wrap">
									<button
										type="button"
										class="sobiforms-settings-inline-link"
										id="sobiforms-mailchimp-cancel-edit"
									><?php esc_html_e( 'Cancel', 'sobi-forms' ); ?></button>
								</span>
								<?php
							}
							: null
					);

					Sobiforms_Apps_Admin::render_settings_field(
						__( 'API key', 'sobi-forms' ),
						static function () use ( $has_key, $masked, $key_const ) {
							if ( $key_const ) {
								return;
							}
							?>
							<input
								type="password"
								class="sobiforms-settings-input regular-text"
								id="sobiforms_mailchimp_api_key"
								name="sobiforms_mailchimp_api_key"
								value=""
								autocomplete="new-password"
								placeholder="<?php echo esc_attr( $has_key ? $masked : '' ); ?>"
								data-sobiforms-mailchimp-snapshot
							/>
							<?php
						},
						array(
							'for'  => 'sobiforms_mailchimp_api_key',
							'hint' => $api_key_hints,
						)
					);

					Sobiforms_Apps_Admin::render_settings_section_close();

					Sobiforms_Apps_Admin::render_settings_actions(
						static function () use ( $can_test ) {
							?>
							<span class="sobiforms-settings-action-tip" id="sobiforms-mailchimp-test-connection-wrap"<?php echo $can_test ? '' : ' data-tooltip="' . esc_attr__( 'Enter a Mailchimp API key first.', 'sobi-forms' ) . '"'; ?>>
								<button
									type="button"
									class="button button-primary sobiforms-button"
									id="sobiforms-mailchimp-test-connection"
									aria-disabled="<?php echo $can_test ? 'false' : 'true'; ?>"
								><?php esc_html_e( 'Test & save', 'sobi-forms' ); ?></button>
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
	 * Logs — failed deliveries and config skips (not consent unchecked).
	 */
	private static function render_logs_tab() {
		$logs = array_values(
			array_filter(
				Sobiforms_Webhook_Log::list_recent(
					100,
					array(
						'destination_url_like' => Sobiforms_Mailchimp::LOG_DESTINATION_LIKE,
					)
				),
				static function ( $row ) {
					return ! Sobiforms_Automations::is_consent_unchecked_skip_log( $row );
				}
			)
		);
		?>
		<div class="sobiforms-apps-panel__content sobiforms-apps-logs sobiforms-apps-logs--mailchimp">
			<?php Sobiforms_Apps_Admin::render_settings_section_open( __( 'Logs', 'sobi-forms' ), 0 ); ?>
			<?php if ( empty( $logs ) ) : ?>
				<?php Sobiforms_Apps_Admin::render_apps_logs_empty( __( 'No Mailchimp delivery issues yet.', 'sobi-forms' ) ); ?>
			<?php else : ?>
				<?php
				Sobiforms_Apps_Admin::render_apps_logs_table_start(
					array(
						array( 'label' => __( 'When', 'sobi-forms' ) ),
						array( 'label' => __( 'Form', 'sobi-forms' ) ),
						array( 'label' => __( 'Automation', 'sobi-forms' ) ),
						array( 'label' => __( 'Response', 'sobi-forms' ) ),
						array( 'label' => __( 'Error', 'sobi-forms' ) ),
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
	 * Single row in the Mailchimp Logs table.
	 *
	 * @param array<string, mixed> $row Log row with optional form_title.
	 */
	private static function render_log_row( $row ) {
		$status        = (string) ( $row['status'] ?? Sobiforms_Webhook_Log::STATUS_FAILED );
		$is_resolved   = Sobiforms_Webhook_Log::STATUS_RESOLVED === $status;
		$can_retry     = Sobiforms_Webhook_Log::STATUS_FAILED === $status;
		$row_class     = 'sobiforms-apps-logs__row' . ( $is_resolved ? ' is-resolved' : '' );
		$error_code    = (string) ( $row['error_code'] ?? 'unknown' );
		$error_message = (string) ( $row['error_message'] ?? '' );
		$form_title    = (string) ( $row['form_title'] ?? '' );
		if ( '' === $form_title ) {
			$form_title = '#' . absint( $row['form_id'] ?? 0 );
		}
		$destination_url = (string) ( $row['destination_url'] ?? '' );
		$form_row        = Sobiforms_Form_Repository::get_by_id( (int) ( $row['form_id'] ?? 0 ) );
		$automation_label = $form_row && class_exists( 'Sobiforms_Automations' )
			? Sobiforms_Automations::format_log_url_title( $form_row, $destination_url )
			: __( 'Mailchimp', 'sobi-forms' );
		$response_label  = Sobiforms_Webhook_Log::response_label( $row );
		$submission_id   = absint( $row['submission_id'] ?? 0 );
		?>
		<tr class="<?php echo esc_attr( $row_class ); ?>">
			<?php Sobiforms_Apps_Admin::render_apps_log_when_cell( (string) ( $row['created_at'] ?? '' ) ); ?>
			<td><?php echo esc_html( $form_title ); ?></td>
			<td><?php echo esc_html( $automation_label ); ?></td>
			<td>
				<code class="sobiforms-webhook-log-code"><?php echo esc_html( $response_label ); ?></code>
			</td>
			<td class="sobiforms-apps-logs__error">
				<?php if ( $is_resolved ) : ?>
					<span class="sobiforms-apps-logs__status-resolved"><?php esc_html_e( 'Resolved', 'sobi-forms' ); ?></span>
				<?php elseif ( Sobiforms_Webhook_Log::STATUS_SKIPPED === $status ) : ?>
					<span class="sobiforms-apps-logs__status-skipped" title="<?php echo esc_attr( $error_message ); ?>"><?php esc_html_e( 'Skipped', 'sobi-forms' ); ?></span>
					<?php if ( '' !== $error_message ) : ?>
						<span class="screen-reader-text"><?php echo esc_html( $error_message ); ?></span>
					<?php endif; ?>
				<?php elseif ( Sobiforms_Webhook_Log::STATUS_WARNING === $status ) : ?>
					<span class="sobiforms-apps-logs__status-warning" title="<?php echo esc_attr( $error_message ); ?>"><?php esc_html_e( 'Warning', 'sobi-forms' ); ?></span>
					<?php if ( '' !== $error_message ) : ?>
						<span class="screen-reader-text"><?php echo esc_html( $error_message ); ?></span>
					<?php endif; ?>
				<?php else : ?>
					<code class="sobiforms-webhook-log-code" title="<?php echo esc_attr( $error_message ); ?>"><?php echo esc_html( $error_code ); ?></code>
					<?php if ( '' !== $error_message ) : ?>
						<span class="screen-reader-text"><?php echo esc_html( $error_message ); ?></span>
					<?php endif; ?>
				<?php endif; ?>
			</td>
			<td class="sobiforms-webhook-logs__submission">
				<?php if ( $submission_id > 0 ) : ?>
					<a href="<?php echo esc_url( self::submission_detail_url( $submission_id ) ); ?>"><?php esc_html_e( 'View', 'sobi-forms' ); ?></a>
				<?php else : ?>
					<span aria-hidden="true">—</span>
				<?php endif; ?>
			</td>
			<td class="sobiforms-apps-logs__action">
				<?php if ( $can_retry ) : ?>
					<button
						type="button"
						class="sobiforms-settings-inline-link sobiforms-webhook-log-retry"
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
	 * Save posted settings.
	 */
	public static function handle_save_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( empty( $_POST['sobiforms_save_mailchimp'] ) ) {
			return;
		}

		check_admin_referer( 'sobiforms_mailchimp_settings' );

		$new_key = '';
		if ( isset( $_POST['sobiforms_mailchimp_api_key'] ) ) {
			$new_key = sanitize_text_field( wp_unslash( $_POST['sobiforms_mailchimp_api_key'] ) );
		}

		Sobiforms_Mailchimp::save_settings( $new_key );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'            => Sobiforms_Apps_Admin::PAGE_SLUG,
					'app'             => 'mailchimp',
					'mailchimp-saved' => '1',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * AJAX: test API key / connection.
	 */
	public static function ajax_test_connection() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'sobi-forms' ) ), 403 );
		}

		check_ajax_referer( 'sobiforms_mailchimp_ajax', 'nonce' );

		$key = Sobiforms_Mailchimp::api_key_from_request( $_POST );
		if ( ! Sobiforms_Mailchimp::is_connection_testable( $key ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Enter a Mailchimp API key to test the connection.', 'sobi-forms' ),
				)
			);
		}

		$result = Sobiforms_Mailchimp::test_connection( $key );

		if ( $result['ok'] ) {
			wp_send_json_success( array( 'message' => $result['message'] ) );
		}

		wp_send_json_error( array( 'message' => $result['message'] ) );
	}

	/**
	 * AJAX: remove stored Mailchimp API key.
	 */
	public static function ajax_disconnect() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'sobi-forms' ) ), 403 );
		}

		check_ajax_referer( 'sobiforms_mailchimp_ajax', 'nonce' );

		if ( defined( 'SOBIFORMS_MAILCHIMP_API_KEY' ) && is_string( SOBIFORMS_MAILCHIMP_API_KEY ) && '' !== SOBIFORMS_MAILCHIMP_API_KEY ) {
			wp_send_json_error(
				array(
					'message' => __( 'Remove SOBIFORMS_MAILCHIMP_API_KEY from wp-config.php to disconnect Mailchimp.', 'sobi-forms' ),
				)
			);
		}

		if ( ! Sobiforms_Mailchimp::has_database_key() ) {
			wp_send_json_error(
				array(
					'message' => __( 'Mailchimp is not connected.', 'sobi-forms' ),
				)
			);
		}

		Sobiforms_Mailchimp::clear_api_key();

		wp_send_json_success(
			array(
				'message' => __( 'Mailchimp disconnected.', 'sobi-forms' ),
			)
		);
	}

	/**
	 * Enqueue Mailchimp admin script on the settings screen.
	 *
	 * @param string $hook Admin page hook.
	 */
	public static function maybe_enqueue_admin_script( $hook ) {
		if ( Sobiforms_Apps_Admin::is_settings_screen() ) {
			self::enqueue_admin_script();
		}
	}

	/**
	 * Register, enqueue, and localize the Mailchimp settings script.
	 */
	public static function enqueue_admin_script() {
		if ( ! wp_script_is( 'sobiforms-admin-mailchimp', 'registered' ) ) {
			wp_register_script(
				'sobiforms-admin-mailchimp',
				SOBIFORMS_URL . 'assets/js/admin-mailchimp.js',
				array(),
				SOBIFORMS_VERSION,
				true
			);
		}

		wp_enqueue_script( 'sobiforms-admin-mailchimp' );
		wp_localize_script( 'sobiforms-admin-mailchimp', 'sobiformsMailchimp', self::get_script_config() );
	}

	/**
	 * Footer fallback when admin_enqueue_scripts missed the settings screen.
	 */
	public static function ensure_admin_script() {
		if ( ! Sobiforms_Apps_Admin::is_settings_screen() ) {
			return;
		}

		if ( ! wp_script_is( 'sobiforms-admin-mailchimp', 'registered' ) ) {
			wp_register_script(
				'sobiforms-admin-mailchimp',
				SOBIFORMS_URL . 'assets/js/admin-mailchimp.js',
				array(),
				SOBIFORMS_VERSION,
				true
			);
		}

		if ( ! wp_script_is( 'sobiforms-admin-mailchimp', 'enqueued' ) ) {
			wp_enqueue_script( 'sobiforms-admin-mailchimp' );
		}

		wp_localize_script( 'sobiforms-admin-mailchimp', 'sobiformsMailchimp', self::get_script_config() );
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function get_script_config() {
		return array(
			'ajaxUrl'         => admin_url( 'admin-ajax.php' ),
			'nonce'           => wp_create_nonce( 'sobiforms_mailchimp_ajax' ),
			'hasStoredKey'    => Sobiforms_Mailchimp::has_stored_key(),
			'keyConst'        => defined( 'SOBIFORMS_MAILCHIMP_API_KEY' ) && is_string( SOBIFORMS_MAILCHIMP_API_KEY ) && '' !== SOBIFORMS_MAILCHIMP_API_KEY,
			'settingsHomeUrl' => Sobiforms_Apps_Admin::page_url(),
			'i18n'            => array(
				'missingApiKey'     => __( 'Enter a Mailchimp API key first.', 'sobi-forms' ),
				'disconnectConfirm' => __( 'Disconnect Mailchimp and remove the stored API key? Automations will stop syncing until you connect again.', 'sobi-forms' ),
				'disconnectFailed'  => __( 'Could not disconnect Mailchimp.', 'sobi-forms' ),
				'connection'        => array(
					'idle'    => __( 'Test & save', 'sobi-forms' ),
					'loading' => __( 'Testing connection…', 'sobi-forms' ),
					'success' => __( 'Connected', 'sobi-forms' ),
					'failed'  => __( 'Connection failed', 'sobi-forms' ),
					'network' => __( 'Request failed — try again', 'sobi-forms' ),
				),
			),
		);
	}
}
