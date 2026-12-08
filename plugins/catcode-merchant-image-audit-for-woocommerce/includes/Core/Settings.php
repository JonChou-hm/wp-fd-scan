<?php
/**
 * Settings repository — one option holds the whole configuration.
 *
 * @package CatcodeMia
 */

namespace CatcodeMia\Core;

defined( 'ABSPATH' ) || exit;

class Settings {

	public const OPTION = 'catcode_mia_settings';

	/** Google Merchant Center minimum for image_link and additional_image_link from 31 January 2027. */
	public const GOOGLE_MIN = 500;

	/** Google's recommendation for the best result ("around 1500x1500 pixels or above"). */
	public const GOOGLE_RECOMMENDED = 1500;

	/** Google limits: no image larger than 64 megapixels, no file larger than 16 MB. */
	public const GOOGLE_MAX_PIXELS = 64000000;

	public const GOOGLE_MAX_BYTES = 16777216;

	/** @var array<string,mixed>|null */
	private static $cache = null;

	/** @return array<string,mixed> */
	public static function defaults(): array {
		return array(
			'min_width'        => self::GOOGLE_MIN,
			'min_height'       => self::GOOGLE_MIN,
			'statuses'         => array( 'publish' ), // Product post statuses to audit.
			'check_files'      => 'yes',              // Confirm the file exists on disk (slower on remote storage).
			'batch'            => 25,                 // Products per scan request.
			'rescan_on_save'   => 'yes',              // Re-check a product as soon as it is saved.
		);
	}

	/** @return array<string,mixed> */
	public static function all(): array {
		if ( null !== self::$cache ) {
			return self::$cache;
		}
		$raw = get_option( self::OPTION, array() );
		if ( ! is_array( $raw ) ) {
			$raw = array();
		}
		self::$cache = wp_parse_args( $raw, self::defaults() );
		return self::$cache;
	}

	/**
	 * @param string $key     Setting name.
	 * @param mixed  $default Fallback.
	 * @return mixed
	 */
	public static function get( string $key, $default = null ) {
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $default;
	}

	public static function is_on( string $key ): bool {
		return 'yes' === self::get( $key, 'no' );
	}

	public static function int( string $key ): int {
		return max( 0, (int) self::get( $key, 0 ) );
	}

	/** Minimum width and height an image must reach, never below 1 px. */
	public static function min_width(): int {
		return max( 1, self::int( 'min_width' ) );
	}

	public static function min_height(): int {
		return max( 1, self::int( 'min_height' ) );
	}

	/** @return array<int,string> */
	public static function statuses(): array {
		$list = array_values( array_intersect( (array) self::get( 'statuses', array() ), array_keys( self::status_choices() ) ) );
		return $list ? $list : array( 'publish' );
	}

	/** @return array<string,string> */
	public static function status_choices(): array {
		return array(
			'publish' => __( 'Published', 'catcode-merchant-image-audit-for-woocommerce' ),
			'private' => __( 'Private', 'catcode-merchant-image-audit-for-woocommerce' ),
			'draft'   => __( 'Draft', 'catcode-merchant-image-audit-for-woocommerce' ),
			'pending' => __( 'Pending review', 'catcode-merchant-image-audit-for-woocommerce' ),
		);
	}

	/**
	 * Merge a few keys into the stored option; keys the caller does not pass keep their value.
	 *
	 * @param array<string,mixed> $patch Keys to overwrite.
	 */
	public static function update( array $patch ): void {
		$raw = get_option( self::OPTION, array() );
		if ( ! is_array( $raw ) ) {
			$raw = array();
		}
		update_option( self::OPTION, array_merge( self::defaults(), $raw, $patch ), false );
		self::$cache = null;
	}

	public static function flush_cache(): void {
		self::$cache = null;
	}
}
