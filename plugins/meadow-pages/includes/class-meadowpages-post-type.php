<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the `meadow_page` post type that stores each landing page, and
 * the handful of helpers for reading/writing its section data. Pages are
 * real posts (so trash, revisions, and permalinks all come for free) but are
 * rendered through a standalone template rather than the active theme.
 */
class MeadowPages_Post_Type {

	const POST_TYPE = 'meadow_page';

	public static function register() {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels' => array(
					'name'          => __( 'Meadow Pages', 'meadow-pages' ),
					'singular_name' => __( 'Landing Page', 'meadow-pages' ),
				),
				'public'       => true,
				'show_ui'      => false, // Custom admin screens handle editing.
				'show_in_menu' => false,
				'rewrite'      => array( 'slug' => 'lp', 'with_front' => false ),
				'supports'     => array( 'title' ),
				'has_archive'  => false,
			)
		);
	}

	public static function activate() {
		self::register();
		flush_rewrite_rules();
		update_option( 'meadowpages_db_version', MEADOWPAGES_DB_VERSION );
	}

	public static function deactivate() {
		flush_rewrite_rules();
	}

	/**
	 * Decoded section list for a page, each entry: {id, type, settings}.
	 */
	public static function get_sections( $post_id ) {
		$raw = get_post_meta( $post_id, '_meadowpages_sections', true );
		if ( ! $raw ) {
			return array();
		}
		$sections = json_decode( $raw, true );
		return is_array( $sections ) ? $sections : array();
	}

	public static function save_sections( $post_id, $sections ) {
		update_post_meta( $post_id, '_meadowpages_sections', wp_json_encode( $sections ) );
	}

	public static function get_accent_color( $post_id ) {
		$accent = get_post_meta( $post_id, '_meadowpages_accent', true );
		return $accent ? $accent : '#3F6B4A';
	}

	public static function save_accent_color( $post_id, $accent ) {
		update_post_meta( $post_id, '_meadowpages_accent', sanitize_hex_color( $accent ) );
	}
}
