<?php
/**
 * Consent records kept on this site: the table, the public REST route the banner posts to, the daily purge, and the
 * "Consent records" tab with its CSV download.
 *
 * No visitor address and no browser name is read or stored. The table is this plugin's own.
 *
 * @package SmartConsent
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders

defined( 'ABSPATH' ) || exit;

const SMARTCONSENT_RECORDS_MODE = 'smartconsent_records_mode';
const SMARTCONSENT_DB_VERSION = 'smartconsent_db_version';
const SMARTCONSENT_PURGE_EVENT = 'smartconsent_purge_records';
const SMARTCONSENT_RECORDS_CAP = 600;
const SMARTCONSENT_PER_PAGE = 50;
const SMARTCONSENT_RECORD_COLUMNS = array( 'id', 'consent_id', 'visitor_id', 'timestamp', 'action', 'categories', 'consent_version', 'jurisdiction', 'gpc', 'language', 'wording', 'page_url', 'engine_version', 'received_at' );

/**
 * The records option: "site" (the default) or "smartgenie".
 *
 * @param mixed $value Raw value.
 * @return string
 */
function smartconsent_sanitize_records_mode( $value ) {
	return 'smartgenie' === $value ? 'smartgenie' : 'site';
}

/**
 * Where this site's records go.
 *
 * @return string "site" or "smartgenie".
 */
function smartconsent_records_mode() {
	return smartconsent_sanitize_records_mode( get_option( SMARTCONSENT_RECORDS_MODE, 'site' ) );
}

/**
 * Registers the records option with the Settings API.
 */
function smartconsent_register_records_setting() {
	register_setting(
		'smartconsent',
		SMARTCONSENT_RECORDS_MODE,
		array(
			'type'              => 'string',
			'sanitize_callback' => 'smartconsent_sanitize_records_mode',
			'default'           => 'site',
		)
	);
}
add_action( 'admin_init', 'smartconsent_register_records_setting' );

/**
 * The records table name.
 *
 * @return string
 */
function smartconsent_records_table() {
	global $wpdb;
	return $wpdb->prefix . 'smartconsent_records';
}

/**
 * Whether the records table exists.
 *
 * @return bool
 */
function smartconsent_table_exists() {
	global $wpdb;
	$table = smartconsent_records_table();
	return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
}

/**
 * Creates the table when it is missing (or the version is not recorded). The version is recorded only once the
 * table exists, so a restored database that kept the version but lost the table repairs itself.
 *
 * @return bool Whether the table exists afterwards.
 */
function smartconsent_ensure_table() {
	global $wpdb;
	if ( '1' === get_option( SMARTCONSENT_DB_VERSION, '' ) && smartconsent_table_exists() ) {
		return true;
	}
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$table   = smartconsent_records_table();
	$charset = $wpdb->get_charset_collate();
	$sql     = "CREATE TABLE {$table} (
	id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
	consent_id varchar(64) NOT NULL,
	visitor_id varchar(64) NOT NULL,
	timestamp varchar(40) NOT NULL,
	action varchar(20) NOT NULL,
	categories text NOT NULL,
	consent_version varchar(32) NOT NULL,
	jurisdiction varchar(200) NOT NULL,
	gpc tinyint(1) NOT NULL DEFAULT 0,
	language varchar(16) NOT NULL,
	wording longtext NOT NULL,
	page_url varchar(2048) NOT NULL,
	engine_version varchar(32) NOT NULL,
	received_at datetime NOT NULL,
	PRIMARY KEY  (id),
	KEY received_at (received_at)
) {$charset};";
	dbDelta( $sql );
	if ( smartconsent_table_exists() ) {
		update_option( SMARTCONSENT_DB_VERSION, '1' );
		return true;
	}
	return false;
}
add_action( 'admin_init', 'smartconsent_ensure_table' );

/**
 * Schedules the daily purge when it is not scheduled, whatever the schema version says.
 */
