<?php
/**
 * Stone Manager — gemstones priced per carat.
 *
 * @package WDJP_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

class WDJP_Stone_Manager {

	public static function get_stones(): array {
		return array_values( array_filter( (array) get_option( 'wdjp_stones', [] ), static function ( $s ) {
			return is_array( $s ) && ! empty( $s['id'] );
		} ) );
	}

	public static function get_stone_by_id( string $id ): ?array {
		foreach ( self::get_stones() as $stone ) {
			if ( $stone['id'] === $id ) { return $stone; }
		}
		return null;
	}

	public static function save_stones( array $stones ): void {
		update_option( 'wdjp_stones', array_values( $stones ) );
	}

	public static function add_stone( string $name, float $rate ): string {
		$stones   = self::get_stones();
		$id       = 'stone_' . uniqid();
		$stones[] = [ 'id' => $id, 'name' => sanitize_text_field( $name ), 'rate' => max( 0, $rate ) ];
		self::save_stones( $stones );
		return $id;
	}

	public static function update_stone( string $id, string $name, float $rate ): bool {
		$stones = self::get_stones();
		foreach ( $stones as &$stone ) {
			if ( $stone['id'] === $id ) {
				$stone['name'] = sanitize_text_field( $name );
				$stone['rate'] = max( 0, $rate );
				unset( $stone );
				self::save_stones( $stones );
				return true;
			}
		}
		unset( $stone );
		return false;
	}

	public static function delete_stone( string $id ): void {
		self::save_stones( array_filter( self::get_stones(), static function ( $s ) use ( $id ) {
			return $s['id'] !== $id;
		} ) );
	}
}
