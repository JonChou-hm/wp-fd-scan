<?php
/**
 * Settings → Exports — manual CSV export form and job list.
 *
 * @package SobiForms
 */

defined( 'ABSPATH' ) || exit;

/**
 * Exports drawer UI and AJAX handlers.
 */
class Sobiforms_Apps_Exports {

	/**
	 * Register admin hooks.
	 */
	public static function init() {
		if ( ! is_admin() ) {
			return;
		}

		add_action( 'wp_ajax_sobiforms_export_count', array( __CLASS__, 'ajax_count' ) );
		add_action( 'wp_ajax_sobiforms_export_start', array( __CLASS__, 'ajax_start' ) );
		add_action( 'wp_ajax_sobiforms_export_columns', array( __CLASS__, 'ajax_columns' ) );
		add_action( 'wp_ajax_sobiforms_export_list_jobs', array( __CLASS__, 'ajax_list_jobs' ) );
		add_action( 'wp_ajax_sobiforms_export_delete', array( __CLASS__, 'ajax_delete' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'maybe_enqueue_admin_script' ), 20 );
		add_action( 'admin_print_footer_scripts', array( __CLASS__, 'ensure_admin_script' ), 5 );
	}

	/**
	 * New export CTA (opens inline editor).
	 */
	public static function render_new_export_button() {
		?>
		<button
			type="button"
			class="sobiforms-settings-inline-link"
			data-sobiforms-exports-open
		><?php esc_html_e( 'New export', 'sobi-forms' ); ?></button>
		<?php
	}

	/**
	 * Render Exports — jobs list with inline New export editor.
	 */
	public static function render_settings() {
		self::render_jobs_tab();
	}