function smartconsent_ensure_cron() {
	if ( ! wp_next_scheduled( SMARTCONSENT_PURGE_EVENT ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', SMARTCONSENT_PURGE_EVENT );
	}
}
add_action( 'init', 'smartconsent_ensure_cron' );

/**
 * Plugin activation: table and schedule.
 */
function smartconsent_activate() {
	smartconsent_ensure_table();
	smartconsent_ensure_cron();
}

/**
 * Deletes records older than 13 months.
 */
function smartconsent_purge_records() {
	global $wpdb;
	$table  = smartconsent_records_table();
	$cutoff = gmdate( 'Y-m-d H:i:s', strtotime( '-13 months' ) );
	// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is $wpdb->prefix plus a constant name; the only value is bound by prepare().
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE received_at < %s", $cutoff ) );
}
add_action( SMARTCONSENT_PURGE_EVENT, 'smartconsent_purge_records' );

// ---------------------------------------------------------------------------------------------------------------
// The route the banner posts to.
// ---------------------------------------------------------------------------------------------------------------

/**
 * Registers POST /wp-json/smartconsent/v1/records. Public on purpose: pages are cached and cannot carry a nonce.
 */
function smartconsent_register_route() {
	register_rest_route(
		'smartconsent/v1',
		'/records',
		array(
			'methods'             => 'POST',
			'callback'            => 'smartconsent_handle_record',
			'permission_callback' => '__return_true',
		)
	);
}
add_action( 'rest_api_init', 'smartconsent_register_route' );

/**
 * Whatever happens to a request for this route (a refused record, malformed JSON that WordPress itself rejects before
 * the callback runs), the answer is an empty 204: the banner cannot read it, and strangers learn nothing.
 *
 * @param mixed           $result  Response.
 * @param WP_REST_Server  $server  Server.
 * @param WP_REST_Request $request Request.
 * @return mixed
 */
function smartconsent_always_204( $result, $server, $request ) {
	if ( 'POST' === $request->get_method() && '/smartconsent/v1/records' === $request->get_route() ) {
		return new WP_REST_Response( null, 204 );
	}
	return $result;
}
add_filter( 'rest_post_dispatch', 'smartconsent_always_204', 10, 3 );

/**
 * Route callback.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function smartconsent_handle_record( $request ) {
	smartconsent_store_record( $request );
	return new WP_REST_Response( null, 204 );
}

/**
 * Checks the request and stores the record; returns quietly when anything is wrong.
 *
 * @param WP_REST_Request $request Request.
 */
function smartconsent_store_record( $request ) {
	$body = $request->get_body();
	if ( ! is_string( $body ) || strlen( $body ) > 8192 ) {
		return;
	}
	if ( ! smartconsent_origin_ok( $request->get_header( 'origin' ) ) ) {
		return;
	}
	$fields = smartconsent_validate_record( json_decode( $body, true ) );
	if ( null === $fields ) {
		return;
	}
	smartconsent_insert_record( $fields );
}

/**
 * The Origin header must be present and name exactly this site's home host.
 *
 * @param mixed $origin Header value.
 * @return bool
 */
function smartconsent_origin_ok( $origin ) {
	if ( ! is_string( $origin ) || '' === $origin ) {
		return false;
	}
	$host = wp_parse_url( $origin, PHP_URL_HOST );
	$home = wp_parse_url( home_url(), PHP_URL_HOST );
	return is_string( $host ) && is_string( $home ) && strtolower( $host ) === strtolower( $home );
}

/**
 * A string of 1..$max characters (0..$max when $empty).
 *
 * @param mixed $value Value.
 * @param int   $max   Longest allowed.
 * @param bool  $empty Whether an empty string is fine.
 * @return bool
 */
function smartconsent_text_ok( $value, $max, $empty = false ) {
	if ( ! is_string( $value ) ) {
		return false;
	}
	$length = function_exists( 'mb_strlen' ) ? mb_strlen( $value, 'UTF-8' ) : strlen( $value );
	return $length <= $max && ( $empty || $length > 0 );
}

/**
 * An absolute ISO 8601 date-time (a Z or an offset) on a real calendar date, as the SmartGenie API accepts.
 *
 * @param mixed $value Raw value.
 * @return bool
 */
function smartconsent_valid_timestamp( $value ) {
	if ( ! is_string( $value ) || strlen( $value ) > 40 ) {
		return false;
	}
	if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})[T ](\d{2}):(\d{2})(?::(\d{2})(?:\.\d{1,9})?)?(?:Z|[+-](\d{2})(?::?(\d{2}))?)$/', $value, $m ) ) {
		return false;
	}
	$sec = isset( $m[6] ) && '' !== $m[6] ? (int) $m[6] : 0;
	$oh  = isset( $m[7] ) && '' !== $m[7] ? (int) $m[7] : 0;
	$om  = isset( $m[8] ) && '' !== $m[8] ? (int) $m[8] : 0;
	return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) && (int) $m[4] <= 23 && (int) $m[5] <= 59 && $sec <= 59 && $oh <= 23 && $om <= 59;
}

