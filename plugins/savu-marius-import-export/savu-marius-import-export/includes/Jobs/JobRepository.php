<?php
/**
 * Acces la tabelele de job-uri și jurnal.
 *
 * @package SavuMarius\ImportExport
 */

namespace SavuMarius\ImportExport\Jobs;

use SavuMarius\ImportExport\Install\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * CRUD pentru `{prefix}smie_jobs` și `{prefix}smie_log`.
 */
class JobRepository {

	/**
	 * Stările posibile ale unui job.
	 */
	const STATUSES = array( 'draft', 'previewed', 'queued', 'running', 'paused', 'done', 'failed', 'cancelled', 'undone' );

	/**
	 * Nivelurile mesajelor din jurnal.
	 */
	const LEVELS = array( 'success', 'info', 'warning', 'error' );

	/**
	 * Tipurile de job: import (din fișier) sau export (în fișier). Se stabilește la creare și nu se mai schimbă.
	 */
	const KINDS = array( 'import', 'export' );

	/**
	 * Coloanele salvate ca JSON.
	 */
	const JSON_COLUMNS = array( 'mapping', 'options', 'stats' );

	/**
	 * Coloanele care pot fi modificate.
	 */
	const COLUMNS = array( 'status', 'file_path', 'file_name', 'file_type', 'sheet', 'header_row', 'mapping', 'options', 'stats', 'total_groups', 'pos', 'started_at', 'finished_at' );

