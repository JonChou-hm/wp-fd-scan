<?php
/**
 * Local copy of a courier's localities and offices, per courier and
 * environment.
 *
 * Downloads can be large (Econt's city list is ≈18 MB of JSON), so they only
 * happen in the background or on an explicit admin action, never while a
 * customer is checking out. Only normalised fields are stored, one row per
 * locality or office in the plugin's places table: a checkout request looks up
 * the rows it needs instead of loading a courier's whole list.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping;

use BulCommerce\Install\Schema;

final class Nomenclature {

	/** @var array<string,array> per-request memo */
	private static array $memo = array();

	public function __construct( private string $courier_id, private string $environment ) {}

	private function key( string $what ): string {
		return 'bulcom_' . $this->courier_id . '_' . $what . '_' . $this->environment;
	}

	/**
	 * Download and store localities and offices.
	 *
	 * @return array{cities:int,offices:int}
	 * @throws CourierError
	 */
	public function sync( CourierInterface $courier, bool $offices_required = true ): array {
		if ( function_exists( 'wp_raise_memory_limit' ) ) {
			wp_raise_memory_limit( 'admin' );
		}
		$limit = wp_convert_hr_to_bytes( (string) ini_get( 'memory_limit' ) );
		if ( $limit > 0 && $limit < 256 * MB_IN_BYTES ) {
			// Refuse up front rather than die half-way with a fatal "memory exhausted".
			throw CourierError::config( sprintf( 'Loading courier localities needs at least 256 MB of PHP memory; the limit is %s.', ini_get( 'memory_limit' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		// A fatal error cannot be caught; at least leave a visible trace if one happens.
		$finished  = false;
		$fatal_key = $this->key( 'sync_fatal' );
		register_shutdown_function(
			static function () use ( &$finished, $fatal_key ): void {
				$error = error_get_last();
				if ( ! $finished && $error && in_array( $error['type'], array( E_ERROR, E_CORE_ERROR ), true ) ) {
					update_option(
						$fatal_key,
						array(
							'time'    => time(),
							'message' => $error['message'],
						),
						false
					);
				}
			}
		);

		$data    = $courier->nomenclature();
		$offices = array_values( array_filter( (array) ( $data['offices'] ?? array() ), static fn( $o ) => is_array( $o ) && '' !== (string) ( $o['code'] ?? '' ) ) );
		$cities  = array_values( array_filter( (array) ( $data['cities'] ?? array() ), static fn( $c ) => is_array( $c ) && ! empty( $c['id'] ) && '' !== (string) ( $c['name'] ?? '' ) ) );
		if ( ( ! $offices && $offices_required ) || ! $cities ) {
			throw CourierError::unexpected( sprintf( '%s returned no localities or offices; the stored list was kept.', $courier->name() ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		// A list cut short (a page missing from the answer) would replace the full one: a courier
		// does not lose half its localities or offices from one day to the next.
		$had_cities  = $this->count_cities();
		$had_offices = $this->count_offices();
		if ( ( $had_cities >= 100 && count( $cities ) * 2 < $had_cities ) || ( $offices && $had_offices >= 50 && count( $offices ) * 2 < $had_offices ) ) {
			throw CourierError::unexpected( sprintf( '%1$s returned %2$d localities and %3$d offices where %4$d and %5$d were stored; the stored list was kept.', $courier->name(), count( $cities ), count( $offices ), $had_cities, $had_offices ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		if ( ! $offices && $this->offices() ) {
			// Optional lockers that answered with nothing (no access right now, an empty page) do not
			// wipe the lockers loaded before: orders placed with them still need them.
			$offices = $this->offices();
			if ( function_exists( 'wc_get_logger' ) ) {
				wc_get_logger()->warning( $courier->name() . ' returned no parcel lockers; the stored lockers were kept.', array( 'source' => 'bulcommerce-shipping' ) );
			}
		}

		$per_city = array_count_values( array_map( static fn( $o ) => (int) $o['city_id'], $offices ) );
		foreach ( $cities as &$city ) {
			$city['id']      = (int) $city['id'];
			// Buyers may type Latin letters: give every locality a Latin name.
			$city['name_en'] = '' !== trim( (string) ( $city['name_en'] ?? '' ) ) ? (string) $city['name_en'] : Transliteration::latin( (string) $city['name'] );
			$city['offices'] = (int) ( $per_city[ $city['id'] ] ?? 0 ); // size signal for search ranking
		}
		unset( $city );
		foreach ( $offices as &$office ) {
			$office['code']      = (string) $office['code'];
			$office['city_id']   = (int) $office['city_id'];
			$office['is_locker'] = (bool) $office['is_locker'];
			$office              = array_diff_key( $office, array( 'lat' => 1, 'lng' => 1 ) ) + self::coords( $office['lat'] ?? null, $office['lng'] ?? null );
		}
		unset( $office );

		$this->store( $cities, $offices );
		update_option( $this->key( 'synced' ), time(), false );
		\BulCommerce\Admin\DashboardData::forget(); // "localities not loaded" and the like
		delete_option( $fatal_key );
		$finished = true;
		self::$memo = array();

		// The counts actually in the table, not what came from the API: if two codes collided on the 64-char
		// key or a row was dropped, the summary reflects what is really stored rather than overstating it.
		return array(
			'cities'  => $this->count_cities(),
			'offices' => $this->count_offices(),
		);
	}

	private const CITY   = 0;
	private const OFFICE = 1;

	/**
	 * Replace the stored lists directly, for a provider whose localities are entered by the merchant
	 * (store pickup) rather than downloaded from a courier API — so none of sync()'s API assumptions
	 * (256 MB, "half the list vanished" guards) apply. The shapes are the same as nomenclature():
	 *  cities:  id, name, name_en?, post_code?, region?
	 *  offices: code, name, is_locker?, city_id, city, post_code?, address?
	 *
	 * @param array<int,array> $cities
	 * @param array<int,array> $offices
	 */
	public function replace( array $cities, array $offices ): void {
		$per_city = array_count_values( array_map( static fn( $o ) => (int) ( $o['city_id'] ?? 0 ), $offices ) );
		foreach ( $cities as &$city ) {
			$city['id']      = (int) $city['id'];
			$city['name_en'] = '' !== trim( (string) ( $city['name_en'] ?? '' ) ) ? (string) $city['name_en'] : Transliteration::latin( (string) $city['name'] );
			$city['offices'] = (int) ( $per_city[ $city['id'] ] ?? 0 );
		}
		unset( $city );
		foreach ( $offices as &$office ) {
			$office['code']      = (string) $office['code'];
			$office['city_id']   = (int) $office['city_id'];
			$office['is_locker'] = ! empty( $office['is_locker'] );
		}
		unset( $office );
		$this->store( $cities, $offices );
		update_option( $this->key( 'synced' ), time(), false );
		self::$memo = array();
	}

	/** Rows at most looked at to rank a search: far more than any list shows. */
	private const CANDIDATES = 400;

	/**
	 * Replace this courier's stored lists with new ones, in one transaction: a checkout
	 * running at the same time sees either the old lists or the new, never half of each.
	 *
	 * @param array<int,array> $cities
	 * @param array<int,array> $offices
	 */
	private function store( array $cities, array $offices ): void {
		global $wpdb;
		$table = Schema::places_table();
		$rows  = array();
		foreach ( $cities as $city ) {
			$rows[] = array( self::CITY, (string) $city['id'], (int) $city['id'], 0, LocalitySearch::normalize( (string) $city['name'] ) . ' | ' . LocalitySearch::normalize( (string) ( $city['name_en'] ?? '' ) ), (string) ( $city['post_code'] ?? '' ), $city );
		}
		foreach ( $offices as $office ) {
			$text   = LocalitySearch::normalize( (string) $office['city'] ) . ' | ' . LocalitySearch::normalize( (string) $office['name'] ) . ' | ' . LocalitySearch::normalize( (string) ( $office['address'] ?? '' ) );
			$rows[] = array( self::OFFICE, (string) $office['code'], (int) $office['city_id'], empty( $office['is_locker'] ) ? 0 : 1, $text, (string) ( $office['post_code'] ?? '' ), $office );
		}
		$wpdb->query( 'START TRANSACTION' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
		try {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE courier = %s AND environment = %s", $this->courier_id, $this->environment ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- the plugin's own table.
			foreach ( array_chunk( $rows, 300 ) as $chunk ) {
				$values = array();
				$args   = array();
				foreach ( $chunk as [ $kind, $ref, $city_id, $locker, $text, $post_code, $data ] ) {
					$values[] = '(%s, %s, %d, %s, %d, %d, %s, %s, %s)';
					array_push( $args, $this->courier_id, $this->environment, $kind, mb_substr( $ref, 0, 64 ), $city_id, $locker, $text, mb_substr( $post_code, 0, 16 ), (string) wp_json_encode( $data, JSON_UNESCAPED_UNICODE ) );
				}
				$sql = "INSERT IGNORE INTO {$table} (courier, environment, kind, ref, city_id, is_locker, search, post_code, data) VALUES " . implode( ', ', $values );
				if ( false === $wpdb->query( $wpdb->prepare( $sql, ...$args ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- the plugin's own table; values are prepared.
					throw CourierError::unexpected( 'The localities could not be stored: ' . $wpdb->last_error ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
				}
			}
			$wpdb->query( 'COMMIT' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
		} catch ( \Throwable $e ) {
			$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
			throw $e;
		}
		delete_option( $this->key( 'cities' ) );
		delete_option( $this->key( 'offices' ) );
	}

	/**
	 * Rows of this courier's lists, decoded.
	 *
	 * @param string $where extra SQL condition with placeholders
	 * @param array  $args  its values
	 * @return array<int,array>
	 */
	private function rows( int $kind, string $where = '', array $args = array(), int $limit = 0 ): array {
		global $wpdb;
		$table = Schema::places_table();
		$sql   = "SELECT data FROM {$table} WHERE courier = %s AND environment = %s AND kind = %d" . $where . ( $limit > 0 ? ' LIMIT ' . (int) $limit : '' );
		$found = $wpdb->get_col( $wpdb->prepare( $sql, ...array_merge( array( $this->courier_id, $this->environment, $kind ), $args ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; values are prepared.
		$out     = array();
		$skipped = 0;
		foreach ( (array) $found as $json ) {
			$row = json_decode( (string) $json, true );
			if ( is_array( $row ) ) {
				$out[] = $row;
			} else {
				++$skipped;
			}
		}
		if ( $skipped > 0 && function_exists( 'wc_get_logger' ) ) {
			// A corrupt row just vanishes from the picker; log it so a bad nomenclature import is diagnosable.
			wc_get_logger()->warning(
				sprintf( 'BulCommerce: %1$d unreadable %2$s locality row(s) skipped (kind %3$d).', $skipped, $this->courier_id, $kind ),
				array( 'source' => 'bulcommerce' )
			);
		}
		return $out;
	}

	private function count( int $kind ): int {
		global $wpdb;
		$table = Schema::places_table();
		return self::$memo[ $this->key( 'count_' . $kind ) ] ??= (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE courier = %s AND environment = %s AND kind = %d", $this->courier_id, $this->environment, $kind ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- the plugin's own table.
	}

	/**
	 * Every locality (admin lists and counts; the checkout searches instead).
	 *
	 * @return array<int,array{id:int,name:string,name_en:string,post_code:string,region:string,offices:int}>
	 */
	public function cities(): array {
		return self::$memo[ $this->key( 'cities' ) ] ??= $this->rows( self::CITY );
	}

	/**
	 * Every office and locker (admin lists; the checkout looks them up by locality or code).
	 *
	 * @return array<int,array{code:string,name:string,is_locker:bool,city_id:int,city:string,post_code:string,address:string,lat?:float,lng?:float}>
	 */
	public function offices(): array {
		return self::$memo[ $this->key( 'offices' ) ] ??= $this->rows( self::OFFICE );
	}

	public function count_cities(): int {
		return $this->count( self::CITY );
	}

	public function count_offices(): int {
		return $this->count( self::OFFICE );
	}

	public function loaded(): bool {
		return $this->count_cities() > 0;
	}

	public function synced_at(): int {
		return (int) get_option( $this->key( 'synced' ), 0 );
	}

	/** @return array{time:int,message:string}|null */
	public function last_fatal(): ?array {
		$fatal = get_option( $this->key( 'sync_fatal' ) );
		return is_array( $fatal ) ? $fatal : null;
	}

	/**
	 * Whether a locality or a point of one is in Bulgaria. A row says so with its own "country" (ISO
	 * alpha-2); a row that says nothing is Bulgarian, which is what every courier's list was before one
	 * of them began to keep places abroad as well.
	 *
	 * @param array<string,mixed> $row
	 */
	public static function is_domestic( array $row ): bool {
		$country = strtoupper( trim( (string) ( $row['country'] ?? '' ) ) );
		return '' === $country || 'BG' === $country;
	}

	public function city( int $id ): ?array {
		// A locality or office that is not there is remembered too: it is not looked for again.
		$key = $this->key( 'city_' . $id );
		if ( ! array_key_exists( $key, self::$memo ) ) {
			self::$memo[ $key ] = $this->rows( self::CITY, ' AND ref = %s', array( (string) $id ), 1 )[0] ?? null;
		}
		return self::$memo[ $key ];
	}

	public function office( string $code ): ?array {
		if ( '' === $code ) {
			return null;
		}
		$key = $this->key( 'office_' . $code );
		if ( ! array_key_exists( $key, self::$memo ) ) {
			self::$memo[ $key ] = $this->rows( self::OFFICE, ' AND ref = %s', array( $code ), 1 )[0] ?? null;
		}
		return self::$memo[ $key ];
	}

	/** @return array<int,array> offices in a locality, lockers optional */
	public function offices_in_city( int $city_id, bool $include_lockers, bool $include_offices = true ): array {
		$list = self::$memo[ $this->key( 'in_' . $city_id ) ] ??= $this->rows( self::OFFICE, ' AND city_id = %d', array( $city_id ) );
		$list = array_values( array_filter( $list, static fn( array $o ) => ! empty( $o['is_locker'] ) ? $include_lockers : $include_offices ) );
		usort( $list, static fn( $a, $b ) => array( (bool) $a['is_locker'], $a['name'] ) <=> array( (bool) $b['is_locker'], $b['name'] ) );
		return $list;
	}

	/**
	 * Localities for the checkout's search: the database finds the candidates, the ranking
	 * (exact, prefix, word start, size) is done on those few.
	 *
	 * @return array<int,array>
	 */
	public function search_cities( string $query, int $limit = 15, bool $include_lockers = true, bool $include_offices = true, bool $pickup = false ): array {
		global $wpdb;
		$q = LocalitySearch::normalize( $query );
		if ( mb_strlen( $q ) < 2 && ! ctype_digit( $q ) ) {
			return array();
		}
		$like = $wpdb->esc_like( $q );
		// Names that start with the text come first, so a short text common to hundreds of
		// places still brings the right ones into the candidates.
		$candidates = $this->rows(
			self::CITY,
			' AND ( search LIKE %s OR post_code LIKE %s ) ORDER BY CASE WHEN search LIKE %s OR search LIKE %s OR post_code LIKE %s THEN 0 WHEN search LIKE %s OR search LIKE %s THEN 1 ELSE 2 END',
			array( '%' . $like . '%', $like . '%', $like . '%', '% | ' . $like . '%', $like . '%', '% ' . $like . '%', '%-' . $like . '%' ),
			self::CANDIDATES
		);
		// A pickup method (to office, to parcel locker, or both) must suggest only towns that actually have
		// a point of a kind it offers, or the buyer picks a town whose point list is then empty ("it said
		// there is one, there is not"). Most towns the courier reaches have no office and no locker at all
		// (Speedy delivers to ~5300 towns but has a pickup point in ~250), and many have a locker but no
		// office or the reverse, so every pickup method needs this. Address delivery is not a pickup and
		// keeps every town; "both kinds" is otherwise indistinguishable from it, so $pickup is explicit.
		if ( $pickup ) {
			$allowed = array();
			if ( $include_offices ) {
				$allowed += $this->city_ids_with( false );
			}
			if ( $include_lockers ) {
				$allowed += $this->city_ids_with( true );
			}
			$candidates = array_values( array_filter( $candidates, static fn( array $c ) => isset( $allowed[ (int) ( $c['id'] ?? 0 ) ] ) ) );
		} else {
			// Address delivery through a courier's own locality list is delivery inside Bulgaria: a
			// locality abroad is reached by the method that takes the address the shop already collects,
			// with its country. A courier whose lists hold both (Европът keeps the towns of its parcel
			// machines abroad, so the machine picker can offer them) would otherwise suggest a Greek town
			// to a buyer filling in a Bulgarian address. A list without countries is all Bulgarian, which
			// is every courier but that one, so nothing changes for them.
			$candidates = array_values( array_filter( $candidates, static fn( array $c ) => self::is_domestic( $c ) ) );
		}
		return LocalitySearch::search( $candidates, $query, $limit );
	}

	/**
	 * The ids of the towns that have at least one point of the asked kind — a parcel locker when
	 * $lockers, a staffed office otherwise — memoised for the request.
	 *
	 * @return array<int,true>
	 */
	private function city_ids_with( bool $lockers ): array {
		$key = $this->key( $lockers ? 'locker_cities' : 'office_cities' );
		if ( isset( self::$memo[ $key ] ) ) {
			return self::$memo[ $key ];
		}
		global $wpdb;
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT city_id FROM ' . Schema::places_table() . ' WHERE courier = %s AND environment = %s AND kind = %d AND is_locker = %d', $this->courier_id, $this->environment, self::OFFICE, $lockers ? 1 : 0 ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; values are prepared.
		self::$memo[ $key ] = array_fill_keys( array_map( 'intval', (array) $ids ), true );
		return self::$memo[ $key ];
	}

	/**
	 * Offices by town, name, address or code (the admin's searchable lists).
	 *
	 * @return array<int,array> town-name matches first
	 */
	public function search_offices( string $query, bool $include_lockers, int $limit = 30 ): array {
		$q = LocalitySearch::normalize( $query );
		if ( '' === $q ) {
			return array();
		}
		global $wpdb;
		$candidates = $this->rows( self::OFFICE, ' AND ( search LIKE %s OR ref = %s )' . ( $include_lockers ? '' : ' AND is_locker = 0' ), array( '%' . $wpdb->esc_like( $q ) . '%', trim( $query ) ), self::CANDIDATES );
		$scored     = array();
		foreach ( $candidates as $office ) {
			if ( ! $include_lockers && ! empty( $office['is_locker'] ) ) {
				continue;
			}
			$city = LocalitySearch::normalize( (string) $office['city'] );
			$name = LocalitySearch::normalize( (string) $office['name'] );
			if ( trim( $query ) === (string) $office['code'] ) {
				$score = 0;
			} elseif ( str_starts_with( $city, $q ) ) {
				$score = 1;
			} elseif ( str_starts_with( $name, $q ) ) {
				$score = 2;
			} elseif ( str_contains( $city . ' ' . $name . ' ' . LocalitySearch::normalize( (string) ( $office['address'] ?? '' ) ), $q ) ) {
				$score = 3;
			} else {
				continue;
			}
			$scored[] = array( $score, $city, $name, $office );
		}
		usort( $scored, static fn( $a, $b ) => array( $a[0], $a[1], $a[2] ) <=> array( $b[0], $b[1], $b[2] ) );
		return array_map( static fn( $row ) => $row[3], array_slice( $scored, 0, $limit ) );
	}

	/**
	 * Office coordinates, when both are real numbers (used for "nearest to me" on the checkout).
	 *
	 * @param mixed $lat
	 * @param mixed $lng
	 * @return array{lat?:float,lng?:float}
	 */
	public static function coords( $lat, $lng ): array {
		if ( ! is_numeric( $lat ) || ! is_numeric( $lng ) || abs( (float) $lat ) > 90 || abs( (float) $lng ) > 180 || ( 0.0 === (float) $lat && 0.0 === (float) $lng ) ) {
			return array();
		}
		return array(
			'lat' => round( (float) $lat, 6 ),
			'lng' => round( (float) $lng, 6 ),
		);
	}

	/**
	 * Lists that earlier versions kept as options ("bulcom_<courier>_cities_<environment>"
	 * and "…_offices_…") move into the table, once; the options are removed.
	 */
	public static function import_options(): void {
		global $wpdb;
		$names = (array) $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'bulcom_' ) . '%' . $wpdb->esc_like( '_cities_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time move of the plugin's own rows.
		foreach ( $names as $name ) {
			if ( ! preg_match( '/^bulcom_([a-z0-9]+)_cities_([a-z0-9_]+)$/', (string) $name, $m ) ) {
				continue;
			}
			$places  = new self( $m[1], $m[2] );
			$cities  = get_option( (string) $name );
			$offices = get_option( 'bulcom_' . $m[1] . '_offices_' . $m[2] );
			if ( is_array( $cities ) && $cities && 0 === $places->count_cities() ) {
				try {
					$places->store( $cities, is_array( $offices ) ? $offices : array() );
				} catch ( \Throwable $e ) {
					continue; // kept as options; the next courier sync writes the table anyway
				}
			}
			if ( 0 < $places->count_cities() || ! is_array( $cities ) || ! $cities ) {
				// In the table now: the old copies (up to several MB each) go.
				delete_option( (string) $name );
				delete_option( 'bulcom_' . $m[1] . '_offices_' . $m[2] );
			}
		}
		self::$memo = array();
	}

	/** Test helper: forget memoised lists. */
	public static function flush_memo(): void {
		self::$memo = array();
	}
}