/**
 * Validates a decoded record like the SmartGenie API does: unknown fields are dropped.
 *
 * @param mixed $body Decoded JSON.
 * @return array|null The clean fields, or null.
 */
function smartconsent_validate_record( $body ) {
	if ( ! is_array( $body ) ) {
		return null;
	}
	$site_id = smartconsent_sanitize_site_id( get_option( SMARTCONSENT_OPTION, '' ) );
	if ( '' === $site_id || ! isset( $body['site_id'] ) || $body['site_id'] !== $site_id ) {
		return null;
	}
	$actions = array( 'accept_all', 'reject_optional', 'custom', 'withdraw' );
	$limits  = array(
		'consent_id'      => 64,
		'visitor_id'      => 64,
		'consent_version' => 32,
		'jurisdiction'    => 200,
		'language'        => 16,
		'page_url'        => 2048,
		'engine_version'  => 32,
	);
	$out     = array();
	foreach ( $limits as $key => $max ) {
		if ( ! isset( $body[ $key ] ) || ! smartconsent_text_ok( $body[ $key ], $max ) ) {
			return null;
		}
		$out[ $key ] = $body[ $key ];
	}
	if ( ! isset( $body['timestamp'] ) || ! smartconsent_valid_timestamp( $body['timestamp'] ) ) {
		return null;
	}
	$out['timestamp'] = $body['timestamp'];
	if ( ! isset( $body['action'] ) || ! in_array( $body['action'], $actions, true ) ) {
		return null;
	}
	$out['action'] = $body['action'];
	if ( ! isset( $body['gpc'], $body['visitor_id_persisted'] ) || ! is_bool( $body['gpc'] ) || ! is_bool( $body['visitor_id_persisted'] ) ) {
		return null;
	}
	$out['gpc'] = $body['gpc'];

	$cats = isset( $body['categories'] ) ? $body['categories'] : null;
	if ( ! is_array( $cats ) || count( $cats ) < 1 || count( $cats ) > 20 ) {
		return null;
	}
	foreach ( $cats as $key => $value ) {
		if ( ! preg_match( '/^[A-Za-z0-9_-]{1,40}$/', (string) $key ) || ! is_bool( $value ) ) {
			return null;
		}
	}
	$out['categories'] = $cats;

	$wording = isset( $body['wording'] ) ? $body['wording'] : null;
	if ( ! is_array( $wording ) ) {
		return null;
	}
	$clean = array();
	foreach ( array( 'heading', 'description', 'acceptAll', 'rejectOptional', 'managePreferences', 'essentialOnly', 'savePreferences' ) as $key ) {
		if ( ! isset( $wording[ $key ] ) || ! smartconsent_text_ok( $wording[ $key ], 600, true ) ) {
			return null;
		}
		$clean[ $key ] = $wording[ $key ];
	}
	$labels = isset( $wording['categories'] ) ? $wording['categories'] : null;
	if ( ! is_array( $labels ) || count( $labels ) > 20 ) {
		return null;
	}
	foreach ( $labels as $key => $value ) {
		if ( ! preg_match( '/^[A-Za-z0-9_-]{1,40}$/', (string) $key ) || ! smartconsent_text_ok( $value, 200, true ) ) {
			return null;
		}
	}
	$clean['categories'] = $labels;
	$out['wording']      = $clean;
	return $out;
}

