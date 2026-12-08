<?php
/**
 * Hotspot builder screen (classic edit screen of the spotthemes_hotspot post type).
 *
 * @package SpotThemes\Hotspots
 */

namespace SpotThemes\Hotspots;

defined( 'ABSPATH' ) || exit;

final class Admin {

	public static function boot() {
		add_action( 'add_meta_boxes_' . Plugin::CPT, array( __CLASS__, 'boxes' ) );
		add_action( 'save_post_' . Plugin::CPT, array( __CLASS__, 'save' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'manage_' . Plugin::CPT . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . Plugin::CPT . '_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
		add_filter( 'post_updated_messages', array( __CLASS__, 'messages' ) );
	}

	private static function is_screen() {
		$s = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return $s && 'post' === $s->base && Plugin::CPT === $s->post_type;
	}

	public static function boxes() {
		add_meta_box( 'spotthemes-hs-builder', __( 'Hotspot builder', 'spotthemes-image-hotspots' ), array( __CLASS__, 'builder' ), Plugin::CPT, 'normal', 'high' );
		add_meta_box( 'spotthemes-hs-embed', __( 'Show this image', 'spotthemes-image-hotspots' ), array( __CLASS__, 'embed' ), Plugin::CPT, 'side', 'default' );
	}

	public static function builder( $post ) {
		wp_nonce_field( 'spotthemes_hs_save', 'spotthemes_hs_nonce' );
		$d = Data::get( $post->ID );
		echo '<div id="spotthemes-builder" class="spotthemes-builder"><p>' . esc_html__( 'Loading builder…', 'spotthemes-image-hotspots' ) . '</p></div>';
		echo '<textarea name="spotthemes_hs_data" id="spotthemes-hs-data" hidden>' . esc_textarea( wp_json_encode( $d ) ) . '</textarea>';
		echo '<noscript><p>' . esc_html__( 'The hotspot builder needs JavaScript.', 'spotthemes-image-hotspots' ) . '</p></noscript>';
	}

	public static function embed( $post ) {
		$sc = '[spotthemes_hotspots id="' . (int) $post->ID . '"]';
		echo '<p>' . esc_html__( 'Add the "Image hotspots" block, or paste this shortcode:', 'spotthemes-image-hotspots' ) . '</p>';
		echo '<p><input type="text" readonly class="widefat code spotthemes-sc" value="' . esc_attr( $sc ) . '"></p>';
	}

	public static function save( $post_id, $post ) {
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		if ( ! isset( $_POST['spotthemes_hs_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['spotthemes_hs_nonce'] ) ), 'spotthemes_hs_save' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		if ( ! isset( $_POST['spotthemes_hs_data'] ) || ! is_string( $_POST['spotthemes_hs_data'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only the type is read here.
			return;
		}
		// JSON is decoded, then every field is sanitised in Data::clean().
		$raw  = wp_unslash( $_POST['spotthemes_hs_data'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$data = json_decode( (string) $raw, true );
		if ( is_array( $data ) ) {
			Data::save( $post_id, $data );
		}
	}

	public static function assets( $hook ) {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) || ! self::is_screen() ) {
			return;
		}
		wp_enqueue_media();
		Frontend::register_assets();
		wp_enqueue_style( 'spotthemes-image-hotspots' );
		wp_enqueue_style( 'spotthemes-image-hotspots-admin', SPOTTHEMES_HS_URL . 'assets/css/admin.css', array( 'spotthemes-image-hotspots' ), SPOTTHEMES_HS_VERSION );
		wp_enqueue_script( 'spotthemes-image-hotspots-admin', SPOTTHEMES_HS_URL . 'assets/js/admin.js', array(), SPOTTHEMES_HS_VERSION, true );
		$post = get_post();
		$d    = $post ? Data::get( $post->ID ) : Data::defaults();
		$img  = $d['image_id'] ? wp_get_attachment_image_src( $d['image_id'], 'large' ) : false;
		wp_localize_script(
			'spotthemes-image-hotspots-admin',
			'SpotThemesHsAdmin',
			array(
				'image'    => $img ? array( 'url' => $img[0], 'w' => $img[1], 'h' => $img[2] ) : null,
				'i18n'     => array(
					'choose'     => __( 'Choose image', 'spotthemes-image-hotspots' ),
					'replace'    => __( 'Replace image', 'spotthemes-image-hotspots' ),
					'useImage'   => __( 'Use this image', 'spotthemes-image-hotspots' ),
					'hint'       => __( 'Click the image to add a dot. Drag a dot to move it.', 'spotthemes-image-hotspots' ),
					'noImage'    => __( 'Choose an image to start.', 'spotthemes-image-hotspots' ),
					'dots'       => __( 'Dots', 'spotthemes-image-hotspots' ),
					'noDots'     => __( 'No dots yet.', 'spotthemes-image-hotspots' ),
					'title'      => __( 'Title', 'spotthemes-image-hotspots' ),
					'popup'      => __( 'Popup text (HTML allowed)', 'spotthemes-image-hotspots' ),
					'link'       => __( 'Link (optional)', 'spotthemes-image-hotspots' ),
					'up'         => __( 'Move up', 'spotthemes-image-hotspots' ),
					'down'       => __( 'Move down', 'spotthemes-image-hotspots' ),
					'delete'     => __( 'Delete', 'spotthemes-image-hotspots' ),
					'done'       => __( 'Done', 'spotthemes-image-hotspots' ),
					'untitled'   => __( 'Untitled dot', 'spotthemes-image-hotspots' ),
				),
			)
		);
	}

	public static function columns( $cols ) {
		$out = array();
		foreach ( $cols as $k => $v ) {
			$out[ $k ] = $v;
			if ( 'title' === $k ) {
				$out['spotthemes_sc'] = __( 'Shortcode', 'spotthemes-image-hotspots' );
			}
		}
		return $out;
	}

	public static function column( $col, $post_id ) {
		if ( 'spotthemes_sc' === $col ) {
			echo '<code>[spotthemes_hotspots id="' . (int) $post_id . '"]</code>';
		}
	}

	public static function messages( $m ) {
		$m[ Plugin::CPT ] = array(
			1  => __( 'Saved.', 'spotthemes-image-hotspots' ),
			4  => __( 'Saved.', 'spotthemes-image-hotspots' ),
			6  => __( 'Published.', 'spotthemes-image-hotspots' ),
			7  => __( 'Saved.', 'spotthemes-image-hotspots' ),
			8  => __( 'Submitted for review.', 'spotthemes-image-hotspots' ),
			9  => __( 'Scheduled.', 'spotthemes-image-hotspots' ),
			10 => __( 'Draft saved.', 'spotthemes-image-hotspots' ),
		);
		return $m;
	}
}
