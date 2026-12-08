<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const NUHELLO_MENU_SLUG = 'nuhello';
const NUHELLO_MENU_POSITION = 30;
const NUHELLO_MENU_ICON = 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCA2NC40NiA1My41OSI+PHBhdGggZmlsbD0iIzQwMjE1YiIgZD0iTTM2LjMyLjQ2QzI0Ljk1LTEuOTUsMTMuNzMsNS4zNSwxMS4zMywxNi43M2MtMi40MSwxMS4zOCw0Ljg5LDIyLjU5LDE2LjI3LDI1LDExLjM4LDIuNDEsMjIuNTktNC44OSwyNS0xNi4yN0M1NSwxNC4wOCw0Ny43LDIuODcsMzYuMzIuNDZaTTM4LjgzLDIyLjU1Yy0uOCwzLjc5LTQuNTQsNi4yMi04LjMzLDUuNDItMy43OS0uOC02LjIyLTQuNTQtNS40Mi04LjMzczQuNTQtNi4yMiw4LjMzLTUuNDJjMy43OS44LDYuMjIsNC41NCw1LjQyLDguMzNaIi8+PHBhdGggZmlsbD0iIzRmYjg0OCIgZD0iTTI1LjI0LDUyLjg4Yy00LjI5LS45MS04LjI3LTIuNjMtMTEuODQtNS4xMi0zLjQ1LTIuNC02LjM2LTUuNDEtOC42Ni04Ljk1QzIuNDMsMzUuMjguODYsMzEuNC4wNiwyNy4yN2MtLjMzLTEuNy43OC0zLjM1LDIuNDktMy42OCwxLjctLjMzLDMuMzUuNzgsMy42OCwyLjQ5LjY1LDMuMzMsMS45MSw2LjQ2LDMuNzcsOS4zMSwxLjg2LDIuODUsNC4yMSw1LjI4LDYuOTksNy4yMiwyLjg4LDIsNi4wOSwzLjM5LDkuNTUsNC4xMnM2Ljk2Ljc3LDEwLjQuMWMzLjMzLS42NSw2LjQ2LTEuOTEsOS4zMS0zLjc3LDIuODUtMS44Niw1LjI4LTQuMjEsNy4yMi02Ljk5LDItMi44OCwzLjM5LTYuMDksNC4xMi05LjU1LjczLTMuNDYuNzctNi45Ni4xLTEwLjQtLjMzLTEuNy43OC0zLjM1LDIuNDktMy42OCwxLjctLjMzLDMuMzUuNzgsMy42OCwyLjQ5LjgzLDQuMjcuNzksOC42MS0uMTIsMTIuOS0uOTEsNC4yOS0yLjYzLDguMjctNS4xMiwxMS44NC0yLjQsMy40NS01LjQxLDYuMzYtOC45NSw4LjY2LTMuNTMsMi4zLTcuNDIsMy44Ny0xMS41NCw0LjY3LTQuMjcuODMtOC42MS43OS0xMi45LS4xMloiLz48L3N2Zz4=';
const NUHELLO_SCRIPT_HANDLE = 'nuhello-app';
const NUHELLO_ENTRY = 'src/main.tsx';
const NUHELLO_WORDPRESS_REACT_HANDLES = array( 'react', 'react-dom', 'react-jsx-runtime' );

function nuhello_register_admin_page() {
	add_menu_page(
		esc_html__( 'nuhello', 'nuhello' ),
		esc_html__( 'nuhello', 'nuhello' ),
		'manage_options',
		NUHELLO_MENU_SLUG,
		'nuhello_render_admin_page',
		NUHELLO_MENU_ICON,
		NUHELLO_MENU_POSITION
	);
}
add_action( 'admin_menu', 'nuhello_register_admin_page' );

function nuhello_render_admin_page() {
	echo '<div id="nuhello-app"></div>';
}

function nuhello_asset_version() {
	$manifest_path = __DIR__ . '/../dist/manifest.json';
	$stamp         = file_exists( $manifest_path ) ? filemtime( $manifest_path ) : 0;
	return nuhello_plugin_version() . '.' . $stamp;
}

