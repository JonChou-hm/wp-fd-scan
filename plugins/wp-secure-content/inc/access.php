<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/* ---------- Access checks ---------- */

function wpsc_cookie_name( $post_id ) {
	return 'wpsc_unlock_' . COOKIEHASH . '_' . (int) $post_id;
}

function wpsc_cookie_value( $post_id, $hash ) {
	return hash_hmac( 'sha256', (int) $post_id . '|' . $hash, wp_salt( 'auth' ) );
}

/** All password hashes that unlock a post (pro can add more). */
function wpsc_password_hashes( $post_id ) {
	$main   = (string) get_post_meta( $post_id, '_wpsc_password', true );
	$hashes = $main ? array( $main ) : array();
	return array_values( array_filter( (array) apply_filters( 'wpsc_password_hashes', $hashes, $post_id ) ) );
}

function wpsc_is_bypass_user( $post_id = 0 ) {
	$s = wpsc_settings();
	if ( empty( $s['admin_bypass'] ) || ! is_user_logged_in() ) {
		return false;
	}
	return current_user_can( 'manage_options' ) || ( $post_id && current_user_can( 'edit_post', $post_id ) );
}

/**
 * Returns 'allow', or the reason the current visitor is locked out:
 * 'login' (needs to log in), 'denied' (logged in, wrong role), 'password'.
 */
function wpsc_check( $post_id ) {
	$rule = wpsc_rule( $post_id );
	if ( wpsc_is_bypass_user( $post_id ) ) {
		return 'allow';
	}
	$state = 'allow';
	switch ( $rule['mode'] ) {
		case 'login':
			$state = is_user_logged_in() ? 'allow' : 'login';
			break;
		case 'roles':
			if ( ! is_user_logged_in() ) {
				$state = 'login';
			} else {
				$state = array_intersect( (array) wp_get_current_user()->roles, $rule['roles'] ) ? 'allow' : 'denied';
			}
			break;
		case 'password':
			$state  = 'password';
			$cookie = isset( $_COOKIE[ wpsc_cookie_name( $post_id ) ] ) ? (string) wp_unslash( $_COOKIE[ wpsc_cookie_name( $post_id ) ] ) : '';
			foreach ( wpsc_password_hashes( $post_id ) as $hash ) {
				if ( $cookie && hash_equals( wpsc_cookie_value( $post_id, $hash ), $cookie ) ) {
					$state = 'allow';
					break;
				}
			}
			break;
	}
	// Pro hooks in here (extra modes, access windows).
	return apply_filters( 'wpsc_check_result', $state, $post_id, $rule );
}

/* ---------- Password form handling ---------- */

add_action( 'template_redirect', 'wpsc_handle_unlock' );
function wpsc_handle_unlock() {
	if ( ! isset( $_POST['wpsc_unlock'], $_POST['wpsc_pw'] ) ) {
		return;
	}
	$id = absint( $_POST['wpsc_unlock'] );
	if ( ! $id || ! isset( $_POST['wpsc_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wpsc_nonce'] ) ), 'wpsc_unlock_' . $id ) ) {
		return;
	}
	$permalink = get_permalink( $id );
	if ( ! $permalink ) {
		return;
	}
	$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$key = 'wpsc_fail_' . md5( $ip . '|' . $id );
	if ( (int) get_transient( $key ) >= 5 ) {
		wp_safe_redirect( add_query_arg( 'wpsc_err', 2, $permalink ) );
		exit;
	}
	foreach ( wpsc_password_hashes( $id ) as $hash ) {
		if ( wp_check_password( wp_unslash( $_POST['wpsc_pw'] ), $hash ) ) {
			delete_transient( $key );
			setcookie( wpsc_cookie_name( $id ), wpsc_cookie_value( $id, $hash ), time() + 7 * DAY_IN_SECONDS, COOKIEPATH, COOKIE_DOMAIN, is_ssl(), true );
			wp_safe_redirect( $permalink );
			exit;
		}
	}
	set_transient( $key, (int) get_transient( $key ) + 1, 10 * MINUTE_IN_SECONDS );
	wp_safe_redirect( add_query_arg( 'wpsc_err', 1, $permalink ) );
	exit;
}

/* ---------- Hiding content ---------- */

function wpsc_teaser_text( $post ) {
	$s = wpsc_settings();
	if ( empty( $s['teaser'] ) ) {
		return '';
	}
	$text = $post->post_content;
	if ( function_exists( 'excerpt_remove_blocks' ) ) {
		$text = excerpt_remove_blocks( $text );
	}
	$text = wp_strip_all_tags( strip_shortcodes( $text ) );
	return wp_trim_words( $text, max( 5, (int) $s['teaser_words'] ) );
}

function wpsc_lock_icon() {
	return '<svg class="wpsc-icon" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>';
}

