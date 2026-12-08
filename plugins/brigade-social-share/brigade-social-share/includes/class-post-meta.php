<?php
/**
 * Per-post overrides, edited in the block editor sidebar panel and saved with the post.
 *
 * @package BrigadeThemes\SocialShare
 */

namespace BrigadeThemes\SocialShare;

defined( 'ABSPATH' ) || exit;

class Post_Meta {

	public static function keys() {
		return array(
			'disable'         => 'boolean',
			'title'           => 'string',
			'description'     => 'string',
			'image'           => 'integer',
			'pinterest_image' => 'integer',
			'tweet'           => 'string',
		);
	}

	public function register() {
		add_action( 'init', array( $this, 'register_meta' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'editor_assets' ) );
	}

	public function register_meta() {
		foreach ( get_post_types( array( 'public' => true ) ) as $type ) {
			foreach ( self::keys() as $key => $kind ) {
				register_post_meta(
					$type,
					'_brigade_share_' . $key,
					array(
						'type'              => $kind,
						'single'            => true,
						'show_in_rest'      => true,
						'default'           => 'boolean' === $kind ? false : ( 'integer' === $kind ? 0 : '' ),
						'sanitize_callback' => 'string' === $kind ? 'sanitize_text_field' : null,
						'auth_callback'     => static function ( $allowed, $meta_key, $post_id ) {
							return current_user_can( 'edit_post', $post_id );
						},
					)
				);
			}
		}
	}

	public function editor_assets() {
		$asset = Assets::asset_file( 'editor' );
		wp_enqueue_script( 'brigade-share-editor', BRIGADE_SHARE_URL . 'build/editor.js', $asset['dependencies'], $asset['version'], true );
		wp_set_script_translations( 'brigade-share-editor', 'brigade-social-share', BRIGADE_SHARE_DIR . 'languages' );
	}

	/**
	 * All overrides for a post, typed.
	 */
	public static function get( $post_id ) {
		$out = array();
		foreach ( self::keys() as $key => $kind ) {
			$value = get_post_meta( $post_id, '_brigade_share_' . $key, true );
			if ( 'boolean' === $kind ) {
				$value = (bool) $value;
			} elseif ( 'integer' === $kind ) {
				$value = (int) $value;
			} else {
				$value = (string) $value;
			}
			$out[ $key ] = $value;
		}
		return $out;
	}
}
