<?php
/**
 * [brigade_share networks="facebook,x,copy" title="Share" preset="bubbles" shape="pill" size="l"
 *  style="outline" layout="fill" colors="mono" color="#232439" hover="grow" animation="lively"
 *  labels="no" count="yes" post_id="12"]
 *
 * @package BrigadeThemes\SocialShare
 */

namespace BrigadeThemes\SocialShare;

defined( 'ABSPATH' ) || exit;

class Shortcode {

	/** @var Renderer */
	private $renderer;

	/** @var Presets */
	private $presets;

	public function __construct( Renderer $renderer, Presets $presets ) {
		$this->renderer = $renderer;
		$this->presets  = $presets;
	}

	public function register() {
		add_shortcode( 'brigade_share', array( $this, 'render' ) );
	}

	/**
	 * Attributes shared by the shortcode and the block (the block uses the same names).
	 */
	public static function design_atts() {
		return array(
			'preset'    => '',
			'shape'     => '',
			'size'      => '',
			'style'     => '',
			'layout'    => '',
			'colors'    => '',
			'color'     => '',
			'hover'     => '',
			'animation' => '',
			'labels'    => '',
			'count'     => '',
		);
	}

	/**
	 * Turn shortcode/block attributes into design overrides for the Renderer.
	 * A preset is applied first, then any individual option on top of it.
	 * Unknown values are dropped by Settings::sanitize_design().
	 *
	 * @param array   $atts    Attributes.
	 * @param Presets $presets Preset registry.
	 * @return array Design overrides (only the keys that were set).
	 */
	public static function design_overrides( array $atts, Presets $presets ) {
		$design = array();
		if ( ! empty( $atts['preset'] ) ) {
			$applied = $presets->apply( sanitize_key( $atts['preset'] ), Settings::design_defaults() );
			if ( $applied ) {
				$design = $applied;
			}
		}
		$map = array(
			'shape'     => 'shape',
			'size'      => 'size',
			'style'     => 'style',
			'layout'    => 'layout',
			'colors'    => 'color_mode',
			'hover'     => 'hover',
			'animation' => 'animation',
		);
		foreach ( $map as $att => $key ) {
			if ( isset( $atts[ $att ] ) && '' !== $atts[ $att ] ) {
				$design[ $key ] = sanitize_key( $atts[ $att ] );
			}
		}
		if ( ! empty( $atts['color'] ) && sanitize_hex_color( $atts['color'] ) ) {
			$design['custom_color'] = sanitize_hex_color( $atts['color'] );
			if ( empty( $atts['colors'] ) ) {
				$design['color_mode'] = 'custom';
			}
		}
		foreach ( array( 'labels' => 'labels', 'count' => 'show_count' ) as $att => $key ) {
			if ( isset( $atts[ $att ] ) && '' !== $atts[ $att ] ) {
				$design[ $key ] = in_array( strtolower( (string) $atts[ $att ] ), array( '1', 'yes', 'true', 'on' ), true );
			}
		}
		return $design;
	}

	public function render( $atts ) {
		$atts = shortcode_atts(
			array_merge(
				array(
					'networks' => '',
					'title'    => '',
					'post_id'  => 0,
				),
				self::design_atts()
			),
			$atts,
			'brigade_share'
		);
		$args = array(
			'context' => 'shortcode',
			'title'   => sanitize_text_field( $atts['title'] ),
			'design'  => self::design_overrides( $atts, $this->presets ),
		);
		if ( '' !== $atts['networks'] ) {
			$args['networks'] = array_filter( array_map( 'sanitize_key', array_map( 'trim', explode( ',', $atts['networks'] ) ) ) );
		}
		if ( $atts['post_id'] ) {
			$args['post_id'] = absint( $atts['post_id'] );
		}
		return $this->renderer->render( $args );
	}
}
