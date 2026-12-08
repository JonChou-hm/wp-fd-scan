<?php
/**
 * Reviews → Import / Export: reviews in and out as CSV.
 *
 * @package Wholefeed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * CSV columns, in export order, with a description for the help table.
 *
 * @return array<string, string>
 */
function wholefeed_csv_columns() {

	return array(
		'reviewer_name' => __( 'Reviewer name. Required.', 'wholefeed-customer-reviews' ),
		'review_date'   => __( 'Date, preferably YYYY-MM-DD. DD/MM/YYYY and "August 2026" also work. Optional.', 'wholefeed-customer-reviews' ),
		'rating'        => __( 'Required. 1 to 5, or a fraction such as 4/5 or 8/10, which is converted to stars.', 'wholefeed-customer-reviews' ),
		'review_text'   => __( 'The review, exactly as written. Line breaks are kept.', 'wholefeed-customer-reviews' ),
		'source'        => __( 'google, facebook, trustpilot, yelp, productreview, direct or other. A platform name such as "Google" also works; an unknown name becomes "Other" with that name as its label. Blank means direct.', 'wholefeed-customer-reviews' ),
		'source_label'  => __( 'Platform name shown on the badge when source is "other". Optional.', 'wholefeed-customer-reviews' ),
		'review_url'    => __( 'Link to the original review. Optional.', 'wholefeed-customer-reviews' ),
		'categories'    => __( 'Category names separated by | (vertical bar), e.g. Mortgages|Insurance. Created if they do not exist. Optional.', 'wholefeed-customer-reviews' ),
		'pinned'        => __( 'yes to pin the review to the top. Blank means no.', 'wholefeed-customer-reviews' ),
		'display'       => __( 'yes or no. Blank means yes. "no" needs a hidden_reason; without one the review is imported as shown.', 'wholefeed-customer-reviews' ),
		'hidden_reason' => __( 'Why the review is hidden, when display is "no": spam, abusive, personal, unrelated or duplicate. A review can never be hidden for its rating.', 'wholefeed-customer-reviews' ),
		'status'        => __( 'publish or draft. Blank means publish.', 'wholefeed-customer-reviews' ),
	);
}

/**
 * Header aliases accepted on import (normalised: lower-case, underscores).
 *
 * @return array<string, string> alias => canonical column
 */
function wholefeed_csv_aliases() {

	return array(
		'name'          => 'reviewer_name',
		'reviewer'      => 'reviewer_name',
		'author'        => 'reviewer_name',
		'date'          => 'review_date',
		'stars'         => 'rating',
		'score'         => 'rating',
		'text'          => 'review_text',
		'review'        => 'review_text',
		'comment'       => 'review_text',
		'body'          => 'review_text',
		'platform'      => 'source',
		'url'           => 'review_url',
		'link'          => 'review_url',
		'visible'       => 'display',
		'show'          => 'display',
		'shown'         => 'display',
		'category'      => 'categories',
		'tags'          => 'categories',
		'service'       => 'categories',
		'pin'           => 'pinned',
		'featured'      => 'pinned',
		'reason'        => 'hidden_reason',
		'hide_reason'   => 'hidden_reason',
	);
}

/* ------------------------------------------------------------------
 * Menu and page
 * ---------------------------------------------------------------- */

/**
 * Add "Import / Export" under the Reviews menu.
 */
function wholefeed_add_import_export_page() {

	add_submenu_page(
		'edit.php?post_type=wholefeed_review',
		__( 'Import / Export Reviews', 'wholefeed-customer-reviews' ),
		__( 'Import / Export', 'wholefeed-customer-reviews' ),
		'manage_options',
		'wholefeed-import-export',
		'wholefeed_render_import_export_page'
	);
}
add_action( 'admin_menu', 'wholefeed_add_import_export_page', 11 );

/**
 * Render the page.
 */