	/**
	 * Export jobs — job list and inline new-export editor.
	 */
	private static function render_jobs_tab() {
		$jobs  = Sobiforms_Export_Jobs::list_recent();
		$forms = self::get_exportable_forms();
		$hint  = sprintf(
			/* translators: %d: number of days export files are kept */
			__( 'Export files are available for %d days.', 'sobi-forms' ),
			Sobiforms_Export_Jobs::RETENTION_DAYS
		);
		?>
		<div class="sobiforms-apps-panel__content sobiforms-apps-logs sobiforms-apps-logs--exports" data-sobiforms-export-jobs-root>
			<div class="sobiforms-app-settings-form" data-sobiforms-exports>
				<?php
				Sobiforms_Apps_Admin::render_settings_section_open(
					__( 'Exports', 'sobi-forms' ),
					0,
					'',
					array( __CLASS__, 'render_new_export_button' )
				);
				?>
				<div data-sobiforms-export-list>
					<div class="sobiforms-apps-logs__table-wrap">
						<div data-sobiforms-export-jobs>
							<?php self::render_jobs_table( $jobs ); ?>
						</div>
					</div>
					<?php if ( ! empty( $jobs ) ) : ?>
						<p class="sobiforms-apps-logs__footnote" data-sobiforms-export-footnote><?php echo esc_html( $hint ); ?></p>
					<?php else : ?>
						<p class="sobiforms-apps-logs__footnote" data-sobiforms-export-footnote hidden><?php echo esc_html( $hint ); ?></p>
					<?php endif; ?>
				</div>

				<form
					id="sobiforms-export-form"
					class="sobiforms-inbox-template-editor sobiforms-export-form"
					data-sobiforms-export-editor
					novalidate
					hidden
				>
					<div class="sobiforms-settings-layout">
						<div class="sobiforms-settings-layout__header">
							<div class="sobiforms-settings-layout__title-row">
								<h3 class="sobiforms-settings-layout__title sobiforms-inbox-template-editor__heading">
									<?php esc_html_e( 'New export', 'sobi-forms' ); ?>
								</h3>
								<div class="sobiforms-settings-layout__header-extra">
									<button
										type="button"
										class="sobiforms-settings-inline-link"
										data-sobiforms-exports-close
									>
										<?php esc_html_e( 'Cancel', 'sobi-forms' ); ?>
									</button>
								</div>
							</div>
						</div>

						<div class="sobiforms-settings-layout__fields">
							<?php
							Sobiforms_Apps_Admin::render_settings_field(
								__( 'Form', 'sobi-forms' ),
								static function () use ( $forms ) {
									Sobiforms_Apps_Admin::render_settings_select_open();
									?>
									<select class="sobiforms-settings-input" id="sobiforms_export_form_id" name="sobiforms_form_id" required>
										<option value=""><?php esc_html_e( 'Select a form', 'sobi-forms' ); ?></option>
										<?php foreach ( $forms as $form ) : ?>
											<option value="<?php echo esc_attr( (string) $form['id'] ); ?>">
												<?php echo esc_html( $form['title'] ); ?>
											</option>
										<?php endforeach; ?>
									</select>
									<?php
									Sobiforms_Apps_Admin::render_settings_select_close();
								},
								array( 'for' => 'sobiforms_export_form_id' )
							);
							?>
							<div class="sobiforms-export-dependent" data-sobiforms-export-dependent hidden>
							<?php
							Sobiforms_Apps_Admin::render_settings_field(
								__( 'Format', 'sobi-forms' ),
								static function () {
									?>
									<input type="hidden" id="sobiforms_export_format" name="sobiforms_export_format" value="csv" />
									<div
										class="sobiforms-export-segmented"
										role="radiogroup"
										aria-label="<?php esc_attr_e( 'Format', 'sobi-forms' ); ?>"
										data-sobiforms-export-segmented="format"
									>
										<button type="button" role="radio" class="sobiforms-export-segmented__tab is-active" aria-checked="true" data-value="csv">
											<?php esc_html_e( 'CSV', 'sobi-forms' ); ?>
										</button>
										<button type="button" role="radio" class="sobiforms-export-segmented__tab" aria-checked="false" data-value="json">
											<?php esc_html_e( 'JSON', 'sobi-forms' ); ?>
										</button>
									</div>
									<?php
								}
							);

							Sobiforms_Apps_Admin::render_settings_field(
								__( 'View', 'sobi-forms' ),
								static function () {
									?>
									<input type="hidden" id="sobiforms_export_view" name="sobiforms_export_view" value="all" />
									<div
										class="sobiforms-export-segmented"
										role="radiogroup"
										aria-label="<?php esc_attr_e( 'View', 'sobi-forms' ); ?>"
										data-sobiforms-export-segmented="view"
									>
										<button type="button" role="radio" class="sobiforms-export-segmented__tab is-active" aria-checked="true" data-value="all">
											<?php esc_html_e( 'All', 'sobi-forms' ); ?>
										</button>
										<button type="button" role="radio" class="sobiforms-export-segmented__tab" aria-checked="false" data-value="read">
											<?php esc_html_e( 'Read', 'sobi-forms' ); ?>
										</button>
										<button type="button" role="radio" class="sobiforms-export-segmented__tab" aria-checked="false" data-value="unread">
											<?php esc_html_e( 'Unread', 'sobi-forms' ); ?>
										</button>
										<button type="button" role="radio" class="sobiforms-export-segmented__tab" aria-checked="false" data-value="starred">
											<?php esc_html_e( 'Starred', 'sobi-forms' ); ?>
										</button>
									</div>
									<?php
								}
							);

							Sobiforms_Apps_Admin::render_settings_field(
								__( 'Select columns', 'sobi-forms' ),
								static function () {
									?>
									<div class="sobiforms-export-select-columns">
										<label class="sobiforms-admin-toggle" for="sobiforms_export_custom_columns">
											<input
												type="checkbox"
												id="sobiforms_export_custom_columns"
												name="sobiforms_export_custom_columns"
												value="1"
												data-sobiforms-export-custom-columns
											/>
											<span class="sobiforms-admin-toggle__track" aria-hidden="true">
												<span class="sobiforms-admin-toggle__thumb"></span>
											</span>
											<span class="screen-reader-text"><?php esc_html_e( 'Select columns', 'sobi-forms' ); ?></span>
										</label>
										<div
											class="sobiforms-export-columns"
											data-sobiforms-export-columns
											data-sobiforms-export-columns-panel
											role="group"
											aria-label="<?php esc_attr_e( 'Columns to export', 'sobi-forms' ); ?>"
											hidden
										>
											<p class="sobiforms-export-columns__placeholder" data-sobiforms-export-columns-placeholder>
												<?php echo esc_html( '—' ); ?>
											</p>
											<div class="sobiforms-export-columns__list" data-sobiforms-export-columns-list hidden></div>
										</div>
									</div>
									<?php
								},
								array(
									'for'  => 'sobiforms_export_custom_columns',
									'hint' => __( 'Export all fields by default, or turn on to select specific columns.', 'sobi-forms' ),
								)
							);

							Sobiforms_Apps_Admin::render_settings_field(
								__( 'Email me when ready', 'sobi-forms' ),
								static function () {
									?>
									<label class="sobiforms-admin-toggle" for="sobiforms_export_notify">
										<input type="checkbox" id="sobiforms_export_notify" name="sobiforms_export_notify" value="1" checked />
										<span class="sobiforms-admin-toggle__track" aria-hidden="true">
											<span class="sobiforms-admin-toggle__thumb"></span>
										</span>
										<span class="screen-reader-text"><?php esc_html_e( 'Email me when ready', 'sobi-forms' ); ?></span>
									</label>
									<?php
								},
								array(
									'for'  => 'sobiforms_export_notify',
									'hint' => is_email( wp_get_current_user()->user_email )
										? sprintf(
											/* translators: %s: current admin user email */
											__( 'Notification will be sent to %s.', 'sobi-forms' ),
											wp_get_current_user()->user_email
										)
										: '',
								)
							);
							?>
							</div>
						</div>
					</div>

						<div class="sobiforms-export-dependent sobiforms-export-form__footer" data-sobiforms-export-dependent hidden>
						<p class="sobiforms-export-form__count" data-sobiforms-export-count role="status" aria-live="polite"></p>
						<?php
						Sobiforms_Apps_Admin::render_settings_actions(
							static function () {
								submit_button(
									__( 'Start export', 'sobi-forms' ),
									'primary',
									'sobiforms_export_submit',
									false,
									array(
										'id'       => 'sobiforms-export-submit',
										'class'    => 'sobiforms-button',
										'disabled' => 'disabled',
									)
								);
							}
						);
						?>
						</div>
					</form>
				<?php Sobiforms_Apps_Admin::render_settings_section_close(); ?>
			</div>
		</div>
		<?php
	}

