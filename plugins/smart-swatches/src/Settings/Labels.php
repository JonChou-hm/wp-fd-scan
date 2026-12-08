<?php
/**
 * Translated option labels of the settings schema.
 *
 * Settings\Schema keeps its option labels in English: it is built while the plugin boots, before
 * translations may load (WordPress 6.7 reports translations loaded that early). The labels are
 * translated here instead, when the settings app asks for the schema (Rest\SettingsController::schema()).
 * The English text is the key; LabelsTest checks that every label of the schema is listed.
 *
 * @package smart-swatches
 */

namespace ShapedPlugin\SmartSwatches\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Option labels.
 */
final class Labels {

	/**
	 * Translations by English label, for this request.
	 *
	 * @var array|null
	 */
	private static $map = null;

	/**
	 * Translated labels by English label.
	 *
	 * @return array
	 */
	public static function map() {
		if ( null === self::$map ) {
			self::$map = array(
				'Cross'                                => __( 'Cross', 'smart-swatches' ),
				'Blur'                                 => __( 'Blur', 'smart-swatches' ),
				'Blur + cross'                         => __( 'Blur + cross', 'smart-swatches' ),
				'Grayscale'                            => __( 'Grayscale', 'smart-swatches' ),
				'Hide'                                 => __( 'Hide', 'smart-swatches' ),
				'Show as Usual'                        => __( 'Show as Usual', 'smart-swatches' ),
				'Disable'                              => __( 'Disable', 'smart-swatches' ),
				'Product Page and Shop Page'           => __( 'Product Page and Shop Page', 'smart-swatches' ),
				'Product Page'                         => __( 'Product Page', 'smart-swatches' ),
				'Shop Page'                            => __( 'Shop Page', 'smart-swatches' ),
				'Neither'                              => __( 'Neither', 'smart-swatches' ),
				// translators: An image size name and its width × height in pixels.
				'Tooltip size — 100×100'               => __( 'Tooltip size — 100×100', 'smart-swatches' ),
				// translators: An image size name and its width × height in pixels.
				'Thumbnail — 150×150'                  => __( 'Thumbnail — 150×150', 'smart-swatches' ),
				// translators: An image size name and its width × height in pixels.
				'Medium — 300×300'                     => __( 'Medium — 300×300', 'smart-swatches' ),
				'Top'                                  => __( 'Top', 'smart-swatches' ),
				'Right'                                => __( 'Right', 'smart-swatches' ),
				'Bottom'                               => __( 'Bottom', 'smart-swatches' ),
				'Left'                                 => __( 'Left', 'smart-swatches' ),
				'Grow'                                 => __( 'Grow', 'smart-swatches' ),
				'Fade'                                 => __( 'Fade', 'smart-swatches' ),
				'Swing'                                => __( 'Swing', 'smart-swatches' ),
				'Slide'                                => __( 'Slide', 'smart-swatches' ),
				'None'                                 => __( 'None', 'smart-swatches' ),
				'Above'                                => __( 'Above', 'smart-swatches' ),
				'Beside'                               => __( 'Beside', 'smart-swatches' ),
				'Hidden'                               => __( 'Hidden', 'smart-swatches' ),
				'Theme'                                => __( 'Theme', 'smart-swatches' ),
				'Square'                               => __( 'Square', 'smart-swatches' ),
				'Rounded'                              => __( 'Rounded', 'smart-swatches' ),
				'Circle'                               => __( 'Circle', 'smart-swatches' ),
				'Solid'                                => __( 'Solid', 'smart-swatches' ),
				'Dashed'                               => __( 'Dashed', 'smart-swatches' ),
				'Dotted'                               => __( 'Dotted', 'smart-swatches' ),
				'Double'                               => __( 'Double', 'smart-swatches' ),
				// translators: An image size name and its width × height in pixels.
				'Smart Swatches — 50 × 50 (hard crop)' => __( 'Smart Swatches — 50 × 50 (hard crop)', 'smart-swatches' ),
				// translators: An image size name and its width × height in pixels.
				'Thumbnail — 150 × 150'                => __( 'Thumbnail — 150 × 150', 'smart-swatches' ),
				// translators: An image size name and its width × height in pixels.
				'Medium — 300 × 300'                   => __( 'Medium — 300 × 300', 'smart-swatches' ),
				'Full size'                            => __( 'Full size', 'smart-swatches' ),
				'Custom'                               => __( 'Custom', 'smart-swatches' ),
				'All'                                  => __( 'All', 'smart-swatches' ),
				// translators: "1.x" and "2.0" are Smart Swatches versions.
				'1.x Rules'                            => __( '1.x Rules', 'smart-swatches' ),
				// translators: "1.x" and "2.0" are Smart Swatches versions.
				'First Attribute (1.x)'                => __( 'First Attribute (1.x)', 'smart-swatches' ),
				'Click'                                => __( 'Click', 'smart-swatches' ),
				'Hover'                                => __( 'Hover', 'smart-swatches' ),
				'Over Product Image'                   => __( 'Over Product Image', 'smart-swatches' ),
				'Below Product Image'                  => __( 'Below Product Image', 'smart-swatches' ),
				'Before Title'                         => __( 'Before Title', 'smart-swatches' ),
				'After Title'                          => __( 'After Title', 'smart-swatches' ),
				'Before Price'                         => __( 'Before Price', 'smart-swatches' ),
				'After Price'                          => __( 'After Price', 'smart-swatches' ),
				'After Add to Cart'                    => __( 'After Add to Cart', 'smart-swatches' ),
				'Always'                               => __( 'Always', 'smart-swatches' ),
				'On Hover'                             => __( 'On Hover', 'smart-swatches' ),
				'Always Show'                          => __( 'Always Show', 'smart-swatches' ),
				'Center'                               => __( 'Center', 'smart-swatches' ),
				// translators: "1.x" and "2.0" are Smart Swatches versions.
				'2.0 design'                           => __( '2.0 design', 'smart-swatches' ),
				// translators: "1.x" and "2.0" are Smart Swatches versions.
				'1.x look'                             => __( '1.x look', 'smart-swatches' ),
			);
		}
		return self::$map;
	}

	/**
	 * A schema option label in the site's language (unlisted labels stay as they are).
	 *
	 * @param string $label English label.
	 * @return string
	 */
	public static function translate( $label ) {
		$map = self::map();
		return isset( $map[ $label ] ) ? $map[ $label ] : $label;
	}
}