/** The box shown in place of locked content. */
function wpsc_locked_html( $post_id, $state, $teaser = '', $message = '' ) {
	$s = wpsc_settings();
	if ( ! $message ) {
		$map     = array( 'login' => 'message_login', 'denied' => 'message_denied', 'password' => 'message_password' );
		$message = isset( $map[ $state ] ) ? $s[ $map[ $state ] ] : $s['message_login'];
		$message = apply_filters( 'wpsc_locked_message', $message, $state, $post_id );
	}
	$out = '';
	if ( $teaser ) {
		$out .= '<p class="wpsc-teaser">' . esc_html( $teaser ) . '&hellip;</p>';
	}
	$out .= '<div class="wpsc-locked wpsc-locked-' . esc_attr( $state ) . '">' . wpsc_lock_icon() . '<div class="wpsc-locked-body">';
	$out .= '<p class="wpsc-message">' . wp_kses_post( $message ) . '</p>';

	if ( 'login' === $state ) {
		$redirect = $post_id ? get_permalink( $post_id ) : ( is_singular() ? get_permalink() : home_url( '/' ) );
		$out     .= '<a class="wpsc-button" href="' . esc_url( wp_login_url( $redirect ) ) . '">' . esc_html__( 'Log in', 'wp-secure' ) . '</a>';
	}
	if ( 'password' === $state && $post_id ) {
		$err = isset( $_GET['wpsc_err'] ) ? absint( $_GET['wpsc_err'] ) : 0;
		if ( 1 === $err ) {
			$out .= '<p class="wpsc-error">' . esc_html__( 'Wrong password, please try again.', 'wp-secure' ) . '</p>';
		} elseif ( 2 === $err ) {
			$out .= '<p class="wpsc-error">' . esc_html__( 'Too many attempts. Please wait a few minutes.', 'wp-secure' ) . '</p>';
		}
		$out .= '<form class="wpsc-form" method="post" action="' . esc_url( get_permalink( $post_id ) ) . '">'
			. wp_nonce_field( 'wpsc_unlock_' . $post_id, 'wpsc_nonce', false, false )
			. '<input type="hidden" name="wpsc_unlock" value="' . (int) $post_id . '">'
			. '<input type="password" name="wpsc_pw" required autocomplete="off" placeholder="' . esc_attr__( 'Password', 'wp-secure' ) . '" aria-label="' . esc_attr__( 'Password', 'wp-secure' ) . '">'
			. '<button type="submit" class="wpsc-button">' . esc_html__( 'Unlock', 'wp-secure' ) . '</button></form>';
	}
	$out .= apply_filters( 'wpsc_locked_actions', '', $state, $post_id );
	$out .= '</div></div>';
	return $out;
}

add_filter( 'the_content', 'wpsc_filter_content', 1 );
function wpsc_filter_content( $content ) {
	if ( is_admin() && ! wp_doing_ajax() ) {
		return $content;
	}
	$post = get_post();
	if ( ! $post ) {
		return $content;
	}
	$state = wpsc_check( $post->ID );
	if ( 'allow' === $state ) {
		return $content;
	}
	$rule = wpsc_rule( $post->ID );
	return wpsc_locked_html( $post->ID, $state, wpsc_teaser_text( $post ), $rule['message'] );
}

// Archives, search and feeds build excerpts from raw post content, so cover those too.
add_filter( 'get_the_excerpt', 'wpsc_filter_excerpt', 99, 2 );
function wpsc_filter_excerpt( $excerpt, $post = null ) {
	$post = get_post( $post );
	if ( ! $post || ( is_admin() && ! wp_doing_ajax() ) || 'allow' === wpsc_check( $post->ID ) ) {
		return $excerpt;
	}
	return wpsc_teaser_text( $post );
}

// REST API (and therefore headless/JS themes).
add_action( 'init', 'wpsc_register_rest_filters', 20 );
function wpsc_register_rest_filters() {
	foreach ( wpsc_settings()['post_types'] as $type ) {
		add_filter( "rest_prepare_{$type}", 'wpsc_rest_prepare', 10, 3 );
	}
}
function wpsc_rest_prepare( $response, $post, $request ) {
	// Never blank content for someone editing it, or a save would overwrite the real content.
	if ( 'edit' === $request->get_param( 'context' ) && current_user_can( 'edit_post', $post->ID ) ) {
		return $response;
	}
	if ( 'allow' === wpsc_check( $post->ID ) ) {
		return $response;
	}
	$data = $response->get_data();
	if ( isset( $data['content'] ) ) {
		$data['content'] = array( 'rendered' => '', 'protected' => true );
	}
	if ( isset( $data['excerpt'] ) ) {
		$data['excerpt'] = array( 'rendered' => esc_html( wpsc_teaser_text( $post ) ), 'protected' => true );
	}
	$response->set_data( $data );
	return $response;
}

// WooCommerce: locked products can't be bought.
add_filter( 'woocommerce_is_purchasable', 'wpsc_woo_purchasable', 10, 2 );
function wpsc_woo_purchasable( $purchasable, $product ) {
	return ( $purchasable && 'allow' !== wpsc_check( $product->get_id() ) ) ? false : $purchasable;
}

// Keep locked pages out of page caches so one visitor's access isn't served to another.
add_action( 'template_redirect', 'wpsc_nocache', 1 );
function wpsc_nocache() {
	if ( is_singular() && ( 'none' !== wpsc_rule( get_queried_object_id() )['mode'] || apply_filters( 'wpsc_no_cache', false, get_queried_object_id() ) ) ) {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();
	}
}

/* ---------- Shortcode: protect part of a page ---------- */

add_shortcode( 'wpsc_protect', 'wpsc_shortcode' );
function wpsc_shortcode( $atts, $content = '' ) {
	$a = shortcode_atts( array( 'roles' => '', 'message' => '' ), $atts, 'wpsc_protect' );
	if ( wpsc_is_bypass_user() ) {
		return do_shortcode( $content );
	}
	if ( ! is_user_logged_in() ) {
		return wpsc_locked_html( 0, 'login', '', $a['message'] );
	}
	$roles = array_filter( array_map( 'trim', explode( ',', $a['roles'] ) ) );
	if ( $roles && ! array_intersect( (array) wp_get_current_user()->roles, $roles ) ) {
		return wpsc_locked_html( 0, 'denied', '', $a['message'] );
	}
	return do_shortcode( $content );
}
