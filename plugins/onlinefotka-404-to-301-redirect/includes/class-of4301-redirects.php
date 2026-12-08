<?php
defined( 'ABSPATH' ) || exit;

class OF4301_Redirects {

	public static function find_match( string $url ): string {
		global $wpdb;

		$ignore_query = (bool) get_option( 'of4301_ignore_query' );
		$path         = $ignore_query ? strtok( wp_parse_url( $url, PHP_URL_PATH ) ?? '/', '?' ) : $url;

		// Fetch all enabled rules ordered by priority.
		$rules = $wpdb->get_results(
			"SELECT * FROM {$wpdb->prefix}of4301_redirects WHERE enabled = 1 ORDER BY sort_order ASC, id ASC",
			ARRAY_A
		);

		if ( ! $rules ) {
			return '';
		}

		foreach ( $rules as $rule ) {
			$source = $rule['source'];
			$match  = false;

			switch ( $rule['match_type'] ) {
				case 'exact':
					$match = ( $path === $source || $url === $source );
					break;

				case 'regex':
					$match = (bool) @preg_match( '#' . str_replace( '#', '\#', $source ) . '#i', $path );
					break;

				case 'wildcard':
					// Convert wildcard to regex: ** = any path segment, * = single segment.
					$pattern = preg_quote( $source, '#' );
					$pattern = str_replace( '\*\*', '.+', $pattern );
					$pattern = str_replace( '\*', '[^/]+', $pattern );
					$match   = (bool) preg_match( '#^' . $pattern . '$#i', $path );
					break;

				case 'prefix':
					$match = str_starts_with( $path, $source );
					break;
			}

			if ( $match ) {
				$regex = $rule['match_type'] === 'regex' ? $rule['source'] : '';
				return self::resolve_destination( $rule['destination'], $path, $url, $regex );
			}
		}

		return '';
	}

	/**
	 * Support $1, $2 back-references in regex destinations.
	 */
	private static function resolve_destination( string $dest, string $path, string $full_url, string $regex = '' ): string {
		if ( $regex && str_contains( $dest, '$' ) ) {
			$pattern  = '#' . str_replace( '#', '\#', $regex ) . '#i';
			$replaced = @preg_replace( $pattern, $dest, $path );
			if ( null !== $replaced ) {
				return $replaced;
			}
		}
		return $dest;
	}

	// ── CRUD helpers ─────────────────────────────────────────────────────────

	public static function get_all(): array {
		global $wpdb;
		return $wpdb->get_results(
			"SELECT * FROM {$wpdb->prefix}of4301_redirects ORDER BY sort_order ASC, id ASC",
			ARRAY_A
		) ?: [];
	}

	public static function get( int $id ): ?array {
		global $wpdb;
		return $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$wpdb->prefix}of4301_redirects WHERE id = %d", $id ),
			ARRAY_A
		) ?: null;
	}

	public static function insert( array $data ): int {
		global $wpdb;
		$wpdb->insert(
			$wpdb->prefix . 'of4301_redirects',
			[
				'source'      => sanitize_text_field( $data['source'] ?? '' ),
				'destination' => esc_url_raw( $data['destination'] ?? '' ),
				'match_type'  => in_array( $data['match_type'] ?? '', [ 'exact', 'regex', 'wildcard', 'prefix' ], true ) ? $data['match_type'] : 'exact',
				'http_code'   => in_array( (int) ( $data['http_code'] ?? 301 ), [ 301, 302, 307, 308 ], true ) ? (int) $data['http_code'] : 301,
				'sort_order'  => (int) ( $data['sort_order'] ?? 0 ),
				'enabled'     => isset( $data['enabled'] ) ? (int) (bool) $data['enabled'] : 1,
			],
			[ '%s', '%s', '%s', '%d', '%d', '%d' ]
		);
		return (int) $wpdb->insert_id;
	}

	public static function update( int $id, array $data ): bool {
		global $wpdb;
		return (bool) $wpdb->update(
			$wpdb->prefix . 'of4301_redirects',
			[
				'source'      => sanitize_text_field( $data['source'] ?? '' ),
				'destination' => esc_url_raw( $data['destination'] ?? '' ),
				'match_type'  => in_array( $data['match_type'] ?? '', [ 'exact', 'regex', 'wildcard', 'prefix' ], true ) ? $data['match_type'] : 'exact',
				'http_code'   => in_array( (int) ( $data['http_code'] ?? 301 ), [ 301, 302, 307, 308 ], true ) ? (int) $data['http_code'] : 301,
				'sort_order'  => (int) ( $data['sort_order'] ?? 0 ),
				'enabled'     => isset( $data['enabled'] ) ? (int) (bool) $data['enabled'] : 1,
			],
			[ 'id' => $id ],
			[ '%s', '%s', '%s', '%d', '%d', '%d' ],
			[ '%d' ]
		);
	}

	public static function delete( int $id ): bool {
		global $wpdb;
		return (bool) $wpdb->delete( $wpdb->prefix . 'of4301_redirects', [ 'id' => $id ], [ '%d' ] );
	}

	public static function delete_bulk( array $ids ): int {
		global $wpdb;
		$ids         = array_map( 'absint', $ids );
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}of4301_redirects WHERE id IN ($placeholders)", ...$ids ) ); // phpcs:ignore
	}

	public static function import_csv( string $csv_content ): int {
		$lines   = array_filter( array_map( 'trim', explode( "\n", $csv_content ) ) );
		$count   = 0;
		$is_first = true;
		foreach ( $lines as $line ) {
			if ( $is_first ) {
				$is_first = false;
				// Skip header row if it starts with "source".
				if ( str_starts_with( strtolower( $line ), 'source' ) ) {
					continue;
				}
			}
			$cols = str_getcsv( $line );
			if ( count( $cols ) < 2 ) {
				continue;
			}
			self::insert( [
				'source'      => $cols[0],
				'destination' => $cols[1],
				'match_type'  => $cols[2] ?? 'exact',
				'http_code'   => $cols[3] ?? 301,
				'enabled'     => 1,
			] );
			$count++;
		}
		return $count;
	}

	public static function increment_hit( string $url ): void {
		global $wpdb;
		$ignore_query = (bool) get_option( 'of4301_ignore_query' );
		$path = $ignore_query ? strtok( wp_parse_url( $url, PHP_URL_PATH ) ?? '/', '?' ) : $url;
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->prefix}of4301_redirects SET hit_count = hit_count + 1 WHERE source = %s AND enabled = 1 LIMIT 1",
				$path
			)
		);
	}

	public static function export_csv(): string {
		$rows = self::get_all();
		$out  = "source,destination,match_type,http_code,enabled\n";
		foreach ( $rows as $r ) {
			$out .= implode( ',', [
				'"' . addslashes( $r['source'] ) . '"',
				'"' . addslashes( $r['destination'] ) . '"',
				$r['match_type'],
				$r['http_code'],
				$r['enabled'],
			] ) . "\n";
		}
		return $out;
	}
}