/**
 * Stores one record in a single statement that also enforces the site-wide cap (600 a minute) against the table
 * itself. A soft guard: simultaneous requests may overshoot slightly. If the table is missing it is created and the
 * insert is tried once more.
 *
 * @param array $f Clean fields.
 */
function smartconsent_insert_record( $f ) {
	global $wpdb;
	$table  = smartconsent_records_table();
	$values = array(
		$f['consent_id'],
		$f['visitor_id'],
		$f['timestamp'],
		$f['action'],
		wp_json_encode( $f['categories'] ),
		$f['consent_version'],
		$f['jurisdiction'],
		$f['gpc'] ? 1 : 0,
		$f['language'],
		wp_json_encode( $f['wording'] ),
		$f['page_url'],
		$f['engine_version'],
		gmdate( 'Y-m-d H:i:s' ),
		gmdate( 'Y-m-d H:i:s', time() - 60 ),
		SMARTCONSENT_RECORDS_CAP,
	);
	$sql    = "INSERT INTO {$table} (consent_id, visitor_id, timestamp, action, categories, consent_version, jurisdiction, gpc, language, wording, page_url, engine_version, received_at) SELECT %s, %s, %s, %s, %s, %s, %s, %d, %s, %s, %s, %s, %s FROM DUAL WHERE ( SELECT COUNT(*) FROM {$table} WHERE received_at >= %s ) < %d";
	for ( $attempt = 0; $attempt < 2; $attempt++ ) {
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- $sql holds $table (prefix plus a constant name) and fixed placeholders; every value is bound by prepare().
		$result = $wpdb->query( $wpdb->prepare( $sql, $values ) );
		if ( false === $result && ! smartconsent_table_exists() ) {
			smartconsent_ensure_table();
			continue;
		}
		return;
	}
}

// ---------------------------------------------------------------------------------------------------------------
// The "Consent records" tab.
// ---------------------------------------------------------------------------------------------------------------

/**
 * A YYYY-MM-DD date, or an empty string.
 *
 * @param mixed $value Raw value.
 * @return string
 */
function smartconsent_clean_date( $value ) {
	$value = is_string( $value ) ? trim( $value ) : '';
	if ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
		return $value;
	}
	return '';
}

/**
 * The extra WHERE conditions for a date range, already prepared.
 *
 * @param string $from Start date or empty.
 * @param string $to   End date or empty.
 * @return string Empty, or " AND ..." conditions.
 */
function smartconsent_range_sql( $from, $to ) {
	global $wpdb;
	$sql = '';
	if ( '' !== $from ) {
		$sql .= $wpdb->prepare( ' AND received_at >= %s', $from . ' 00:00:00' );
	}
	if ( '' !== $to ) {
		$sql .= $wpdb->prepare( ' AND received_at <= %s', $to . ' 23:59:59' );
	}
	return $sql;
}

/**
 * A spreadsheet cell that cannot run as a formula: a leading = + - @ tab or carriage return gets a quote in front.
 *
 * @param mixed $value Cell value.
 * @return string
 */
function smartconsent_csv_cell( $value ) {
	$value = (string) $value;
	if ( '' !== $value && false !== strpos( "=+-@\t\r", $value[0] ) ) {
		return "'" . $value;
	}
	return $value;
}