	/**
	 * Creează un job nou (status `draft`).
	 *
	 * @param array $data Coloanele inițiale.
	 * @return int ID-ul job-ului (0 la eroare).
	 */
	public function create( array $data = array() ) {
		global $wpdb;
		$row = $this->prepare( $data );

		$row['uuid']       = wp_generate_uuid4();
		$row['kind']       = isset( $data['kind'] ) && in_array( $data['kind'], self::KINDS, true ) ? $data['kind'] : 'import';
		$row['status']     = isset( $row['status'] ) ? $row['status'] : 'draft';
		$row['created_by'] = get_current_user_id();
		$row['created_at'] = current_time( 'mysql', true );

		$ok = $wpdb->insert( Schema::tables()['jobs'], $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Un job după ID.
	 *
	 * @param int $id ID-ul.
	 * @return array|null
	 */
	public function get( $id ) {
		global $wpdb;
		$table = Schema::tables()['jobs'];
		$row   = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $row ? $this->hydrate( $row ) : null;
	}

	/**
	 * Un job după UUID.
	 *
	 * @param string $uuid UUID-ul.
	 * @return array|null
	 */
	public function get_by_uuid( $uuid ) {
		global $wpdb;
		$table = Schema::tables()['jobs'];
		$row   = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE uuid = %s', $table, $uuid ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $row ? $this->hydrate( $row ) : null;
	}

	/**
	 * Modifică un job.
	 *
	 * @param int   $id   ID-ul.
	 * @param array $data Coloanele de modificat.
	 * @return bool
	 */
	public function update( $id, array $data ) {
		global $wpdb;
		$row = $this->prepare( $data );
		if ( ! $row ) {
			return false;
		}
		return false !== $wpdb->update( Schema::tables()['jobs'], $row, array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Schimbă statusul doar dacă cel curent e unul dintre cele așteptate, atomic (o singură interogare UPDATE … WHERE).
	 * Așa, un lot care rulează nu poate suprascrie o pauză sau o oprire cerută între timp.
	 *
	 * @param int      $id    ID-ul.
	 * @param string[] $from  Statusurile din care se poate trece.
	 * @param string   $to    Statusul nou.
	 * @param array    $extra Alte coloane de modificat odată cu statusul.
	 * @return bool true dacă statusul a fost schimbat.
	 */
	public function transition( $id, array $from, $to, array $extra = array() ) {
		global $wpdb;
		$from = array_values( array_intersect( $from, self::STATUSES ) );
		if ( ! $from || ! in_array( $to, self::STATUSES, true ) ) {
			return false;
		}
		$where = array( 'id' => (int) $id );
		$row   = $this->prepare( array_merge( $extra, array( 'status' => $to ) ) );
		$table = Schema::tables()['jobs'];
		$sets  = array();
		$args  = array( $table );
		foreach ( $row as $col => $value ) {
			if ( null === $value ) {
				$sets[] = "`{$col}` = NULL";
				continue;
			}
			$sets[] = "`{$col}` = %s";
			$args[] = $value;
		}
		$args[] = $where['id'];
		$args   = array_merge( $args, $from );
		$in     = implode( ', ', array_fill( 0, count( $from ), '%s' ) );
		$sql    = 'UPDATE %i SET ' . implode( ', ', $sets ) . " WHERE id = %d AND status IN ({$in})";
		return 1 === (int) $wpdb->query( $wpdb->prepare( $sql, $args ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $sql: doar coloane din lista COLUMNS și placeholders.
	}

	/**
	 * Statusul curent, citit direct din DB (fără alte coloane).
	 *
	 * @param int $id ID-ul.
	 * @return string '' dacă job-ul nu există.
	 */
	public function status( $id ) {
		global $wpdb;
		$table = Schema::tables()['jobs'];
		return (string) $wpdb->get_var( $wpdb->prepare( 'SELECT status FROM %i WHERE id = %d', $table, $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Importurile care rulează acum (în coadă sau în lucru), în afară de unul.
	 *
	 * @param int $except ID-ul exclus.
	 * @return int
	 */
	public function count_active( $except = 0 ) {
		global $wpdb;
		$table = Schema::tables()['jobs'];
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status IN ('queued', 'running') AND id <> %d", $table, $except ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Lista job-urilor, cele mai noi primele.
	 *
	 * @param array $args kind (import | export, gol = toate), status (unul sau mai multe, separate prin virgulă),
	 *                    from / to (Y-m-d, în fusul orar al site-ului, inclusiv), per_page, page.
	 * @return array{items: array[], total: int}
	 */
	public function list( array $args = array() ) {
		global $wpdb;
		$args     = wp_parse_args(
			$args,
			array(
				'kind'     => '',
				'status'   => '',
				'from'     => '',
				'to'       => '',
				'per_page' => 20,
				'page'     => 1,
			)
		);
		$table    = Schema::tables()['jobs'];
		$per_page = max( 1, min( 100, (int) $args['per_page'] ) );
		$offset   = ( max( 1, (int) $args['page'] ) - 1 ) * $per_page;

		$where  = array();
		$params = array();
		if ( in_array( $args['kind'], self::KINDS, true ) ) {
			$where[]  = 'kind = %s';
			$params[] = $args['kind'];
		}
		$statuses = array_values( array_intersect( array_map( 'trim', explode( ',', (string) $args['status'] ) ), self::STATUSES ) );
		if ( $statuses ) {
			$where[] = 'status IN (' . implode( ', ', array_fill( 0, count( $statuses ), '%s' ) ) . ')';
			$params  = array_merge( $params, $statuses );
		}
		$from = self::day_to_utc( (string) $args['from'], false );
		if ( '' !== $from ) {
			$where[]  = 'created_at >= %s';
			$params[] = $from;
		}
		$to = self::day_to_utc( (string) $args['to'], true );
		if ( '' !== $to ) {
			$where[]  = 'created_at < %s';
			$params[] = $to;
		}
		$sql_where = $where ? 'WHERE ' . implode( ' AND ', $where ) : '';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- WHERE construit dinamic, doar din texte fixe cu placeholders.
		$params = array_merge( array( $table ), $params );
		$total  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i {$sql_where}", $params ) );
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i {$sql_where} ORDER BY id DESC LIMIT %d OFFSET %d", array_merge( $params, array( $per_page, $offset ) ) ), ARRAY_A );
		// phpcs:enable

		return array(
			'items' => array_map( array( $this, 'hydrate' ), (array) $rows ),
			'total' => $total,
		);
	}

	/**
	 * Adaugă un mesaj în jurnalul unui job.
	 *
	 * @param int    $job_id     ID-ul job-ului.
	 * @param string $level      success | info | warning | error.
	 * @param string $message    Mesajul.
	 * @param int    $file_row   Rândul din fișier.
	 * @param string $sku        SKU-ul.
	 * @param int    $product_id ID-ul produsului.
	 * @return bool
	 */
	public function log( $job_id, $level, $message, $file_row = 0, $sku = '', $product_id = 0 ) {
		global $wpdb;
		return (bool) $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			Schema::tables()['log'],
			array(
				'job_id'     => (int) $job_id,
				'file_row'   => (int) $file_row,
				'sku'        => (string) $sku,
				'level'      => in_array( $level, self::LEVELS, true ) ? $level : 'info',
				'message'    => (string) $message,
				'product_id' => (int) $product_id,
				'created_at' => current_time( 'mysql', true ),
			)
		);
	}

	/**
	 * Mesajele din jurnalul unui job, în ordine.
	 *
	 * @param int $job_id   ID-ul job-ului.
	 * @param int $after_id Doar mesajele cu ID mai mare (pentru jurnalul live).
	 * @param int $limit    Numărul maxim.
	 * @return array[]
	 */
	public function get_log( $job_id, $after_id = 0, $limit = 500 ) {
		global $wpdb;
		$table = Schema::tables()['log'];
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE job_id = %d AND id > %d ORDER BY id ASC LIMIT %d', $table, $job_id, $after_id, $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Ultimele mesaje din jurnalul unui job, în ordine (la redeschiderea paginii unui import mare).
	 *
	 * @param int $job_id ID-ul job-ului.
	 * @param int $limit  Numărul maxim.
	 * @return array[]
	 */
	public function get_log_tail( $job_id, $limit = 300 ) {
		global $wpdb;
		$table = Schema::tables()['log'];
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE job_id = %d ORDER BY id DESC LIMIT %d', $table, $job_id, $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return array_reverse( $rows );
	}

	/**
	 * Câte mesaje are jurnalul unui job.
	 *
	 * @param int $job_id ID-ul job-ului.
	 * @return int
	 */
	public function count_log( $job_id ) {
		global $wpdb;
		$table = Schema::tables()['log'];
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE job_id = %d', $table, $job_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * O zi (Y-m-d, în fusul orar al site-ului) ca moment UTC: începutul ei sau începutul zilei următoare.
	 *
	 * @param string $day      Ziua.
	 * @param bool   $next_day Începutul zilei următoare (pentru „până la”, inclusiv).
	 * @return string „Y-m-d H:i:s” UTC, sau '' dacă ziua nu e validă.
	 */
	private static function day_to_utc( $day, $next_day ) {
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $day ) ) {
			return '';
		}
		$date = date_create_immutable( $day . ' 00:00:00', wp_timezone() );
		if ( ! $date || $date->format( 'Y-m-d' ) !== $day ) {
			return '';
		}
		if ( $next_day ) {
			$date = $date->modify( '+1 day' );
		}
		return $date->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
	}

	/**
	 * Păstrează doar coloanele permise și codifică JSON-ul.
	 *
	 * @param array $data Datele.
	 * @return array
	 */
	private function prepare( array $data ) {
		$row = array_intersect_key( $data, array_flip( self::COLUMNS ) );
		if ( isset( $row['status'] ) && ! in_array( $row['status'], self::STATUSES, true ) ) {
			unset( $row['status'] );
		}
		foreach ( self::JSON_COLUMNS as $col ) {
			if ( array_key_exists( $col, $row ) ) {
				$row[ $col ] = wp_json_encode( $row[ $col ] );
			}
		}
		return $row;
	}

	/**
	 * Decodifică JSON-ul și tipurile numerice.
	 *
	 * @param array $row Rândul din DB.
	 * @return array
	 */
	private function hydrate( array $row ) {
		foreach ( self::JSON_COLUMNS as $col ) {
			$row[ $col ] = isset( $row[ $col ] ) && '' !== $row[ $col ] ? json_decode( $row[ $col ], true ) : null;
		}
		foreach ( array( 'id', 'header_row', 'total_groups', 'pos', 'created_by' ) as $col ) {
			$row[ $col ] = (int) $row[ $col ];
		}
		$row['kind'] = isset( $row['kind'] ) ? $row['kind'] : 'import';
		return $row;
	}
}
