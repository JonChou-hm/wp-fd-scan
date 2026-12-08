<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const NUHELLO_OPTION_SHOW_WELCOME = 'nuhello_show_welcome';
const NUHELLO_OPTION_INSTALLED_AT = 'nuhello_installed_at';
const NUHELLO_DISMISS_ACTION = 'nuhello_dismiss_welcome';
const NUHELLO_WELCOME_SCREENS = array( 'dashboard', 'plugins' );

function nuhello_on_activate() {
	update_option( NUHELLO_OPTION_SHOW_WELCOME, '1' );
	if ( ! get_option( NUHELLO_OPTION_INSTALLED_AT, 0 ) ) {
		update_option( NUHELLO_OPTION_INSTALLED_AT, time() );
	}
}
register_activation_hook( NUHELLO_PLUGIN_FILE, 'nuhello_on_activate' );

function nuhello_on_deactivate() {
	delete_option( NUHELLO_OPTION_SHOW_WELCOME );
}
register_deactivation_hook( NUHELLO_PLUGIN_FILE, 'nuhello_on_deactivate' );

function nuhello_is_on_welcome_screen() {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	return null !== $screen && in_array( $screen->id, NUHELLO_WELCOME_SCREENS, true );
}

function nuhello_should_show_welcome() {
	if ( ! current_user_can( NUHELLO_CAPABILITY ) ) {
		return false;
	}
	if ( '1' !== (string) get_option( NUHELLO_OPTION_SHOW_WELCOME, '' ) ) {
		return false;
	}
	if ( ! nuhello_is_on_welcome_screen() ) {
		return false;
	}
	return ! nuhello_is_connected();
}

function nuhello_render_welcome_notice() {
	if ( ! nuhello_should_show_welcome() ) {
		return;
	}

	$connect_url = nuhello_action_url( NUHELLO_CONNECT_ACTION );
	$dismiss_url = nuhello_action_url( NUHELLO_DISMISS_ACTION );

	echo '<div class="notice notice-success nuhello-welcome">';
	echo '<p><strong>' . esc_html__( 'nuhello is active.', 'nuhello' ) . '</strong> ' . esc_html__( 'Connect your site to start answering customers automatically.', 'nuhello' ) . '</p>';
	echo '<p>';
	echo '<a class="button button-primary" href="' . esc_url( $connect_url ) . '">' . esc_html__( 'Connect site', 'nuhello' ) . '</a> ';
	echo '<a class="button-link" href="' . esc_url( $dismiss_url ) . '">' . esc_html__( 'Dismiss', 'nuhello' ) . '</a>';
	echo '</p>';
	echo '</div>';
}
add_action( 'admin_notices', 'nuhello_render_welcome_notice' );

function nuhello_dismiss_welcome() {
	nuhello_assert_can_manage();
	check_admin_referer( NUHELLO_DISMISS_ACTION );

	delete_option( NUHELLO_OPTION_SHOW_WELCOME );
	wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'plugins.php' ) );
	exit;
}
add_action( 'admin_post_' . NUHELLO_DISMISS_ACTION, 'nuhello_dismiss_welcome' );
