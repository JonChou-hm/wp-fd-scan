<?php
/**
 * Lead records: storage, status changes, retention.
 *
 * @package AdEfficiency
 */

defined( 'ABSPATH' ) || exit;

/**
 * One row per lead form submission in the table {prefix}aeff_leads. A row
 * holds no form field values, names, email addresses, phone numbers, IP
 * addresses or user agents: only which form, when, on which page, Google's
 * click ids (when the visitor's consent let Google store them), the consent
 * flags, the status and value the site owner sets, and the upload result
 * Ad-Efficiency writes back.
 */
class AEFF_Leads {

	/**
	 * Table name without the prefix.
	 */
	const TABLE = 'aeff_leads';

	/**
	 * Table of change numbers, without the prefix (see begin_change()).
	 */
	const CHANGES_TABLE = 'aeff_lead_changes';

	/**
	 * Schema version, stored per site.
	 */
	const DB_VERSION = '2';

	/**
	 * Option set (to the time) while the tables could not be created.
	 */
	const INSTALL_FAILED_OPTION = 'aeff_leads_install_failed';

	/**
	 * Seconds a change has to reach its lead row after taking its number. A
	 * later write is refused (and can be tried again with a new number). The
	 * number's time and every comparison with it use the database's own
	 * clock, read when the statement runs: however long a request waited
	 * before its write reached the database, the limit holds.
	 */
	const WRITE_WINDOW = 60;

	/**
	 * Seconds the REST API holds back newer changes for a change that took a
	 * number and has not finished. Well above WRITE_WINDOW, so a write that
	 * started in time and then waited for a lock is still delivered.
	 */
	const PENDING_TTL = 300;

	/**
	 * Option holding the installed schema version.
	 */
	const DB_VERSION_OPTION = 'aeff_leads_db_version';

	/**
	 * Option holding the default lead value per form ("source:form id" => value).
	 */
	const FORM_VALUES_OPTION = 'aeff_lead_form_values';

	/**
	 * Default capability for the Leads screen and the REST API.
	 */
	const CAPABILITY = 'aeff_manage_leads';

	/**
	 * Statuses.
	 */
	const STATUSES = array( 'new', 'qualified', 'customer', 'lost', 'spam' );

	/**
	 * Form sources.
	 */
	const SOURCES = array( 'cf7', 'wpforms', 'gravityforms', 'elementor' );

	/**
	 * Google Ads upload results Ad-Efficiency records: uploaded, refused by
	 * Google Ads, or retracted from Google Ads after an upload.
	 */
	const UPLOAD_STATUSES = array( 'uploaded', 'refused', 'retracted' );

	/**
	 * Consent flag values.
	 */
	const CONSENT_VALUES = array( 'granted', 'denied', 'unknown' );

	/**
	 * Seconds after its creation during which a lead's generate_lead event
	 * can be fetched once by the page that submitted the form.
	 */
	const EVENT_WINDOW = 600;

	/**
	 * Rows deleted per query by the retention cleanup, and most queries per run.
	 */
	const BATCH       = 500;
	const MAX_BATCHES = 100;

	/**
	 * Highest value accepted for a lead.
	 */
	const MAX_VALUE = 1000000000;

	/**
	 * Full table name for the current site.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . self::TABLE;
	}

	/**
	 * Full name of the change numbers table for the current site.
	 *
	 * @return string
	 */
	public static function changes_table() {
		global $wpdb;
		return $wpdb->prefix . self::CHANGES_TABLE;
	}

