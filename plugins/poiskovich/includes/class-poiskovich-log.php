<?php
/**
 * Журнал запросов.
 *
 * Самое ценное здесь — не «что искали», а «что искали и не нашли»: это
 * прямой список того, чего на сайте не хватает или что названо не теми
 * словами, какими его ищут покупатели.
 *
 * Храним итоги, а не события: строка на пару «запрос + день» со
 * счётчиком. Размер таблицы тогда зависит от разнообразия запросов, а не
 * от посещаемости — журнал «строка на каждый поиск» на людном сайте за
 * месяц станет самой большой таблицей в базе.
 *
 * @package Poiskovich
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Poiskovich_Log {

	/** Сколько дней держим записи. */
	const KEEP_DAYS = 180;

	public static function table() {
		global $wpdb;

		return $wpdb->prefix . 'poiskovich_log';
	}

	public static function install() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table();
		$collate = $wpdb->get_charset_collate();

		dbDelta(
			"CREATE TABLE {$table} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				query VARCHAR(190) NOT NULL DEFAULT '',
				query_date DATE NOT NULL,
				hits INT UNSIGNED NOT NULL DEFAULT 0,
				found INT NOT NULL DEFAULT 0,
				last_seen DATETIME NOT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY query_day (query, query_date),
				KEY found (found)
			) {$collate};"
		);
	}

	public static function table_exists() {
		global $wpdb;

		$table = self::table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
	}

	/**
	 * Отметить запрос.
	 *
	 * @param string $query Что искали.
	 * @param int    $found Сколько нашли; -1 — сработало перенаправление.
	 */
	public static function record( $query, $found ) {
		global $wpdb;

		if ( ! self::table_exists() ) {
			return;
		}

		$query = trim( wp_strip_all_tags( (string) $query ) );

		if ( '' === $query ) {
			return;
		}

		// Свои же поиски под администратором картину только портят.
		if ( is_user_logged_in() && current_user_can( 'manage_options' ) ) {
			return;
		}

		$table = self::table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$table} (query, query_date, hits, found, last_seen)
				VALUES (%s, %s, 1, %d, %s)
				ON DUPLICATE KEY UPDATE hits = hits + 1, found = VALUES(found), last_seen = VALUES(last_seen)",
				mb_substr( $query, 0, 190 ),
				current_time( 'Y-m-d' ),
				(int) $found,
				current_time( 'mysql' )
			)
		);
	}

	/**
	 * Что искали чаще всего.
	 *
	 * @param bool $empty_only Только запросы без результатов.
	 */
	public static function top( $limit = 30, $empty_only = false ) {
		global $wpdb;

		if ( ! self::table_exists() ) {
			return array();
		}

		$table = self::table();
		$where = $empty_only ? 'WHERE found = 0' : '';

		// phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT query, SUM(hits) AS hits, MAX(last_seen) AS last_seen, MAX(found) AS found
				FROM {$table}
				{$where}
				GROUP BY query
				ORDER BY hits DESC
				LIMIT %d",
				(int) $limit
			)
		);
	}

	public static function clear() {
		global $wpdb;

		// Имя таблицы собрано из $wpdb->prefix, пользовательских данных в
		// запросе нет; идентификаторы $wpdb->prepare() подготавливать не умеет.
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( 'TRUNCATE TABLE ' . self::table() );
	}

	/** Чистка старых записей — раз в сутки. */
	public static function purge() {
		global $wpdb;

		if ( ! self::table_exists() ) {
			return;
		}

		$table = self::table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query(
			$wpdb->prepare( "DELETE FROM {$table} WHERE query_date < DATE_SUB(CURDATE(), INTERVAL %d DAY)", self::KEEP_DAYS )
		);
	}
}
