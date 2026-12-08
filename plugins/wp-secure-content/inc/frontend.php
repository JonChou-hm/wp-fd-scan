<?php
if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'wp_enqueue_scripts', 'wpsc_enqueue_front' );
function wpsc_enqueue_front() {
	wp_enqueue_style( 'wpsc-style', WPSC_URL . 'css/style.css', array(), WPSC_VERSION );

	$s    = wpsc_settings();
	$copy = $s['copy'];
	if ( empty( $copy['enabled'] ) ) {
		return;
	}
	if ( ! empty( $s['admin_bypass'] ) && current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( is_singular() ) {
		$id = get_queried_object_id();
		if ( get_post_meta( $id, '_wpsc_copy_off', true ) ) {
			return;
		}
		if ( 'protected' === $copy['scope'] && 'none' === wpsc_rule( $id )['mode'] ) {
			return;
		}
	} elseif ( 'protected' === $copy['scope'] ) {
		return;
	}

	wp_enqueue_script( 'wpsc-front', WPSC_URL . 'js/frontend.js', array(), WPSC_VERSION, true );
	wp_localize_script( 'wpsc-front', 'wpscConfig', array(
		'right_click' => (bool) $copy['right_click'],
		'select'      => (bool) $copy['select'],
		'copy_keys'   => (bool) $copy['copy_keys'],
		'drag'        => (bool) $copy['drag'],
		'devtools'    => (bool) $copy['devtools'],
		'print'       => (bool) $copy['print'],
		'notice'      => (bool) $copy['notice'],
		'notice_text' => $copy['notice_text'],
	) );
}