	/**
	 * Whether a table exists.
	 *
	 * @param string $table Full table name.
	 * @return bool
	 */
	public static function table_exists( $table ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A schema check.
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	/**
	 * The capability that may see and edit leads and use the REST API.
	 *
	 * @return string
	 */
	public static function capability() {
		/**
		 * Filters the capability needed for the Leads screen and the
		 * Ad-Efficiency REST API.
		 *
		 * @param string $capability Capability.
		 */
		$capability = apply_filters( 'aeff_leads_capability', self::CAPABILITY );
		return is_string( $capability ) && '' !== $capability ? $capability : self::CAPABILITY;
	}

	/**
	 * Create or upgrade the table and grant administrators the capability,
	 * on the current site.
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$table} (
  row_id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  lead_id char(36) NOT NULL,
  created datetime NOT NULL,
  updated datetime NOT NULL,
  status varchar(20) NOT NULL DEFAULT 'new',
  status_changed_at datetime NULL,
  qualified_at datetime NULL,
  customer_at datetime NULL,
  lead_value decimal(20,2) NULL,
  currency char(3) NOT NULL DEFAULT '',
  form_source varchar(20) NOT NULL DEFAULT '',
  form_id varchar(100) NOT NULL DEFAULT '',
  form_title varchar(200) NOT NULL DEFAULT '',
  entry_id varchar(100) NOT NULL DEFAULT '',
  landing_path varchar(500) NOT NULL DEFAULT '',
  gclid varchar(300) NULL,
  gbraid varchar(300) NULL,
  wbraid varchar(300) NULL,
  click_time datetime NULL,
  consent_ad_user_data varchar(10) NOT NULL DEFAULT 'unknown',
  consent_ad_personalization varchar(10) NOT NULL DEFAULT 'unknown',
  upload_status varchar(10) NOT NULL DEFAULT 'none',
  upload_at datetime NULL,
  upload_customer_id varchar(10) NULL,
  upload_conversion_action varchar(100) NULL,
  upload_message varchar(300) NULL,
  event_token char(64) NULL,
  seq bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (row_id),
  UNIQUE KEY lead_id (lead_id),
  KEY created (created),
  KEY status (status),
  KEY seq (seq),
  KEY entry (form_source,entry_id),
  KEY event_token (event_token)
) {$charset};"
		);
		$changes = self::changes_table();
		dbDelta(
			"CREATE TABLE {$changes} (
  seq bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  started datetime NOT NULL,
  state tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY  (seq),
  KEY state (state,seq)
) {$charset};"
		);
		$role = get_role( 'administrator' );
		if ( $role && ! $role->has_cap( self::CAPABILITY ) ) {
			$role->add_cap( self::CAPABILITY );
		}
		// The version is recorded only once both tables are really there:
		// otherwise the next request (at most once an hour) tries again, and
		// the Leads screen says so.
		if ( ! self::table_exists( $table ) || ! self::table_exists( $changes ) ) {
			update_option( self::INSTALL_FAILED_OPTION, time(), true );
			return;
		}
		// Leads from before change numbers (schema 1): numbered by row, so the
		// API delivers them. New numbers start above them (see begin_change()).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table.
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET seq = row_id WHERE seq = 0', $table ) );
		delete_option( self::INSTALL_FAILED_OPTION );
		update_option( self::DB_VERSION_OPTION, self::DB_VERSION, true );
	}

	/**
	 * Install or upgrade when this site's schema version is not current (a
	 * plugin update does not run the activation hook). Reads one autoloaded
	 * option; after a failed attempt, a second one, and tries again at most
	 * once an hour.
	 */
	public static function maybe_upgrade() {
		if ( self::DB_VERSION === get_option( self::DB_VERSION_OPTION ) ) {
			return;
		}
		$failed = (int) get_option( self::INSTALL_FAILED_OPTION, 0 );
		if ( $failed && time() - $failed < HOUR_IN_SECONDS ) {
			return;
		}
		self::install();
	}

	/**
	 * Whether the last attempt to create the tables failed.
	 *
	 * @return bool
	 */
	public static function install_failed() {
		return self::DB_VERSION !== get_option( self::DB_VERSION_OPTION ) && (bool) get_option( self::INSTALL_FAILED_OPTION, 0 );
	}

	/**
	 * Take the next change number: a row in the change numbers table, marked
	 * pending until end_change().
	 *
	 * Every change the REST API must deliver (a new lead, its status, value,
	 * upload result, erased click ids) writes its own number into the lead
	 * row, and the API serves leads in number order. Numbers come from an
	 * AUTO_INCREMENT key, so two changes never share one. The API never
	 * serves a number at or above a pending one (see high_water()), so a
	 * change that took its number first and reached its lead row last is
	 * still delivered: the reader waits for it.
	 *
	 * @return int The number, or 0 when it could not be taken.
	 */
	public static function begin_change() {
		global $wpdb;
		$changes = self::changes_table();
		for ( $try = 0; $try < 3; $try++ ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table.
			if ( ! $wpdb->query( $wpdb->prepare( 'INSERT INTO %i (started, state) VALUES ( UTC_TIMESTAMP(), 0 )', $changes ) ) ) {
				return 0;
			}
			$seq = (int) $wpdb->insert_id;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table, read fresh.
			$highest = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(seq) FROM %i', self::table() ) );
			if ( $seq > $highest ) {
				return $seq;
			}
			// The numbers fell behind the leads (the table was emptied or
			// restored): move them above the highest number a lead carries.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- As above.
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE seq = %d', $changes, $seq ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- As above.
			$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (seq, started, state) VALUES ( %d, UTC_TIMESTAMP(), 1 )', $changes, $highest + 1 ) );
		}
		return 0;
	}

	/**
	 * Mark a change number as finished, whether or not its write changed a row.
	 *
	 * @param int $seq Change number.
	 */
	public static function end_change( $seq ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table.
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET state = 1 WHERE seq = %d', self::changes_table(), $seq ) );
	}

	/**
	 * SQL condition (prepared) that a change number is still pending and was
	 * taken at most WRITE_WINDOW seconds ago by the database's clock at the
	 * moment the statement runs. Every write carries it, so a write that
	 * comes too late changes nothing instead of landing below a number the
	 * API has already passed.
	 *
	 * @param int $seq Change number.
	 * @return string
	 */
	private static function in_time( $seq ) {
		global $wpdb;
		return $wpdb->prepare( 'EXISTS ( SELECT 1 FROM %i WHERE seq = %d AND state = 0 AND started >= DATE_SUB( UTC_TIMESTAMP(), INTERVAL %d SECOND ) )', self::changes_table(), $seq, self::WRITE_WINDOW );
	}

	/**
	 * Change one lead row under a new change number.
	 *
	 * @param string $lead_id Lead id.
	 * @param string $set     Assignments, already prepared.
	 * @param string $where   Further conditions, already prepared, starting with AND; or ''.
	 * @return int|false Rows changed (0 or 1), false on a database error.
	 */
	private static function change( $lead_id, $set, $where = '' ) {
		global $wpdb;
		$seq = self::begin_change();
		if ( ! $seq ) {
			return false;
		}
		$sql = $wpdb->prepare( 'UPDATE %i SET ', self::table() ) . $set . $wpdb->prepare( ', seq = %d WHERE lead_id = %s ', $seq, $lead_id ) . $where . ' AND ' . self::in_time( $seq );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- The plugin's own table; every part of $sql was prepared above or by the caller.
		$changed = $wpdb->query( $sql );
		self::end_change( $seq );
		return false === $changed ? false : (int) $changed;
	}

	/**
	 * The highest change number the REST API may serve now: every number up
	 * to it has finished (or was given up more than PENDING_TTL seconds ago).
	 *
	 * The highest number is read first, then the pending numbers with a
	 * locking read: on InnoDB that read waits for a number another request
	 * has taken but not yet committed, which a plain read would not see.
	 *
	 * @return int|null The number (0 before any change), null on a database error.
	 */
	public static function high_water() {
		global $wpdb;
		$changes = self::changes_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table, read fresh.
		$highest = $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(seq) FROM %i', $changes ) );
		if ( '' !== (string) $wpdb->last_error ) {
			return null;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- As above.
		$pending = $wpdb->get_results( $wpdb->prepare( 'SELECT seq, started < DATE_SUB( UTC_TIMESTAMP(), INTERVAL %d SECOND ) AS given_up FROM %i WHERE state = 0 ORDER BY seq ASC LOCK IN SHARE MODE', self::PENDING_TTL, $changes ), ARRAY_A );
		if ( '' !== (string) $wpdb->last_error || ! is_array( $pending ) ) {
			return null;
		}
		$highest = (int) $highest;
		foreach ( $pending as $row ) {
			if ( ! (int) $row['given_up'] ) {
				return min( $highest, (int) $row['seq'] - 1 );
			}
		}
		return $highest;
	}

	/**
	 * Current time as a MySQL UTC datetime.
	 *
	 * @param int|null $time Unix time, or now.
	 * @return string
	 */
	public static function datetime( $time = null ) {
		return gmdate( 'Y-m-d H:i:s', null === $time ? time() : (int) $time );
	}

	/**
	 * A stored UTC datetime as RFC 3339, or null.
	 *
	 * @param string|null $datetime MySQL datetime.
	 * @return string|null
	 */
	public static function rfc3339( $datetime ) {
		if ( ! is_string( $datetime ) || '' === $datetime || 0 === strpos( $datetime, '0000' ) ) {
			return null;
		}
		$time = strtotime( $datetime . ' UTC' );
		return false === $time ? null : gmdate( 'Y-m-d\TH:i:s\Z', $time );
	}

	/**
	 * The currency leads are recorded in: the setting, else WooCommerce's
	 * currency, else USD.
	 *
	 * @return string ISO 4217 code.
	 */
	public static function currency() {
		$setting = (string) AEFF_Settings::get( 'lead_currency' );
		if ( preg_match( '/^[A-Z]{3}$/', $setting ) ) {
			return $setting;
		}
		if ( function_exists( 'get_woocommerce_currency' ) ) {
			$woo = (string) get_woocommerce_currency();
			if ( preg_match( '/^[A-Z]{3}$/', $woo ) ) {
				return $woo;
			}
		}
		return 'USD';
	}

	/**
	 * Default lead values per form.
	 *
	 * @return array "source:form id" => float.
	 */
	public static function form_values() {
		$values = get_option( self::FORM_VALUES_OPTION, array() );
		return is_array( $values ) ? $values : array();
	}

	/**
	 * The default lead value for one form, or null.
	 *
	 * @param string $source  Form source.
	 * @param string $form_id Form id.
	 * @return float|null
	 */
	public static function form_value( $source, $form_id ) {
		$values = self::form_values();
		$key    = $source . ':' . $form_id;
		return isset( $values[ $key ] ) && is_numeric( $values[ $key ] ) ? (float) $values[ $key ] : null;
	}

	/**
	 * A lead value from user input: a number from 0 to MAX_VALUE with at
	 * most two decimals, '' for none.
	 *
	 * @param mixed $raw Input.
	 * @return float|null|false The value, null for none, false when invalid.
	 */
	public static function parse_value( $raw ) {
		if ( null === $raw ) {
			return null;
		}
		$raw = trim( (string) $raw );
		if ( '' === $raw ) {
			return null;
		}
		if ( ! preg_match( '/^[0-9]{1,10}(\.[0-9]{1,2})?$/', $raw ) ) {
			return false;
		}
		$value = (float) $raw;
		return $value <= self::MAX_VALUE ? $value : false;
	}

	/**
	 * Store the default value of the given forms.
	 *
	 * @param array $values "source:form id" => float|null.
	 */
	public static function save_form_values( array $values ) {
		$clean = array();
		foreach ( $values as $key => $value ) {
			if ( null !== $value && preg_match( '/^(cf7|wpforms|gravityforms|elementor):[A-Za-z0-9_-]{1,100}$/', (string) $key ) ) {
				$clean[ (string) $key ] = (float) $value;
			}
		}
		update_option( self::FORM_VALUES_OPTION, $clean, false );
	}

	/**
	 * Clean a form id or title (data the site owner wrote).
	 *
	 * @param mixed $text Text.
	 * @param int   $max  Longest length.
	 * @return string
	 */
	public static function clean_text( $text, $max ) {
		$text = sanitize_text_field( is_scalar( $text ) ? (string) $text : '' );
		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $max ) : substr( $text, 0, $max );
	}

	/**
	 * Clean a page path: the path of a URL, without host, query string or
	 * fragment.
	 *
	 * @param string $url URL or path.
	 * @return string
	 */
	public static function clean_path( $url ) {
		$path = wp_parse_url( (string) $url, PHP_URL_PATH );
		if ( ! is_string( $path ) || '' === $path || '/' !== $path[0] ) {
			return '';
		}
		$path = preg_replace( '/[^\x21-\x7E]/', '', $path );
		return substr( (string) $path, 0, 500 );
	}

	/**
	 * Create a lead.
	 *
	 * @param array $lead form_source, form_id, form_title, entry_id,
	 *                    landing_path, click (gclid, gbraid, wbraid,
	 *                    click_time), consent (ad_user_data,
	 *                    ad_personalization) and event_token (a hash or null).
	 * @return array|null The stored row, or null when it could not be written.
	 */
	public static function create( array $lead ) {
		global $wpdb;
		$source = isset( $lead['form_source'] ) ? (string) $lead['form_source'] : '';
		if ( ! in_array( $source, self::SOURCES, true ) ) {
			return null;
		}
		$form_id = self::clean_text( isset( $lead['form_id'] ) ? $lead['form_id'] : '', 100 );
		$click   = isset( $lead['click'] ) && is_array( $lead['click'] ) ? $lead['click'] : array();
		$consent = isset( $lead['consent'] ) && is_array( $lead['consent'] ) ? $lead['consent'] : array();
		$now     = self::datetime();
		$value   = self::form_value( $source, $form_id );
		$row     = array(
			'lead_id'                    => wp_generate_uuid4(),
			'created'                    => $now,
			'updated'                    => $now,
			'status'                     => 'new',
			'lead_value'                 => $value,
			'currency'                   => self::currency(),
			'form_source'                => $source,
			'form_id'                    => $form_id,
			'form_title'                 => self::clean_text( isset( $lead['form_title'] ) ? $lead['form_title'] : '', 200 ),
			'entry_id'                   => self::clean_text( isset( $lead['entry_id'] ) ? $lead['entry_id'] : '', 100 ),
			'landing_path'               => self::clean_path( isset( $lead['landing_path'] ) ? $lead['landing_path'] : '' ),
			'consent_ad_user_data'       => self::consent_value( isset( $consent['ad_user_data'] ) ? $consent['ad_user_data'] : '' ),
			'consent_ad_personalization' => self::consent_value( isset( $consent['ad_personalization'] ) ? $consent['ad_personalization'] : '' ),
			'event_token'                => isset( $lead['event_token'] ) && is_string( $lead['event_token'] ) && preg_match( '/^[0-9a-f]{64}$/', $lead['event_token'] ) ? $lead['event_token'] : null,
		);
		foreach ( array( 'gclid', 'gbraid', 'wbraid' ) as $key ) {
			$row[ $key ] = isset( $click[ $key ] ) && is_string( $click[ $key ] ) && preg_match( AEFF_Click_Ids::ID_PATTERN, $click[ $key ] ) ? $click[ $key ] : null;
		}
		$row['click_time'] = isset( $click['click_time'] ) && is_int( $click['click_time'] ) && ( $row['gclid'] || $row['gbraid'] || $row['wbraid'] ) ? self::datetime( $click['click_time'] ) : null;

		$seq = self::begin_change();
		if ( ! $seq ) {
			return null;
		}
		$row['seq'] = $seq;
		$values     = array();
		foreach ( $row as $column => $value ) {
			// Each value is named after its column: SQL as plain as it gets,
			// which every database WordPress runs on reads the same way.
			if ( null === $value ) {
				$values[] = 'NULL AS ' . $column;
			} elseif ( is_int( $value ) ) {
				$values[] = $wpdb->prepare( '%d', $value ) . ' AS ' . $column;
			} elseif ( is_float( $value ) ) {
				$values[] = $wpdb->prepare( '%f', $value ) . ' AS ' . $column;
			} else {
				$values[] = $wpdb->prepare( '%s', $value ) . ' AS ' . $column;
			}
		}
		// One statement: the row is inserted only while its change number is
		// still pending and in time (see in_time()).
		$sql = $wpdb->prepare( 'INSERT INTO %i (', self::table() ) . implode( ', ', array_keys( $row ) ) . ') SELECT ' . implode( ', ', $values ) . $wpdb->prepare( ' FROM %i WHERE seq = %d AND state = 0 AND started >= DATE_SUB( UTC_TIMESTAMP(), INTERVAL %d SECOND )', self::changes_table(), $seq, self::WRITE_WINDOW );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- The plugin's own table; column names are this method's own keys and every value was prepared above.
		$inserted = $wpdb->query( $sql );
		self::end_change( $seq );
		return 1 === $inserted ? $row : null;
	}

	/**
	 * A consent flag value.
	 *
	 * @param mixed $value Raw value.
	 * @return string granted, denied or unknown.
	 */
	public static function consent_value( $value ) {
		return in_array( $value, array( 'granted', 'denied' ), true ) ? $value : 'unknown';
	}

	/**
	 * Whether a string is a lowercase UUID v4.
	 *
	 * @param mixed $id Value.
	 * @return bool
	 */
	public static function is_uuid( $id ) {
		return is_string( $id ) && (bool) preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $id );
	}

