<?php
/**
 * Shared helpers: migration, settings getters, escaping.
 *
 * @package WPJSV_Sticky_Video
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WPJSV_STICKY_VIDEO_DB_VERSION', 3 );

/**
 * Convert trailing vh to vw (legacy stored values).
 *
 * @param mixed $value Raw value.
 * @return mixed
 */
function wpjsv_convert_vh_to_vw( $value ) {
	if ( is_string( $value ) && substr( $value, -2 ) === 'vh' ) {
		return substr( $value, 0, -2 ) . 'vw';
	}
	return $value;
}

/**
 * Read setting: prefers wpjsv_{$suffix}, falls back to legacy unprefixed key until migrated.
 *
 * @param string $suffix Option suffix without wpjsv_ (e.g. desktop_left).
 * @param mixed  $default Default if neither exists.
 * @return mixed
 */
function wpjsv_get_setting( $suffix, $default = '' ) {
	$pref = 'wpjsv_' . $suffix;
	$val  = get_option( $pref, null );
	if ( null !== $val ) {
		return $val;
	}
	$legacy = get_option( $suffix, null );
	if ( null !== $legacy ) {
		return $legacy;
	}
	return $default;
}

/**
 * Whether plugin CSS file should load.
 *
 * @return string '1' or '0'
 */
function wpjsv_get_css_enabled() {
	$v = get_option( 'wpjsv_load_plugin_css', null );
	if ( null !== $v ) {
		return (string) $v;
	}
	$v = get_option( 'wpj_generate_css', null );
	if ( null !== $v ) {
		return (string) $v;
	}
	return (string) get_option( 'generate_css', '1' );
}

/**
 * One-time copy unprefixed / short-prefixed options to wpjsv_* and remove old keys.
 */
function wpjsv_maybe_migrate_options() {
	if ( (int) get_option( 'wpjsv_db_version', 0 ) >= WPJSV_STICKY_VIDEO_DB_VERSION ) {
		return;
	}

	$map = array(
		'desktop_left'   => 'wpjsv_desktop_left',
		'desktop_right'  => 'wpjsv_desktop_right',
		'desktop_top'    => 'wpjsv_desktop_top',
		'desktop_bottom' => 'wpjsv_desktop_bottom',
		'desktop_width'  => 'wpjsv_desktop_width',
		'desktop_height' => 'wpjsv_desktop_height',
		'tablet_left'    => 'wpjsv_tablet_left',
		'tablet_right'   => 'wpjsv_tablet_right',
		'tablet_top'     => 'wpjsv_tablet_top',
		'tablet_bottom'  => 'wpjsv_tablet_bottom',
		'tablet_width'   => 'wpjsv_tablet_width',
		'tablet_height'  => 'wpjsv_tablet_height',
		'mobile_left'    => 'wpjsv_mobile_left',
		'mobile_right'   => 'wpjsv_mobile_right',
		'mobile_top'     => 'wpjsv_mobile_top',
		'mobile_bottom'  => 'wpjsv_mobile_bottom',
		'mobile_width'   => 'wpjsv_mobile_width',
		'mobile_height'  => 'wpjsv_mobile_height',
		'left_1'         => 'wpjsv_left_1',
		'right_2'        => 'wpjsv_right_2',
		'top_3'          => 'wpjsv_top_3',
		'bottom_4'       => 'wpjsv_bottom_4',
		'width_5'        => 'wpjsv_width_5',
		'height_6'       => 'wpjsv_height_6',
	);

	foreach ( $map as $old => $new ) {
		if ( get_option( $new, null ) === null && get_option( $old, null ) !== null ) {
			update_option( $new, get_option( $old ) );
		}
	}

	if ( get_option( 'wpjsv_load_plugin_css', null ) === null ) {
		if ( get_option( 'wpj_generate_css', null ) !== null ) {
			update_option( 'wpjsv_load_plugin_css', get_option( 'wpj_generate_css' ) );
		} elseif ( get_option( 'generate_css', null ) !== null ) {
			update_option( 'wpjsv_load_plugin_css', get_option( 'generate_css' ) );
		} else {
			update_option( 'wpjsv_load_plugin_css', '1' );
		}
	}

	if ( get_option( 'wpjsv_auto_stick', null ) === null && get_option( 'wpj_auto_stick', null ) !== null ) {
		update_option( 'wpjsv_auto_stick', get_option( 'wpj_auto_stick' ) );
	}
	if ( get_option( 'wpjsv_auto_play', null ) === null && get_option( 'wpj_auto_play', null ) !== null ) {
		update_option( 'wpjsv_auto_play', get_option( 'wpj_auto_play' ) );
	}
	if ( get_option( 'wpjsv_auto_stick', null ) === null ) {
		update_option( 'wpjsv_auto_stick', '0' );
	}
	if ( get_option( 'wpjsv_auto_play', null ) === null ) {
		update_option( 'wpjsv_auto_play', '0' );
	}

	foreach ( array_keys( $map ) as $old ) {
		delete_option( $old );
	}
	delete_option( 'generate_css' );
	delete_option( 'wpj_generate_css' );
	delete_option( 'wpj_auto_stick' );
	delete_option( 'wpj_auto_play' );

	update_option( 'wpjsv_db_version', WPJSV_STICKY_VIDEO_DB_VERSION );
}
add_action( 'plugins_loaded', 'wpjsv_maybe_migrate_options', 5 );

/**
 * Sanitize a CSS length-like value for safe output inside generated CSS text.
 *
 * @param string $value Raw value.
 * @return string Empty string if invalid.
 */
function wpjsv_esc_css_length_value( $value ) {
	$value = trim( (string) $value );
	if ( '' === $value ) {
		return '';
	}
	if ( preg_match( '/^(?:\d+(?:\.\d+)?)(?:px|em|%|vw|vh)?$/i', $value ) ) {
		return $value;
	}
	return '';
}

/**
 * Whether sticky video is disabled for this post (new or legacy meta).
 *
 * @param int $post_id Post ID.
 * @return bool
 */
function wpjsv_post_excludes_sticky( $post_id ) {
	if ( ! $post_id ) {
		return false;
	}
	if ( get_post_meta( $post_id, 'wpjsv_exclude_post', true ) === '1' ) {
		return true;
	}
	if ( get_post_meta( $post_id, 'wpj_sticky_video_exclude', true ) === '1' ) {
		return true;
	}
	return false;
}
