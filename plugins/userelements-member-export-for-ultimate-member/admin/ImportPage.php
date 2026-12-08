<?php
/**
 * Free import admin page — 3-step CSV wizard.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UMEF_ImportPage {

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$step = isset( $_GET['step'] ) ? (int) $_GET['step'] : 1;
		if ( $step < 1 || $step > 3 ) {
			$step = 1;
		}

		$session_id = isset( $_GET['session'] ) ? sanitize_key( (string) $_GET['session'] ) : '';
		$session    = $session_id !== '' ? umef_import_get_session( $session_id ) : null;

		if ( $step > 1 && ! is_array( $session ) ) {
			$step       = 1;
			$session_id = '';
		}

		$notice  = isset( $_GET['umef_import_notice'] ) ? sanitize_key( (string) $_GET['umef_import_notice'] ) : '';
		$results = null;
		if ( $notice === 'complete' && is_array( $session ) && ! empty( $session['last_result'] ) ) {
			$results = $session['last_result'];
		}

		$mapper            = new UMEF_FieldMapper();
		$importable_fields = $mapper->get_importable_columns();
		?>
		<div class="wrap umef-import-page">
			<h1><?php esc_html_e( 'Import Users', 'userelements-member-export-for-ultimate-member' ); ?></h1>
			<p class="description">
				<?php esc_html_e( 'Import Ultimate Member users from CSV. Free imports up to 500 rows per file.', 'userelements-member-export-for-ultimate-member' ); ?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=userelements-member-export-for-ultimate-member' ) ); ?>"><?php esc_html_e( 'Back to Export', 'userelements-member-export-for-ultimate-member' ); ?></a>
			</p>

			<?php self::render_notice( $notice, $results, $session ); ?>

			<nav class="um-export-tab-nav" aria-label="<?php esc_attr_e( 'Import steps', 'userelements-member-export-for-ultimate-member' ); ?>">
				<?php self::render_step_tab( 1, __( '1. Upload', 'userelements-member-export-for-ultimate-member' ), $step ); ?>
				<?php self::render_step_tab( 2, __( '2. Map columns', 'userelements-member-export-for-ultimate-member' ), $step ); ?>
				<?php self::render_step_tab( 3, __( '3. Preview & run', 'userelements-member-export-for-ultimate-member' ), $step ); ?>
			</nav>

			<?php if ( $step === 1 ) : ?>
				<?php self::render_step_upload(); ?>
			<?php elseif ( $step === 2 && is_array( $session ) ) : ?>
				<?php self::render_step_mapping( $session, $importable_fields, $mapper ); ?>
			<?php elseif ( $step === 3 && is_array( $session ) ) : ?>
				<?php self::render_step_run( $session, $session_id ); ?>
			<?php endif; ?>

			<?php self::render_pro_teasers(); ?>
		</div>
		<?php
		self::enqueue_import_page_script( $session_id, $step );
	}

	private static function render_step_tab( $step_num, $label, $current_step ) {
		$active = ( (int) $current_step === (int) $step_num );
		?>
		<span class="um-export-tab-btn<?php echo $active ? ' is-active' : ''; ?>" aria-current="<?php echo $active ? 'step' : 'false'; ?>">
			<?php echo esc_html( $label ); ?>
		</span>
		<?php
	}

	/**
	 * @param string     $notice
	 * @param array|null $results
	 * @param array|null $session
	 */
	private static function render_notice( $notice, $results, $session ) {
		if ( $notice === 'upload_failed' ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Could not upload the CSV file. Please try again.', 'userelements-member-export-for-ultimate-member' ) . '</p></div>';
		} elseif ( $notice === 'invalid_file' ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Please upload a valid CSV file.', 'userelements-member-export-for-ultimate-member' ) . '</p></div>';
		} elseif ( $notice === 'too_many_rows' ) {
			$max = UMEF_UserImporter::MAX_ROWS;
			$total = is_array( $session ) ? (int) ( $session['total_rows'] ?? 0 ) : 0;
			echo '<div class="notice notice-error"><p>';
			echo esc_html( sprintf(
				/* translators: 1: row count in file, 2: free max rows */
				__( 'This file has %1$d data rows. The free version imports up to %2$d rows. Upgrade to Pro for unlimited imports and background jobs.', 'userelements-member-export-for-ultimate-member' ),
				$total > 0 ? $total : $max + 1,
				$max
			) );
			echo ' <a href="' . esc_url( UMEF_UPGRADE_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Upgrade to Pro', 'userelements-member-export-for-ultimate-member' ) . '</a>';
			echo '</p></div>';
		} elseif ( $notice === 'mapping_required' ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Map at least one column before continuing.', 'userelements-member-export-for-ultimate-member' ) . '</p></div>';
		} elseif ( $notice === 'match_key_required' ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'The selected match column must be mapped.', 'userelements-member-export-for-ultimate-member' ) . '</p></div>';
		} elseif ( $notice === 'complete' && is_array( $results ) ) {
			echo '<div class="notice notice-success"><p>' . esc_html__( 'Import finished.', 'userelements-member-export-for-ultimate-member' ) . '</p></div>';
		}
	}

	private static function render_step_upload() {
		?>
		<div class="um-export-section-card">
			<h2 class="um-export-section-title"><?php esc_html_e( 'Upload CSV', 'userelements-member-export-for-ultimate-member' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
				<?php wp_nonce_field( 'umef_import_upload', 'umef_import_nonce' ); ?>
				<input type="hidden" name="action" value="umef_import_upload">

				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="import_csv_file"><?php esc_html_e( 'CSV file', 'userelements-member-export-for-ultimate-member' ); ?></label></th>
						<td>
							<input type="file" name="import_csv_file" id="import_csv_file" accept=".csv,text/csv" required>
							<p class="description">
								<?php echo esc_html( sprintf(
									/* translators: %d: max rows */
									__( 'UTF-8 CSV with a header row. Free limit: %d data rows per import.', 'userelements-member-export-for-ultimate-member' ),
									UMEF_UserImporter::MAX_ROWS
								) ); ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Import mode', 'userelements-member-export-for-ultimate-member' ); ?></th>
						<td>
							<fieldset>
								<label><input type="radio" name="import_mode" value="upsert" checked> <?php esc_html_e( 'Create or update (upsert)', 'userelements-member-export-for-ultimate-member' ); ?></label><br>
								<label><input type="radio" name="import_mode" value="create"> <?php esc_html_e( 'Create only — skip existing users', 'userelements-member-export-for-ultimate-member' ); ?></label>
							</fieldset>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="import_match_key"><?php esc_html_e( 'Match existing users by', 'userelements-member-export-for-ultimate-member' ); ?></label></th>
						<td>
							<select name="import_match_key" id="import_match_key">
								<option value="user_email"><?php esc_html_e( 'Email', 'userelements-member-export-for-ultimate-member' ); ?></option>
								<option value="user_login"><?php esc_html_e( 'Username', 'userelements-member-export-for-ultimate-member' ); ?></option>
							</select>
						</td>
					</tr>
				</table>

				<p class="submit">
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Upload & continue', 'userelements-member-export-for-ultimate-member' ); ?></button>
				</p>
			</form>
		</div>
		<?php
	}

	/**
	 * @param array            $session
	 * @param string[]         $importable_fields
	 * @param UMEF_FieldMapper $mapper
	 */
	private static function render_step_mapping( array $session, array $importable_fields, UMEF_FieldMapper $mapper ) {
		$headers       = is_array( $session['headers'] ?? null ) ? $session['headers'] : [];
		$raw_headers   = is_array( $session['raw_headers'] ?? null ) ? $session['raw_headers'] : $headers;
		$column_map    = is_array( $session['column_map'] ?? null ) ? $session['column_map'] : UMEF_UserImporter::auto_map_columns( $headers );
		$sample_values = is_array( $session['sample_values'] ?? null ) ? $session['sample_values'] : [];
		$session_id    = sanitize_key( (string) ( $session['id'] ?? '' ) );
		$total_rows    = (int) ( $session['total_rows'] ?? 0 );
		?>
		<div class="um-export-section-card">
			<h2 class="um-export-section-title"><?php esc_html_e( 'Column mapping', 'userelements-member-export-for-ultimate-member' ); ?></h2>
			<p><?php echo esc_html( sprintf(
				/* translators: %d: number of data rows */
				_n( '%d data row detected.', '%d data rows detected.', $total_rows, 'userelements-member-export-for-ultimate-member' ),
				$total_rows
			) ); ?></p>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'umef_import_mapping', 'umef_import_nonce' ); ?>
				<input type="hidden" name="action" value="umef_import_mapping">
				<input type="hidden" name="session_id" value="<?php echo esc_attr( $session_id ); ?>">

				<table class="widefat striped umef-import-mapping-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'CSV column', 'userelements-member-export-for-ultimate-member' ); ?></th>
							<th><?php esc_html_e( 'Sample', 'userelements-member-export-for-ultimate-member' ); ?></th>
							<th><?php esc_html_e( 'Import to field', 'userelements-member-export-for-ultimate-member' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $headers as $index => $header ) : ?>
							<?php
							$display  = isset( $raw_headers[ $index ] ) ? (string) $raw_headers[ $index ] : $header;
							$selected = $column_map[ $header ] ?? '';
							$sample   = $sample_values[ $header ] ?? '';
							?>
							<tr>
								<td><code><?php echo esc_html( $display ); ?></code></td>
								<td><span class="description"><?php
									if ( $sample === '' ) {
										echo '—';
									} else {
										$shown = strlen( $sample ) > 40 ? substr( $sample, 0, 37 ) . '…' : $sample;
										echo esc_html( $shown );
									}
								?></span></td>
								<td>
									<select name="column_map[<?php echo esc_attr( $header ); ?>]">
										<option value=""><?php esc_html_e( '— Do not import —', 'userelements-member-export-for-ultimate-member' ); ?></option>
										<?php foreach ( $importable_fields as $field_key ) : ?>
											<option value="<?php echo esc_attr( $field_key ); ?>" <?php selected( $selected, $field_key ); ?>>
												<?php echo esc_html( $mapper->get_label( $field_key ) . ' (' . $field_key . ')' ); ?>
											</option>
										<?php endforeach; ?>
									</select>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>

				<div class="umef-import-step-actions">
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Continue to preview', 'userelements-member-export-for-ultimate-member' ); ?></button>
					<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=userelements-member-import' ) ); ?>"><?php esc_html_e( 'Start over', 'userelements-member-export-for-ultimate-member' ); ?></a>
				</div>
			</form>
		</div>
		<?php
	}

	/**
	 * @param array  $session
	 * @param string $session_id
	 */
	private static function render_step_run( array $session, $session_id ) {
		$mode       = (string) ( $session['mode'] ?? 'upsert' );
		$match_key  = (string) ( $session['match_key'] ?? 'user_email' );
		$total_rows = (int) ( $session['total_rows'] ?? 0 );
		$results    = is_array( $session['last_result'] ?? null ) ? $session['last_result'] : null;
		$options    = is_array( $session['import_options'] ?? null ) ? $session['import_options'] : [];
		?>
		<div class="um-export-section-card">
			<h2 class="um-export-section-title"><?php esc_html_e( 'Preview & import', 'userelements-member-export-for-ultimate-member' ); ?></h2>

			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'File', 'userelements-member-export-for-ultimate-member' ); ?></th>
					<td><code><?php echo esc_html( basename( (string) ( $session['file_name'] ?? '' ) ) ); ?></code></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Rows', 'userelements-member-export-for-ultimate-member' ); ?></th>
					<td><?php echo esc_html( (string) $total_rows ); ?></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Mode', 'userelements-member-export-for-ultimate-member' ); ?></th>
					<td><?php echo esc_html( $mode === 'create' ? __( 'Create only', 'userelements-member-export-for-ultimate-member' ) : __( 'Create or update', 'userelements-member-export-for-ultimate-member' ) ); ?></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Match by', 'userelements-member-export-for-ultimate-member' ); ?></th>
					<td><?php echo esc_html( $match_key === 'user_login' ? __( 'Username', 'userelements-member-export-for-ultimate-member' ) : __( 'Email', 'userelements-member-export-for-ultimate-member' ) ); ?></td>
				</tr>
			</table>

			<p>
				<button type="button" class="button" id="umef-import-preview-btn"><?php esc_html_e( 'Dry-run preview (first 25 rows)', 'userelements-member-export-for-ultimate-member' ); ?></button>
			</p>
			<div id="umef-import-preview-output" class="umef-import-preview-table"></div>

			<?php if ( is_array( $results ) ) : ?>
				<h3><?php esc_html_e( 'Import results', 'userelements-member-export-for-ultimate-member' ); ?></h3>
				<div class="umef-import-results-summary">
					<div class="umef-import-stat"><strong><?php echo esc_html( (string) ( $results['created'] ?? 0 ) ); ?></strong><?php esc_html_e( 'Created', 'userelements-member-export-for-ultimate-member' ); ?></div>
					<div class="umef-import-stat"><strong><?php echo esc_html( (string) ( $results['updated'] ?? 0 ) ); ?></strong><?php esc_html_e( 'Updated', 'userelements-member-export-for-ultimate-member' ); ?></div>
					<div class="umef-import-stat"><strong><?php echo esc_html( (string) ( $results['skipped'] ?? 0 ) ); ?></strong><?php esc_html_e( 'Skipped / errors', 'userelements-member-export-for-ultimate-member' ); ?></div>
				</div>
				<?php if ( ! empty( $results['errors'] ) && is_array( $results['errors'] ) ) : ?>
					<ul class="umef-import-error-list">
						<?php foreach ( array_slice( $results['errors'], 0, 50 ) as $error ) : ?>
							<li><?php echo esc_html( sprintf( __( 'Row %1$d: %2$s', 'userelements-member-export-for-ultimate-member' ), (int) ( $error['row'] ?? 0 ), (string) ( $error['message'] ?? '' ) ) ); ?></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
				<div class="umef-import-step-actions">
					<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=userelements-member-import' ) ); ?>"><?php esc_html_e( 'Start new import', 'userelements-member-export-for-ultimate-member' ); ?></a>
				</div>
			<?php else : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'umef_import_run', 'umef_import_nonce' ); ?>
					<input type="hidden" name="action" value="umef_import_run">
					<input type="hidden" name="session_id" value="<?php echo esc_attr( $session_id ); ?>">

					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Options', 'userelements-member-export-for-ultimate-member' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="skip_blank_updates" value="1" <?php checked( ! isset( $options['skip_blank_updates'] ) || ! empty( $options['skip_blank_updates'] ) ); ?>>
									<?php esc_html_e( 'On update, skip blank CSV cells', 'userelements-member-export-for-ultimate-member' ); ?>
								</label>
							</td>
						</tr>
					</table>

					<div class="umef-import-step-actions">
						<button type="submit" class="button button-primary" onclick="return confirm('<?php echo esc_js( __( 'Run import now? This will create or update users in your database.', 'userelements-member-export-for-ultimate-member' ) ); ?>');">
							<?php esc_html_e( 'Run import now', 'userelements-member-export-for-ultimate-member' ); ?>
						</button>
						<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=userelements-member-import&step=2&session=' . rawurlencode( $session_id ) ) ); ?>"><?php esc_html_e( 'Back to mapping', 'userelements-member-export-for-ultimate-member' ); ?></a>
					</div>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}

	private static function render_pro_teasers() {
		?>
		<div class="um-pro-teaser">
			<div>
				<strong><?php esc_html_e( 'Pro import features', 'userelements-member-export-for-ultimate-member' ); ?><span class="um-pro-badge"><?php esc_html_e( 'Pro', 'userelements-member-export-for-ultimate-member' ); ?></span></strong>
				<p><?php esc_html_e( 'Unlimited rows, background jobs, match by user ID, per-field update rules, import presets, selective field update modes, and password-reset emails.', 'userelements-member-export-for-ultimate-member' ); ?></p>
			</div>
			<a class="button button-secondary" href="<?php echo esc_url( UMEF_UPGRADE_URL ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Upgrade to Pro', 'userelements-member-export-for-ultimate-member' ); ?></a>
		</div>
		<?php
	}

	private static function enqueue_import_page_script( $session_id, $step ) {
		if ( (int) $step !== 3 ) {
			return;
		}
		$ajax_url = admin_url( 'admin-ajax.php' );
		$nonce    = wp_create_nonce( 'umef_import_ajax' );
		?>
		<script>
		(function () {
			var previewBtn = document.getElementById('umef-import-preview-btn');
			var previewOutput = document.getElementById('umef-import-preview-output');
			if (!previewBtn || !previewOutput) return;
			previewBtn.addEventListener('click', function () {
				previewBtn.disabled = true;
				previewOutput.innerHTML = '<p><?php echo esc_js( __( 'Running dry-run preview…', 'userelements-member-export-for-ultimate-member' ) ); ?></p>';
				var body = new URLSearchParams();
				body.append('action', 'umef_import_preview');
				body.append('nonce', <?php echo wp_json_encode( $nonce ); ?>);
				body.append('session_id', <?php echo wp_json_encode( (string) $session_id ); ?>);
				fetch(<?php echo wp_json_encode( $ajax_url ); ?>, {
					method: 'POST',
					credentials: 'same-origin',
					headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
					body: body.toString()
				}).then(function (r) { return r.json(); }).then(function (res) {
					previewBtn.disabled = false;
					if (!res || !res.success) {
						previewOutput.innerHTML = '<p class="umef-import-error-list">' + (res && res.data ? res.data : '<?php echo esc_js( __( 'Preview failed.', 'userelements-member-export-for-ultimate-member' ) ); ?>') + '</p>';
						return;
					}
					previewOutput.innerHTML = res.data.html || '';
				}).catch(function () {
					previewBtn.disabled = false;
					previewOutput.innerHTML = '<p class="umef-import-error-list"><?php echo esc_js( __( 'Preview request failed.', 'userelements-member-export-for-ultimate-member' ) ); ?></p>';
				});
			});
		})();
		</script>
		<?php
	}
}
