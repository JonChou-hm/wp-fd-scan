<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Check if current page/post content has video embeds
 *
 * @return bool True if videos found, false otherwise
 */
function wpjsv_has_video_embeds() {
	global $post;

	// Archives, category/tag listings, search, front page blog index: do not load by default.
	if ( ! is_singular() ) {
		return false;
	}

	if ( ! isset( $post ) || empty( $post->post_content ) ) {
		return true;
	}

	$content = $post->post_content;

	if (
		strpos( $content, 'youtube.com' ) !== false ||
		strpos( $content, 'youtu.be' ) !== false ||
		strpos( $content, 'youtube-nocookie.com' ) !== false
	) {
		return true;
	}

	if ( strpos( $content, 'vimeo.com' ) !== false ) {
		return true;
	}

	if (
		strpos( $content, '<iframe' ) !== false &&
		( strpos( $content, 'embed' ) !== false || strpos( $content, 'video' ) !== false )
	) {
		return true;
	}

	if (
		strpos( $content, 'wp-block-embed' ) !== false ||
		strpos( $content, 'wp-block-video' ) !== false
	) {
		return true;
	}

	return false;
}

/**
 * Enqueue frontend assets.
 */
function wpjsv_enqueue_scripts() {
	if ( ! wpjsv_has_video_embeds() ) {
		return;
	}

	if ( is_singular() ) {
		$queried_post_id = get_queried_object_id();
		if ( $queried_post_id && wpjsv_post_excludes_sticky( $queried_post_id ) ) {
			return;
		}
	}

	if ( ! function_exists( 'is_plugin_active' ) ) {
		include_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	if ( get_option( 'wpj_license_status', 'inactive' ) === 'valid' && is_plugin_active( 'wpj-sticky-video-PRO/sticky-video.php' ) ) {
		return;
	}

	if ( wpjsv_get_css_enabled() === '1' ) {
		wp_enqueue_style(
			'wpjsv-sticky-video',
			plugin_dir_url( __FILE__ ) . 'assets/css/wpj-sticky-video.css',
			array(),
			WPJSV_STICKY_VIDEO_VERSION,
			false
		);
	}

	wp_enqueue_script(
		'wpjsv-sticky-video',
		plugin_dir_url( __FILE__ ) . 'assets/js/wpj-sticky-youtube.js',
		array( 'jquery' ),
		WPJSV_STICKY_VIDEO_VERSION,
		false
	);

	$desktop_settings = array(
		'left'   => wpjsv_get_setting( 'desktop_left', '' ),
		'right'  => wpjsv_get_setting( 'desktop_right', '20px' ),
		'top'    => wpjsv_get_setting( 'desktop_top', '' ),
		'bottom' => wpjsv_get_setting( 'desktop_bottom', '20px' ),
		'width'  => wpjsv_get_setting( 'desktop_width', '384px' ),
		'height' => wpjsv_get_setting( 'desktop_height', '216px' ),
	);

	$tablet_settings = array(
		'left'   => wpjsv_get_setting( 'tablet_left', '' ),
		'right'  => wpjsv_get_setting( 'tablet_right', '20px' ),
		'top'    => wpjsv_get_setting( 'tablet_top', '' ),
		'bottom' => wpjsv_get_setting( 'tablet_bottom', '20px' ),
		'width'  => wpjsv_get_setting( 'tablet_width', '300px' ),
		'height' => wpjsv_get_setting( 'tablet_height', '150px' ),
	);

	$mobile_settings = array(
		'left'   => wpjsv_get_setting( 'mobile_left', '' ),
		'right'  => wpjsv_get_setting( 'mobile_right', '10px' ),
		'top'    => wpjsv_get_setting( 'mobile_top', '' ),
		'bottom' => wpjsv_get_setting( 'mobile_bottom', '10px' ),
		'width'  => wpjsv_get_setting( 'mobile_width', '250px' ),
		'height' => wpjsv_get_setting( 'mobile_height', '140px' ),
	);

	$left_prop   = wpjsv_get_setting( 'left_1', 0 );
	$right_prop  = wpjsv_get_setting( 'right_2', 0 );
	$top_prop    = wpjsv_get_setting( 'top_3' );
	$bottom_prop = wpjsv_get_setting( 'bottom_4' );
	$width       = wpjsv_get_setting( 'width_5' );
	$height      = wpjsv_get_setting( 'height_6' );

	wp_localize_script(
		'wpjsv-sticky-video',
		'wpjsv_css_prop',
		array(
			'css_enabled' => wpjsv_get_css_enabled(),
			'desktop'     => $desktop_settings,
			'tablet'      => $tablet_settings,
			'mobile'      => $mobile_settings,
			'auto_stick'  => wpjsv_get_setting( 'auto_stick', '0' ),
			'auto_play'   => wpjsv_get_setting( 'auto_play', '0' ),
			'wpjsv_left'  => $left_prop,
			'wpjsv_right' => $right_prop,
			'wpjsv_top'   => $top_prop,
			'wpjsv_bottom'=> $bottom_prop,
			'wpjsv_width' => $width,
			'wpjsv_height'=> $height,
		)
	);
}
add_action( 'wp_enqueue_scripts', 'wpjsv_enqueue_scripts' );
