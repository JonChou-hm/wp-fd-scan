<?php
/**
 * Wires everything together.
 *
 * @package SpotThemes\Hotspots
 */

namespace SpotThemes\Hotspots;

defined( 'ABSPATH' ) || exit;

final class Plugin {

	const CPT = 'spotthemes_hotspot';

	public static function boot() {
		add_action( 'init', array( __CLASS__, 'init' ) );
		Frontend::boot();
		Block::boot();
		Abilities::boot();
		if ( is_admin() ) {
			Admin::boot();
			Settings::boot();
			Upsell::boot();
		}
	}

	public static function init() {
		register_post_type(
			self::CPT,
			array(
				'labels'          => array(
					'name'          => __( 'Hotspots', 'spotthemes-image-hotspots' ),
					'singular_name' => __( 'Hotspot image', 'spotthemes-image-hotspots' ),
					'add_new'       => __( 'Add image', 'spotthemes-image-hotspots' ),
					'add_new_item'  => __( 'Add hotspot image', 'spotthemes-image-hotspots' ),
					'edit_item'     => __( 'Edit hotspot image', 'spotthemes-image-hotspots' ),
					'all_items'     => __( 'All images', 'spotthemes-image-hotspots' ),
					'not_found'     => __( 'No hotspot images yet.', 'spotthemes-image-hotspots' ),
					'menu_name'     => __( 'Hotspots', 'spotthemes-image-hotspots' ),
				),
				'public'          => false,
				'show_ui'         => true,
				'show_in_menu'    => true,
				'show_in_rest'    => false,
				'menu_icon'       => 'dashicons-marker',
				'menu_position'   => 59,
				'supports'        => array( 'title' ),
				'capability_type' => 'post',
				'map_meta_cap'    => true,
				'rewrite'         => false,
				'query_var'       => false,
			)
		);
	}

	public static function activate() {
		self::init();
	}
}
