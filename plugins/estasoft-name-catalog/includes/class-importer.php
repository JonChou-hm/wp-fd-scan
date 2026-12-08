<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bulk importer for CSV, JSON, and XLSX files.
 *
 * Design: whatever format is uploaded, it is first normalized into a
 * plain CSV file on disk (this is the only format-specific code).
 * Every batch afterwards reads that single normalized CSV using a
 * stored byte offset (fseek), so memory use stays flat and constant
 * regardless of whether the source file has 500 rows or 500,000.
 *
 * Expected columns (case-insensitive, any order): name, meaning,
 * pronunciation, spellings, popularity_rank, gender, origin,
 * description.
 */
class WPNED_Importer {

	private static $instance = null;

	const CAPABILITY      = 'manage_options';
	const NONCE_ACTION    = 'wpned_import_nonce';
	const TRANSIENT_TTL   = 6 * HOUR_IN_SECONDS;
	const DEFAULT_BATCH   = 200;
	const MAX_UPLOAD_MB   = 100;
	const ALLOWED_EXT     = array( 'csv', 'json', 'xlsx' );

	/** Term ID cache for the lifetime of a single request/batch. */
	private static $term_cache = array();

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'admin_menu', array( $this, 'add_admin_page' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );

		add_action( 'wp_ajax_wpned_import_prepare', array( $this, 'ajax_prepare' ) );
		add_action( 'wp_ajax_wpned_import_confirm_mapping', array( $this, 'ajax_confirm_mapping' ) );
		add_action( 'wp_ajax_wpned_import_preview', array( $this, 'ajax_preview' ) );
		add_action( 'wp_ajax_wpned_import_batch', array( $this, 'ajax_batch' ) );
		add_action( 'wp_ajax_wpned_import_cancel', array( $this, 'ajax_cancel' ) );
		add_action( 'admin_post_wpned_import_error_log', array( $this, 'ajax_download_error_log' ) );
		add_action( 'wp_ajax_' . WPNED_Import_Undo::ACTION, array( 'WPNED_Import_Undo', 'ajax_undo' ) );
	}

	/* ================================================================
	 * Admin page
	 * ============================================================== */

	public function add_admin_page() {
		add_submenu_page(
			'edit.php?post_type=wpned_name',
			__( 'Import Names', 'estasoft-name-catalog' ),
			__( 'Import', 'estasoft-name-catalog' ),
			self::CAPABILITY,
			'wpned-import-names',
			array( $this, 'render_admin_page' )
		);
	}

	public function enqueue_admin_assets( $hook ) {
		if ( 'wpned_name_page_wpned-import-names' !== $hook ) {
			return;
		}

		wp_enqueue_style(
			'wpned-admin-import',
			WPNED_PLUGIN_URL . 'assets/css/admin-import.css',
			array(),
			WPNED_VERSION
		);

		wp_enqueue_script(
			'wpned-admin-import',
			WPNED_PLUGIN_URL . 'assets/js/admin-import.js',
			array(),
			WPNED_VERSION,
			true
		);

		// The smaller of this plugin's own cap and whatever the server will actually accept.
		$max_bytes = self::MAX_UPLOAD_MB * MB_IN_BYTES;
		if ( function_exists( 'wp_max_upload_size' ) ) {
			$max_bytes = min( $max_bytes, (int) wp_max_upload_size() );
		}

		wp_localize_script(
			'wpned-admin-import',
			'WPNEDImport',
			array(
				'ajaxUrl'         => admin_url( 'admin-ajax.php' ),
				'nonce'           => wp_create_nonce( self::NONCE_ACTION ),
				'batchSize'       => class_exists( 'WPNED_Settings' ) ? (int) WPNED_Settings::get( 'import_batch_size', self::DEFAULT_BATCH ) : self::DEFAULT_BATCH,
				'maxUploadBytes'  => $max_bytes,
				'allowedExt'      => self::ALLOWED_EXT,
				'errorLogUrl'     => add_query_arg(
					array( 'action' => 'wpned_import_error_log', '_wpnonce' => wp_create_nonce( self::NONCE_ACTION ) ),
					admin_url( 'admin-post.php' )
				),
				'columnLabels'    => array(
					'name'            => __( 'Name', 'estasoft-name-catalog' ),
					'gender'          => __( 'Gender', 'estasoft-name-catalog' ),
					'origin'          => __( 'Origin', 'estasoft-name-catalog' ),
					'meaning'         => __( 'Meaning', 'estasoft-name-catalog' ),
					'pronunciation'   => __( 'Pronunciation', 'estasoft-name-catalog' ),
					'spellings'       => __( 'Spellings', 'estasoft-name-catalog' ),
					'root'            => __( 'Root', 'estasoft-name-catalog' ),
					'popularity_rank' => __( 'Popularity rank', 'estasoft-name-catalog' ),
					'description'     => __( 'Description', 'estasoft-name-catalog' ),
				),
				'i18n'            => array(
					'chooseFile'       => __( 'Drag a CSV, JSON, or Excel (.xlsx) file here, or click to choose one.', 'estasoft-name-catalog' ),
					/* translators: 1: file name, 2: file size, e.g. "names.csv (128 KB)" */
					'fileChosen'       => __( '%1$s (%2$s)', 'estasoft-name-catalog' ),
					'badExtension'     => __( 'Please choose a .csv, .json, or .xlsx file.', 'estasoft-name-catalog' ),
					/* translators: %s: the maximum file size, e.g. "100 MB" */
					'tooLarge'         => __( 'That file is larger than the %s limit on this server.', 'estasoft-name-catalog' ),
					'uploading'        => __( 'Uploading and reading your file...', 'estasoft-name-catalog' ),
					'required'         => __( '(required)', 'estasoft-name-catalog' ),
					'doNotImport'      => __( 'Do not import', 'estasoft-name-catalog' ),
					'chooseColumn'     => __( '-- choose a column --', 'estasoft-name-catalog' ),
					'mappingNeedsName' => __( 'Choose which column contains the name before continuing.', 'estasoft-name-catalog' ),
					'buildingPreview'  => __( 'Building preview...', 'estasoft-name-catalog' ),
					/* translators: 1: rows shown in the preview, 2: total rows in the file */
					'previewSummary'   => __( 'Showing the first %1$s of %2$s rows.', 'estasoft-name-catalog' ),
					'previewNoIssues'  => __( 'No issues found in this preview.', 'estasoft-name-catalog' ),
					'emptyValue'       => __( '(empty)', 'estasoft-name-catalog' ),
					/* translators: 1: rows processed so far, 2: total rows, 3: created count, 4: updated count, 5: skipped count */
					'batchStatus'      => __( '%1$s / %2$s rows processed (%3$s created, %4$s updated, %5$s skipped)', 'estasoft-name-catalog' ),
					'etaCalculating'   => __( 'Estimating time remaining...', 'estasoft-name-catalog' ),
					/* translators: %s: a duration, e.g. "2 minutes" */
					'etaRemaining'     => __( 'About %s remaining', 'estasoft-name-catalog' ),
					'etaLessThanMinute' => __( 'Less than a minute remaining', 'estasoft-name-catalog' ),
					/* translators: %d: number of seconds */
					'durationSeconds'  => __( '%d seconds', 'estasoft-name-catalog' ),
					/* translators: %d: number of minutes */
					'durationMinutes'  => __( '%d minutes', 'estasoft-name-catalog' ),
					'showDetails'      => __( 'Show details', 'estasoft-name-catalog' ),
					'hideDetails'      => __( 'Hide details', 'estasoft-name-catalog' ),
					/* translators: 1: created count, 2: updated count, 3: skipped count */
					'importComplete'   => __( 'Import complete: %1$s names created, %2$s updated, %3$s rows skipped.', 'estasoft-name-catalog' ),
					'downloadErrorLog' => __( 'Download error log', 'estasoft-name-catalog' ),
					'cancelled'        => __( 'Import cancelled.', 'estasoft-name-catalog' ),
					'networkError'     => __( 'A network error interrupted the import. You can try again.', 'estasoft-name-catalog' ),
					'uploadError'      => __( 'A network error prevented the upload.', 'estasoft-name-catalog' ),
					'genericError'     => __( 'Something went wrong. Please try again.', 'estasoft-name-catalog' ),
				),
				'undo'            => array(
					'confirm'  => __( 'Move the names created by the last import to the Trash? You can restore them from the Trash afterwards.', 'estasoft-name-catalog' ),
					/* translators: 1: date and time of the import, 2: number of names that will be moved */
					'confirmDetailed' => __( 'Undo the import from %1$s? This will move %2$s names to the Trash. You can restore them from the Trash afterwards.', 'estasoft-name-catalog' ),
					'working'  => __( 'Working...', 'estasoft-name-catalog' ),
					/* translators: 1: names handled so far, 2: total names to handle */
					'progress' => __( 'Moved %1$s of %2$s to the Trash...', 'estasoft-name-catalog' ),
					/* translators: %s: number of names */
					'done'     => __( 'Done. %s names were moved to the Trash.', 'estasoft-name-catalog' ),
					'failed'   => __( 'Something went wrong. Please try again.', 'estasoft-name-catalog' ),
				),
			)
		);

		wp_enqueue_script(
			'wpned-admin-import-undo',
			WPNED_PLUGIN_URL . 'assets/js/admin-import-undo.js',
			array( 'wpned-admin-import' ),
			WPNED_VERSION,
			true
		);
	}

	public function render_admin_page() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'estasoft-name-catalog' ) );
		}
		?>
		<div class="wrap wpned-import-wrap">
			<h1><?php esc_html_e( 'Import Names', 'estasoft-name-catalog' ); ?></h1>

			<p>
				<?php esc_html_e( 'Upload a CSV, JSON, or Excel (.xlsx) file. The importer processes it in the background, in small batches, so even very large files (hundreds of thousands of rows) will not time out.', 'estasoft-name-catalog' ); ?>
			</p>

			<div class="wpned-import-columns-help">
				<div class="wpned-import-columns-header">
					<h2><?php esc_html_e( 'Expected columns', 'estasoft-name-catalog' ); ?></h2>
					<div class="wpned-import-sample-downloads">
						<span><?php esc_html_e( 'Download a sample file:', 'estasoft-name-catalog' ); ?></span>
						<?php if ( class_exists( 'WPNED_Import_Samples' ) ) : ?>
							<a class="button" href="<?php echo esc_url( WPNED_Import_Samples::download_url( 'csv' ) ); ?>">CSV</a>
							<a class="button" href="<?php echo esc_url( WPNED_Import_Samples::download_url( 'xlsx' ) ); ?>">Excel (.xlsx)</a>
							<a class="button" href="<?php echo esc_url( WPNED_Import_Samples::download_url( 'json' ) ); ?>">JSON</a>
						<?php endif; ?>
					</div>
				</div>
				<p><?php esc_html_e( 'Column names are matched case-insensitively, in any order. Only "name" is required.', 'estasoft-name-catalog' ); ?></p>
				<table class="widefat striped" style="max-width:700px">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Column', 'estasoft-name-catalog' ); ?></th>
							<th><?php esc_html_e( 'Required', 'estasoft-name-catalog' ); ?></th>
							<th><?php esc_html_e( 'Notes', 'estasoft-name-catalog' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<tr class="wpned-import-col-group"><td colspan="3"><?php esc_html_e( 'Basic info', 'estasoft-name-catalog' ); ?></td></tr>
						<tr><td><code>name</code></td><td><?php esc_html_e( 'Yes', 'estasoft-name-catalog' ); ?></td><td><?php esc_html_e( 'Becomes the page title', 'estasoft-name-catalog' ); ?></td></tr>
						<tr><td><code>gender</code></td><td><?php esc_html_e( 'No', 'estasoft-name-catalog' ); ?></td><td><?php esc_html_e( 'e.g. Boy, Girl - created automatically if new', 'estasoft-name-catalog' ); ?></td></tr>
						<tr><td><code>origin</code></td><td><?php esc_html_e( 'No', 'estasoft-name-catalog' ); ?></td><td><?php esc_html_e( 'e.g. Kurdish, Indian - Hindi', 'estasoft-name-catalog' ); ?></td></tr>
						<tr><td><code>description</code></td><td><?php esc_html_e( 'No', 'estasoft-name-catalog' ); ?></td><td><?php esc_html_e( 'Longer text, becomes the page content', 'estasoft-name-catalog' ); ?></td></tr>
						<tr class="wpned-import-col-group"><td colspan="3"><?php esc_html_e( 'Linguistic details', 'estasoft-name-catalog' ); ?></td></tr>
						<tr><td><code>meaning</code></td><td><?php esc_html_e( 'No', 'estasoft-name-catalog' ); ?></td><td></td></tr>
						<tr><td><code>pronunciation</code></td><td><?php esc_html_e( 'No', 'estasoft-name-catalog' ); ?></td><td></td></tr>
						<tr><td><code>spellings</code></td><td><?php esc_html_e( 'No', 'estasoft-name-catalog' ); ?></td><td><?php esc_html_e( 'Comma-separated alternates', 'estasoft-name-catalog' ); ?></td></tr>
						<tr><td><code>root</code></td><td><?php esc_html_e( 'No', 'estasoft-name-catalog' ); ?></td><td><?php esc_html_e( 'Comma-separated linguistic roots, e.g. "Roj, Da" - powers the Root Dictionary', 'estasoft-name-catalog' ); ?></td></tr>
						<tr class="wpned-import-col-group"><td colspan="3"><?php esc_html_e( 'SEO / metadata', 'estasoft-name-catalog' ); ?></td></tr>
						<tr><td><code>popularity_rank</code></td><td><?php esc_html_e( 'No', 'estasoft-name-catalog' ); ?></td><td><?php esc_html_e( 'Whole number, 1 = most popular', 'estasoft-name-catalog' ); ?></td></tr>
					</tbody>
				</table>
			</div>

			<form id="wpned-import-form" enctype="multipart/form-data">
				<?php wp_nonce_field( self::NONCE_ACTION, 'wpned_import_nonce_field' ); ?>

				<div id="wpned-import-dropzone" class="wpned-import-dropzone" tabindex="0" role="button" aria-describedby="wpned-import-dropzone-hint">
					<p class="wpned-import-dropzone-text"><?php esc_html_e( 'Drag a CSV, JSON, or Excel (.xlsx) file here, or click to choose one.', 'estasoft-name-catalog' ); ?></p>
					<p class="wpned-import-dropzone-file" id="wpned-import-dropzone-file" hidden></p>
					<input type="file" id="wpned-import-file" name="wpned_import_file" accept=".csv,.json,.xlsx" class="wpned-import-file-input" />
				</div>
				<p id="wpned-import-dropzone-hint" class="description"></p>

				<fieldset>
					<legend><?php esc_html_e( 'If a name in the file matches an existing published name exactly by title:', 'estasoft-name-catalog' ); ?></legend>
					<p>
						<label>
							<input type="radio" name="update_mode" value="<?php echo esc_attr( WPNED_Importer::MODE_CREATE ); ?>" checked="checked" />
							<?php esc_html_e( 'Create new - always add it as a new name, even if one with this title already exists', 'estasoft-name-catalog' ); ?>
						</label>
					</p>
					<p>
						<label>
							<input type="radio" name="update_mode" value="<?php echo esc_attr( WPNED_Importer::MODE_UPDATE ); ?>" />
							<?php esc_html_e( 'Update existing - update its meaning/origin/etc. in place instead of creating a duplicate', 'estasoft-name-catalog' ); ?>
						</label>
					</p>
					<p>
						<label>
							<input type="radio" name="update_mode" value="<?php echo esc_attr( WPNED_Importer::MODE_SKIP ); ?>" />
							<?php esc_html_e( 'Skip existing - leave it untouched and skip that row', 'estasoft-name-catalog' ); ?>
						</label>
					</p>
					<p class="description"><?php esc_html_e( 'Anything that does not match an existing name is always created as new, whichever option is chosen above.', 'estasoft-name-catalog' ); ?></p>
				</fieldset>
				<p>
					<button type="submit" class="button button-primary" id="wpned-import-start" disabled>
						<?php esc_html_e( 'Next: Map Columns', 'estasoft-name-catalog' ); ?>
					</button>
					<button type="button" class="button" id="wpned-import-cancel" style="display:none">
						<?php esc_html_e( 'Cancel', 'estasoft-name-catalog' ); ?>
					</button>
				</p>
			</form>

			<div id="wpned-import-mapping" class="wpned-import-mapping" style="display:none">
				<h2><?php esc_html_e( 'Map your columns', 'estasoft-name-catalog' ); ?></h2>
				<p><?php esc_html_e( 'Match each field below to a column from your file, or leave it as "Do not import" to skip it. Your file is not renamed.', 'estasoft-name-catalog' ); ?></p>
				<table class="widefat striped wpned-import-mapping-table" id="wpned-import-mapping-table"></table>
				<p>
					<button type="button" class="button button-primary" id="wpned-import-mapping-continue" disabled>
						<?php esc_html_e( 'Continue to Preview', 'estasoft-name-catalog' ); ?>
					</button>
					<button type="button" class="button" id="wpned-import-mapping-back">
						<?php esc_html_e( 'Start Over', 'estasoft-name-catalog' ); ?>
					</button>
				</p>
			</div>

			<div id="wpned-import-preview" class="wpned-import-preview" style="display:none">
				<h2><?php esc_html_e( 'Preview', 'estasoft-name-catalog' ); ?></h2>
				<p id="wpned-import-preview-summary"></p>
				<div class="wpned-import-preview-table-wrap">
					<table class="widefat striped wpned-import-preview-table" id="wpned-import-preview-table"></table>
				</div>
				<p>
					<button type="button" class="button button-primary" id="wpned-import-preview-start">
						<?php esc_html_e( 'Start Import', 'estasoft-name-catalog' ); ?>
					</button>
					<button type="button" class="button" id="wpned-import-preview-back">
						<?php esc_html_e( 'Start Over', 'estasoft-name-catalog' ); ?>
					</button>
				</p>
			</div>

			<div id="wpned-import-progress" class="wpned-import-progress" style="display:none">
				<div class="wpned-import-progress-bar-track">
					<div class="wpned-import-progress-bar-fill" id="wpned-import-progress-fill"></div>
				</div>
				<p id="wpned-import-status"></p>
				<p id="wpned-import-eta" class="description"></p>
				<button type="button" class="button-link" id="wpned-import-log-toggle" aria-expanded="false" hidden>
					<?php esc_html_e( 'Show details', 'estasoft-name-catalog' ); ?>
				</button>
				<ul id="wpned-import-log" class="wpned-import-log" hidden></ul>
			</div>

			<div id="wpned-import-result" class="wpned-import-result" style="display:none"></div>

			<?php WPNED_Import_Undo::render_box(); ?>
		</div>
		<?php
	}

	/* ================================================================
	 * AJAX: prepare (upload + normalize + count rows)
	 * ============================================================== */

	public function ajax_prepare() {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'estasoft-name-catalog' ) ), 403 );
			return;
		}

		if ( empty( $_FILES['wpned_import_file'] ) || ! is_array( $_FILES['wpned_import_file'] ) ) {
			wp_send_json_error( array( 'message' => __( 'No file was uploaded.', 'estasoft-name-catalog' ) ) );
			return;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a $_FILES entry is a structured array, not a value to sanitize as a whole; each field below (name, size) is individually sanitized/validated before use (sanitize_file_name(), an extension allow-list, a numeric size check), and the temporary file itself is validated and moved by wp_handle_upload() in store_upload().
		$file = $_FILES['wpned_import_file'];

		if ( ! empty( $file['error'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Upload error. Please try again.', 'estasoft-name-catalog' ) ) );
			return;
		}

		$max_bytes = self::MAX_UPLOAD_MB * MB_IN_BYTES;
		if ( isset( $file['size'] ) && $file['size'] > $max_bytes ) {
			wp_send_json_error(
				array(
					/* translators: %d: max upload size in MB */
					'message' => sprintf( __( 'File is larger than the %dMB limit.', 'estasoft-name-catalog' ), self::MAX_UPLOAD_MB ),
				)
			);
			return;
		}

		$original_name = isset( $file['name'] ) ? sanitize_file_name( wp_unslash( $file['name'] ) ) : '';
		$ext           = strtolower( pathinfo( $original_name, PATHINFO_EXTENSION ) );

		if ( ! in_array( $ext, self::ALLOWED_EXT, true ) ) {
			wp_send_json_error( array( 'message' => __( 'Unsupported file type. Please upload a .csv, .json, or .xlsx file.', 'estasoft-name-catalog' ) ) );
			return;
		}

		$dir = self::get_import_dir();
		if ( ! $dir ) {
			wp_send_json_error( array( 'message' => __( 'Could not create the import working directory.', 'estasoft-name-catalog' ) ) );
			return;
		}

		$token = wp_generate_password( 20, false, false );

		$dest_path = self::store_upload( $file, $token, $ext, $dir );
		if ( is_wp_error( $dest_path ) ) {
			wp_send_json_error( array( 'message' => $dest_path->get_error_message() ) );
			return;
		}

		$csv_path = trailingslashit( $dir ) . $token . '.normalized.csv';

		try {
			switch ( $ext ) {
				case 'csv':
					copy( $dest_path, $csv_path );
					break;
				case 'json':
					self::normalize_json_to_csv( $dest_path, $csv_path );
					break;
				case 'xlsx':
					self::normalize_xlsx_to_csv( $dest_path, $csv_path );
					break;
			}
		} catch ( Exception $e ) {
			wp_delete_file( $dest_path );
			wp_send_json_error( array( 'message' => $e->getMessage() ) );
			return;
		}

		wp_delete_file( $dest_path );

		if ( ! file_exists( $csv_path ) ) {
			wp_send_json_error( array( 'message' => __( 'Could not read the uploaded file.', 'estasoft-name-catalog' ) ) );
			return;
		}

		$mode = isset( $_POST['update_mode'] ) ? sanitize_key( wp_unslash( $_POST['update_mode'] ) ) : self::MODE_CREATE;
		$result = self::prepare_from_csv( $csv_path, $token, $mode );
		if ( is_wp_error( $result ) ) {
			wp_delete_file( $csv_path );
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
			return;
		}

		wp_send_json_success( $result );
	}

	/**
	 * Stores an uploaded import file in this plugin's protected import directory, using
	 * WordPress's own uploader (wp_handle_upload) so it goes through the same checks and
	 * filters as any other upload.
	 *
	 * Two overrides are deliberate: test_form is off because this is an admin-ajax request,
	 * not a core upload form; and test_type is off because the file type is already checked
	 * against this class's own allow-list (csv, json, xlsx) by the caller - WordPress's default
	 * MIME list does not include json, so leaving its check on would reject valid files.
	 *
	 * The upload_dir filter is added only for the duration of this one call, so the file lands
	 * in the protected import directory rather than the media library's dated folders, and no
	 * other upload on the site is ever affected.
	 *
	 * @param array  $file  The $_FILES entry.
	 * @param string $token Random, already-sanitized token used as the stored file name.
	 * @param string $ext   Already allow-listed extension (no dot).
	 * @param string $dir   The protected import directory.
	 * @return string|WP_Error Absolute path of the stored file, or an error.
	 */
	public static function store_upload( array $file, $token, $ext, $dir ) {
		if ( ! function_exists( 'wp_handle_upload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		$redirect = static function ( $uploads ) use ( $dir ) {
			$uploads['path']   = untrailingslashit( $dir );
			$uploads['subdir'] = '';
			$uploads['error']  = false;
			return $uploads;
		};

		add_filter( 'upload_dir', $redirect );
		try {
			$result = wp_handle_upload(
				$file,
				array(
					'test_form'                => false,
					'test_type'                => false,
					'unique_filename_callback' => static function () use ( $token, $ext ) {
						return $token . '.' . $ext;
					},
				)
			);
		} finally {
			remove_filter( 'upload_dir', $redirect );
		}

		if ( ! is_array( $result ) || ! empty( $result['error'] ) || empty( $result['file'] ) ) {
			$message = ( is_array( $result ) && ! empty( $result['error'] ) )
				? (string) $result['error']
				: __( 'Could not save the uploaded file.', 'estasoft-name-catalog' );
			return new WP_Error( 'wpned_upload_failed', $message );
		}

		return $result['file'];
	}

	/**
	 * Everything ajax_prepare() does once a real, on-disk normalized CSV exists - kept separate from
	 * the $_FILES handling above it specifically so it can be unit-tested directly against a CSV file
	 * the test itself creates, without needing a genuine HTTP upload (PHP only accepts a file
	 * as a real upload when it arrived over HTTP, which a CLI test can never produce).
	 *
	 * @param string $csv_path
	 * @param string $token
	 * @param string $mode One of MODE_CREATE, MODE_UPDATE, MODE_SKIP (anything else becomes MODE_CREATE).
	 * @return array|WP_Error The AJAX success payload, or an error to report.
	 */
	public static function prepare_from_csv( $csv_path, $token, $mode ) {
		if ( ! in_array( $mode, array( self::MODE_CREATE, self::MODE_UPDATE, self::MODE_SKIP ), true ) ) {
			$mode = self::MODE_CREATE;
		}

		$header = self::read_header( $csv_path );
		if ( ! $header ) {
			return new WP_Error( 'wpned_no_header', __( 'Could not read a header row from this file.', 'estasoft-name-catalog' ) );
		}

		$total = self::count_data_rows( $csv_path );

		set_transient(
			self::state_key( $token ),
			array(
				'csv_path'    => $csv_path,
				'header'      => $header,
				'offset'      => self::header_byte_length( $csv_path ),
				'processed'   => 0,
				'total'       => $total,
				'update_mode' => $mode,
				'mapped'      => false, // set true once the column mapping below has been confirmed
			),
			self::TRANSIENT_TTL
		);

		// Undo tracking, and the "name" column requirement, are both deferred to
		// ajax_confirm_mapping() - nothing here commits to actually importing yet,
		// so a file the admin abandons at the mapping step leaves no trace.

		return array(
			'token'             => $token,
			'total'             => $total,
			'header'            => $header,
			'expected_columns'  => self::expected_columns(),
			'suggested_mapping' => self::auto_map_columns( $header ),
		);
	}

	/* ================================================================
	 * AJAX: confirm column mapping (commits to importing)
	 * ============================================================== */

	public function ajax_confirm_mapping() {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'estasoft-name-catalog' ) ), 403 );
			return;
		}

		$token = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
		$token = preg_replace( '/[^a-zA-Z0-9]/', '', $token );
		if ( '' === $token ) {
			wp_send_json_error( array( 'message' => __( 'Missing import token.', 'estasoft-name-catalog' ) ) );
			return;
		}

		$state = get_transient( self::state_key( $token ) );
		if ( ! is_array( $state ) ) {
			wp_send_json_error( array( 'message' => __( 'Import session expired or not found. Please choose the file again.', 'estasoft-name-catalog' ) ) );
			return;
		}

		$mapping = array();
		if ( isset( $_POST['mapping'] ) && is_array( $_POST['mapping'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every key and value extracted from this array is individually sanitized (sanitize_key(), sanitize_text_field()) and then checked against an allow-list in the loop body below before being used for anything.
			foreach ( wp_unslash( $_POST['mapping'] ) as $our_column => $file_column ) {
				$our_column  = sanitize_key( $our_column );
				$file_column = strtolower( trim( sanitize_text_field( $file_column ) ) );
				if ( '' !== $file_column && in_array( $our_column, self::expected_columns(), true ) && in_array( $file_column, $state['header'], true ) ) {
					$mapping[ $our_column ] = $file_column;
				}
			}
		}

		if ( empty( $mapping['name'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Choose which column contains the name before continuing.', 'estasoft-name-catalog' ) ) );
			return;
		}

		$state['header'] = self::apply_column_mapping( $state['header'], $mapping );
		$state['mapped'] = true;
		set_transient( self::state_key( $token ), $state, self::TRANSIENT_TTL );

		WPNED_Import_Undo::begin( $token, self::MODE_UPDATE === $state['update_mode'] );

		wp_send_json_success( array( 'token' => $token ) );
	}

	/* ================================================================
	 * AJAX: dry-run preview (reads a few rows, writes nothing)
	 * ============================================================== */

	const PREVIEW_ROWS = 5;

	public function ajax_preview() {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'estasoft-name-catalog' ) ), 403 );
			return;
		}

		$token = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
		$token = preg_replace( '/[^a-zA-Z0-9]/', '', $token );

		$state = get_transient( self::state_key( $token ) );
		if ( ! is_array( $state ) ) {
			wp_send_json_error( array( 'message' => __( 'Import session expired or not found.', 'estasoft-name-catalog' ) ) );
			return;
		}
		if ( empty( $state['mapped'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Column mapping has not been confirmed yet.', 'estasoft-name-catalog' ) ) );
			return;
		}

		$rows = self::preview_rows( $state, $state['update_mode'] );

		wp_send_json_success(
			array(
				'rows'  => $rows,
				'total' => $state['total'],
				'shown' => count( $rows ),
			)
		);
	}

	/**
	 * Reads the first PREVIEW_ROWS data rows and, for each, the plain mapped field values plus
	 * any validation warnings - without creating, updating, or touching the database at all.
	 *
	 * @param array  $state The import transient state (csv_path + the already-mapped header).
	 * @param string $mode  One of MODE_CREATE, MODE_UPDATE, MODE_SKIP.
	 * @return array[] Each: array{data: array<string,string>, warnings: string[]}.
	 */
	public static function preview_rows( array $state, $mode ) {
		$handle = fopen( $state['csv_path'], 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- reads the uploaded CSV one line at a time; WP_Filesystem has no streaming reader.
		if ( ! $handle ) {
			return array();
		}
		fgetcsv( $handle ); // skip the header row - preview always starts from the beginning of the data.

		$rows      = array();
		$seen_names = array();
		$count     = 0;

		while ( $count < self::PREVIEW_ROWS && false !== ( $raw = fgetcsv( $handle ) ) ) { // phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
			if ( self::is_blank_row( $raw ) ) {
				continue;
			}
			++$count;

			$mapped   = self::map_row( $state['header'], $raw );
			$warnings = array();

			$name = isset( $mapped['name'] ) ? trim( (string) $mapped['name'] ) : '';
			if ( '' === $name ) {
				$warnings[] = __( 'No name in this row - it will be skipped.', 'estasoft-name-catalog' );
			} else {
				$fold = function_exists( 'mb_strtolower' ) ? mb_strtolower( $name ) : strtolower( $name );
				if ( isset( $seen_names[ $fold ] ) ) {
					/* translators: %d: the earlier row number this name also appears on */
					$warnings[] = sprintf( __( 'Same name as row %d in this file.', 'estasoft-name-catalog' ), $seen_names[ $fold ] );
				} else {
					$seen_names[ $fold ] = $count;
				}

				if ( self::find_existing_by_title( $name ) ) {
					if ( self::MODE_UPDATE === $mode ) {
						$warnings[] = __( 'A published name with this exact title already exists - it will be updated, not duplicated.', 'estasoft-name-catalog' );
					} elseif ( self::MODE_SKIP === $mode ) {
						$warnings[] = __( 'A published name with this exact title already exists - this row will be skipped ("Skip existing" is selected).', 'estasoft-name-catalog' );
					} else {
						$warnings[] = __( 'A published name with this exact title already exists - this will create a duplicate ("Create new" is selected).', 'estasoft-name-catalog' );
					}
				}
			}

			if ( isset( $mapped['popularity_rank'] ) && '' !== trim( (string) $mapped['popularity_rank'] ) && absint( $mapped['popularity_rank'] ) < 1 ) {
				/* translators: %s: the value that was in the popularity_rank column */
				$warnings[] = sprintf( __( 'popularity_rank "%s" is not a whole number - it will be ignored.', 'estasoft-name-catalog' ), $mapped['popularity_rank'] );
			}

			$rows[] = array( 'data' => $mapped, 'warnings' => $warnings );
		}

		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- closes the stream opened above.

		return $rows;
	}

	/* ================================================================
	 * AJAX: process one batch
	 * ============================================================== */

	public function ajax_batch() {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'estasoft-name-catalog' ) ), 403 );
			return;
		}

		$token = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
		$token = preg_replace( '/[^a-zA-Z0-9]/', '', $token );

		if ( '' === $token ) {
			wp_send_json_error( array( 'message' => __( 'Missing import token.', 'estasoft-name-catalog' ) ) );
			return;
		}

		$state = get_transient( self::state_key( $token ) );
		if ( ! is_array( $state ) ) {
			wp_send_json_error( array( 'message' => __( 'Import session expired or not found.', 'estasoft-name-catalog' ) ) );
			return;
		}
		if ( empty( $state['mapped'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Column mapping has not been confirmed yet.', 'estasoft-name-catalog' ) ) );
			return;
		}

		$batch_size = isset( $_POST['batch_size'] ) ? absint( $_POST['batch_size'] ) : self::DEFAULT_BATCH;
		$batch_size = max( 10, min( 1000, $batch_size ) );

		$handle = fopen( $state['csv_path'], 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- reads the uploaded CSV one line at a time; WP_Filesystem has no streaming reader.
		if ( ! $handle ) {
			wp_send_json_error( array( 'message' => __( 'Could not open the import file.', 'estasoft-name-catalog' ) ) );
			return;
		}

		fseek( $handle, $state['offset'] );

		$created = 0;
		$updated = 0;
		$skipped = 0;
		$count   = 0;
		$created_ids = array();
		$skip_lines  = array();
		$mode = isset( $state['update_mode'] ) ? $state['update_mode'] : self::MODE_CREATE;

		while ( $count < $batch_size && false !== ( $row = fgetcsv( $handle ) ) ) { // phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
			$count++;

			if ( self::is_blank_row( $row ) ) {
				continue;
			}

			$mapped = self::map_row( $state['header'], $row );
			$result = self::import_row( $mapped, $mode );

			if ( 'created' === $result ) {
				$created++;
				$created_ids[] = self::last_created_id();
			} elseif ( 'updated' === $result ) {
				$updated++;
			} else {
				$skipped++;
				/* translators: 1: the row number within the file (not counting the header), 2: why it was skipped */
				$skip_lines[] = sprintf( __( 'Row %1$d: %2$s', 'estasoft-name-catalog' ), $state['processed'] + $count, self::last_skip_reason() );
			}
		}

		if ( $skip_lines ) {
			self::append_error_log( $token, $skip_lines );
			$state['has_errors'] = true;
		}

		$state['offset']    = ftell( $handle );
		$state['processed'] += $count;
		$is_done              = feof( $handle ) || $state['processed'] >= $state['total'];

		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- closes the stream opened above.

		WPNED_Import_Undo::record_batch( $token, $created_ids, $updated, $skipped, $is_done );

		if ( $is_done ) {
			self::cleanup( $token, $state );
		} else {
			set_transient( self::state_key( $token ), $state, self::TRANSIENT_TTL );
		}

		wp_send_json_success(
			array(
				'processed' => $state['processed'],
				'total'     => $state['total'],
				'created'   => $created,
				'updated'   => $updated,
				'skipped'   => $skipped,
				'done'      => $is_done,
				'has_errors' => ! empty( $state['has_errors'] ),
			)
		);
	}

	public function ajax_cancel() {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'estasoft-name-catalog' ) ), 403 );
			return;
		}

		$token = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
		$token = preg_replace( '/[^a-zA-Z0-9]/', '', $token );

		$state = get_transient( self::state_key( $token ) );
		if ( is_array( $state ) ) {
			self::cleanup( $token, $state );
		}
		WPNED_Import_Undo::mark_finished( $token );

		wp_send_json_success();
	}

	/* ================================================================
	 * Row import (creates the actual "Name" post)
	 * ============================================================== */

	/** ID of the name the most recent import_row() call created (0 if it created none). */
	private static $last_created_id = 0;

	public static function last_created_id() {
		return self::$last_created_id;
	}

	/** Why the most recent import_row() call returned false ('' if it did not). */
	private static $last_skip_reason = '';

	public static function last_skip_reason() {
		return self::$last_skip_reason;
	}

	const MODE_CREATE = 'create';
	const MODE_UPDATE = 'update';
	const MODE_SKIP   = 'skip';

	/**
	 * @param array        $row
	 * @param string|bool  $mode One of MODE_CREATE (default: always create a new name, even if
	 *              one with this title exists), MODE_UPDATE (update an existing exact-title
	 *              match in place, or create if none exists), or MODE_SKIP (leave an existing
	 *              exact-title match untouched and skip the row, or create if none exists).
	 *              A plain boolean is also accepted for backward compatibility: true means
	 *              MODE_UPDATE, false means MODE_CREATE - exactly the old on/off checkbox.
	 * @return string|false 'created', 'updated', or false on failure/skip (see last_skip_reason()).
	 */
	public static function import_row( $row, $mode = self::MODE_CREATE ) {
		if ( is_bool( $mode ) ) {
			$mode = $mode ? self::MODE_UPDATE : self::MODE_CREATE;
		}
		if ( ! in_array( $mode, array( self::MODE_CREATE, self::MODE_UPDATE, self::MODE_SKIP ), true ) ) {
			$mode = self::MODE_CREATE;
		}

		self::$last_created_id  = 0;
		self::$last_skip_reason = '';

		$name = isset( $row['name'] ) ? sanitize_text_field( $row['name'] ) : '';
		if ( '' !== $name && class_exists( 'WPNED_Alphabet' ) ) {
			// One Unicode form for every stored name, so a letter like C-cedilla can never be stored two different ways.
			$name = WPNED_Alphabet::normalize_name( $name );
		}
		if ( '' === $name ) {
			self::$last_skip_reason = __( 'No name in this row.', 'estasoft-name-catalog' );
			return false;
		}

		$description = isset( $row['description'] ) ? sanitize_textarea_field( $row['description'] ) : '';

		$existing_id = ( self::MODE_CREATE !== $mode ) ? self::find_existing_by_title( $name ) : 0;

		if ( self::MODE_SKIP === $mode && $existing_id ) {
			/* translators: %s: the name that was skipped */
			self::$last_skip_reason = sprintf( __( '"%s" already exists and "Skip existing" is selected.', 'estasoft-name-catalog' ), $name );
			return false;
		}

		if ( $existing_id ) {
			$post_id = wp_update_post(
				array(
					'ID'           => $existing_id,
					'post_title'   => $name,
					'post_content' => $description,
				),
				true
			);
			$status = 'updated';
		} else {
			$post_id = wp_insert_post(
				array(
					'post_type'    => 'wpned_name',
					'post_title'   => $name,
					'post_content' => $description,
					'post_status'  => 'publish',
				),
				true
			);
			$status = 'created';
		}

		if ( is_wp_error( $post_id ) || ! $post_id ) {
			self::$last_skip_reason = is_wp_error( $post_id )
				? $post_id->get_error_message()
				: __( 'Could not save this name.', 'estasoft-name-catalog' );
			return false;
		}

		if ( 'created' === $status ) {
			self::$last_created_id = (int) $post_id;
		}

		if ( ! empty( $row['meaning'] ) ) {
			update_post_meta( $post_id, '_wpned_meaning', wpned_safe_substr( sanitize_text_field( $row['meaning'] ), 0, 255 ) );
		}

		if ( ! empty( $row['pronunciation'] ) ) {
			update_post_meta( $post_id, '_wpned_pronunciation', wpned_safe_substr( sanitize_text_field( $row['pronunciation'] ), 0, 255 ) );
		}

		if ( ! empty( $row['spellings'] ) ) {
			update_post_meta( $post_id, '_wpned_spellings', wpned_safe_substr( sanitize_text_field( $row['spellings'] ), 0, 255 ) );
		}

		if ( isset( $row['popularity_rank'] ) && '' !== trim( (string) $row['popularity_rank'] ) ) {
			$rank = absint( $row['popularity_rank'] );
			if ( $rank > 0 ) {
				update_post_meta( $post_id, '_wpned_popularity_rank', $rank );
			}
		}

		if ( ! empty( $row['gender'] ) ) {
			$id = self::get_or_create_term_id( sanitize_text_field( $row['gender'] ), 'wpned_gender' );
			if ( $id ) {
				wp_set_object_terms( $post_id, array( $id ), 'wpned_gender' );
			}
		}
		if ( ! empty( $row['origin'] ) ) {
			$id = self::get_or_create_term_id( sanitize_text_field( $row['origin'] ), 'wpned_origin' );
			if ( $id ) {
				wp_set_object_terms( $post_id, array( $id ), 'wpned_origin' );
			}
		}

		if ( ! empty( $row['root'] ) ) {
			$root_ids = array();
			foreach ( self::split_term_list( $row['root'] ) as $root_name ) {
				$id = self::get_or_create_term_id( $root_name, 'wpned_root' );
				if ( $id ) {
					$root_ids[] = $id;
				}
			}
			if ( ! empty( $root_ids ) ) {
				wp_set_object_terms( $post_id, $root_ids, 'wpned_root' );
			}
		}

		return $status;
	}

	/**
	 * Splits a comma-separated list of term names (e.g. the "root"
	 * column: "Roj, Da") into clean, unique names. Duplicates are
	 * detected case-insensitively ("Roj, roj" is one root, not two),
	 * blanks are dropped, and the count is capped so a malformed cell
	 * can't create dozens of junk terms.
	 *
	 * @param string $raw
	 * @param int    $max
	 * @return string[]
	 */
	public static function split_term_list( $raw, $max = 10 ) {
		$names = array();
		$seen  = array();

		foreach ( explode( ',', (string) $raw ) as $piece ) {
			$name = sanitize_text_field( $piece );
			$key  = function_exists( 'mb_strtolower' ) ? mb_strtolower( $name ) : strtolower( $name );

			if ( '' === $name || isset( $seen[ $key ] ) ) {
				continue;
			}

			$seen[ $key ] = true;
			$names[]      = $name;

			if ( count( $names ) >= $max ) {
				break;
			}
		}

		return $names;
	}

	/**
	 * Exact-title lookup used by update mode. Uses WP_Query's 'title'
	 * parameter (a direct, non-fuzzy post_title = comparison) rather
	 * than the deprecated get_page_by_title().
	 *
	 * @param string $title
	 * @return int 0 if no match.
	 */
	public static function find_existing_by_title( $title ) {
		$query = new WP_Query(
			array(
				'post_type'              => 'wpned_name',
				'post_status'            => 'publish',
				'title'                  => $title,
				'posts_per_page'         => 1,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		return $query->have_posts() ? (int) $query->posts[0] : 0;
	}

	public static function get_or_create_term_id( $name, $taxonomy ) {
		$name = trim( $name );
		if ( '' === $name ) {
			return 0;
		}

		// "Male" -> "Boy" etc., so a file's own spelling can't create a near-duplicate category.
		if ( class_exists( 'WPNED_Term_Tools' ) ) {
			$name = WPNED_Term_Tools::resolve_alias( $name, $taxonomy );
		}

		$cache_key = $taxonomy . ':' . strtolower( $name );
		if ( isset( self::$term_cache[ $cache_key ] ) ) {
			return self::$term_cache[ $cache_key ];
		}

		$existing = term_exists( $name, $taxonomy );
		if ( $existing && is_array( $existing ) ) {
			$id = (int) $existing['term_id'];
		} else {
			$inserted = wp_insert_term( $name, $taxonomy );
			$id       = is_wp_error( $inserted ) ? 0 : (int) $inserted['term_id'];
		}

		self::$term_cache[ $cache_key ] = $id;
		return $id;
	}

	/* ================================================================
	 * Format normalization: CSV is the common internal format.
	 * These methods use only core PHP (no WordPress functions), so
	 * they can be unit-tested in isolation.
	 * ============================================================== */

	/**
	 * @throws Exception On malformed input.
	 */
	public static function normalize_json_to_csv( $json_path, $csv_path ) {
		$raw = file_get_contents( $json_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents
		if ( false !== $raw && 0 === strpos( $raw, "\xEF\xBB\xBF" ) ) {
			$raw = substr( $raw, 3 ); // UTF-8 byte-order mark: valid in a file, invalid in JSON text.
		}
		if ( false === $raw || '' === trim( $raw ) ) {
			throw new Exception( 'The JSON file is empty or unreadable.' );
		}

		$data = json_decode( $raw, true );
		if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $data ) ) {
			throw new Exception( 'The JSON file could not be parsed. Expected a JSON array of objects.' );
		}

		if ( empty( $data ) ) {
			throw new Exception( 'The JSON file contains no rows.' );
		}

		// Union of keys across all objects, in first-seen order.
		$columns = array();
		foreach ( $data as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			foreach ( array_keys( $row ) as $key ) {
				if ( ! in_array( $key, $columns, true ) ) {
					$columns[] = $key;
				}
			}
		}

		if ( empty( $columns ) ) {
			throw new Exception( 'The JSON file does not contain any recognizable objects.' );
		}

		$out = fopen( $csv_path, 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- writes the converted CSV one row at a time into the plugin's private import folder.
		if ( ! $out ) {
			throw new Exception( 'Could not write the normalized import file.' );
		}

		fputcsv( $out, $columns );

		foreach ( $data as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$line = array();
			foreach ( $columns as $col ) {
				$value = $row[ $col ] ?? '';
				if ( is_array( $value ) ) {
					$value = implode( ', ', $value );
				}
				$line[] = (string) $value;
			}
			fputcsv( $out, $line );
		}

		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- closes the stream opened above.
	}

	/**
	 * Minimal XLSX reader: an .xlsx file is a zip archive of XML parts.
	 * We only need the first worksheet plus the shared-strings table
	 * (used for any text cell). No external library required.
	 *
	 * @throws Exception On malformed input.
	 */
	public static function normalize_xlsx_to_csv( $xlsx_path, $csv_path ) {
		if ( ! class_exists( 'ZipArchive' ) ) {
			throw new Exception( 'The PHP zip extension is required to read .xlsx files on this server.' );
		}

		$zip = new ZipArchive();
		if ( true !== $zip->open( $xlsx_path ) ) {
			throw new Exception( 'The .xlsx file could not be opened - it may be corrupted.' );
		}

		$shared_strings = array();
		$shared_xml     = $zip->getFromName( 'xl/sharedStrings.xml' );
		if ( false !== $shared_xml ) {
			$shared_strings = self::parse_shared_strings( $shared_xml );
		}

		$sheet_xml = $zip->getFromName( 'xl/worksheets/sheet1.xml' );
		$zip->close();

		if ( false === $sheet_xml ) {
			throw new Exception( 'Could not find a worksheet inside the .xlsx file.' );
		}

		$rows = self::parse_sheet_rows( $sheet_xml, $shared_strings );

		if ( empty( $rows ) ) {
			throw new Exception( 'The worksheet appears to be empty.' );
		}

		$out = fopen( $csv_path, 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- writes the converted CSV one row at a time into the plugin's private import folder.
		if ( ! $out ) {
			throw new Exception( 'Could not write the normalized import file.' );
		}

		foreach ( $rows as $row ) {
			fputcsv( $out, $row );
		}

		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- closes the stream opened above.
	}

	private static function parse_shared_strings( $xml_string ) {
		$strings = array();
		$xml     = @simplexml_load_string( $xml_string ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( ! $xml ) {
			return $strings;
		}

		foreach ( $xml->si as $si ) {
			if ( isset( $si->t ) ) {
				$strings[] = (string) $si->t;
			} else {
				// Rich text run (<r><t>...</t></r>...) - concatenate the runs.
				$text = '';
				foreach ( $si->r as $run ) {
					$text .= (string) $run->t;
				}
				$strings[] = $text;
			}
		}

		return $strings;
	}

	private static function parse_sheet_rows( $xml_string, $shared_strings ) {
		$xml = @simplexml_load_string( $xml_string ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( ! $xml || ! isset( $xml->sheetData ) ) {
			return array();
		}

		$rows = array();

		foreach ( $xml->sheetData->row as $row_xml ) {
			$cells        = array();
			$last_col_idx = -1;

			foreach ( $row_xml->c as $cell_xml ) {
				$ref     = (string) $cell_xml['r'];
				$col_idx = self::column_letters_to_index( $ref );

				// Fill any skipped (empty) cells so columns line up.
				while ( $last_col_idx + 1 < $col_idx ) {
					$cells[] = '';
					$last_col_idx++;
				}

				$type = (string) $cell_xml['t'];
				$raw  = isset( $cell_xml->v ) ? (string) $cell_xml->v : '';

				if ( 's' === $type ) {
					$index   = (int) $raw;
					$cells[] = $shared_strings[ $index ] ?? '';
				} elseif ( 'inlineStr' === $type ) {
					$cells[] = isset( $cell_xml->is->t ) ? (string) $cell_xml->is->t : '';
				} else {
					$cells[] = $raw;
				}

				$last_col_idx = $col_idx;
			}

			$rows[] = $cells;
		}

		return $rows;
	}

	/**
	 * Converts a cell reference like "C7" to a zero-based column index (2).
	 */
	private static function column_letters_to_index( $ref ) {
		$letters = preg_replace( '/[0-9]/', '', $ref );
		$letters = strtoupper( $letters );
		$index   = 0;

		for ( $i = 0; $i < strlen( $letters ); $i++ ) {
			$index = $index * 26 + ( ord( $letters[ $i ] ) - 64 );
		}

		return max( 0, $index - 1 );
	}

	/* ================================================================
	 * Small shared helpers
	 * ============================================================== */

	public static function read_header( $csv_path ) {
		$handle = fopen( $csv_path, 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- reads the uploaded CSV one line at a time; WP_Filesystem has no streaming reader.
		if ( ! $handle ) {
			return false;
		}
		// Skip a UTF-8 byte-order mark if there is one. Excel's "CSV UTF-8" adds it, and so does this
		// plugin's own sample file (so Excel shows accented text correctly). Left in place it sticks to the
		// first column name, so "name" never matches - and removing it from the stream rather than from the
		// parsed cell also keeps a quoted first header ("name") parsing correctly.
		if ( "\xEF\xBB\xBF" !== fread( $handle, 3 ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions -- reads the 3-byte BOM from the CSV stream opened above.
			rewind( $handle );
		}
		$header = fgetcsv( $handle );
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- closes the stream opened above.

		if ( ! $header ) {
			return false;
		}

		return array_map(
			function ( $col ) {
				return strtolower( trim( (string) $col ) );
			},
			$header
		);
	}

	public static function header_has_name_column( $header ) {
		return in_array( 'name', $header, true );
	}

	private static function header_byte_length( $csv_path ) {
		$handle = fopen( $csv_path, 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- reads the uploaded CSV one line at a time; WP_Filesystem has no streaming reader.
		fgetcsv( $handle );
		$pos = ftell( $handle );
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- closes the stream opened above.
		return $pos;
	}

	public static function count_data_rows( $csv_path ) {
		$handle = fopen( $csv_path, 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- reads the uploaded CSV one line at a time; WP_Filesystem has no streaming reader.
		if ( ! $handle ) {
			return 0;
		}

		$count = 0;
		fgetcsv( $handle ); // skip header
		while ( false !== fgetcsv( $handle ) ) {
			$count++;
		}
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- closes the stream opened above.

		return $count;
	}

	public static function is_blank_row( $row ) {
		if ( ! is_array( $row ) ) {
			return true;
		}
		foreach ( $row as $cell ) {
			if ( '' !== trim( (string) $cell ) ) {
				return false;
			}
		}
		return true;
	}

	public static function map_row( $header, $row ) {
		$mapped = array();
		foreach ( $header as $i => $col ) {
			$value = $row[ $i ] ?? '';
			// Undo WPNED_Export::neutralize_formula(): a leading apostrophe in front of = + - @ (or a tab/CR)
			// is the spreadsheet convention for "treat this as text", not part of the data.
			if ( is_string( $value ) && preg_match( '/^\'[=+\-@\t\r]/', $value ) ) {
				$value = substr( $value, 1 );
			}
			$mapped[ $col ] = $value;
		}
		return $mapped;
	}

	/**
	 * The columns this plugin knows how to use - the same list the exporter writes,
	 * so a file exported from one site always maps back cleanly on another.
	 *
	 * @return string[]
	 */
	public static function expected_columns() {
		return class_exists( 'WPNED_Export' )
			? WPNED_Export::get_columns()
			: array( 'name', 'gender', 'origin', 'meaning', 'pronunciation', 'spellings', 'root', 'popularity_rank', 'description' );
	}

	/**
	 * A best-guess mapping from our expected columns to whichever of the file's own (already
	 * lower-cased) header columns matches by exact name - the same match map_row()/import_row()
	 * would use with no mapping step at all, so accepting every suggestion as-is reproduces the
	 * plugin's original, pre-mapping behavior exactly.
	 *
	 * @param string[] $header Lower-cased header cells, as read_header() returns.
	 * @return array<string,string> our column => matched file column, or '' if none matched.
	 */
	public static function auto_map_columns( $header ) {
		$suggestion = array();
		foreach ( self::expected_columns() as $our_column ) {
			$suggestion[ $our_column ] = in_array( $our_column, $header, true ) ? $our_column : '';
		}
		return $suggestion;
	}

	/**
	 * Turns a chosen mapping (our column => the file's column name) into an effective header
	 * the SAME length and order as the file's real header, so map_row()/import_row() need no
	 * changes at all: a mapped position is relabelled with our column name, everything else
	 * (unmapped or unrecognized columns) is left as the file wrote it, and simply ignored
	 * downstream since import_row() only ever reads the specific keys it knows about.
	 *
	 * @param string[]              $file_header The file's raw (lower-cased) header.
	 * @param array<string,string>  $mapping     our column => file column name.
	 * @return string[]
	 */
	public static function apply_column_mapping( array $file_header, array $mapping ) {
		// file column name (lower-cased) => our column name, for a fast reverse lookup.
		$reverse = array();
		foreach ( $mapping as $our_column => $file_column ) {
			$file_column = strtolower( trim( (string) $file_column ) );
			if ( '' !== $file_column && in_array( $our_column, self::expected_columns(), true ) ) {
				$reverse[ $file_column ] = $our_column;
			}
		}

		$effective = array();
		foreach ( $file_header as $col ) {
			$effective[] = $reverse[ $col ] ?? $col;
		}
		return $effective;
	}

	public static function get_import_dir() {
		$upload_dir = wp_upload_dir();
		if ( ! empty( $upload_dir['error'] ) ) {
			return false;
		}

		$dir = trailingslashit( $upload_dir['basedir'] ) . 'wpned-imports';

		if ( ! file_exists( $dir ) ) {
			wp_mkdir_p( $dir );
		}

		// Defense in depth: block direct execution/listing even though
		// we only ever write data files (.csv/.json/.xlsx) here.
		$htaccess = trailingslashit( $dir ) . '.htaccess';
		if ( ! file_exists( $htaccess ) ) {
			@file_put_contents( $htaccess, "Deny from all\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors.Discouraged -- writes the protective .htaccess into the plugin's private import folder; a failure here is harmless.
		}
		$index = trailingslashit( $dir ) . 'index.php';
		if ( ! file_exists( $index ) ) {
			@file_put_contents( $index, "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors.Discouraged -- writes the empty index.php guard into the plugin's private import folder; a failure here is harmless.
		}

		return is_dir( $dir ) ? $dir : false;
	}

	private static function state_key( $token ) {
		return 'wpned_import_' . $token;
	}

	/**
	 * @param string $token Already validated as alphanumeric-only by the caller.
	 * @return string|false
	 */
	private static function error_log_path( $token ) {
		$dir = self::get_import_dir();
		return $dir ? trailingslashit( $dir ) . $token . '.errors.log' : false;
	}

	/**
	 * @param string   $token
	 * @param string[] $lines
	 */
	private static function append_error_log( $token, array $lines ) {
		$path = self::error_log_path( $token );
		if ( ! $path || empty( $lines ) ) {
			return;
		}
		file_put_contents( $path, implode( "\n", $lines ) . "\n", FILE_APPEND | LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- appends to the plugin's own log in its private import folder (LOCK_EX needs the native call).
	}

	public function ajax_download_error_log() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'estasoft-name-catalog' ) );
		}
		check_admin_referer( self::NONCE_ACTION );

		$token = isset( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : '';
		$token = preg_replace( '/[^a-zA-Z0-9]/', '', $token );

		$path = '' !== $token ? self::error_log_path( $token ) : false;
		if ( ! $path || ! file_exists( $path ) ) {
			wp_die( esc_html__( 'That error log is no longer available.', 'estasoft-name-catalog' ) );
		}

		nocache_headers();
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="wpned-import-errors.txt"' );
		header( 'Content-Length: ' . filesize( $path ) );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- streams the plugin's own error-log download to the browser.
		exit;
	}

	private static function cleanup( $token, $state ) {
		if ( ! empty( $state['csv_path'] ) && file_exists( $state['csv_path'] ) ) {
			wp_delete_file( $state['csv_path'] );
		}
		delete_transient( self::state_key( $token ) );
	}
}
