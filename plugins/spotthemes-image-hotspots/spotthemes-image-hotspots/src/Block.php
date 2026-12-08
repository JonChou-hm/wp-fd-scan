<?php
/**
 * Block "spotthemes/hotspots" (server-rendered, same output as the shortcode).
 *
 * @package SpotThemes\Hotspots
 */

namespace SpotThemes\Hotspots;

defined( 'ABSPATH' ) || exit;

final class Block {

	public static function boot() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'enqueue_block_assets', array( __CLASS__, 'editor_canvas_assets' ) );
	}

	public static function register() {
		wp_register_script(
			'spotthemes-hs-block',
			SPOTTHEMES_HS_URL . 'blocks/hotspots/editor.js',
			array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-server-side-render', 'wp-i18n' ),
			SPOTTHEMES_HS_VERSION,
			true
		);
		wp_set_script_translations( 'spotthemes-hs-block', 'spotthemes-image-hotspots' );
		register_block_type(
			SPOTTHEMES_HS_DIR . 'blocks/hotspots',
			array( 'render_callback' => array( __CLASS__, 'render' ) )
		);
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'editor_data' ) );
	}

	public static function render( $attrs ) {
		$id    = isset( $attrs['id'] ) ? (int) $attrs['id'] : 0;
		$align = isset( $attrs['align'] ) && in_array( $attrs['align'], array( 'wide', 'full' ), true ) ? 'align' . $attrs['align'] : '';
		return Frontend::render( $id, $align );
	}

	/** List of images for the block's picker. */
	public static function editor_data() {
		$posts = get_posts(
			array(
				'post_type'      => Plugin::CPT,
				'post_status'    => array( 'publish', 'draft', 'private' ),
				'posts_per_page' => 200,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
		$items = array();
		foreach ( $posts as $p ) {
			// Drafts and private images are listed only for people who may edit them.
			if ( 'publish' !== $p->post_status && ! current_user_can( 'edit_post', $p->ID ) ) {
				continue;
			}
			$items[] = array(
				'id'    => $p->ID,
				'title' => $p->post_title ? $p->post_title : '#' . $p->ID,
			);
		}
		wp_add_inline_script(
			'spotthemes-hs-block',
			'window.SpotThemesHotspotsBlock=' . wp_json_encode(
				array(
					'items'  => $items,
					'newUrl' => admin_url( 'post-new.php?post_type=' . Plugin::CPT ),
				)
			) . ';',
			'before'
		);
	}

	/** The editor canvas is an iframe: load the renderer there so the preview is live. */
	public static function editor_canvas_assets() {
		if ( is_admin() ) {
			Frontend::enqueue();
		}
	}
}
