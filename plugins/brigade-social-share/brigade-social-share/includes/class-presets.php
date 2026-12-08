<?php
/**
 * The 10 preset layouts. Applying one overwrites design keys only.
 *
 * @package BrigadeThemes\SocialShare
 */

namespace BrigadeThemes\SocialShare;

defined( 'ABSPATH' ) || exit;

class Presets {

	public function all() {
		$list = array(
			'classic'      => array(
				'name'   => __( 'Classic', 'brigade-social-share' ),
				'desc'   => __( 'Solid brand colors with labels', 'brigade-social-share' ),
				'specs'  => __( 'Rounded 6px · Medium 40px · Icon + label', 'brigade-social-share' ),
				'pro'    => false,
				'design' => array( 'shape' => 'rounded', 'size' => 'm', 'style' => 'solid', 'layout' => 'auto', 'color_mode' => 'brand', 'labels' => true ),
			),
			'minimal'      => array(
				'name'   => __( 'Minimal icons', 'brigade-social-share' ),
				'desc'   => __( 'Quiet grey outline, color on hover', 'brigade-social-share' ),
				'specs'  => __( 'Square 6px · 40px · Icon only · Grey', 'brigade-social-share' ),
				'pro'    => false,
				'design' => array( 'shape' => 'rounded', 'size' => 'm', 'style' => 'minimal', 'layout' => 'auto', 'color_mode' => 'brand', 'labels' => false ),
			),
			'bubbles'      => array(
				'name'   => __( 'Bubbles', 'brigade-social-share' ),
				'desc'   => __( 'Round brand-color icons', 'brigade-social-share' ),
				'specs'  => __( 'Circle · 44px · Icon only', 'brigade-social-share' ),
				'pro'    => false,
				'design' => array( 'shape' => 'circle', 'size' => 'l', 'style' => 'solid', 'layout' => 'auto', 'color_mode' => 'brand', 'labels' => false ),
			),
			'outline'      => array(
				'name'   => __( 'Outline', 'brigade-social-share' ),
				'desc'   => __( 'Brand-color borders on white', 'brigade-social-share' ),
				'specs'  => __( 'Rounded 6px · 40px · Icon + label · 2px border', 'brigade-social-share' ),
				'pro'    => false,
				'design' => array( 'shape' => 'rounded', 'size' => 'm', 'style' => 'outline', 'layout' => 'auto', 'color_mode' => 'brand', 'labels' => true ),
			),
			'monochrome'   => array(
				'name'   => __( 'Monochrome', 'brigade-social-share' ),
				'desc'   => __( 'One ink color that matches any theme', 'brigade-social-share' ),
				'specs'  => __( 'Rounded 6px · 40px · Icon + label · Custom color', 'brigade-social-share' ),
				'pro'    => false,
				'design' => array( 'shape' => 'rounded', 'size' => 'm', 'style' => 'solid', 'layout' => 'auto', 'color_mode' => 'mono', 'custom_color' => '#232439', 'labels' => true ),
			),
			'full-width'   => array(
				'name'   => __( 'Full width', 'brigade-social-share' ),
				'desc'   => __( 'Equal buttons that fill the row', 'brigade-social-share' ),
				'specs'  => __( 'Square 4px · Large 48px · Fills container · Great for mobile', 'brigade-social-share' ),
				'pro'    => false,
				'design' => array( 'shape' => 'square', 'size' => 'l', 'style' => 'solid', 'layout' => 'fill', 'color_mode' => 'brand', 'labels' => true ),
			),
		);

		/**
		 * Filter presets. Add-ons can add their own; each needs name, desc, specs
		 * and design (keys from Settings::sanitize_design()).
		 *
		 * @param array $list Presets keyed by id.
		 */
		return apply_filters( 'brigade_share_presets', $list );
	}

	public static function is_pro_active() {
		return (bool) apply_filters( 'brigade_share_is_pro', false );
	}

	public function available( $id ) {
		$all = $this->all();
		return isset( $all[ $id ]['design'] ) && is_array( $all[ $id ]['design'] );
	}

	/**
	 * Design keys after applying a preset on top of the current design.
	 *
	 * @param string $id      Preset id.
	 * @param array  $current Current design settings.
	 * @return array|null Null when the preset is unknown or not available.
	 */
	public function apply( $id, array $current ) {
		if ( ! $this->available( $id ) ) {
			return null;
		}
		$all            = $this->all();
		$design         = array_merge( $current, $all[ $id ]['design'] );
		$design['preset'] = $id;
		return Settings::sanitize_design( $design );
	}
}
