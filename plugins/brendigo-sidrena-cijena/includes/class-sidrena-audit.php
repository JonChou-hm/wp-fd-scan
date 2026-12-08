<?php
/**
 * Sidrena source file.
 *
 * @package Sidrena
 * @author Brendigo
 * @link https://brendigo.com/sidrene-cijene/
 * @see https://brendigo.com/
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lightweight local audit trail for administrative and automated Sidrena events.
 * No data is transmitted outside the WordPress installation.
 */
final class Sidrena_Audit {
	const MAX_MESSAGE_BYTES = 2000;
	const MAX_CONTEXT_BYTES = 20000;
	const MAX_ROWS          = 5000;
	const RETENTION_DAYS    = 400;

	private static $instance;

	public static function instance() {
		if ( ! self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function hooks() {
		add_action( 'sidrena_daily_generation', array( $this, 'prune' ), 200 );
		add_action( 'sidrena_publication_watch', array( $this, 'prune' ), 200 );
		add_action( 'admin_init', array( $this, 'privacy_policy_content' ) );
	}

	/**
	 * Suggest transparent privacy-policy text for the site administrator.
	 *
	 * Sidrena does not transmit telemetry to Brendigo, but the local audit log
	 * stores the acting WordPress user ID for administrative events. WordPress
	 * recommends that plugins which store user-related data disclose that in the
	 * Privacy Policy Guide.
	 */
	public function privacy_policy_content() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		$content  = '<p>' . esc_html__( 'Brendigo Sidrena Cijena na ovoj WordPress stranici lokalno pohranjuje postavke cjenika, metapodatke generiranih objava i administratorski zapis aktivnosti. Zapis može sadržavati WordPress korisnički ID administratora koji je izvršio radnju, a zapisi se automatski uklanjaju nakon 400 dana i ograničeni su na najviše 5.000 redaka.', 'brendigo-sidrena-cijena' ) . '</p>';
		$content .= '<p>' . esc_html__( 'Plugin ne šalje telemetriju ni analitiku korištenja Brendigu. Javni CSV/XML/HTML izlazi sadrže podatke kataloga i lokacija koje je vlasnik stranice odredio za objavu. Neobavezne obavijesti o neuspjehu šalju se putem WordPress mail sustava konfiguriranog na ovoj stranici.', 'brendigo-sidrena-cijena' ) . '</p>';

		wp_add_privacy_policy_content(
			esc_html__( 'Brendigo Sidrena Cijena', 'brendigo-sidrena-cijena' ),
			wp_kses_post( $content )
		);
	}

	public static function table_name() {
		global $wpdb;
		return $wpdb->prefix . 'sidrena_audit_log';
	}

	public static function log( $event, $status = 'info', $message = '', $context = array(), $user_id = null ) {
		global $wpdb;
		$table = self::table_name();

		if ( ! self::table_exists() ) {
			return false;
		}

		$event = substr( sanitize_key( $event ), 0, 64 );
		if ( '' === $event ) {
			$event = 'sidrena_event';
		}

		$status = sanitize_key( $status );
		if ( ! in_array( $status, array( 'info', 'success', 'warning', 'error' ), true ) ) {
			$status = 'info';
		}

		if ( null === $user_id ) {
			$user_id = get_current_user_id();
		}

		$encoded = self::encode_context( $context );
		$message = self::trim_bytes( sanitize_textarea_field( (string) $message ), self::MAX_MESSAGE_BYTES );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Sidrena uses bounded queries against its own plugin tables.
		return false !== $wpdb->insert(
			$table,
			array(
				'event_type' => $event,
				'status'     => $status,
				'message'    => $message,
				'context'    => $encoded,
				'user_id'    => absint( $user_id ),
				'created_at' => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%s', '%s', '%d', '%s' )
		);
	}

	public static function recent( $limit = 100 ) {
		global $wpdb;
		$table = self::table_name();
		$limit = min( 250, max( 1, absint( $limit ) ) );

		if ( ! self::table_exists() ) {
			return array();
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Sidrena uses bounded queries against its own plugin tables.
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, event_type, status, message, context, user_id, created_at FROM %i ORDER BY id DESC LIMIT %d",
				$table,
				$limit
			),
			ARRAY_A
		);
	}

	public static function count_rows() {
		global $wpdb;
		$table = self::table_name();

		if ( ! self::table_exists() ) {
			return 0;
		}

		return absint( $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned audit table.
	}

	public function prune() {
		global $wpdb;
		$table = self::table_name();

		if ( ! self::table_exists() ) {
			return;
		}

		$cutoff = wp_date( 'Y-m-d H:i:s', time() - ( self::RETENTION_DAYS * DAY_IN_SECONDS ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Sidrena uses bounded queries against its own plugin tables.
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM %i WHERE created_at < %s",
				$table,
				$cutoff
			)
		);

		$row_count = self::count_rows();
		if ( $row_count <= self::MAX_ROWS ) {
			return;
		}

		$offset  = self::MAX_ROWS - 1;
		$keep_id = absint(
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Sidrena uses bounded queries against its own plugin tables.
			$wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM %i ORDER BY id DESC LIMIT 1 OFFSET %d",
					$table,
					$offset
				)
			)
		);

		if ( $keep_id > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Sidrena uses bounded queries against its own plugin tables.
			$wpdb->query(
				$wpdb->prepare(
					"DELETE FROM %i WHERE id < %d",
					$table,
					$keep_id
				)
			);
		}
	}

