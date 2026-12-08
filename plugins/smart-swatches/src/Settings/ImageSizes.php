<?php
/**
 * Image Size choices: Tooltip Image Size (General), Image Size (Product Page) and Image Size (Shop).
 *
 * 1.x and the free plugin offer every registered image size plus the original upload, in WordPress's
 * order (their `image_sizes` field). The settings app offers the same list, so every size a 1.x or free
 * store saved shows by name, and every size a theme or plugin registers can be chosen. The stored
 * value is the size's name, as 1.x and the free plugin store it.
 *
 * Built when the settings app asks for the schema (Rest\SettingsController::schema()): sizes are
 * registered on `after_setup_theme` / `init`, after Settings\Schema is built.
 *
 * @package smart-swatches
 */

namespace ShapedPlugin\SmartSwatches\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registered image sizes as setting choices.
 */
final class ImageSizes {

	/**
	 * The original upload; not an intermediate size.
	 */
	const FULL = 'full';

	/**
	 * Choices in the 1.x order: registered sizes, then the original upload.
	 *
	 * @return array Label by size name.
	 */
	public static function choices() {
		$choices = array();
		foreach ( wp_get_registered_image_subsizes() as $name => $size ) {
			$choices[ (string) $name ] = self::label( (string) $name, $size );
		}
		$choices[ self::FULL ] = __( 'Original uploaded image', 'smart-swatches' );
		return $choices;
	}

	/**
	 * Whether a size can be saved: a registered size or the original upload (as 1.x accepted).
	 *
	 * @param mixed $size Size name.
	 * @return bool
	 */
	public static function exists( $size ) {
		return is_string( $size ) && ( self::FULL === $size || in_array( $size, get_intermediate_image_sizes(), true ) );
	}

	/**
	 * Label of a registered size: its name and its current dimensions (Settings › Media changes count).
	 *
	 * @param string $name Size name.
	 * @param array  $size { width, height, crop }; 0 = no limit on that side.
	 * @return string
	 */
	public static function label( $name, array $size ) {
		$width  = isset( $size['width'] ) ? (int) $size['width'] : 0;
		$height = isset( $size['height'] ) ? (int) $size['height'] : 0;
		if ( $width && $height ) {
			$box = ! empty( $size['crop'] )
				/* translators: 1: Image width in pixels. 2: Image height in pixels. */
				? sprintf( __( '%1$d × %2$d (hard crop)', 'smart-swatches' ), $width, $height )
				/* translators: 1: Image width in pixels. 2: Image height in pixels. */
				: sprintf( __( '%1$d × %2$d', 'smart-swatches' ), $width, $height );
		} elseif ( $width ) {
			/* translators: %d: Image width in pixels. */
			$box = sprintf( __( '%d px wide', 'smart-swatches' ), $width );
		} else {
			/* translators: %d: Image height in pixels. */
			$box = sprintf( __( '%d px tall', 'smart-swatches' ), $height );
		}
		// Sizes named by their dimensions (WordPress's 1536x1536, 2048x2048) show them once.
		if ( preg_match( '/^\d+x\d+$/i', $name ) ) {
			return $box;
		}
		/* translators: 1: Image size name. 2: Its dimensions, such as "150 × 150 (hard crop)". */
		return sprintf( __( '%1$s — %2$s', 'smart-swatches' ), self::name( $name ), $box );
	}

	/**
	 * Readable name of a size: WordPress's, WooCommerce's and ours by name, others from their slug.
	 *
	 * @param string $name Size name.
	 * @return string
	 */
	private static function name( $name ) {
		$names = array(
			'thumbnail'                     => __( 'Thumbnail', 'smart-swatches' ),
			'medium'                        => __( 'Medium', 'smart-swatches' ),
			'medium_large'                  => __( 'Medium Large', 'smart-swatches' ),
			'large'                         => __( 'Large', 'smart-swatches' ),
			'smart_swatches_image_size'     => __( 'Smart Swatches', 'smart-swatches' ),
			'smart_swatches_tooltip_size'   => __( 'Smart Swatches Tooltip', 'smart-swatches' ),
			'woocommerce_thumbnail'         => __( 'WooCommerce Thumbnail', 'smart-swatches' ),
			'woocommerce_single'            => __( 'WooCommerce Single', 'smart-swatches' ),
			'woocommerce_gallery_thumbnail' => __( 'WooCommerce Gallery Thumbnail', 'smart-swatches' ),
		);
		if ( isset( $names[ $name ] ) ) {
			return $names[ $name ];
		}
		return ucfirst( trim( (string) preg_replace( '/[\s_-]+/', ' ', $name ) ) );
	}
}