function nuhello_read_manifest() {
	$manifest_path = __DIR__ . '/../dist/manifest.json';
	if ( ! file_exists( $manifest_path ) ) {
		return null;
	}
	$manifest = wp_json_file_decode( $manifest_path, array( 'associative' => true ) );
	$entry    = is_array( $manifest ) ? ( $manifest[ NUHELLO_ENTRY ] ?? null ) : null;
	return is_array( $entry ) && isset( $entry['file'] ) ? $entry : null;
}

function nuhello_enqueue_admin_assets( $hook ) {
	if ( 'toplevel_page_' . NUHELLO_MENU_SLUG !== $hook ) {
		return;
	}

	$entry = nuhello_read_manifest();
	if ( null === $entry ) {
		return;
	}

	$base    = plugins_url( 'dist/', NUHELLO_PLUGIN_FILE );
	$version = nuhello_asset_version();

	foreach ( $entry['css'] ?? array() as $index => $css_file ) {
		wp_enqueue_style( NUHELLO_SCRIPT_HANDLE . '-' . $index, $base . $css_file, array(), $version );
	}

	wp_enqueue_script( NUHELLO_SCRIPT_HANDLE, $base . $entry['file'], NUHELLO_WORDPRESS_REACT_HANDLES, $version, true );
	wp_add_inline_script(
		NUHELLO_SCRIPT_HANDLE,
		'window.nuhelloConfig = ' . wp_json_encode( nuhello_build_config() ) . ';',
		'before'
	);
}
add_action( 'admin_enqueue_scripts', 'nuhello_enqueue_admin_assets' );

function nuhello_script_as_module( $tag, $handle ) {
	if ( NUHELLO_SCRIPT_HANDLE !== $handle ) {
		return $tag;
	}
	return str_replace( '<script ', '<script type="module" ', $tag );
}
add_filter( 'script_loader_tag', 'nuhello_script_as_module', 10, 2 );

function nuhello_site_label() {
	$parts = wp_parse_url( get_site_url() );
	if ( empty( $parts['host'] ) ) {
		return get_site_url();
	}

	$port = isset( $parts['port'] ) ? ':' . $parts['port'] : '';
	return $parts['host'] . $port;
}

function nuhello_build_config() {
	return array(
		'apiBase'        => nuhello_api_base(),
		'appBase'        => nuhello_app_base(),
		'token'          => nuhello_auth_token(),
		'organizationId' => nuhello_organization_id(),
		'botId'          => nuhello_selected_bot(),
		'chatbotUrl'     => nuhello_chatbot_rest_url(),
		'widgetUrl'      => nuhello_widget_rest_url(),
		'sessionUrl'     => nuhello_session_rest_url(),
		'storeUrl'       => nuhello_store_rest_url(),
		'isWooCommerceActive' => nuhello_is_woocommerce_active(),
		'isWidgetEnabled' => nuhello_is_widget_enabled(),
		'restNonce'      => wp_create_nonce( 'wp_rest' ),
		'isConnected'    => nuhello_is_connected(),
		'connectUrl'     => nuhello_action_url( NUHELLO_CONNECT_ACTION ),
		'disconnectUrl'  => nuhello_action_url( NUHELLO_DISCONNECT_ACTION ),
		'connectStatus'  => nuhello_connect_status(),
		'user'           => nuhello_connected_user(),
		'siteLabel'      => nuhello_site_label(),
		'wpEmail'        => wp_get_current_user()->user_email,
		'pluginVersion'  => nuhello_plugin_version(),
		'pluginInstalledLabel' => nuhello_plugin_installed_label(),
	);
}

function nuhello_plugin_version() {
	if ( ! function_exists( 'get_plugin_data' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	$data = get_plugin_data( NUHELLO_PLUGIN_FILE, false, false );
	return isset( $data['Version'] ) ? (string) $data['Version'] : '';
}

function nuhello_plugin_installed_label() {
	$installed_at = (int) get_option( NUHELLO_OPTION_INSTALLED_AT, 0 );
	if ( 0 === $installed_at ) {
		return __( 'Installed on this site', 'nuhello' );
	}
	return sprintf(
		/* translators: %s: human readable time difference, e.g. "3 days". */
		__( 'Installed %s ago', 'nuhello' ),
		human_time_diff( $installed_at, time() )
	);
}