/**
 * Streams the filtered records as CSV: every column, oldest first, in batches walked by id.
 */
function smartconsent_download_csv() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to download consent records.', 'smartgenie-cookie-consent' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'smartconsent_records_csv' );
	global $wpdb;
	$table = smartconsent_records_table();
	$range = smartconsent_range_sql(
		smartconsent_clean_date( isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : '' ),
		smartconsent_clean_date( isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( $_GET['to'] ) ) : '' )
	);
	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="smartconsent-records.csv"' );
	$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	fputcsv( $out, array_map( 'smartconsent_csv_cell', SMARTCONSENT_RECORD_COLUMNS ), ',', '"', '' );
	// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is $wpdb->prefix plus a constant name; nothing user-supplied.
	$max  = (int) $wpdb->get_var( "SELECT MAX(id) FROM {$table}" );
	$last = 0;
	do {
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is prefix plus a constant name; $range is built only from prepare() of dates that smartconsent_clean_date() accepted.
		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE id > %d AND id <= %d{$range} ORDER BY id ASC LIMIT 1000", $last, $max ),
			ARRAY_A
		);
		foreach ( $rows as $row ) {
			$cells = array();
			foreach ( SMARTCONSENT_RECORD_COLUMNS as $column ) {
				$cells[] = isset( $row[ $column ] ) ? $row[ $column ] : '';
			}
			fputcsv( $out, array_map( 'smartconsent_csv_cell', $cells ), ',', '"', '' );
			$last = (int) $row['id'];
		}
	} while ( 1000 === count( $rows ) );
	fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	exit;
}
add_action( 'admin_post_smartconsent_records_csv', 'smartconsent_download_csv' );

/**
 * Renders the records tab (the caller has verified the capability).
 */
