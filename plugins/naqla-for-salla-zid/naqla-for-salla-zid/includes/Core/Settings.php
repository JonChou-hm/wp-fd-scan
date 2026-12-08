<?php
/**
 * Settings Manager for Naqla Store Migrator for Salla and Zid.
 *
 * @package NaqlaSallaZid\Core
 */

declare(strict_types=1);

namespace NaqlaSallaZid\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Settings {

	private const OPTION_KEY = 'naqla_sz_settings';

	/**
	 * Default settings (Arabic RTL enabled by default).
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'general'   => array(
				'ui_language'              => 'auto',
				'theme_mode'               => 'light',
				'default_platform'         => 'salla',
				'default_country'          => 'SA',
				'default_currency'         => 'SAR',
				'delete_data_on_uninstall' => false,
			),
			'import'    => array(
				'batch_size'             => 15,
				'dry_run_limit'          => 10,
				'update_existing'        => true,
				'download_images'        => true,
				'convert_webp'           => true,
				'import_seo_meta'        => true,
				'create_301_redirects'   => true,
				'product_status'         => 'publish',
				'category_separator'     => '>',
				'old_store_url'          => '',
			),
			'redirects' => array(
				'enabled'            => true,
				'salla_id_redirects' => true,
				'zid_product_prefix' => '/products/',
			),
		);
	}

	/**
	 * Ensure default options exist.
	 */
	public static function ensure_defaults(): void {
		if ( ! is_array( get_option( self::OPTION_KEY, null ) ) ) {
			add_option( self::OPTION_KEY, self::defaults(), '', false );
		}
	}

	/**
	 * Retrieve merged settings array.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_all(): array {
		$stored = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		return self::deep_merge( self::defaults(), $stored );
	}

	/**
	 * Dot-notation getter.
	 *
	 * @param mixed $fallback Default value.
	 * @return mixed
	 */
	public static function get( string $path, $fallback = null ) {
		$data = self::get_all();
		foreach ( explode( '.', $path ) as $segment ) {
			if ( ! is_array( $data ) || ! array_key_exists( $segment, $data ) ) {
				return $fallback;
			}
			$data = $data[ $segment ];
		}
		return $data;
	}

	/**
	 * Sanitize & save updated settings.
	 *
	 * @param array<string, mixed> $input Raw payload.
	 * @return array<string, mixed>
	 */
	public static function update( array $input ): array {
		$merged = self::deep_merge( self::get_all(), $input );
		$clean  = self::sanitize( $merged );
		update_option( self::OPTION_KEY, $clean, false );
		return $clean;
	}

	/**
	 * Export JSON settings backup.
	 */
	public static function export_json(): string {
		return (string) wp_json_encode( self::get_all(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE );
	}

	/**
	 * Import JSON settings backup.
	 *
	 * @return array{ok: bool, message: string}
	 */
	public static function import_json( string $json ): array {
		$decoded = json_decode( $json, true );
		if ( ! is_array( $decoded ) ) {
			return array(
				'ok'      => false,
				'message' => __( 'Invalid JSON configuration file.', 'naqla-for-salla-zid' ),
			);
		}
		self::update( $decoded );
		return array(
			'ok'      => true,
			'message' => __( 'Settings imported successfully.', 'naqla-for-salla-zid' ),
		);
	}

	/**
	 * Recursive array merge.
	 *
	 * @param array<string, mixed> $base     Base.
	 * @param array<string, mixed> $override Override.
	 * @return array<string, mixed>
	 */
	private static function deep_merge( array $base, array $override ): array {
		foreach ( $override as $k => $v ) {
			if ( is_array( $v ) && isset( $base[ $k ] ) && is_array( $base[ $k ] ) ) {
				$base[ $k ] = self::deep_merge( $base[ $k ], $v );
			} else {
				$base[ $k ] = $v;
			}
		}
		return $base;
	}

	/**
	 * Strict sanitization.
	 *
	 * @param array<string, mixed> $raw Raw array.
	 * @return array<string, mixed>
	 */
	private static function sanitize( array $raw ): array {
		// Interface language always follows the WordPress user locale.
		$lang = 'auto';

		$theme = (string) ( $raw['general']['theme_mode'] ?? 'light' );
		if ( ! in_array( $theme, array( 'light', 'dark' ), true ) ) {
			$theme = 'light';
		}

		$platform = (string) ( $raw['general']['default_platform'] ?? 'salla' );
		if ( ! in_array( $platform, array( 'salla', 'zid' ), true ) ) {
			$platform = 'salla';
		}

		$prod_status = (string) ( $raw['import']['product_status'] ?? 'publish' );
		if ( ! in_array( $prod_status, array( 'publish', 'draft', 'pending' ), true ) ) {
			$prod_status = 'publish';
		}

		$sep = (string) ( $raw['import']['category_separator'] ?? '>' );
		if ( ! in_array( $sep, array( '>', '/', '|', '->' ), true ) ) {
			$sep = '>';
		}

		return array(
			'general'   => array(
				'ui_language'              => $lang,
				'theme_mode'               => $theme,
				'default_platform'         => $platform,
				'default_country'          => strtoupper( substr( preg_replace( '/[^A-Za-z]/', '', (string) ( $raw['general']['default_country'] ?? 'SA' ) ), 0, 2 ) ) ?: 'SA',
				'default_currency'         => strtoupper( substr( preg_replace( '/[^A-Za-z]/', '', (string) ( $raw['general']['default_currency'] ?? 'SAR' ) ), 0, 3 ) ) ?: 'SAR',
				'delete_data_on_uninstall' => ! empty( $raw['general']['delete_data_on_uninstall'] ),
			),
			'import'    => array(
				'batch_size'           => max( 5, min( 60, absint( $raw['import']['batch_size'] ?? 15 ) ) ),
				'dry_run_limit'        => max( 1, min( 50, absint( $raw['import']['dry_run_limit'] ?? 10 ) ) ),
				'update_existing'      => ! empty( $raw['import']['update_existing'] ),
				'download_images'      => ! empty( $raw['import']['download_images'] ),
				'convert_webp'         => ! empty( $raw['import']['convert_webp'] ),
				'import_seo_meta'      => ! empty( $raw['import']['import_seo_meta'] ),
				'create_301_redirects' => ! empty( $raw['import']['create_301_redirects'] ),
				'product_status'       => $prod_status,
				'category_separator'   => $sep,
				'old_store_url'        => untrailingslashit( esc_url_raw( (string) ( $raw['import']['old_store_url'] ?? '' ) ) ),
			),
			'redirects' => array(
				'enabled'            => ! empty( $raw['redirects']['enabled'] ),
				'salla_id_redirects' => ! empty( $raw['redirects']['salla_id_redirects'] ),
				'zid_product_prefix' => '/' . trim( sanitize_text_field( (string) ( $raw['redirects']['zid_product_prefix'] ?? '/products/' ) ), '/' ) . '/',
			),
		);
	}
}
