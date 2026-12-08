<?php
/**
 * Webhooks settings — Overview and Logs under Settings.
 *
 * @package SobiForms
 */

defined( 'ABSPATH' ) || exit;

/**
 * Webhooks forms overview and delivery failure logs.
 */
class Sobiforms_Apps_Webhooks {

	/**
	 * Register admin hooks for Webhooks app.
	 */
	public static function init() {
		if ( ! is_admin() ) {
			return;
		}

		add_action( 'wp_ajax_sobiforms_webhook_retry_dispatch', array( __CLASS__, 'ajax_retry_dispatch' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'maybe_enqueue_admin_script' ), 20 );
		add_action( 'admin_print_footer_scripts', array( __CLASS__, 'ensure_admin_script' ), 5 );
	}

	/**
	 * Whether the current screen is the Settings page.
	 *
	 * @return bool
	 */
	public static function is_settings_screen() {
		return Sobiforms_Apps_Admin::is_settings_screen();
	}

	/**
	 * Render Webhooks — Overview then Logs stacked.
	 */
	public static function render_settings() {
		self::render_overview_tab();
		self::render_logs_tab();
	}

	/**
	 * Overview — forms with a configured webhook (valid URL).
	 */
	private static function render_overview_tab() {
		$forms = self::get_configured_forms();

		?>
		<div class="sobiforms-apps-panel__content">
			<?php
			Sobiforms_Apps_Admin::render_settings_section_open(
				__( 'Overview', 'sobi-forms' ),
				max( 1, count( $forms ) )
			);

			if ( empty( $forms ) ) :
				?>
				<div class="sobiforms-settings-layout__row sobiforms-settings-layout__row--message">
					<p class="sobiforms-apps-logs__empty"><?php esc_html_e( 'No webhooks yet.', 'sobi-forms' ); ?></p>
				</div>
				<?php
			else :
				foreach ( $forms as $form ) :
					$edit_url     = admin_url( 'admin.php?page=sobiforms-forms&action=edit&sobiforms_form_id=' . (int) $form['id'] );
					$webhook_urls = self::get_form_webhook_urls( $form );
					Sobiforms_Apps_Admin::render_settings_field(
						(string) $form['title'],
						static function () use ( $edit_url, $webhook_urls ) {
							?>
							<div class="sobiforms-webhooks-form-row">
								<div class="sobiforms-webhooks-form-row__main">
									<?php foreach ( $webhook_urls as $webhook_url ) : ?>
										<code class="sobiforms-webhooks-form-row__url" title="<?php echo esc_attr( $webhook_url ); ?>"><?php echo esc_html( $webhook_url ); ?></code>
									<?php endforeach; ?>
								</div>
								<div class="sobiforms-webhooks-form-row__actions">
									<a href="<?php echo esc_url( $edit_url ); ?>"><?php esc_html_e( 'Edit', 'sobi-forms' ); ?></a>
								</div>
							</div>
							<?php
						}
					);
				endforeach;
			endif;

			Sobiforms_Apps_Admin::render_settings_section_close();
			?>
		</div>
		<?php
	}

