<?php
/**
 * Plugin Name:       Spraynt SEO Mapper
 * Description:       Bulk update Yoast SEO Meta Titles and Descriptions via CSV upload using Page URL as the identifier. Includes Simulation Mode.
 * Version:           1.0.0
 * Author:            spraynttech
 * Author URI:        https://spraynt.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       spraynt-seo-mapper
 */

// Prevent direct access to the file for security
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SPRAYNT_SEO_Mapper {

	private $page_slug  = 'spraynt-seo-mapper';
	private $capability = 'manage_options';

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_admin_menu_ssm' ) );
	}

	/**
	 * Add the menu item to the admin sidebar
	 */
	public function add_admin_menu_ssm() {
		add_menu_page(
			'Yoast SEO Mapper',
			'Yoast SEO Mapper',
			$this->capability,
			$this->page_slug,
			array( $this, 'render_admin_page_ssm' ),
			'dashicons-database-import',
			99
		);
	}

	/**
	 * Main render function that handles the logic flow
	 */
	public function render_admin_page_ssm() {
		// Verify user permissions before rendering
		if ( ! current_user_can( $this->capability ) ) {
			return;
		}

		echo '<div class="wrap">';
		echo '<h1>' . esc_html__( 'SPRAYNT SEO MAPPER', 'spraynt-seo-mapper' ) . '</h1>';

		// Identify the action safely
		$action = isset( $_POST['ysm_action'] ) ? sanitize_text_field( wp_unslash( $_POST['ysm_action'] ) ) : '';

		// State 3: Process the CSV (Action: Process)
		if ( 'process_csv' === $action ) {
			// FIX: Nonce verification for processing
			check_admin_referer( 'ysm_process_nonce', 'ysm_nonce' );
			$this->process_csv_ssm();
		}
		// State 2: Preview and Map (Action: Upload)
		elseif ( 'upload_csv' === $action ) {
			// FIX: Nonce verification for upload
			check_admin_referer( 'ysm_upload_nonce', 'ysm_nonce' );
			$this->render_mapping_ui();
		}
		// State 1: Initial Upload Form
		else {
			$this->render_upload_ui_ssm();
		}

		echo '</div>';
	}

	/**
	 * Step 1: Render the File Upload UI
	 */
	private function render_upload_ui_ssm() {
		?>
		<div class="card" style="max-width: 600px; margin-top: 20px; padding: 20px;">
			<h3><?php esc_html_e( 'Step 1: Upload CSV', 'spraynt-seo-mapper' ); ?></h3>
			<p><?php esc_html_e( 'Upload a CSV file containing the Page URLs and the new SEO data.', 'spraynt-seo-mapper' ); ?></p>
			<form method="post" enctype="multipart/form-data">
				<?php wp_nonce_field( 'ysm_upload_nonce', 'ysm_nonce' ); ?>
				<input type="hidden" name="ysm_action" value="upload_csv">
				<p>
					<input type="file" name="csv_file" accept=".csv" required>
				</p>
				<p class="submit">
					<input type="submit" class="button button-primary" value="<?php esc_attr_e( 'Upload and Preview', 'spraynt-seo-mapper' ); ?>">
				</p>
			</form>
		</div>
		<?php
	}

	/**
	 * Step 2: Render the Preview Table and Mapping Dropdowns
	 */
	private function render_mapping_ui_ssm() {
		// Ensure this request was intended (nonce verification)
		check_admin_referer( 'ysm_upload_nonce', 'ysm_nonce' );

		if ( empty( $_FILES['csv_file']['tmp_name'] ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Please upload a valid CSV file.', 'spraynt-seo-mapper' ) . '</p></div>';
			$this->render_upload_ui_ssm();
			return;
		}

		$file_name = isset( $_FILES['csv_file']['name'] ) ? sanitize_file_name( wp_unslash( $_FILES['csv_file']['name'] ) ) : '';
		$file_ext  = strtolower( pathinfo( $file_name, PATHINFO_EXTENSION ) );

		if ( ! in_array( $file_ext, array( 'csv' ), true ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Error: Only CSV files are supported.', 'spraynt-seo-mapper' ) . '</p></div>';
			$this->render_upload_ui_ssm();
			return;
		}

		$upload_dir = wp_upload_dir();

		require_once ABSPATH . 'wp-admin/includes/file.php';

		$overrides = array(
			'test_form' => false,
			'mimes'     => array( 'csv' => 'text/csv' ),
		);

		$move = wp_handle_upload( $_FILES['csv_file'], $overrides );

		if ( isset( $move['error'] ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Failed to save uploaded file: ', 'spraynt-seo-mapper' ) . esc_html( $move['error'] ) . '</p></div>';
			return;
		}

		$target_file = isset( $move['file'] ) ? $move['file'] : '';
		if ( empty( $target_file ) || ! file_exists( $target_file ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Failed to locate uploaded file after upload.', 'spraynt-seo-mapper' ) . '</p></div>';
			return;
		}

		$filename = basename( $target_file );

		$rows = array();

		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		if ( ! WP_Filesystem() ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Failed to initialize filesystem for reading uploaded file.', 'spraynt-seo-mapper' ) . '</p></div>';
			return;
		}

		global $wp_filesystem;
		$contents = $wp_filesystem->get_contents( $target_file );
		if ( $contents === false ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Failed to read uploaded file.', 'spraynt-seo-mapper' ) . '</p></div>';
			return;
		}

		$lines = preg_split( '/\r\n|\n|\r/', $contents );
		$row_count = 0;
		$first_line = isset( $lines[0] ) ? $lines[0] : '';
		$delimiter = ( substr_count( (string) $first_line, ';' ) > substr_count( (string) $first_line, ',' ) ) ? ';' : ',';

		foreach ( $lines as $line ) {
			if ( $row_count >= 6 ) {
				break;
			}
			if ( trim( $line ) === '' ) {
				continue;
			}
			$data = str_getcsv( $line, $delimiter );
			if ( is_array( $data ) ) {
				$rows[] = $data;
				$row_count++;
			}
		}

		if ( empty( $rows ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'The CSV file appears to be empty.', 'spraynt-seo-mapper' ) . '</p></div>';
			return;
		}

		$headers = $rows[0];
		?>
		<h3><?php esc_html_e( 'Step 2: Map Columns', 'spraynt-seo-mapper' ); ?></h3>

		<h4><?php esc_html_e( 'CSV Preview (First 5 Rows)', 'spraynt-seo-mapper' ); ?></h4>
		<table class="widefat fixed striped" style="margin-bottom: 20px;">
			<thead>
				<tr>
					<?php foreach ( $headers as $header ) : ?>
						<th><?php echo esc_html( $header ); ?></th>
					<?php endforeach; ?>
				</tr>
			</thead>
			<tbody>
				<?php for ( $i = 1; $i < count( $rows ); $i++ ) : ?>
					<tr>
						<?php foreach ( $rows[ $i ] as $cell ) : ?>
							<td><?php echo esc_html( substr( $cell, 0, 50 ) ) . ( strlen( $cell ) > 50 ? '...' : '' ); ?></td>
						<?php endforeach; ?>
					</tr>
				<?php endfor; ?>
			</tbody>
		</table>

		<form method="post">
			<?php wp_nonce_field( 'ysm_process_nonce', 'ysm_nonce' ); ?>
			<input type="hidden" name="ysm_action" value="process_csv">
			<input type="hidden" name="csv_filepath" value="<?php echo esc_attr( $target_file ); ?>">

			<div class="card" style="padding: 20px; margin-top: 20px;">
				<h4><?php esc_html_e( 'Column Mapping', 'spraynt-seo-mapper' ); ?></h4>
				<table class="form-table">
					<tr>
						<th scope="row"><label for="map_url"><?php esc_html_e( 'Page URL (Required)', 'spraynt-seo-mapper' ); ?></label></th>
						<td>
							<select name="map_url" id="map_url" required>
								<option value=""><?php esc_html_e( '-- Select Column --', 'spraynt-seo-mapper' ); ?></option>
								<?php foreach ( $headers as $index => $header ) : ?>
									<option value="<?php echo (int) $index; ?>"><?php echo esc_html( $header ); ?></option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="map_title"><?php esc_html_e( 'New SEO Title', 'spraynt-seo-mapper' ); ?></label></th>
						<td>
							<select name="map_title" id="map_title">
								<option value="-1"><?php esc_html_e( '-- Skip --', 'spraynt-seo-mapper' ); ?></option>
								<?php foreach ( $headers as $index => $header ) : ?>
									<option value="<?php echo (int) $index; ?>"><?php echo esc_html( $header ); ?></option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="map_desc"><?php esc_html_e( 'New Meta Description', 'spraynt-seo-mapper' ); ?></label></th>
						<td>
							<select name="map_desc" id="map_desc">
								<option value="-1"><?php esc_html_e( '-- Skip --', 'spraynt-seo-mapper' ); ?></option>
								<?php foreach ( $headers as $index => $header ) : ?>
									<option value="<?php echo (int) $index; ?>"><?php echo esc_html( $header ); ?></option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
				</table>

				<h4><?php esc_html_e( 'Simulation Mode', 'spraynt-seo-mapper' ); ?></h4>
				<label>
					<input type="checkbox" name="simulation_mode" value="1" checked>
					<strong><?php esc_html_e( 'Enable Simulation Mode', 'spraynt-seo-mapper' ); ?></strong>
				</label>
				<p class="submit">
					<input type="submit" class="button button-primary" value="<?php esc_attr_e( 'Run Update', 'spraynt-seo-mapper' ); ?>">
				</p>
			</div>
		</form>
		<?php
	}

	/**
	 * Step 3: Process the CSV and Output Results
	 */
	private function process_csv_ssm() {
		// Verify nonce for processing requests
		check_admin_referer( 'ysm_process_nonce', 'ysm_nonce' );

		$file_path = isset( $_POST['csv_filepath'] ) ? sanitize_text_field( wp_unslash( $_POST['csv_filepath'] ) ) : '';
		$upload_dir = wp_upload_dir();
		$real_base = realpath( $upload_dir['basedir'] );
		$real_file = $file_path ? realpath( $file_path ) : false;
		if ( $real_file === false || $real_base === false || strpos( $real_file, $real_base ) !== 0 ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Temporary file not found.', 'spraynt-seo-mapper' ) . '</p></div>';
			return;
		}

		if ( ! file_exists( $file_path ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Temporary file not found.', 'spraynt-seo-mapper' ) . '</p></div>';
			return;
		}

		$map_url   = isset( $_POST['map_url'] ) ? (int) $_POST['map_url'] : -1;
		$map_title = isset( $_POST['map_title'] ) ? (int) $_POST['map_title'] : -1;
		$map_desc  = isset( $_POST['map_desc'] ) ? (int) $_POST['map_desc'] : -1;
		$is_sim    = isset( $_POST['simulation_mode'] );

		echo '<h3>' . ( $is_sim ? esc_html__( 'Simulation Report', 'spraynt-seo-mapper' ) : esc_html__( 'Update Results', 'spraynt-seo-mapper' ) ) . '</h3>';
		echo '<table class="widefat fixed striped"><thead><tr><th>URL</th><th>Post ID</th><th>Title</th><th>Desc</th><th>Status</th></tr></thead><tbody>';

		$success_count = 0;
		$row_index     = 0;

		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		if ( ! WP_Filesystem() ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Failed to initialize filesystem for reading uploaded file.', 'spraynt-seo-mapper' ) . '</p></div>';
			return;
		}

		global $wp_filesystem;
		$contents = $wp_filesystem->get_contents( $file_path );
		if ( $contents !== false ) {
			$lines = preg_split( '/\r\n|\n|\r/', $contents );
			$first_line = isset( $lines[0] ) ? $lines[0] : '';
			$delimiter = ( substr_count( (string) $first_line, ';' ) > substr_count( (string) $first_line, ',' ) ) ? ';' : ',';

			foreach ( $lines as $index => $line ) {
				if ( trim( $line ) === '' ) {
					continue;
				}
				$data = str_getcsv( $line, $delimiter );

				if ( 0 === $row_index ) {
					$row_index++;
					continue;
				}

				if ( ! isset( $data[ $map_url ] ) ) {
					$row_index++;
					continue;
				}

				$raw_url    = trim( $data[ $map_url ] );
				$post_id    = url_to_postid( $raw_url );
				$new_title  = ( $map_title > -1 && isset( $data[ $map_title ] ) ) ? sanitize_text_field( $data[ $map_title ] ) : '';
				$new_desc   = ( $map_desc > -1 && isset( $data[ $map_desc ] ) ) ? sanitize_text_field( $data[ $map_desc ] ) : '';
				$row_style  = ( 0 === $post_id ) ? 'style="background-color: #ffebee;"' : '';
				$status_msg = ( 0 === $post_id ) ? '<span style="color: #c00;"><strong>Not Found</strong></span>' : ( $is_sim ? 'Simulated' : 'Updated' );

				if ( $post_id > 0 && ! $is_sim ) {
					if ( $map_title > -1 ) {
						update_post_meta( $post_id, '_yoast_wpseo_title', $new_title );
					}
					if ( $map_desc > -1 ) {
						update_post_meta( $post_id, '_yoast_wpseo_metadesc', $new_desc );
					}
					$success_count++;
				}

				echo '<tr ' . esc_attr( $row_style ) . '><td>'
   . esc_html( $raw_url )
   . '</td><td>'
   . ( $post_id > 0 ? (int) $post_id : '-' )
   . '</td><td>'
   . esc_html( $new_title )
   . '</td><td>'
   . esc_html( $new_desc )
   . '</td><td>'
   . wp_kses_post( $status_msg )
   . '</td></tr>';

				$row_index++;
			}
		}

		echo '</tbody></table>';
		if ( function_exists( 'wp_delete_file' ) ) {
			wp_delete_file( $file_path );
		}
		echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=' . $this->page_slug ) ) . '" class="button">' . esc_html__( 'Start Over', 'spraynt-seo-mapper' ) . '</a></p>';
	}
}

new SPRAYNT_SEO_Mapper();?>