	/**
	 * One lead row by its lead id.
	 *
	 * @param string $lead_id Lead id.
	 * @return array|null
	 */
	public static function find( $lead_id ) {
		global $wpdb;
		if ( ! self::is_uuid( $lead_id ) ) {
			return null;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table, read fresh.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE lead_id = %s', self::table(), $lead_id ), ARRAY_A );
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Set the status of leads. A lead keeps the first time it became
	 * qualified and a customer.
	 *
	 * @param string[] $lead_ids Lead ids.
	 * @param string   $status   New status.
	 * @return int Leads changed.
	 */
	public static function set_status( array $lead_ids, $status ) {
		global $wpdb;
		if ( ! in_array( $status, self::STATUSES, true ) ) {
			return 0;
		}
		$changed = 0;
		foreach ( array_unique( $lead_ids ) as $lead_id ) {
			$row = self::find( $lead_id );
			if ( ! $row || $row['status'] === $status ) {
				continue;
			}
			// The time is taken per lead, just before its write.
			$now = self::datetime();
			$set = $wpdb->prepare( 'status = %s, status_changed_at = %s, updated = %s', $status, $now, $now );
			if ( 'qualified' === $status ) {
				$set .= $wpdb->prepare( ', qualified_at = COALESCE( qualified_at, %s )', $now );
			}
			if ( 'customer' === $status ) {
				$set .= $wpdb->prepare( ', customer_at = COALESCE( customer_at, %s )', $now );
			}
			$changed += (int) self::change( $row['lead_id'], $set, $wpdb->prepare( 'AND status <> %s', $status ) );
		}
		return $changed;
	}

	/**
	 * Set a lead's value and currency.
	 *
	 * @param string     $lead_id  Lead id.
	 * @param float|null $value    Value, or null for none.
	 * @param string     $currency ISO 4217 code.
	 * @return bool
	 */
	public static function set_value( $lead_id, $value, $currency ) {
		global $wpdb;
		$row = self::find( $lead_id );
		if ( ! $row || ! preg_match( '/^[A-Z]{3}$/', (string) $currency ) || ( null !== $value && ( ! is_float( $value ) || $value < 0 || $value > self::MAX_VALUE ) ) ) {
			return false;
		}
		$set = ( null === $value ? 'lead_value = NULL' : $wpdb->prepare( 'lead_value = %f', $value ) ) . $wpdb->prepare( ', currency = %s, updated = %s', $currency, self::datetime() );
		return 1 === self::change( $row['lead_id'], $set );
	}

	/**
	 * Remove the Google Ads click ids and the form plugin's entry id from
	 * leads (a privacy erasure, or the form plugin deleted the entry). Each
	 * lead gets its own change number, so the REST API delivers the lead
	 * again without them.
	 *
	 * @param string $source   Form source.
	 * @param string $entry_id The form plugin's entry id.
	 * @return int Leads changed.
	 */
	public static function forget_entry( $source, $entry_id ) {
		global $wpdb;
		$entry_id = self::clean_text( $entry_id, 100 );
		if ( ! in_array( $source, self::SOURCES, true ) || '' === $entry_id ) {
			return 0;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table, read fresh.
		$ids     = $wpdb->get_col( $wpdb->prepare( 'SELECT lead_id FROM %i WHERE form_source = %s AND entry_id = %s', self::table(), $source, $entry_id ) );
		$changed = 0;
		foreach ( (array) $ids as $lead_id ) {
			$set      = "gclid = NULL, gbraid = NULL, wbraid = NULL, click_time = NULL, entry_id = ''" . $wpdb->prepare( ', updated = %s', self::datetime() );
			$changed += (int) self::change( $lead_id, $set );
		}
		return $changed;
	}

	/**
	 * The leads of a form plugin's entries.
	 *
	 * @param string   $source    Form source.
	 * @param string[] $entry_ids Entry ids.
	 * @return array[] Lead rows.
	 */
	public static function by_entries( $source, array $entry_ids ) {
		global $wpdb;
		$rows = array();
		foreach ( array_slice( array_unique( array_map( 'strval', $entry_ids ) ), 0, 500 ) as $entry_id ) {
			if ( '' === $entry_id || ! in_array( $source, self::SOURCES, true ) ) {
				continue;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table, read fresh.
			$found = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE form_source = %s AND entry_id = %s', self::table(), $source, $entry_id ), ARRAY_A );
			$rows  = array_merge( $rows, is_array( $found ) ? $found : array() );
		}
		return $rows;
	}

	/**
	 * Record Ad-Efficiency's Google Ads upload result for a lead. Only the
	 * upload fields (and the updated time) change.
	 *
	 * @param string $lead_id Lead id.
	 * @param array  $upload  status, at (MySQL UTC datetime), customer_id,
	 *                        conversion_action, message (string or null).
	 * @param array  $from    The upload statuses the lead may have now; the
	 *                        condition is part of the same UPDATE, so a
	 *                        concurrent change cannot slip in between.
	 * @return int|false Rows changed (0 when the lead is not in one of those
	 *                   statuses, or the write came too late), false on a
	 *                   database error.
	 */
	public static function set_upload( $lead_id, array $upload, array $from ) {
		global $wpdb;
		$from = array_values( array_intersect( array_merge( array( 'none' ), self::UPLOAD_STATUSES ), $from ) );
		if ( array() === $from ) {
			return 0;
		}
		$in = implode( ', ', array_fill( 0, count( $from ), '%s' ) );
		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $in holds only %s placeholders, one per status.
		$set   = $wpdb->prepare( 'upload_status = %s, upload_at = %s, upload_customer_id = %s, upload_conversion_action = %s, updated = %s', $upload['status'], $upload['at'], $upload['customer_id'], $upload['conversion_action'], self::datetime() );
		$set  .= null === $upload['message'] ? ', upload_message = NULL' : $wpdb->prepare( ', upload_message = %s', $upload['message'] );
		$where = $wpdb->prepare( "AND upload_status IN ( $in )", $from );
		// phpcs:enable
		return self::change( $lead_id, $set, $where );
	}

	/**
	 * Take a lead's generate_lead event, once: the row's event token hash is
	 * cleared with a conditional UPDATE, so of two requests with the same
	 * token only one gets the event. Only within EVENT_WINDOW of creation.
	 *
	 * @param string $token_hash SHA-256 of the page's token.
	 * @return array|null The lead row, or null.
	 */
	public static function take_event( $token_hash ) {
		global $wpdb;
		if ( ! is_string( $token_hash ) || ! preg_match( '/^[0-9a-f]{64}$/', $token_hash ) ) {
			return null;
		}
		$since = self::datetime( time() - self::EVENT_WINDOW );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table, read fresh.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE event_token = %s AND created >= %s ORDER BY row_id LIMIT 1', self::table(), $token_hash, $since ), ARRAY_A );
		if ( ! is_array( $row ) ) {
			return null;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- An atomic take: only one request clears the token.
		$taken = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET event_token = NULL WHERE row_id = %d AND event_token = %s', self::table(), $row['row_id'], $token_hash ) );
		return 1 === $taken ? $row : null;
	}

	/**
	 * The generate_lead event of a lead row.
	 *
	 * @param array $row Lead row.
	 * @return array
	 */
	public static function event( array $row ) {
		$event = array(
			'event'       => 'generate_lead',
			'form_source' => (string) $row['form_source'],
			'form_id'     => (string) $row['form_id'],
			'lead_id'     => (string) $row['lead_id'],
		);
		if ( null !== $row['lead_value'] && '' !== $row['lead_value'] ) {
			$event['value']    = (float) $row['lead_value'];
			$event['currency'] = (string) $row['currency'];
		}
		return $event;
	}

	/**
	 * Daily retention cleanup: delete leads older than the retention setting,
	 * in batches, and clear event tokens past their window.
	 */
	public static function cleanup() {
		global $wpdb;
		if ( get_option( self::DB_VERSION_OPTION ) !== self::DB_VERSION ) {
			return;
		}
		$days    = (int) AEFF_Settings::get( 'lead_retention_days' );
		$days    = max( AEFF_Settings::MIN_RETENTION, min( AEFF_Settings::MAX_RETENTION, $days ) );
		$cutoff  = self::datetime( time() - $days * DAY_IN_SECONDS );
		$batches = 0;
		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Batched retention cleanup of the plugin's own table.
			$deleted = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created < %s LIMIT %d', self::table(), $cutoff, self::BATCH ) );
			++$batches;
		} while ( $deleted && $deleted >= self::BATCH && $batches < self::MAX_BATCHES );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- As above.
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET event_token = NULL WHERE event_token IS NOT NULL AND created < %s', self::table(), self::datetime( time() - self::EVENT_WINDOW ) ) );

		// Change numbers older than a day, finished or given up. The highest
		// one stays: on older MySQL and MariaDB an AUTO_INCREMENT key starts
		// again after the highest row when the server restarts.
		$changes = self::changes_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- As above.
		$highest = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(seq) FROM %i', $changes ) );
		$batches = 0;
		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- As above.
			$deleted = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE seq < %d AND started < DATE_SUB( UTC_TIMESTAMP(), INTERVAL %d SECOND ) LIMIT %d', $changes, $highest, DAY_IN_SECONDS, self::BATCH ) );
			++$batches;
		} while ( $deleted && $deleted >= self::BATCH && $batches < self::MAX_BATCHES );
	}

	/**
	 * A lead row in the shape of the REST contract.
	 *
	 * @param array $row Lead row.
	 * @return array
	 */
	public static function to_contract( array $row ) {
		$consent = static function ( $value ) {
			return self::consent_value( $value );
		};
		return array(
			'id'                => (string) $row['lead_id'],
			'created'           => self::rfc3339( $row['created'] ),
			'updated'           => self::rfc3339( $row['updated'] ),
			'status'            => (string) $row['status'],
			'status_changed_at' => self::rfc3339( $row['status_changed_at'] ),
			'qualified_at'      => self::rfc3339( $row['qualified_at'] ),
			'customer_at'       => self::rfc3339( $row['customer_at'] ),
			'value'             => null === $row['lead_value'] || '' === $row['lead_value'] ? null : (float) $row['lead_value'],
			'currency'          => (string) $row['currency'],
			'form_source'       => (string) $row['form_source'],
			'form_id'           => (string) $row['form_id'],
			'form_title'        => (string) $row['form_title'],
			'landing_path'      => (string) $row['landing_path'],
			'click'             => array(
				'gclid'      => '' === (string) $row['gclid'] ? null : (string) $row['gclid'],
				'gbraid'     => '' === (string) $row['gbraid'] ? null : (string) $row['gbraid'],
				'wbraid'     => '' === (string) $row['wbraid'] ? null : (string) $row['wbraid'],
				'click_time' => self::rfc3339( $row['click_time'] ),
			),
			'consent'           => array(
				'ad_user_data'       => $consent( $row['consent_ad_user_data'] ),
				'ad_personalization' => $consent( $row['consent_ad_personalization'] ),
			),
			'google_ads_upload' => array(
				'status'            => in_array( $row['upload_status'], self::UPLOAD_STATUSES, true ) ? (string) $row['upload_status'] : 'none',
				'at'                => self::rfc3339( $row['upload_at'] ),
				'customer_id'       => '' === (string) $row['upload_customer_id'] ? null : (string) $row['upload_customer_id'],
				'conversion_action' => '' === (string) $row['upload_conversion_action'] ? null : (string) $row['upload_conversion_action'],
				'message'           => '' === (string) $row['upload_message'] ? null : (string) $row['upload_message'],
			),
		);
	}
}