	/**
	 * Logs — failed webhook deliveries.
	 */
	private static function render_logs_tab() {
		$exclude_brevo = class_exists( 'Sobiforms_Brevo' ) ? Sobiforms_Brevo::LOG_DESTINATION : '';
		$args          = array();
		if ( '' !== $exclude_brevo ) {
			$args['exclude_destination_url'] = $exclude_brevo;
		}
		if ( class_exists( 'Sobiforms_Mailchimp' ) ) {
			$args['exclude_destination_url_like'] = Sobiforms_Mailchimp::LOG_DESTINATION_LIKE;
		}
		$logs = Sobiforms_Webhook_Log::list_recent( 100, $args );
		?>
		<div class="sobiforms-apps-panel__content sobiforms-apps-logs sobiforms-apps-logs--webhooks">
			<?php Sobiforms_Apps_Admin::render_settings_section_open( __( 'Logs', 'sobi-forms' ), 0 ); ?>
			<?php if ( empty( $logs ) ) : ?>
				<?php Sobiforms_Apps_Admin::render_apps_logs_empty( __( 'No webhook delivery errors yet.', 'sobi-forms' ) ); ?>
			<?php else : ?>
				<?php
				Sobiforms_Apps_Admin::render_apps_logs_table_start(
					array(
						array( 'label' => __( 'When', 'sobi-forms' ) ),
						array( 'label' => __( 'Form', 'sobi-forms' ) ),
						array( 'label' => __( 'URL', 'sobi-forms' ) ),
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
	 * Single row in the Webhooks Logs table.
	 *
	 * @param array<string, mixed> $row Log row with optional form_title.
	 */
	private static function render_log_row( $row ) {
		$status          = (string) ( $row['status'] ?? Sobiforms_Webhook_Log::STATUS_FAILED );
		$is_resolved     = Sobiforms_Webhook_Log::STATUS_RESOLVED === $status;
		$can_retry       = Sobiforms_Webhook_Log::STATUS_FAILED === $status;
		$row_class       = 'sobiforms-apps-logs__row' . ( $is_resolved ? ' is-resolved' : '' );
		$error_code      = (string) ( $row['error_code'] ?? 'unknown' );
		$error_message   = (string) ( $row['error_message'] ?? '' );
		$form_title      = (string) ( $row['form_title'] ?? '' );
		if ( '' === $form_title ) {
			$form_title = '#' . absint( $row['form_id'] ?? 0 );
		}
		$destination_url = (string) ( $row['destination_url'] ?? '' );
		$url_excerpt     = wp_html_excerpt( $destination_url, 48, '…' );
		$form_row        = Sobiforms_Form_Repository::get_by_id( (int) ( $row['form_id'] ?? 0 ) );
		$url_title       = $form_row && class_exists( 'Sobiforms_Automations' )
			? Sobiforms_Automations::format_log_url_title( $form_row, $destination_url )
			: $destination_url;
		$response_label  = Sobiforms_Webhook_Log::response_label( $row );
		$submission_id   = absint( $row['submission_id'] ?? 0 );
		?>
		<tr class="<?php echo esc_attr( $row_class ); ?>">
			<?php Sobiforms_Apps_Admin::render_apps_log_when_cell( (string) ( $row['created_at'] ?? '' ) ); ?>
			<td><?php echo esc_html( $form_title ); ?></td>
			<td class="sobiforms-webhook-logs__url" title="<?php echo esc_attr( $url_title ); ?>">
				<?php echo esc_html( $url_excerpt ); ?>
			</td>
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
	 * AJAX: resend stored webhook payload from a log row.
	 */
	public static function ajax_retry_dispatch() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'sobi-forms' ) ), 403 );
		}

		check_ajax_referer( 'sobiforms_webhooks_ajax', 'nonce' );

		$log_id = isset( $_POST['log_id'] ) ? absint( wp_unslash( $_POST['log_id'] ) ) : 0;
		$row    = Sobiforms_Webhook_Log::get_for_retry( $log_id );

		if ( ! $row || Sobiforms_Webhook_Log::STATUS_RESOLVED === ( $row['status'] ?? '' ) ) {
			wp_send_json_error( array( 'message' => __( 'Log entry not found.', 'sobi-forms' ) ) );
		}

		if ( Sobiforms_Webhook_Log::STATUS_FAILED !== ( $row['status'] ?? '' ) ) {
			wp_send_json_error( array( 'message' => __( 'This log entry cannot be retried.', 'sobi-forms' ) ) );
		}

		$request_meta  = is_array( $row['request_meta'] ?? null ) ? $row['request_meta'] : array();
		$connector     = sanitize_key( (string) ( $request_meta['connector'] ?? '' ) );

		if ( 'brevo' === $connector ) {
			$snapshot = is_array( $row['payload_array'] ?? null ) ? $row['payload_array'] : array();
			if ( empty( $snapshot ) && isset( $row['payload_array']['connector'] ) ) {
				$snapshot = $row['payload_array'];
			}
			$result = Sobiforms_Brevo::send_from_snapshot( $snapshot );
		} elseif ( 'mailchimp' === $connector ) {
			$snapshot = is_array( $row['payload_array'] ?? null ) ? $row['payload_array'] : array();
			if ( empty( $snapshot ) && isset( $row['payload_array']['connector'] ) ) {
				$snapshot = $row['payload_array'];
			}
			$result = Sobiforms_Mailchimp::send_from_snapshot( $snapshot );
		} else {
			$url     = (string) ( $row['destination_url'] ?? '' );
			$payload = $row['payload_array'] ?? array();
			if ( '' === $url || empty( $payload ) ) {
				wp_send_json_error( array( 'message' => __( 'Log entry is missing delivery data.', 'sobi-forms' ) ) );
			}

			$headers       = is_array( $request_meta['headers'] ?? null ) ? $request_meta['headers'] : array();
			$automation_id = sanitize_key( (string) ( $request_meta['automation_id'] ?? '' ) );
			$signing       = null;

			if ( '' !== $automation_id && class_exists( 'Sobiforms_Automations' ) ) {
				$form = Sobiforms_Form_Repository::get_by_id( (int) ( $row['form_id'] ?? 0 ) );
				if ( is_array( $form ) ) {
					foreach ( Sobiforms_Automations::resolve_automations_for_form( $form ) as $automation ) {
						if ( sanitize_key( (string) ( $automation['id'] ?? '' ) ) === $automation_id ) {
							$signing = Sobiforms_Automations::signing_config_for_automation( $automation );
							break;
						}
					}
				}
			}

			if ( ! empty( $headers ) || null !== $signing ) {
				$result = Sobiforms_Webhooks::send_automation_payload( $url, $payload, $headers, null, $signing );
			} else {
				$result = Sobiforms_Webhooks::dispatch_payload( $url, $payload );
			}
		}

