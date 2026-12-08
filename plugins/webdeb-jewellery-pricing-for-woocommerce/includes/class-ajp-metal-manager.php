<?php
/**
 * Metal Manager — metals and karat purities.
 *
 * The core plugin manages up to 2 metals and 3 purities. Add-ons can change
 * this with the `wdjp_max_metals` / `wdjp_max_purities` filters (0 = no limit).
 * Existing entries above the limit are never removed and keep working.
 *
 * @package WDJP_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

class WDJP_Metal_Manager {

	/* ── Limits ─────────────────────────────────────────────────────────── */

	public static function max_metals(): int {
		return max( 0, (int) apply_filters( 'wdjp_max_metals', 2 ) );
	}

	public static function max_purities(): int {
		return max( 0, (int) apply_filters( 'wdjp_max_purities', 3 ) );
	}

	public static function can_add_metal(): bool {
		$max = self::max_metals();
		return 0 === $max || count( self::get_metals() ) < $max;
	}

	public static function can_add_purity(): bool {
		$max = self::max_purities();
		return 0 === $max || count( self::get_karat_purities() ) < $max;
	}

	/* ── Metals ─────────────────────────────────────────────────────────── */

	public static function get_metals(): array {
		$metals = array_values( array_filter( (array) get_option( 'wdjp_metals', [] ), static function ( $m ) {
			return is_array( $m ) && ! empty( $m['id'] );
		} ) );
		return $metals;
	}

	/**
	 * Metals available in dropdowns (kept for add-on compatibility).
	 */
	public static function get_metals_for_ui( string $selected = '' ): array {
		return self::get_metals();
	}

	public static function get_metal_by_id( string $id ): ?array {
		foreach ( self::get_metals() as $metal ) {
			if ( $metal['id'] === $id ) { return $metal; }
		}
		return null;
	}

	public static function save_metals( array $metals ): void {
		update_option( 'wdjp_metals', array_values( $metals ) );
	}

	public static function add_metal( string $name, float $rate, float $gst ): string {
		if ( ! self::can_add_metal() ) { return ''; }
		$metals   = self::get_metals();
		$id       = 'metal_' . uniqid();
		$metals[] = [
			'id'      => $id,
			'name'    => sanitize_text_field( $name ),
			'rate'    => max( 0, $rate ),
			'gst'     => max( 0, $gst ),
			'updated' => time(),
		];
		self::save_metals( $metals );
		return $id;
	}

	public static function update_metal( string $id, string $name, float $rate, float $gst ): bool {
		$metals = self::get_metals();
		foreach ( $metals as &$metal ) {
			if ( $metal['id'] === $id ) {
				if ( abs( (float) $metal['rate'] - $rate ) > 0.0001 ) { $metal['updated'] = time(); }
				$metal['name'] = sanitize_text_field( $name );
				$metal['rate'] = max( 0, $rate );
				$metal['gst']  = max( 0, $gst );
				unset( $metal );
				self::save_metals( $metals );
				return true;
			}
		}
		unset( $metal );
		return false;
	}

	/**
	 * Bulk-update only the rates. $rates = [ metal_id => rate ].
	 */
	public static function update_rates( array $rates ): int {
		$metals  = self::get_metals();
		$changed = 0;
		foreach ( $metals as &$metal ) {
			if ( ! isset( $rates[ $metal['id'] ] ) ) { continue; }
			$new = max( 0, (float) $rates[ $metal['id'] ] );
			if ( $new > 0 && abs( (float) $metal['rate'] - $new ) > 0.0001 ) {
				$metal['rate']    = $new;
				$metal['updated'] = time();
				$changed++;
			}
		}
		unset( $metal );
		if ( $changed ) { self::save_metals( $metals ); }
		return $changed;
	}

	public static function delete_metal( string $id ): void {
		self::save_metals( array_filter( self::get_metals(), static function ( $m ) use ( $id ) {
			return $m['id'] !== $id;
		} ) );
	}

	public static function count_products_using_metal( string $id ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(DISTINCT pm.post_id) FROM {$wpdb->postmeta} pm
			 INNER JOIN {$wpdb->postmeta} en ON en.post_id = pm.post_id AND en.meta_key = '_wdjp_enabled' AND en.meta_value = '1'
			 WHERE pm.meta_key = '_wdjp_metal_id' AND pm.meta_value = %s",
			$id
		) );
	}

	/* ── Karats ─────────────────────────────────────────────────────────── */

	public static function get_karat_purities(): array {
		$k = get_option( 'wdjp_karat_purities', null );
		if ( ! is_array( $k ) || empty( $k ) ) {
			$k = [ '18KT' => 76, '22KT' => 92 ];
		}
		return $k;
	}

	public static function get_karats_for_ui( string $selected = '' ): array {
		return self::get_karat_purities();
	}

	public static function save_karat_purities( array $purities ): void {
		update_option( 'wdjp_karat_purities', $purities );
	}

	public static function get_available_karats(): array {
		return array_keys( self::get_karat_purities() );
	}

	public static function get_karat_rate( string $metal_id, string $karat ): float {
		$metal = self::get_metal_by_id( $metal_id );
		if ( ! $metal ) { return 0.0; }
		$purities = self::get_karat_purities();
		$purity   = isset( $purities[ $karat ] ) ? (float) $purities[ $karat ] : 100.0;
		return (float) $metal['rate'] * ( $purity / 100 );
	}
}