	private static function table_exists() {
		global $wpdb;
		$table = self::table_name();
		$like  = $wpdb->esc_like( $table );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Sidrena uses bounded queries against its own plugin tables.
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $like ) );
	}

	private static function encode_context( $context ) {
		if ( empty( $context ) ) {
			return '';
		}

		$encoded = wp_json_encode( $context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		if ( false === $encoded ) {
			$encoded = wp_json_encode( array( 'encoding_error' => true ) );
		}
		$encoded = (string) $encoded;

		if ( strlen( $encoded ) <= self::MAX_CONTEXT_BYTES ) {
			return $encoded;
		}

		$original_bytes = strlen( $encoded );
		$preview_limit  = min( 8000, max( 256, (int) floor( ( self::MAX_CONTEXT_BYTES - 512 ) / 2 ) ) );
		$summary        = wp_json_encode(
			array(
				'truncated'      => true,
				'original_bytes' => $original_bytes,
				'preview'        => self::cut_utf8_bytes( $encoded, $preview_limit ),
			),
			JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
		);

		return false === $summary ? '{"truncated":true}' : (string) $summary;
	}

	private static function trim_bytes( $value, $max_bytes ) {
		$value     = (string) $value;
		$max_bytes = max( 1, absint( $max_bytes ) );

		if ( strlen( $value ) <= $max_bytes ) {
			return $value;
		}

		$suffix       = '… [skraćeno]';
		$suffix_bytes = strlen( $suffix );
		if ( $max_bytes <= $suffix_bytes ) {
			return self::cut_utf8_bytes( $suffix, $max_bytes );
		}

		$prefix = self::cut_utf8_bytes( $value, $max_bytes - $suffix_bytes );
		return rtrim( $prefix ) . $suffix;
	}

	private static function cut_utf8_bytes( $value, $max_bytes ) {
		$value     = (string) $value;
		$max_bytes = max( 0, (int) $max_bytes );

		if ( 0 === $max_bytes || '' === $value ) {
			return '';
		}
		if ( strlen( $value ) <= $max_bytes ) {
			return $value;
		}
		if ( function_exists( 'mb_strcut' ) ) {
			return mb_strcut( $value, 0, $max_bytes, 'UTF-8' );
		}

		$cut = substr( $value, 0, $max_bytes );
		while ( '' !== $cut && 1 !== preg_match( '//u', $cut ) ) {
			$cut = substr( $cut, 0, -1 );
		}
		return $cut;
	}
}
