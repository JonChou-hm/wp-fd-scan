<?php
namespace FlowAssistantSEO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Detects the active SEO plugin(s). Writing the values into them (and reading
 * the values they already have) is a Pro feature: the Pro module plugs in
 * through the filters below. Without it, the values stay in the plugin box,
 * ready to copy.
 */
class Seo_Adapter {

	private static function plugins() {
		return array(
			'yoast'    => array(
				'label'  => 'Yoast SEO',
				'active' => defined( 'WPSEO_VERSION' ),
			),
			'rankmath' => array(
				'label'  => 'Rank Math',
				'active' => defined( 'RANK_MATH_VERSION' ),
			),
			'seopress' => array(
				'label'  => 'SEOPress',
				'active' => defined( 'SEOPRESS_VERSION' ),
			),
		);
	}

	private static function active() {
		return array_filter(
			self::plugins(),
			function ( $plugin ) {
				return $plugin['active'];
			}
		);
	}

	/**
	 * Names of the active supported SEO plugins, filled automatically or not.
	 */
	public static function detected() {
		return array_values( wp_list_pluck( self::active(), 'label' ) );
	}

	/**
	 * True when a module writes the values into the SEO plugins (Pro version).
	 */
	public static function fills() {
		return (bool) apply_filters( 'flow_assistant_seo_fills_seo_plugins', false );
	}

	/**
	 * Names of the SEO plugins that receive the values.
	 */
	public static function labels() {
		return self::fills() ? self::detected() : array();
	}

	/**
	 * Meta fields to save so that the active SEO plugin(s) get the values.
	 */
	public static function meta( $title, $description, $keyword ) {
		if ( ! self::fills() ) {
			return array();
		}
		$meta = apply_filters( 'flow_assistant_seo_seo_plugin_meta', array(), array_keys( self::active() ), (string) $title, (string) $description, (string) $keyword );
		return is_array( $meta ) ? $meta : array();
	}

	/**
	 * Values already saved by the active SEO plugin(s) for a post.
	 */
	public static function read( $post_id ) {
		$values = array(
			'seo_title'   => '',
			'description' => '',
			'keyword'     => '',
		);
		if ( ! self::fills() ) {
			return $values;
		}
		$read = apply_filters( 'flow_assistant_seo_seo_plugin_values', $values, array_keys( self::active() ), (int) $post_id );
		return is_array( $read ) ? array_merge( $values, array_intersect_key( $read, $values ) ) : $values;
	}

	/**
	 * Saves the values into the active SEO plugin(s) for an existing post.
	 * Returns the names of the plugins that received them.
	 */
	public static function apply( $post_id, $title, $description, $keyword ) {
		foreach ( self::meta( $title, $description, $keyword ) as $key => $value ) {
			update_post_meta( $post_id, $key, wp_slash( $value ) );
		}
		return self::labels();
	}
}
