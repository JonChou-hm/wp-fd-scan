<?php
/**
 * LazyLink – CSV export of click stats (up to 12 months back), from the
 * Stats tab. Sourced from lazylink_clicks_daily, so it covers whatever daily
 * history exists within the chosen window.
 *
 * Runs through admin-post.php (not the admin page render) so the CSV headers
 * go out before any admin HTML.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// This file queries LazyLink's own custom tables directly via $wpdb — there is
// no WordPress object-cache equivalent for arbitrary custom tables the way
// there is for posts/options. Table names are the fixed, internally-built
// `{$wpdb->prefix}lazylink_*` (never external input).
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

/**
 * Allowed export windows (months back) => label.
 */
function lazylink_export_month_options() {
	return array(
		1  => 'Last month',
		3  => 'Last 3 months',
		6  => 'Last 6 months',
		12 => 'Last 12 months',
	);
}

/**
 * First day of the calendar month ($months - 1) months ago, site time — so a
 * 12-month export covers 12 calendar months, the current one included.
 * Anchored on the 1st before subtracting to avoid "31st minus a month" drift.
 */
function lazylink_export_start_date( $months ) {
	$first_of_this_month = strtotime( gmdate( 'Y-m-01', strtotime( lazylink_now_mysql() ) ) );
	return gmdate( 'Y-m-d', strtotime( '-' . ( (int) $months - 1 ) . ' months', $first_of_this_month ) );
}

function lazylink_render_stats_export_card() {
	?>
	<div class="lazylink-card lazylink-export">
		<h2 class="lazylink-card__title">Export stats</h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="lazylink-toolbar lazylink-export__form">
			<?php wp_nonce_field( 'lazylink_export_stats' ); ?>
			<input type="hidden" name="action" value="lazylink_export_stats">

			<label class="lazylink-toolbar__field">
				<span>Period</span>
				<select name="months">
					<?php foreach ( lazylink_export_month_options() as $m => $label ) : ?>
						<option value="<?php echo (int) $m; ?>" <?php selected( 12, $m ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>

			<label class="lazylink-toolbar__field">
				<span>Rows</span>
				<select name="format">
					<option value="daily">One row per link per day</option>
					<option value="monthly">One row per link per month</option>
				</select>
			</label>

			<button type="submit" class="button button-small">Download CSV</button>
		</form>
		<p class="description lazylink-export__note">All links, days/months without clicks are left out. Periods are calendar months, the current month included.</p>
	</div>
	<?php
}

/**
 * Neutralises spreadsheet formula injection: a cell starting with = + - @
 * (or tab/CR) is prefixed with an apostrophe so Excel/Sheets show it as text.
 */
function lazylink_csv_cell( $value ) {
	$value = (string) $value;
	if ( '' !== $value && preg_match( '/^[=+\-@\t\r]/', $value ) ) {
		return "'" . $value;
	}
	return $value;
}

add_action( 'admin_post_lazylink_export_stats', 'lazylink_handle_stats_export' );
function lazylink_handle_stats_export() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Unauthorized.', '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'lazylink_export_stats' );

	$months = isset( $_POST['months'] ) ? absint( wp_unslash( $_POST['months'] ) ) : 12;
	if ( ! array_key_exists( $months, lazylink_export_month_options() ) ) {
		$months = 12;
	}
	$format = ( isset( $_POST['format'] ) && 'monthly' === sanitize_key( wp_unslash( $_POST['format'] ) ) ) ? 'monthly' : 'daily';

	global $wpdb;
	$links_table = $wpdb->prefix . 'lazylink_links';
	$daily_table = $wpdb->prefix . 'lazylink_clicks_daily';

	$start = lazylink_export_start_date( $months );
	$today = gmdate( 'Y-m-d', strtotime( lazylink_now_mysql() ) );

	if ( 'monthly' === $format ) {
		$sql    = "SELECT DATE_FORMAT(d.date, '%%Y-%%m') AS period, l.id, l.name, l.slug, l.category, l.destination_url, SUM(d.count) AS clicks
		           FROM {$daily_table} d
		           INNER JOIN {$links_table} l ON l.id = d.link_id
		           WHERE d.date >= %s AND d.date <= %s
		           GROUP BY period, l.id
		           HAVING clicks > 0
		           ORDER BY period ASC, l.name ASC, l.id ASC
		           LIMIT %d OFFSET %d";
		$header = array( 'Month', 'Link ID', 'Name', 'Slug', 'Category', 'Destination URL', 'Clicks' );
	} else {
		$sql    = "SELECT d.date AS period, l.id, l.name, l.slug, l.category, l.destination_url, d.count AS clicks
		           FROM {$daily_table} d
		           INNER JOIN {$links_table} l ON l.id = d.link_id
		           WHERE d.date >= %s AND d.date <= %s AND d.count > 0
		           ORDER BY d.date ASC, l.name ASC, l.id ASC
		           LIMIT %d OFFSET %d";
		$header = array( 'Date', 'Link ID', 'Name', 'Slug', 'Category', 'Destination URL', 'Clicks' );
	}

	$filename = sprintf( 'lazylink-stats-%s-%s-to-%s.csv', $format, $start, $today );

	// Make sure nothing (notices, stray whitespace) precedes the CSV.
	while ( ob_get_level() > 0 ) {
		ob_end_clean();
	}

	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
	header( 'X-Content-Type-Options: nosniff' );

	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming to the response body, not the filesystem.
	$out = fopen( 'php://output', 'w' );
	fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- UTF-8 BOM so Excel detects the encoding.
	fputcsv( $out, $header, ',', '"', '' );

	// Batched so a 12-month export on a large site never holds every row in memory.
	$batch  = 5000;
	$offset = 0;
	do {
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $start, $today, $batch, $offset ) );
		$rows = is_array( $rows ) ? $rows : array();
		foreach ( $rows as $r ) {
			fputcsv(
				$out,
				array(
					$r->period,
					(int) $r->id,
					lazylink_csv_cell( $r->name ),
					lazylink_csv_cell( $r->slug ),
					lazylink_csv_cell( $r->category ),
					lazylink_csv_cell( $r->destination_url ),
					(int) $r->clicks,
				),
				',',
				'"',
				''
			);
		}
		$offset += $batch;
		flush();
	} while ( count( $rows ) === $batch );

	fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- see fopen above.
	exit;
}
