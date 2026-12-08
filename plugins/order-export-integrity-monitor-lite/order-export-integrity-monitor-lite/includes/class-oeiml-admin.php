<?php
defined( 'ABSPATH' ) || exit;

class OEIML_Admin {
	const CAP       = 'manage_woocommerce';
	const MAX_BYTES = 5242880;
	const TD        = 'order-export-integrity-monitor-lite';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
	}

	public static function menu() {
		add_submenu_page( 'woocommerce', __( 'Export Integrity (Lite)', 'order-export-integrity-monitor-lite' ), __( 'Export Integrity (Lite)', 'order-export-integrity-monitor-lite' ), self::CAP, 'oeiml', array( __CLASS__, 'page' ) );
	}

	/**
	 * Core flow, no HTTP/superglobals: returns array with 'error' or 'result'.
	 * $o: id_column (header name or 1-based index), has_header(bool), date_field, tz, from, to.
	 * The expected set is every real order (all statuses except checkout drafts) in the date range.
	 */
	public static function process( $raw, array $o ) {
		$p = OEIML_CSV::parse( $raw );
		if ( $p['errors'] && ! $p['rows'] ) { return array( 'error' => implode( ' ', $p['errors'] ) ); }
		$rows = $p['rows'];
		$nums = isset( $p['row_nums'] ) ? $p['row_nums'] : array();
		if ( ! $rows ) { return array( 'error' => __( 'The CSV contains no rows.', 'order-export-integrity-monitor-lite' ) ); }
		$has_header = ! empty( $o['has_header'] );
		$header     = $has_header ? array_shift( $rows ) : null;
		if ( $has_header ) { array_shift( $nums ); }
		$col_spec   = trim( (string) $o['id_column'] );
		$col        = null;
		if ( $header ) {
			foreach ( $header as $i => $h ) {
				if ( 0 === strcasecmp( trim( $h ), $col_spec ) ) { $col = $i; break; }
			}
		}
		if ( null === $col && preg_match( '/^[1-9][0-9]*$/', $col_spec ) ) { $col = (int) $col_spec - 1; }
		if ( null === $col ) { return array( 'error' => __( 'ID column not found. Use an exact header name or a 1-based column number.', 'order-export-integrity-monitor-lite' ) ); }
		$width = $header ? count( $header ) : ( $rows ? count( $rows[0] ) : 0 );
		if ( $col >= $width ) { return array( 'error' => __( 'ID column number is beyond the number of columns.', 'order-export-integrity-monitor-lite' ) ); }

		$expected = OEIML_Orders::ids_for_scope( $o['date_field'], $o['tz'], $o['from'], $o['to'], array() );
		if ( is_wp_error( $expected ) ) { return array( 'error' => $expected->get_error_message() ); }
		$scope_desc = sprintf( /* translators: 1: date field key, 2: start date, 3: end date, 4: timezone */ __( '%1$s date, %2$s to %3$s inclusive, site timezone %4$s, all order statuses (checkout drafts excluded)', 'order-export-integrity-monitor-lite' ), $o['date_field'], $o['from'], $o['to'], $o['tz'] );
		$res = OEIML_Compare::run( $expected, $rows, $col, array( 'OEIML_Orders', 'order_exists' ), $nums );
		$res['scope_desc'] = $scope_desc;
		$res['notes']      = $p['errors'];
		$res['row_offset'] = 0; // reported row numbers are already original CSV/spreadsheet row numbers (blank lines count)
		return array( 'result' => $res );
	}

	/** Spreadsheet row numbers (as shown in Excel/Sheets, header = row 1) for a list of 1-based data-row numbers. */
	public static function rows_label( array $rows, $offset ) {
		return implode( ', ', array_map( function ( $r ) use ( $offset ) { return (string) ( (int) $r + (int) $offset ); }, $rows ) );
	}

	/**
	 * Validate the uploaded file array (read in page() after the nonce check) and return its contents.
	 *
	 * @param array $f One entry of $_FILES.
	 * @return string|WP_Error
	 */
	private static function validate_upload( $f ) {
		if ( empty( $f ) || ! isset( $f['error'], $f['tmp_name'], $f['size'], $f['name'] ) || UPLOAD_ERR_OK !== (int) $f['error'] ) {
			return new WP_Error( 'oeiml', __( 'Upload failed or no file chosen.', 'order-export-integrity-monitor-lite' ) );
		}
		if ( ! is_uploaded_file( $f['tmp_name'] ) ) { return new WP_Error( 'oeiml', __( 'Not a valid upload.', 'order-export-integrity-monitor-lite' ) ); }
		if ( (int) $f['size'] > self::MAX_BYTES || (int) $f['size'] < 1 ) { return new WP_Error( 'oeiml', __( 'File must be between 1 byte and 5 MB.', 'order-export-integrity-monitor-lite' ) ); }
		$ext = strtolower( pathinfo( (string) $f['name'], PATHINFO_EXTENSION ) );
		if ( ! in_array( $ext, array( 'csv', 'txt' ), true ) ) { return new WP_Error( 'oeiml', __( 'Only .csv or .txt files are accepted.', 'order-export-integrity-monitor-lite' ) ); }
		$raw = file_get_contents( $f['tmp_name'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reads the PHP upload temp file in place (checked with is_uploaded_file); never moved into uploads.
		return false === $raw ? new WP_Error( 'oeiml', __( 'Could not read file.', 'order-export-integrity-monitor-lite' ) ) : $raw;
	}

	public static function page() {
		if ( ! current_user_can( self::CAP ) ) { wp_die( esc_html__( 'Not allowed.', 'order-export-integrity-monitor-lite' ), 403 ); }
		$out = null;
		$tz  = wp_timezone_string();
		if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) && isset( $_POST['oeiml_run'] ) ) {
			check_admin_referer( 'oeiml_run' );
			// Only the upload's own fields are used (tmp_name is checked with is_uploaded_file(), name only for its extension).
			$file = isset( $_FILES['oeiml_csv'] ) && is_array( $_FILES['oeiml_csv'] ) ? $_FILES['oeiml_csv'] : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- file array; validated field by field in validate_upload().
			$raw  = self::validate_upload( $file );
			if ( is_wp_error( $raw ) ) {
				$out = array( 'error' => $raw->get_error_message() );
			} else {
				$out = self::process( $raw, array(
					'id_column'  => sanitize_text_field( wp_unslash( $_POST['id_column'] ?? '' ) ),
					'has_header' => ! empty( $_POST['has_header'] ),
					'date_field' => sanitize_key( wp_unslash( $_POST['date_field'] ?? 'date_created' ) ),
					'tz'         => $tz,
					'from'       => sanitize_text_field( wp_unslash( $_POST['from'] ?? '' ) ),
					'to'         => sanitize_text_field( wp_unslash( $_POST['to'] ?? '' ) ),
				) );
			}
		}
		echo '<div class="wrap"><h1>' . esc_html__( 'Order Export Integrity Monitor Lite', 'order-export-integrity-monitor-lite' ) . '</h1>';
		echo '<p>' . esc_html__( 'Read-only. Your file is read in memory and not stored; nothing is sent anywhere; no orders are changed.', 'order-export-integrity-monitor-lite' ) . '</p>';
		if ( $out ) { self::render_result( $out ); }
		?>
		<form method="post" enctype="multipart/form-data">
			<?php wp_nonce_field( 'oeiml_run' ); ?>
			<table class="form-table">
				<tr><th><label for="oeiml_csv"><?php esc_html_e( 'CSV file (.csv/.txt, max 5 MB)', 'order-export-integrity-monitor-lite' ); ?></label></th><td><input type="file" name="oeiml_csv" id="oeiml_csv" accept=".csv,.txt" required></td></tr>
				<tr><th><label for="oeiml_id_column"><?php esc_html_e( 'Order-ID column', 'order-export-integrity-monitor-lite' ); ?></label></th><td><input type="text" name="id_column" id="oeiml_id_column" value="Order ID" required> <label><input type="checkbox" name="has_header" value="1" checked> <?php esc_html_e( 'first row is a header', 'order-export-integrity-monitor-lite' ); ?></label><p class="description"><?php esc_html_e( 'Exact header name, or 1-based column number.', 'order-export-integrity-monitor-lite' ); ?></p></td></tr>
				<tr><th><?php esc_html_e( 'Expected orders', 'order-export-integrity-monitor-lite' ); ?></th><td>
					<select name="date_field" aria-label="<?php esc_attr_e( 'Date field', 'order-export-integrity-monitor-lite' ); ?>"><?php foreach ( OEIML_Orders::date_fields() as $k => $l ) { echo '<option value="' . esc_attr( $k ) . '">' . esc_html( $l ) . '</option>'; } ?></select>
					<?php esc_html_e( 'from', 'order-export-integrity-monitor-lite' ); ?> <input type="date" name="from" required aria-label="<?php esc_attr_e( 'From date', 'order-export-integrity-monitor-lite' ); ?>"> <?php esc_html_e( 'to', 'order-export-integrity-monitor-lite' ); ?> <input type="date" name="to" required aria-label="<?php esc_attr_e( 'To date', 'order-export-integrity-monitor-lite' ); ?>"> <?php esc_html_e( '(inclusive)', 'order-export-integrity-monitor-lite' ); ?>
					<p class="description"><?php echo esc_html( sprintf( /* translators: %s: site timezone */ __( 'All WooCommerce orders in this date range, any status except checkout drafts, using the site timezone (%s).', 'order-export-integrity-monitor-lite' ), $tz ) ); ?></p>
				</td></tr>
			</table>
			<?php submit_button( __( 'Run check', 'order-export-integrity-monitor-lite' ), 'primary', 'oeiml_run' ); ?>
		</form></div>
		<?php
	}

	private static function render_result( $out ) {
		if ( isset( $out['error'] ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $out['error'] ) . '</p></div>';
			return;
		}
		$r   = $out['result'];
		$off = (int) $r['row_offset'];
		$cls = $r['pass'] ? 'notice-success' : 'notice-error';
		echo '<div class="notice ' . esc_attr( $cls ) . '"><p><strong>' . ( $r['pass'] ? esc_html__( 'PASS', 'order-export-integrity-monitor-lite' ) : esc_html__( 'FAIL', 'order-export-integrity-monitor-lite' ) ) . '</strong> &mdash; ' . esc_html( $r['scope_desc'] ) . '</p>';
		echo '<p>' . esc_html(
			sprintf(
				/* translators: 1: expected IDs, 2: export rows, 3: distinct exported IDs, 4: missing, 5: unexpected, 6: true duplicates, 7: invalid-ID rows, 8: legitimate multiline IDs */
				__( 'Expected IDs: %1$d. Export rows: %2$d. Distinct exported IDs: %3$d. Missing: %4$d. Unexpected: %5$d. True duplicates: %6$d. Invalid-ID rows: %7$d. Legitimate multiline IDs: %8$d.', 'order-export-integrity-monitor-lite' ),
				absint( $r['expected_count'] ), absint( $r['row_count'] ), absint( $r['distinct_exported'] ), count( $r['missing'] ), count( $r['unexpected'] ), count( $r['duplicates'] ), count( $r['invalid_rows'] ), count( $r['multiline'] )
			)
		) . '</p></div>';
		foreach ( $r['notes'] as $n ) { echo '<div class="notice notice-warning"><p>' . esc_html( $n ) . '</p></div>'; }

		$hd = array(
			'id'     => __( 'Order ID', 'order-export-integrity-monitor-lite' ),
			'rows'   => __( 'CSV row numbers', 'order-export-integrity-monitor-lite' ),
			'detail' => __( 'Detail', 'order-export-integrity-monitor-lite' ),
		);
		$sections = array();
		if ( $r['missing'] ) {
			$t = array();
			foreach ( $r['missing'] as $id ) { $t[] = array( $id, '', __( 'Expected order ID not present in the export', 'order-export-integrity-monitor-lite' ) ); }
			$sections[] = array( 'oeiml-missing', __( 'Missing order IDs', 'order-export-integrity-monitor-lite' ), $t );
		}
		if ( $r['unexpected'] ) {
			$t = array();
			foreach ( $r['unexpected'] as $id => $u ) {
				$d   = $u['exists'] ? __( 'Not in the date range (order exists in WooCommerce outside it, or is a checkout draft)', 'order-export-integrity-monitor-lite' ) : __( 'Not in the date range (no such order found in WooCommerce)', 'order-export-integrity-monitor-lite' );
				$t[] = array( (string) $id, self::rows_label( $u['rows'], $off ), $d );
			}
			$sections[] = array( 'oeiml-unexpected', __( 'Unexpected order IDs', 'order-export-integrity-monitor-lite' ), $t );
		}
		if ( $r['duplicates'] ) {
			$t = array();
			/* translators: %d: number of extra identical rows */
			foreach ( $r['duplicates'] as $id => $u ) { $t[] = array( (string) $id, self::rows_label( $u['rows'], $off ), sprintf( _n( '%d extra row identical to another row with this ID', '%d extra rows identical to another row with this ID', (int) $u['identical_extra'], 'order-export-integrity-monitor-lite' ), (int) $u['identical_extra'] ) ); }
			$sections[] = array( 'oeiml-duplicates', __( 'True duplicate order IDs', 'order-export-integrity-monitor-lite' ), $t );
		}
		if ( $r['invalid_rows'] ) {
			$t = array();
			/* translators: %s: the cell value */
			foreach ( $r['invalid_rows'] as $v ) { $t[] = array( '', (string) ( (int) $v['row'] + $off ), sprintf( __( 'Unusable ID value: %s', 'order-export-integrity-monitor-lite' ), $v['value'] ) ); }
			$sections[] = array( 'oeiml-invalid', __( 'Rows with an unusable order ID', 'order-export-integrity-monitor-lite' ), $t );
		}
		if ( $r['multiline'] ) {
			$t = array();
			/* translators: %d: number of rows */
			foreach ( $r['multiline'] as $id => $u ) { $t[] = array( (string) $id, self::rows_label( $u['rows'], $off ), sprintf( __( '%d rows with differing contents (treated as legitimate line-item rows; informational)', 'order-export-integrity-monitor-lite' ), (int) $u['count'] ) ); }
			$sections[] = array( 'oeiml-multiline', __( 'Multiline order IDs (informational)', 'order-export-integrity-monitor-lite' ), $t );
		}
		foreach ( $sections as $s ) {
			echo '<h2 id="' . esc_attr( $s[0] ) . '">' . esc_html( $s[1] ) . ' (' . absint( count( $s[2] ) ) . ')</h2>';
			echo '<table class="widefat striped ' . esc_attr( $s[0] ) . '"><thead><tr><th scope="col">' . esc_html( $hd['id'] ) . '</th><th scope="col">' . esc_html( $hd['rows'] ) . '</th><th scope="col">' . esc_html( $hd['detail'] ) . '</th></tr></thead><tbody>';
			foreach ( $s[2] as $row ) {
				echo '<tr><td>' . esc_html( $row[0] ) . '</td><td>' . esc_html( $row[1] ) . '</td><td>' . esc_html( $row[2] ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '<h3>' . esc_html__( 'Limitations', 'order-export-integrity-monitor-lite' ) . '</h3><ul style="list-style:disc;margin-left:2em">';
		echo '<li>' . esc_html__( 'Compares order IDs only, not amounts, items or customers.', 'order-export-integrity-monitor-lite' ) . '</li>';
		echo '<li>' . esc_html__( 'PASS means the ID sets match for the stated date range; it is not an accounting or compliance statement.', 'order-export-integrity-monitor-lite' ) . '</li>';
		echo '<li>' . esc_html__( 'Identical full rows are flagged as duplicates; rows with the same ID but different content are treated as legitimate multiline rows.', 'order-export-integrity-monitor-lite' ) . '</li>';
		echo '<li>' . esc_html__( 'Order numbers that differ from order IDs (sequential-number plugins) are not translated. Refunds are excluded.', 'order-export-integrity-monitor-lite' ) . '</li>';
		echo '</ul>';
	}
}