		if ( ! isset( $result ) ) {
			wp_send_json_error( array( 'message' => __( 'Log entry is missing delivery data.', 'sobi-forms' ) ) );
		}

		if ( $result['ok'] ) {
			Sobiforms_Webhook_Log::mark_resolved( $log_id );
			wp_send_json_success( array( 'message' => __( 'Webhook sent.', 'sobi-forms' ) ) );
		}

		Sobiforms_Webhook_Log::update_on_retry_failure(
			$log_id,
			$result['error_message'],
			$result['http_status']
		);

		wp_send_json_error(
			array(
				'message' => '' !== $result['error_message'] ? $result['error_message'] : __( 'Retry failed.', 'sobi-forms' ),
			)
		);
	}

	/**
	 * Forms with at least one active webhook URL.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function get_configured_forms() {
		$forms = array();

		foreach ( Sobiforms_Form_Repository::get_all() as $form ) {
			if ( ! empty( self::get_form_webhook_urls( $form ) ) ) {
				$forms[] = $form;
			}
		}

		return $forms;
	}

	/**
	 * Active webhook destination URLs for a form (automations + legacy column).
	 *
	 * @param array<string, mixed> $form Form row.
	 * @return string[]
	 */
	private static function get_form_webhook_urls( $form ) {
		$urls = array();

		if ( class_exists( 'Sobiforms_Automations' ) ) {
			foreach ( Sobiforms_Automations::resolve_runnable_automations( $form ) as $automation ) {
				if ( Sobiforms_Automations::TYPE_WEBHOOK !== ( $automation['type'] ?? '' ) ) {
					continue;
				}

				$url = Sobiforms_Form_Repository::sanitize_webhook_url( (string) ( $automation['url'] ?? '' ), false );
				if ( false !== $url && '' !== $url ) {
					$urls[] = $url;
				}
			}
		}

		if ( Sobiforms_Webhooks::is_form_webhook_active( $form ) ) {
			$legacy_url = Sobiforms_Webhooks::get_form_destination_url( $form );
			if ( '' !== $legacy_url ) {
				$urls[] = $legacy_url;
			}
		}

		return array_values( array_unique( $urls ) );
	}

	/**
	 * Localized script config for admin-webhooks.js.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_script_config() {
		return array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'sobiforms_webhooks_ajax' ),
			'i18n'    => array(
				'retry'    => array(
					'idle'    => __( 'Retry', 'sobi-forms' ),
					'loading' => __( 'Retrying…', 'sobi-forms' ),
					'success' => __( 'Sent', 'sobi-forms' ),
					'failed'  => __( 'Retry failed', 'sobi-forms' ),
					'network' => __( 'Request failed — try again', 'sobi-forms' ),
				),
				'resolved' => __( 'Resolved', 'sobi-forms' ),
			),
		);
	}

	/**
	 * Enqueue Webhooks admin script on the settings screen.
	 *
	 * @param string $hook Admin page hook.
	 */
	public static function maybe_enqueue_admin_script( $hook = '' ) {
		unset( $hook );
		if ( self::is_settings_screen() ) {
			self::enqueue_admin_script();
		}
	}

	/**
	 * Enqueue Webhooks script + localized config.
	 */
	public static function enqueue_admin_script() {
		wp_enqueue_script( 'sobiforms-admin-webhooks' );
		wp_localize_script( 'sobiforms-admin-webhooks', 'sobiformsWebhooks', self::get_script_config() );
	}

	/**
	 * Footer fallback when admin_enqueue_scripts missed the Apps Webhooks screen.
	 */
	public static function ensure_admin_script() {
		if ( ! self::is_settings_screen() ) {
			return;
		}

		if ( ! wp_script_is( 'sobiforms-admin-webhooks', 'registered' ) ) {
			wp_register_script(
				'sobiforms-admin-webhooks',
				SOBIFORMS_URL . 'assets/js/admin-webhooks.js',
				array(),
				SOBIFORMS_VERSION,
				true
			);
		}

		if ( ! wp_script_is( 'sobiforms-admin-webhooks', 'enqueued' ) ) {
			wp_enqueue_script( 'sobiforms-admin-webhooks' );
		}

		wp_localize_script( 'sobiforms-admin-webhooks', 'sobiformsWebhooks', self::get_script_config() );
	}
}