function wholefeed_render_import_export_page() {

	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$result_key = 'wholefeed_import_result_' . get_current_user_id();
	$result     = get_transient( $result_key );

	if ( $result ) {
		delete_transient( $result_key );
	}
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Import / Export Reviews', 'wholefeed-customer-reviews' ); ?></h1>

		<?php if ( is_array( $result ) ) : ?>
			<?php if ( ! empty( $result['fatal'] ) ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( $result['fatal'] ); ?></p></div>
			<?php else : ?>
				<div class="notice notice-success">
					<p>
						<?php
						echo esc_html(
							sprintf(
								/* translators: 1: imported count, 2: duplicate count, 3: error count */
								__( 'Import finished: %1$d reviews imported, %2$d skipped as duplicates, %3$d rows with errors.', 'wholefeed-customer-reviews' ),
								(int) $result['imported'],
								(int) $result['duplicates'],
								(int) $result['error_count']
							)
						);
						?>
					</p>
					<?php if ( ! empty( $result['errors'] ) ) : ?>
						<ul style="margin-left:1.5em;list-style:disc;">
							<?php foreach ( $result['errors'] as $line ) : ?>
								<li><?php echo esc_html( $line ); ?></li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</div>
			<?php endif; ?>
		<?php endif; ?>

		<h2><?php esc_html_e( 'Export', 'wholefeed-customer-reviews' ); ?></h2>
		<p><?php esc_html_e( 'Download every review, including hidden ones and drafts, as a CSV file. Use it as a backup, to edit in a spreadsheet, or to move to another site.', 'wholefeed-customer-reviews' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="wholefeed_export">
			<?php wp_nonce_field( 'wholefeed_export' ); ?>
			<?php submit_button( __( 'Download CSV', 'wholefeed-customer-reviews' ), 'secondary', 'submit', false ); ?>
		</form>

		<hr style="margin: 28px 0;">

		<h2><?php esc_html_e( 'Import', 'wholefeed-customer-reviews' ); ?></h2>
		<p>
			<?php esc_html_e( 'Upload a CSV with a header row. Only reviewer_name and rating are required. Each row becomes a new review; nothing existing is modified.', 'wholefeed-customer-reviews' ); ?>
			<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=wholefeed_csv_template' ), 'wholefeed_csv_template' ) ); ?>"><?php esc_html_e( 'Download a template', 'wholefeed-customer-reviews' ); ?></a>
		</p>
		<p class="description" style="max-width: 760px;">
			<?php
			echo wp_kses_post(
				sprintf(
					/* translators: %s: link to the Google import page */
					__( 'Have a Google Business Profile? You can also connect it and import every Google review directly, using your own Google Cloud project: see %s. It is optional and off until you set it up.', 'wholefeed-customer-reviews' ),
					'<a href="' . esc_url( admin_url( 'edit.php?post_type=wholefeed_review&page=wholefeed-google' ) ) . '">' . esc_html__( 'Reviews → Google import', 'wholefeed-customer-reviews' ) . '</a>'
				)
			);
			?>
		</p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" class="if-reviews-once">
			<input type="hidden" name="action" value="wholefeed_import">
			<?php wp_nonce_field( 'wholefeed_import' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="wholefeed_csv"><?php esc_html_e( 'CSV file', 'wholefeed-customer-reviews' ); ?></label></th>
					<td><input type="file" id="wholefeed_csv" name="wholefeed_csv" accept=".csv,text/csv,text/plain" required></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Duplicates', 'wholefeed-customer-reviews' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="skip_duplicates" value="1" checked>
							<?php esc_html_e( 'Skip rows that match an existing review (same name, date and text)', 'wholefeed-customer-reviews' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'Lets you re-import a corrected file without creating copies.', 'wholefeed-customer-reviews' ); ?></p>
					</td>
				</tr>
			</table>
			<?php submit_button( __( 'Import reviews', 'wholefeed-customer-reviews' ) ); ?>
		</form>

		<h3><?php esc_html_e( 'Columns', 'wholefeed-customer-reviews' ); ?></h3>
		<table class="widefat striped" style="max-width: 900px;">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Header', 'wholefeed-customer-reviews' ); ?></th>
					<th><?php esc_html_e( 'Content', 'wholefeed-customer-reviews' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( wholefeed_csv_columns() as $column => $help ) : ?>
					<tr>
						<td><code><?php echo esc_html( $column ); ?></code></td>
						<td><?php echo esc_html( $help ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<p class="description" style="max-width: 900px;">
			<?php esc_html_e( 'Column order does not matter, and common alternatives such as "name", "date", "stars", "text" and "platform" are recognised. Ratings above 5 are read as a mark out of 10 (or out of 100 above 10). Ambiguous dates such as 07/05/2025 are read day first.', 'wholefeed-customer-reviews' ); ?>
		</p>
	</div>
	<?php
}

/* ------------------------------------------------------------------
 * Export
 * ---------------------------------------------------------------- */

/**
 * Stream all reviews as CSV.
 */
function wholefeed_handle_export() {

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to export reviews.', 'wholefeed-customer-reviews' ) );
	}

	check_admin_referer( 'wholefeed_export' );

	wholefeed_send_csv_headers( 'if-reviews-' . wp_date( 'Y-m-d' ) . '.csv' );

	$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen

	wholefeed_write_csv( $out );

	fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
	exit;
}
add_action( 'admin_post_wholefeed_export', 'wholefeed_handle_export' );

/**
 * Write every review as CSV rows to an open stream.
 *
 * @param resource $out Writable stream.
 */
function wholefeed_write_csv( $out ) {

	$ids = get_posts(
		array(
			'post_type'      => 'wholefeed_review',
			'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'orderby'        => 'date',
			'order'          => 'DESC',
			'no_found_rows'  => true,
		)
	);

	update_meta_cache( 'post', $ids );

	fputcsv( $out, array_keys( wholefeed_csv_columns() ), ',', '"', '' );

	foreach ( $ids as $id ) {

		$display = get_post_meta( $id, '_wholefeed_display_on_website', true );
		$source  = (string) get_post_meta( $id, '_wholefeed_source', true );
		$terms   = get_the_terms( $id, 'wholefeed_review_category' );

		$row = array(
			'reviewer_name' => get_post_meta( $id, '_wholefeed_reviewer_name', true ),
			'review_date'   => get_post_meta( $id, '_wholefeed_review_date', true ),
			'rating'        => (int) get_post_meta( $id, '_wholefeed_rating', true ),
			'review_text'   => get_post_meta( $id, '_wholefeed_review_text', true ),
			'source'        => '' === $source ? 'direct' : $source,
			'source_label'  => get_post_meta( $id, '_wholefeed_source_label', true ),
			'review_url'    => get_post_meta( $id, '_wholefeed_review_url', true ),
			'categories'    => is_array( $terms ) ? implode( '|', wp_list_pluck( $terms, 'name' ) ) : '',
			'pinned'        => ( '1' === get_post_meta( $id, '_wholefeed_pinned', true ) ) ? 'yes' : 'no',
			'display'       => ( '' === $display || '1' === $display ) ? 'yes' : 'no',
			'hidden_reason' => wholefeed_hidden_reason( $id ),
			'status'        => get_post_status( $id ),
		);

		fputcsv( $out, array_map( 'wholefeed_csv_cell', $row ), ',', '"', '' );
	}
}

/**
 * Download a one-row template.
 */
function wholefeed_handle_csv_template() {

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to do that.', 'wholefeed-customer-reviews' ) );
	}

	check_admin_referer( 'wholefeed_csv_template' );

	wholefeed_send_csv_headers( 'wholefeed-template.csv' );

	$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen

	fputcsv( $out, array_keys( wholefeed_csv_columns() ), ',', '"', '' );
	fputcsv( $out, array( 'Alex T', '2026-08-14', '5', 'Clear advice and quick to respond.', 'google', '', 'https://www.google.com/maps/place/example', 'Mortgages', 'yes', 'yes', '', 'publish' ), ',', '"', '' );
	fputcsv( $out, array( 'Sam Lee', '2026-06-02', '8/10', 'Very helpful through a complicated process.', 'Tripadvisor', '', '', 'Insurance|Mortgages', '', 'yes', '', 'publish' ), ',', '"', '' );

	fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
	exit;
}
add_action( 'admin_post_wholefeed_csv_template', 'wholefeed_handle_csv_template' );

/**
 * Headers for a CSV download, with a UTF-8 BOM so Excel reads accents.
 *
 * @param string $filename Download name.
 */
function wholefeed_send_csv_headers( $filename ) {

	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $filename ) . '"' );
	echo "\xEF\xBB\xBF";
}

/**
 * Neutralise spreadsheet formula injection: a cell starting with =, +, -
 * or @ would otherwise be executed by Excel or Sheets when opened.
 *
 * @param mixed $value Cell value.
 * @return string
 */
function wholefeed_csv_cell( $value ) {

	$value = (string) $value;

	$first = ltrim( $value, " \n" );

	if ( '' !== $first && in_array( $first[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
		return "'" . $value;
	}

	return $value;
}

/* ------------------------------------------------------------------
 * Import
 * ---------------------------------------------------------------- */

/**
 * Handle the upload, create reviews, store a summary, redirect back.
 */
function wholefeed_handle_import() {

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to import reviews.', 'wholefeed-customer-reviews' ) );
	}

	check_admin_referer( 'wholefeed_import' );

	$result = wholefeed_import_csv_upload(
		isset( $_FILES['wholefeed_csv'] ) ? $_FILES['wholefeed_csv'] : null, // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- validated in the function.
		! empty( $_POST['skip_duplicates'] )
	);

	set_transient( 'wholefeed_import_result_' . get_current_user_id(), $result, 5 * MINUTE_IN_SECONDS );

	wp_safe_redirect( admin_url( 'edit.php?post_type=wholefeed_review&page=wholefeed-import-export&imported=1' ) );
	exit;
}
add_action( 'admin_post_wholefeed_import', 'wholefeed_handle_import' );

/**
 * Validate an uploaded CSV and import it.
 *
 * @param array|null $file            One entry of $_FILES.
 * @param bool       $skip_duplicates Skip rows matching existing reviews.
 * @return array Summary: fatal | imported, duplicates, error_count, errors.
 */
function wholefeed_import_csv_upload( $file, $skip_duplicates ) {

	if ( ! is_array( $file ) || ! isset( $file['error'] ) || UPLOAD_ERR_OK !== (int) $file['error'] ) {
		return array( 'fatal' => __( 'No file was uploaded, or the upload failed. Check the file size limit of your server.', 'wholefeed-customer-reviews' ) );
	}

	if ( empty( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
		return array( 'fatal' => __( 'The upload could not be read.', 'wholefeed-customer-reviews' ) );
	}

	if ( (int) $file['size'] > 5 * MB_IN_BYTES ) {
		return array( 'fatal' => __( 'The file is larger than 5 MB. Split it into smaller files.', 'wholefeed-customer-reviews' ) );
	}

	$type = wp_check_filetype(
		sanitize_file_name( (string) $file['name'] ),
		array(
			'csv' => 'text/csv',
			'txt' => 'text/plain',
		)
	);

	if ( empty( $type['ext'] ) ) {
		return array( 'fatal' => __( 'Only .csv files can be imported.', 'wholefeed-customer-reviews' ) );
	}

	$handle = fopen( $file['tmp_name'], 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen

	if ( ! $handle ) {
		return array( 'fatal' => __( 'The file could not be opened.', 'wholefeed-customer-reviews' ) );
	}

	wholefeed_begin_bulk();
	$result = wholefeed_import_csv_stream( $handle, $skip_duplicates );
	wholefeed_end_bulk();

	fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

	return $result;
}

/**
 * Import reviews from an open CSV stream.
 *
 * @param resource $handle          Readable stream positioned at the start.
 * @param bool     $skip_duplicates Skip rows matching existing reviews.
 * @return array Summary.
 */
function wholefeed_import_csv_stream( $handle, $skip_duplicates ) {

	// Header line: strip a UTF-8 BOM, detect a semicolon-separated file.
	$first = fgets( $handle );

	if ( false === $first ) {
		return array( 'fatal' => __( 'The file is empty.', 'wholefeed-customer-reviews' ) );
	}

	$first     = preg_replace( '/^\xEF\xBB\xBF/', '', $first );
	$delimiter = ( substr_count( $first, ';' ) > substr_count( $first, ',' ) ) ? ';' : ',';
	$headers   = str_getcsv( $first, $delimiter, '"', '' );
	$columns   = array();
	$aliases   = wholefeed_csv_aliases();
	$known     = array_keys( wholefeed_csv_columns() );

	foreach ( $headers as $index => $header ) {

		$key = strtolower( trim( (string) $header ) );
		$key = preg_replace( '/[\s\-]+/', '_', $key );

		if ( isset( $aliases[ $key ] ) ) {
			$key = $aliases[ $key ];
		}

		if ( in_array( $key, $known, true ) && ! isset( $columns[ $key ] ) ) {
			$columns[ $key ] = $index;
		}
	}

	if ( ! isset( $columns['reviewer_name'], $columns['rating'] ) ) {
		return array( 'fatal' => __( 'The header row must include at least "reviewer_name" and "rating". Download the template to see the expected format.', 'wholefeed-customer-reviews' ) );
	}

	$existing = $skip_duplicates ? wholefeed_existing_fingerprints() : array();
	$sources  = wholefeed_get_sources();

	$imported   = 0;
	$duplicates = 0;
	$errors     = array();
	$line       = 1;
	$max_rows   = 5000;

	while ( ( $row = fgetcsv( $handle, 0, $delimiter, '"', '' ) ) !== false ) {

		$line++;

		if ( $line - 1 > $max_rows ) {
			$errors[] = sprintf(
				/* translators: %d: maximum rows */
				__( 'Stopped after %d rows. Import the rest in a second file.', 'wholefeed-customer-reviews' ),
				$max_rows
			);
			break;
		}

		// Blank line.
		if ( 1 === count( $row ) && ( null === $row[0] || '' === trim( (string) $row[0] ) ) ) {
			continue;
		}

		$get = function ( $column ) use ( $row, $columns ) {
			if ( ! isset( $columns[ $column ] ) || ! isset( $row[ $columns[ $column ] ] ) ) {
				return '';
			}
			return wholefeed_csv_uncell( (string) $row[ $columns[ $column ] ] );
		};

		$name = sanitize_text_field( $get( 'reviewer_name' ) );

		if ( '' === $name ) {
			/* translators: %d: CSV line number */
			$errors[] = sprintf( __( 'Line %d: missing reviewer name.', 'wholefeed-customer-reviews' ), $line );
			continue;
		}

		$rating = wholefeed_parse_rating( $get( 'rating' ) );

		if ( $rating < 1 ) {
			/* translators: 1: CSV line number, 2: the rating value */
			$errors[] = sprintf( __( 'Line %1$d: could not read the rating "%2$s".', 'wholefeed-customer-reviews' ), $line, $get( 'rating' ) );
			continue;
		}

		$raw_date = $get( 'review_date' );
		$date     = wholefeed_parse_date( $raw_date );

		if ( '' !== trim( $raw_date ) && '' === $date ) {
			/* translators: 1: CSV line number, 2: the date value */
			$errors[] = sprintf( __( 'Line %1$d: date "%2$s" not understood; imported without a date.', 'wholefeed-customer-reviews' ), $line, $raw_date );
		}

		$text = sanitize_textarea_field( $get( 'review_text' ) );

		list( $source_key, $source_label ) = wholefeed_resolve_source( $get( 'source' ), $sources );

		$custom_label = sanitize_text_field( $get( 'source_label' ) );

		if ( 'other' === $source_key && '' !== $custom_label ) {
			$source_label = $custom_label;
		}

		$url     = wholefeed_sanitize_url( $get( 'review_url' ) );
		$display = wholefeed_parse_yes_no( $get( 'display' ), true ) ? '1' : '0';
		$reason  = '1' === $display ? '' : wholefeed_csv_hidden_reason( $get( 'hidden_reason' ) );

		// Hidden only with an allowed reason ("reason needed" is kept as
		// it is, from a file exported by this plugin); otherwise shown.
		if ( '0' === $display && '' === $reason ) {
			$display = '1';
			/* translators: %d: CSV line number */
			$errors[] = sprintf( __( 'Line %d: display is "no" but there is no valid hidden_reason (spam, abusive, personal, unrelated or duplicate); imported as shown.', 'wholefeed-customer-reviews' ), $line );
		}
		$pinned  = wholefeed_parse_yes_no( $get( 'pinned' ), false ) ? '1' : '0';
		$status  = ( 'draft' === strtolower( trim( $get( 'status' ) ) ) ) ? 'draft' : 'publish';

		$category_names = array_values(
			array_filter(
				array_map( 'sanitize_text_field', array_map( 'trim', preg_split( '/[|;]/', $get( 'categories' ) ) ) )
			)
		);

		if ( $skip_duplicates ) {

			$fingerprint = wholefeed_review_fingerprint( $name, $date, $text );

			if ( isset( $existing[ $fingerprint ] ) ) {
				$duplicates++;
				continue;
			}

			$existing[ $fingerprint ] = true;
		}

		$post_id = wp_insert_post(
			wp_slash(
				array(
					'post_type'   => 'wholefeed_review',
					'post_status' => $status,
					'post_title'  => $name,
					'meta_input'  => array(
						'_wholefeed_reviewer_name'      => $name,
						'_wholefeed_review_date'        => $date,
						'_wholefeed_rating'             => $rating,
						'_wholefeed_review_text'        => $text,
						'_wholefeed_source'             => $source_key,
						'_wholefeed_source_label'       => 'other' === $source_key ? $source_label : '',
						'_wholefeed_review_url'         => $url,
						'_wholefeed_display_on_website' => $display,
						'_wholefeed_hidden_reason'      => $reason,
						'_wholefeed_pinned'             => $pinned,
					),
				)
			),
			true
		);

		if ( is_wp_error( $post_id ) ) {
			/* translators: 1: CSV line number, 2: error message */
			$errors[] = sprintf( __( 'Line %1$d: %2$s', 'wholefeed-customer-reviews' ), $line, $post_id->get_error_message() );
			continue;
		}

		if ( ! empty( $category_names ) ) {
			// Names are matched to existing terms or created.
			wp_set_object_terms( $post_id, $category_names, 'wholefeed_review_category' );
		}

		$imported++;
	}

	$error_count = count( $errors );

	if ( $error_count > 20 ) {
		$errors   = array_slice( $errors, 0, 20 );
		$errors[] = sprintf(
			/* translators: %d: number of further messages */
			__( '…and %d more.', 'wholefeed-customer-reviews' ),
			$error_count - 20
		);
	}

	return array(
		'imported'    => $imported,
		'duplicates'  => $duplicates,
		'error_count' => $error_count,
		'errors'      => $errors,
	);
}

/**
 * A hidden_reason cell as a reason key: the key itself or its label, in any
 * case. '' when it isn't one of the allowed reasons.
 *
 * @param string $value Cell value.
 * @return string
 */
function wholefeed_csv_hidden_reason( $value ) {

	$value = strtolower( trim( (string) $value ) );

	if ( WHOLEFEED_REASON_NEEDED === $value ) {
		return WHOLEFEED_REASON_NEEDED;
	}

	foreach ( wholefeed_hide_reasons() as $key => $label ) {
		if ( $value === $key || $value === strtolower( $label ) ) {
			return $key;
		}
	}

	return '';
}

/**
 * Undo wholefeed_csv_cell(): drop a protective leading apostrophe.
 *
 * @param string $value Cell value.
 * @return string
 */
function wholefeed_csv_uncell( $value ) {

	if ( strlen( $value ) > 1 && "'" === $value[0] && in_array( $value[1], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
		return substr( $value, 1 );
	}

	return $value;
}

/**
 * Fingerprints of every existing review, for duplicate detection.
 *
 * @return array<string, true>
 */
function wholefeed_existing_fingerprints() {

	$ids = get_posts(
		array(
			'post_type'      => 'wholefeed_review',
			'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
		)
	);

	update_meta_cache( 'post', $ids );

	$fingerprints = array();

	foreach ( $ids as $id ) {
		$fingerprints[ wholefeed_review_fingerprint(
			get_post_meta( $id, '_wholefeed_reviewer_name', true ),
			get_post_meta( $id, '_wholefeed_review_date', true ),
			get_post_meta( $id, '_wholefeed_review_text', true )
		) ] = true;
	}

	return $fingerprints;
}

/**
 * Stable hash of the fields that identify a review.
 *
 * @param string $name Reviewer name.
 * @param string $date Y-m-d or ''.
 * @param string $text Review text.
 * @return string
 */
function wholefeed_review_fingerprint( $name, $date, $text ) {

	$normalise = function ( $value ) {
		return wholefeed_strtolower( preg_replace( '/\s+/u', ' ', trim( (string) $value ) ) );
	};

	return md5( $normalise( $name ) . '|' . trim( (string) $date ) . '|' . $normalise( $text ) );
}

/**
 * Read a rating in any of the common spellings and return 1..5 (0 = unreadable).
 *
 *   5, 4.0, 4/5, 8/10, 4 out of 5, 80/100, ★★★★
 *   Bare numbers above 5 are read as out of 10; above 10 as out of 100.
 *
 * @param string $raw Cell value.
 * @return int
 */
function wholefeed_parse_rating( $raw ) {

	$raw = trim( (string) $raw );

	if ( '' === $raw ) {
		return 0;
	}

	$stars = preg_match_all( '/[★⭐]/u', $raw );

	if ( $stars > 0 ) {
		return max( 1, min( 5, $stars ) );
	}

	$raw = str_replace( ',', '.', $raw );

	if ( preg_match( '#^(\d+(?:\.\d+)?)\s*(?:/|of|out of)\s*(\d+(?:\.\d+)?)#i', $raw, $m ) ) {

		$denominator = (float) $m[2];

		if ( $denominator <= 0 ) {
			return 0;
		}

		$value = (float) $m[1] / $denominator * 5;

	} elseif ( preg_match( '/^(\d+(?:\.\d+)?)/', $raw, $m ) ) {

		$value = (float) $m[1];

		if ( $value > 10 ) {
			$value = $value / 20;
		} elseif ( $value > 5 ) {
			$value = $value / 2;
		}
	} else {
		return 0;
	}

	return max( 1, min( 5, (int) round( $value ) ) );
}

/**
 * Read a date in the common formats and return Y-m-d ('' if unreadable).
 * Ambiguous numeric dates are read day-first.
 *
 * @param string $raw Cell value.
 * @return string
 */
function wholefeed_parse_date( $raw ) {

	$raw = trim( (string) $raw );

	if ( '' === $raw ) {
		return '';
	}

	$formats = array(
		'Y-m-d', 'Y/m/d', 'Y.m.d',
		'd/m/Y', 'j/n/Y', 'd-m-Y', 'j-n-Y', 'd.m.Y', 'j.n.Y',
		'Y-m', 'm/Y', 'n/Y',
		'F Y', 'M Y', 'j F Y', 'd F Y', 'j M Y', 'd M Y', 'F j, Y', 'M j, Y',
		'Y-m-d H:i:s', 'Y-m-d\TH:i:s', 'Y-m-d\TH:i:sP', 'Y-m-d\TH:i:s.uP',
	);

	foreach ( $formats as $format ) {

		$dt = DateTimeImmutable::createFromFormat( '!' . $format, $raw );

		if ( ! $dt ) {
			continue;
		}

		// Reject partial matches such as "2026-08-14 something".
		$errors = DateTimeImmutable::getLastErrors();

		if ( $errors && ( $errors['warning_count'] > 0 || $errors['error_count'] > 0 ) ) {
			continue;
		}

		return $dt->format( 'Y-m-d' );
	}

	$timestamp = strtotime( $raw );

	return $timestamp ? gmdate( 'Y-m-d', $timestamp ) : '';
}

/**
 * Map a CSV source value to a known key, or to "other" with a label.
 *
 * @param string $raw     Cell value.
 * @param array  $sources From wholefeed_get_sources().
 * @return array{0:string,1:string} [key, label]
 */
function wholefeed_resolve_source( $raw, $sources ) {

	$raw = trim( (string) $raw );

	if ( '' === $raw ) {
		return array( 'direct', '' );
	}

	$key = sanitize_key( $raw );

	if ( isset( $sources[ $key ] ) ) {
		return array( $key, '' );
	}

	foreach ( $sources as $source_key => $source ) {
		if ( 0 === strcasecmp( $source['label'], $raw ) ) {
			return array( $source_key, '' );
		}
	}

	return array( 'other', sanitize_text_field( $raw ) );
}

/**
 * Read yes/no style values.
 *
 * @param string $raw     Cell value.
 * @param bool   $default Value for blank cells.
 * @return bool
 */
function wholefeed_parse_yes_no( $raw, $default ) {

	$raw = strtolower( trim( (string) $raw ) );

	if ( '' === $raw ) {
		return $default;
	}

	return in_array( $raw, array( '1', 'y', 'yes', 'true', 'on', 'show', 'shown', 'visible' ), true );
}