function smartconsent_render_records_tab() {
	global $wpdb;
	$table = smartconsent_records_table();
	// A submitted date range counts only with the filter form's nonce.
	$from = '';
	$to   = '';
	// phpcs:disable WordPress.Security.NonceVerification.Recommended
	$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
	if ( wp_verify_nonce( $nonce, 'smartconsent_records_filter' ) ) {
		$from = smartconsent_clean_date( isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : '' );
		$to   = smartconsent_clean_date( isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( $_GET['to'] ) ) : '' );
	}
	$paged = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1;
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	$range = smartconsent_range_sql( $from, $to );
	// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is prefix plus a constant name; $range is built only from prepare() of dates that smartconsent_clean_date() accepted.
	$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE 1=1{$range}" );
	// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is prefix plus a constant name; $range is built only from prepare() of dates that smartconsent_clean_date() accepted, the paging numbers are bound by prepare().
	$rows  = $wpdb->get_results(
		$wpdb->prepare( "SELECT * FROM {$table} WHERE 1=1{$range} ORDER BY id DESC LIMIT %d OFFSET %d", SMARTCONSENT_PER_PAGE, ( $paged - 1 ) * SMARTCONSENT_PER_PAGE ),
		ARRAY_A
	);
	$pages = max( 1, (int) ceil( $total / SMARTCONSENT_PER_PAGE ) );
	$base  = admin_url( 'options-general.php' );
	$args  = array(
		'page'     => 'smartconsent',
		'tab'      => 'records',
		'from'     => $from,
		'to'       => $to,
		'_wpnonce' => wp_create_nonce( 'smartconsent_records_filter' ),
	);
	$csv   = wp_nonce_url(
		add_query_arg(
			array(
				'action' => 'smartconsent_records_csv',
				'from'   => $from,
				'to'     => $to,
			),
			admin_url( 'admin-post.php' )
		),
		'smartconsent_records_csv'
	);
	?>
	<form method="get" action="<?php echo esc_url( $base ); ?>">
		<input type="hidden" name="page" value="smartconsent" />
		<input type="hidden" name="tab" value="records" />
		<?php wp_nonce_field( 'smartconsent_records_filter', '_wpnonce', false ); ?>
		<p>
			<label><?php esc_html_e( 'From', 'smartgenie-cookie-consent' ); ?> <input type="date" name="from" value="<?php echo esc_attr( $from ); ?>" /></label>
			<label><?php esc_html_e( 'To', 'smartgenie-cookie-consent' ); ?> <input type="date" name="to" value="<?php echo esc_attr( $to ); ?>" /></label>
			<?php submit_button( __( 'Filter', 'smartgenie-cookie-consent' ), 'secondary', '', false ); ?>
			<a class="button" href="<?php echo esc_url( $csv ); ?>"><?php esc_html_e( 'Download CSV', 'smartgenie-cookie-consent' ); ?></a>
		</p>
	</form>
	<?php if ( empty( $rows ) ) : ?>
		<p><?php esc_html_e( 'No consent records yet. They appear here when visitors make a choice.', 'smartgenie-cookie-consent' ); ?></p>
	<?php else : ?>
		<table class="widefat striped">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Received (UTC)', 'smartgenie-cookie-consent' ); ?></th>
					<th><?php esc_html_e( 'Choice', 'smartgenie-cookie-consent' ); ?></th>
					<th><?php esc_html_e( 'Categories', 'smartgenie-cookie-consent' ); ?></th>
					<th><?php esc_html_e( 'Rules', 'smartgenie-cookie-consent' ); ?></th>
					<th><?php esc_html_e( 'GPC', 'smartgenie-cookie-consent' ); ?></th>
					<th><?php esc_html_e( 'Page', 'smartgenie-cookie-consent' ); ?></th>
					<th><?php esc_html_e( 'Consent ID', 'smartgenie-cookie-consent' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $rows as $row ) : ?>
					<?php
					$cats   = json_decode( (string) $row['categories'], true );
					$yes    = is_array( $cats ) ? array_keys( array_filter( $cats ) ) : array();
					$no_cat = is_array( $cats ) ? array_keys( array_diff_key( $cats, array_flip( $yes ) ) ) : array();
					?>
					<tr>
						<td><?php echo esc_html( $row['received_at'] ); ?></td>
						<td><?php echo esc_html( $row['action'] ); ?></td>
						<td><?php echo esc_html( implode( ', ', $yes ) . ( $no_cat ? ' (' . __( 'off:', 'smartgenie-cookie-consent' ) . ' ' . implode( ', ', $no_cat ) . ')' : '' ) ); ?></td>
						<td><?php echo esc_html( $row['jurisdiction'] ); ?></td>
						<td><?php echo esc_html( $row['gpc'] ? __( 'Yes', 'smartgenie-cookie-consent' ) : __( 'No', 'smartgenie-cookie-consent' ) ); ?></td>
						<td><?php echo esc_html( $row['page_url'] ); ?></td>
						<td><?php echo esc_html( $row['consent_id'] ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php if ( $pages > 1 ) : ?>
			<p>
				<?php
				// translators: 1: current page, 2: number of pages, 3: number of records.
				echo esc_html( sprintf( __( 'Page %1$d of %2$d (%3$d records)', 'smartgenie-cookie-consent' ), $paged, $pages, $total ) );
				?>
				<?php if ( $paged > 1 ) : ?>
					<a class="button" href="<?php echo esc_url( add_query_arg( array_merge( $args, array( 'paged' => $paged - 1 ) ), $base ) ); ?>"><?php esc_html_e( 'Newer', 'smartgenie-cookie-consent' ); ?></a>
				<?php endif; ?>
				<?php if ( $paged < $pages ) : ?>
					<a class="button" href="<?php echo esc_url( add_query_arg( array_merge( $args, array( 'paged' => $paged + 1 ) ), $base ) ); ?>"><?php esc_html_e( 'Older', 'smartgenie-cookie-consent' ); ?></a>
				<?php endif; ?>
			</p>
		<?php endif; ?>
	<?php endif; ?>
	<?php
}
