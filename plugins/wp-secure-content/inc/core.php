<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/** Default settings. */
function wpsc_defaults() {
	return array(
		'post_types'       => array( 'post', 'page', 'product' ),
		'defaults'         => array(), // post type => none|login|roles
		'default_roles'    => array(),
		'teaser'           => 0,
		'teaser_words'     => 40,
		'admin_bypass'     => 1,
		'message_login'    => __( 'This content is for members only. Please log in to view it.', 'wp-secure' ),
		'message_denied'   => __( 'Your account does not have access to this content.', 'wp-secure' ),
		'message_password' => __( 'This content is password protected. Enter the password to view it.', 'wp-secure' ),
		'copy'             => array(
			'enabled'     => 0,
			'scope'       => 'all', // all | protected
			'right_click' => 1,
			'select'      => 1,
			'copy_keys'   => 1,
			'drag'        => 1,
			'devtools'    => 0,
			'print'       => 0,
			'notice'      => 1,
			'notice_text' => __( 'This content is protected.', 'wp-secure' ),
		),
	);
}

/** Saved settings merged over defaults. */
function wpsc_settings() {
	static $cache = null;
	if ( null !== $cache && ! did_action( 'wpsc_settings_saved' ) ) {
		return $cache;
	}
	$saved = get_option( 'wpsc_settings', array() );
	$saved = is_array( $saved ) ? $saved : array();
	$s     = array_merge( wpsc_defaults(), $saved );
	$s['copy'] = array_merge( wpsc_defaults()['copy'], isset( $saved['copy'] ) && is_array( $saved['copy'] ) ? $saved['copy'] : array() );
	$s['post_types'] = array_values( array_filter( (array) $s['post_types'], 'post_type_exists' ) );
	return $cache = $s;
}

/** True when the pro/ directory is present. */
function wpsc_is_pro() {
	return file_exists( WPSC_DIR . 'pro/pro.php' );
}

function wpsc_upgrade_url() {
	return apply_filters( 'wpsc_upgrade_url', 'http://shop.androidbubbles.com/product/wp-secure-content-pro' );
}

/** Access modes a single post can have (pro adds more through this filter). */
function wpsc_modes() {
	return apply_filters( 'wpsc_modes', array(
		'inherit'  => __( 'Default (follow plugin settings)', 'wp-secure' ),
		'none'     => __( 'Public (anyone)', 'wp-secure' ),
		'login'    => __( 'Logged-in members only', 'wp-secure' ),
		'roles'    => __( 'Specific user roles', 'wp-secure' ),
		'password' => __( 'Password', 'wp-secure' ),
	) );
}

/** Short label for the badge shown in lists. */
function wpsc_mode_label( $mode ) {
	$labels = array(
		'none'     => __( 'Public', 'wp-secure' ),
		'login'    => __( 'Members only', 'wp-secure' ),
		'roles'    => __( 'Roles', 'wp-secure' ),
		'password' => __( 'Password', 'wp-secure' ),
	);
	$labels = apply_filters( 'wpsc_mode_labels', $labels );
	return isset( $labels[ $mode ] ) ? $labels[ $mode ] : $mode;
}

/** Effective rule for a post (per-post setting, falling back to the post-type default). */
function wpsc_rule( $post_id ) {
	$post = get_post( $post_id );
	$none = array( 'mode' => 'none', 'roles' => array(), 'message' => '', 'source' => 'none' );
	if ( ! $post ) {
		return $none;
	}
	$s = wpsc_settings();
	if ( ! in_array( $post->post_type, $s['post_types'], true ) ) {
		return $none;
	}
	$mode    = get_post_meta( $post->ID, '_wpsc_mode', true );
	$source  = 'post';
	$roles   = (array) get_post_meta( $post->ID, '_wpsc_roles', true );
	// A mode this install doesn't know (e.g. a Pro mode after Pro was removed) stays locked rather than going public.
	if ( $mode && 'inherit' !== $mode && ! array_key_exists( $mode, wpsc_modes() ) ) {
		$mode = 'login';
	}
	if ( ! $mode || 'inherit' === $mode ) {
		$mode   = isset( $s['defaults'][ $post->post_type ] ) ? $s['defaults'][ $post->post_type ] : 'none';
		$roles  = (array) $s['default_roles'];
		$source = 'default';
		if ( ! in_array( $mode, array( 'none', 'login', 'roles' ), true ) ) {
			$mode = 'none';
		}
	}
	return apply_filters( 'wpsc_rule', array(
		'mode'    => $mode,
		'roles'   => array_filter( $roles ),
		'message' => (string) get_post_meta( $post->ID, '_wpsc_message', true ),
		'source'  => $source,
	), $post );
}

/** Runs on upgrade: moves the 1.x "exclude" list into the new settings. */
function wpsc_maybe_migrate() {
	if ( get_option( 'wpsc_version' ) === WPSC_VERSION ) {
		return;
	}
	if ( false === get_option( 'wpsc_settings' ) && false === get_option( 'wpsc_fresh' ) ) {
		$old = get_option( 'wpsc_arr' );
		$old = is_array( $old ) ? $old : array();
		$s   = wpsc_defaults();
		// Version 1 protected every page against copying, so keep that behaviour for existing sites.
		$s['copy']['enabled']      = 1;
		$s['copy']['scope']        = 'all';
		$s['copy']['notice']       = 0;
		$s['admin_bypass']         = in_array( 'super_admin_off', $old, true ) ? 1 : 0;
		foreach ( $old as $id ) {
			if ( is_numeric( $id ) ) {
				update_post_meta( (int) $id, '_wpsc_copy_off', 1 );
			}
		}
		update_option( 'wpsc_settings', $s );
	}
	update_option( 'wpsc_version', WPSC_VERSION );
}

/** Fresh installs start with copy protection off. */
function wpsc_activate() {
	if ( false === get_option( 'wpsc_settings' ) && false === get_option( 'wpsc_arr' ) ) {
		update_option( 'wpsc_fresh', 1 );
		update_option( 'wpsc_settings', wpsc_defaults() );
	}
}
register_activation_hook( WPSC_FILE, 'wpsc_activate' );