	/**
	 * @param array<int, array<string, mixed>> $jobs Hydrated jobs.
	 */
	private static function render_jobs_table( $jobs ) {
		if ( empty( $jobs ) ) {
			Sobiforms_Apps_Admin::render_apps_logs_empty( __( 'No exports yet.', 'sobi-forms' ), false );
			return;
		}

		Sobiforms_Apps_Admin::render_apps_logs_table_start(
			array(
				array( 'label' => __( 'When', 'sobi-forms' ) ),
				array( 'label' => __( 'Form', 'sobi-forms' ) ),
				array( 'label' => __( 'Status', 'sobi-forms' ) ),
				array( 'label' => __( 'Rows', 'sobi-forms' ) ),
				array(
					'label'         => __( 'Action', 'sobi-forms' ),
					'screen_reader' => true,
				),
			),
			false
		);

		foreach ( $jobs as $job ) {
			self::render_job_row( $job );
		}

		Sobiforms_Apps_Admin::render_apps_logs_table_end( false );
	}

	/**
	 * @param array<string, mixed> $job Hydrated job.
	 */
	private static function render_job_row( $job ) {
		$data        = Sobiforms_Export_Jobs::serialize_for_admin( $job );
		$status      = (string) $data['status'];
		$status_slug = esc_attr( $status );
		$is_active   = in_array( $status, array( Sobiforms_Export_Jobs::STATUS_PENDING, Sobiforms_Export_Jobs::STATUS_PROCESSING ), true );
		$row_class   = 'sobiforms-apps-logs__row' . ( $is_active ? ' is-active' : '' );
		?>
		<tr
			class="<?php echo esc_attr( $row_class ); ?>"
			data-sobiforms-export-job="<?php echo esc_attr( (string) $data['id'] ); ?>"
			data-status="<?php echo esc_attr( $status ); ?>"
		>
			<?php Sobiforms_Apps_Admin::render_apps_log_when_cell( (string) $data['createdAt'] ); ?>
			<td><?php echo esc_html( $data['formTitle'] ); ?></td>
			<td>
				<span class="sobiforms-apps-logs__status sobiforms-apps-logs__status--<?php echo esc_attr( $status_slug ); ?>">
					<?php echo esc_html( self::status_label( $status ) ); ?>
				</span>
			</td>
			<td><?php echo esc_html( (string) $data['rowCount'] ); ?></td>
			<td class="sobiforms-apps-logs__action">
				<?php if ( '' !== $data['downloadUrl'] ) : ?>
					<a
						class="sobiforms-settings-icon-btn"
						href="<?php echo esc_url( $data['downloadUrl'] ); ?>"
						aria-label="<?php esc_attr_e( 'Download', 'sobi-forms' ); ?>"
					>
						<?php Sobiforms_Admin_Icons::render( 'download', array( 'size' => 16 ) ); ?>
					</a>
				<?php endif; ?>
				<?php if ( $data['canDelete'] ) : ?>
					<button
						type="button"
						class="sobiforms-settings-icon-btn sobiforms-settings-icon-btn--danger sobiforms-export-delete"
						data-job-id="<?php echo esc_attr( (string) $data['id'] ); ?>"
						aria-label="<?php esc_attr_e( 'Delete', 'sobi-forms' ); ?>"
					>
						<?php Sobiforms_Admin_Icons::render( 'trash', array( 'size' => 16 ) ); ?>
					</button>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	/**
	 * @param string $status Job status slug.
	 * @return string
	 */
	private static function status_label( $status ) {
		switch ( $status ) {
			case Sobiforms_Export_Jobs::STATUS_PENDING:
				return __( 'Pending', 'sobi-forms' );
			case Sobiforms_Export_Jobs::STATUS_PROCESSING:
				return __( 'Processing', 'sobi-forms' );
			case Sobiforms_Export_Jobs::STATUS_READY:
				return __( 'Ready', 'sobi-forms' );
			case Sobiforms_Export_Jobs::STATUS_FAILED:
				return __( 'Failed', 'sobi-forms' );
			case Sobiforms_Export_Jobs::STATUS_EXPIRED:
				return __( 'Expired', 'sobi-forms' );
			default:
				return $status;
		}
	}

	/**
	 * Forms that save submissions to the database.
	 *
	 * @return array<int, array{id: int, title: string}>
	 */
	private static function get_exportable_forms() {
		$forms    = Sobiforms_Form_Repository::get_all_light();
		$filtered = array();

		foreach ( $forms as $form ) {
			$full = Sobiforms_Form_Repository::get_by_id( (int) $form['id'] );
			if ( $full && Sobiforms_Form_Repository::form_saves_submissions( $full ) ) {
				$filtered[] = array(
					'id'    => (int) $form['id'],
					'title' => (string) $form['title'],
				);
			}
		}

		return $filtered;
	}

	/**
	 * Verify AJAX request capability and nonce.
	 *
	 * @return bool
	 */
	private static function verify_ajax() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'sobi-forms' ) ), 403 );
		}

		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'sobiforms_export_ajax' ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid security token.', 'sobi-forms' ) ), 403 );
		}

		return true;
	}

	/**
	 * Parse export filter args from POST.
	 *
	 * @return array{filter_args: array<string, mixed>, form_id: int}
	 */
	private static function parse_export_post() {
		// Nonce verified in verify_ajax() before callers read POST.
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$bucket = array();

		if ( isset( $_POST['sobiforms_form_id'] ) ) {
			$bucket['sobiforms_form_id'] = absint( wp_unslash( $_POST['sobiforms_form_id'] ) );
		}

		if ( isset( $_POST['s'] ) ) {
			$bucket['s'] = sanitize_text_field( wp_unslash( $_POST['s'] ) );
		}

		$view = isset( $_POST['sobiforms_export_view'] )
			? sanitize_key( wp_unslash( $_POST['sobiforms_export_view'] ) )
			: 'all';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		switch ( $view ) {
			case 'unread':
				$bucket['unread'] = '1';
				break;
			case 'read':
				$bucket['read'] = '1';
				break;
			case 'starred':
				$bucket['starred'] = '1';
				break;
		}

		$filter_args = Sobiforms_Admin::parse_inbox_filter_args( $bucket );
		$form_id     = isset( $filter_args['sobiforms_form_id'] ) ? absint( $filter_args['sobiforms_form_id'] ) : 0;

		return array(
			'filter_args' => $filter_args,
			'form_id'     => $form_id,
		);
	}

	/**
	 * AJAX — row count preview.
	 */
	public static function ajax_count() {
		self::verify_ajax();

		$parsed = self::parse_export_post();
		if ( $parsed['form_id'] < 1 ) {
			wp_send_json_success( array( 'count' => 0 ) );
		}

		$state = Sobiforms_Admin::get_inbox_filter_state( $parsed['filter_args'] );
		$count = Sobiforms_Submission_Store::count_filtered(
			$parsed['form_id'],
			$state['search'],
			$state['unread_only'],
			$state['starred_only'],
			$state['spam_only'],
			$state['read_only'],
			$state['not_starred_only'],
			$state['trashed_only'],
			$state['tag_id']
		);

		wp_send_json_success( array( 'count' => $count ) );
	}

	/**
	 * AJAX — column catalog for the selected form.
	 */
	public static function ajax_columns() {
		self::verify_ajax();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verify_ajax() above.
		$form_id = isset( $_POST['sobiforms_form_id'] ) ? absint( wp_unslash( $_POST['sobiforms_form_id'] ) ) : 0;
		if ( $form_id < 1 ) {
			wp_send_json_success( array( 'columns' => array() ) );
		}

		$form = Sobiforms_Form_Repository::get_by_id( $form_id );
		if ( ! $form || ! Sobiforms_Form_Repository::form_saves_submissions( $form ) ) {
			wp_send_json_error( array( 'message' => __( 'Form not found or does not store submissions.', 'sobi-forms' ) ), 400 );
		}

		$columns = array();
		foreach ( Sobiforms_Export_Csv::get_pickable_columns( $form ) as $col ) {
			$columns[] = array(
				'key'   => (string) ( $col['key'] ?? '' ),
				'label' => (string) ( $col['label'] ?? '' ),
				'kind'  => (string) ( $col['kind'] ?? 'field' ),
			);
		}

		wp_send_json_success( array( 'columns' => $columns ) );
	}

	/**
	 * AJAX — enqueue export job.
	 */
	public static function ajax_start() {
		self::verify_ajax();

		$parsed = self::parse_export_post();
		if ( $parsed['form_id'] < 1 ) {
			wp_send_json_error( array( 'message' => __( 'Select a form to export.', 'sobi-forms' ) ), 400 );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verify_ajax() above.
		$notify = ! empty( $_POST['sobiforms_export_notify'] );
		$format = isset( $_POST['sobiforms_export_format'] )
			? Sobiforms_Export_Jobs::sanitize_format(
				sanitize_text_field( wp_unslash( $_POST['sobiforms_export_format'] ) )
			)
			: Sobiforms_Export_Jobs::FORMAT_CSV;

		$column_keys = null;
		if ( isset( $_POST['columns'] ) ) {
			$raw = wp_unslash( $_POST['columns'] );
			if ( is_string( $raw ) ) {
				$decoded = json_decode( $raw, true );
				$raw     = is_array( $decoded ) ? $decoded : array();
			}
			if ( ! is_array( $raw ) ) {
				$raw = array();
			}
			// Present (including []) means custom selection — never coerce empty to “all”.
			$column_keys = array_map( 'strval', $raw );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$user   = wp_get_current_user();
		$job_id = Sobiforms_Export_Jobs::create(
			(int) $user->ID,
			$parsed['form_id'],
			$parsed['filter_args'],
			$notify,
			$format,
			$column_keys
		);

		if ( is_wp_error( $job_id ) ) {
			wp_send_json_error( array( 'message' => $job_id->get_error_message() ), 400 );
		}

		if ( ! $job_id ) {
			wp_send_json_error(
				array( 'message' => __( 'No submissions match these filters.', 'sobi-forms' ) ),
				400
			);
		}

		wp_send_json_success(
			array(
				'jobId'   => $job_id,
				'message' => __( 'Export started. You can download the file when it is ready.', 'sobi-forms' ),
			)
		);
	}

	/**
	 * AJAX — list jobs for polling.
	 */
	public static function ajax_list_jobs() {
		self::verify_ajax();

		$jobs = Sobiforms_Export_Jobs::list_recent();
		$data = array_map( array( 'Sobiforms_Export_Jobs', 'serialize_for_admin' ), $jobs );

		wp_send_json_success( array( 'jobs' => $data ) );
	}

	/**
	 * AJAX — delete a finished job.
	 */
	public static function ajax_delete() {
		self::verify_ajax();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verify_ajax() above.
		$job_id = isset( $_POST['job_id'] ) ? absint( wp_unslash( $_POST['job_id'] ) ) : 0;
		if ( ! $job_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid job.', 'sobi-forms' ) ), 400 );
		}

		if ( ! Sobiforms_Export_Jobs::delete( $job_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Could not delete this export.', 'sobi-forms' ) ), 400 );
		}

		wp_send_json_success( array( 'message' => __( 'Export deleted.', 'sobi-forms' ) ) );
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function get_script_config() {
		return array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'sobiforms_export_ajax' ),
			'icons'   => array(
				'download' => Sobiforms_Admin_Icons::get( 'download', array( 'size' => 16 ) ),
				'trash'    => Sobiforms_Admin_Icons::get( 'trash', array( 'size' => 16 ) ),
			),
			'i18n'    => array(
				'countLoading'     => __( 'Counting…', 'sobi-forms' ),
				'countNone'        => __( 'No submissions match these filters.', 'sobi-forms' ),
				'countOne'         => __( '1 submission will be exported.', 'sobi-forms' ),
				/* translators: %d: number of submissions that will be exported */
				'countMany'        => __( '%d submissions will be exported.', 'sobi-forms' ),
				'selectForm'         => __( 'Select a form to preview the row count.', 'sobi-forms' ),
				'started'            => __( 'Export started. You can download the file when it is ready.', 'sobi-forms' ),
				'startFailed'        => __( 'Could not start export.', 'sobi-forms' ),
				'networkError'       => __( 'Request failed — try again.', 'sobi-forms' ),
				'deleteConfirm'      => __( 'Delete this export file and job?', 'sobi-forms' ),
				'deleteFailed'       => __( 'Could not delete export.', 'sobi-forms' ),
				'deleted'            => __( 'Export deleted.', 'sobi-forms' ),
				'statusPending'      => __( 'Pending', 'sobi-forms' ),
				'statusProcessing'   => __( 'Processing', 'sobi-forms' ),
				'statusReady'        => __( 'Ready', 'sobi-forms' ),
				'statusFailed'       => __( 'Failed', 'sobi-forms' ),
				'statusExpired'      => __( 'Expired', 'sobi-forms' ),
				'download'           => __( 'Download', 'sobi-forms' ),
				'delete'             => __( 'Delete', 'sobi-forms' ),
				'noJobs'             => __( 'No exports yet.', 'sobi-forms' ),
				'rows'               => __( 'Rows', 'sobi-forms' ),
				'when'               => __( 'When', 'sobi-forms' ),
				'form'               => __( 'Form', 'sobi-forms' ),
				'status'             => __( 'Status', 'sobi-forms' ),
				'action'             => __( 'Action', 'sobi-forms' ),
				'columnsPlaceholder'  => '—',
				'columnsLoading'      => __( 'Loading columns…', 'sobi-forms' ),
				'columnsEmpty'        => __( 'Select at least one column to export.', 'sobi-forms' ),
				'columnsFailed'       => __( 'Could not load columns.', 'sobi-forms' ),
				'columnsGroupMeta'    => __( 'Details', 'sobi-forms' ),
				'columnsGroupFields'  => __( 'Form fields', 'sobi-forms' ),
				'columnsNoFormFields' => __( 'No form fields', 'sobi-forms' ),
				'customColumns'       => __( 'Select columns', 'sobi-forms' ),
			),
		);
	}

	/**
	 * @param string $hook Admin page hook.
	 */
	public static function maybe_enqueue_admin_script( $hook ) {
		if ( Sobiforms_Apps_Admin::is_settings_screen() ) {
			self::enqueue_admin_script();
		}
	}

	/**
	 * Enqueue exports admin script.
	 */
	public static function enqueue_admin_script() {
		wp_enqueue_script(
			'sobiforms-admin-exports',
			SOBIFORMS_URL . 'assets/js/admin-exports.js',
			array(),
			SOBIFORMS_VERSION,
			true
		);

		wp_localize_script( 'sobiforms-admin-exports', 'sobiformsExports', self::get_script_config() );
	}

	/**
	 * Ensure script loads when drawer opens without full page reload.
	 */
	public static function ensure_admin_script() {
		if ( ! Sobiforms_Apps_Admin::is_settings_screen() ) {
			return;
		}

		if ( wp_script_is( 'sobiforms-admin-exports', 'enqueued' ) ) {
			return;
		}

		self::enqueue_admin_script();
	}
}
