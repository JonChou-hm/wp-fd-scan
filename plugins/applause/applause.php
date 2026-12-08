<?php
/*
Plugin Name: Applause
Description: Add an applause/like/upvote button to your content.
Version: 0.2
Requires at least: 5.0
Author: Web Guy
Author URI: https://webguy.io/
License: CC0
License URI: https://creativecommons.org/public-domain/cc0/
Text Domain: applause
*/

if ( !defined( 'ABSPATH' ) ) {
	http_response_code( 404 );
	die();
}

define( 'APPLAUSE_VERSION', '0.2' );

register_activation_hook( __FILE__, 'applause_create_table' );
add_action( 'plugins_loaded', 'applause_create_table' );
function applause_create_table() {
	global $wpdb;
	$table   = $wpdb->prefix . 'applause_counts';
	$charset = $wpdb->get_charset_collate();
	$sql     = "CREATE TABLE IF NOT EXISTS $table (
		url_hash char(64) NOT NULL,
		count bigint(20) unsigned NOT NULL DEFAULT 0,
		ip_hashes longtext NOT NULL DEFAULT '',
		PRIMARY KEY (url_hash)
	) $charset;";
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( $sql );
}

add_action( 'wp_enqueue_scripts', 'applause_enqueue' );
function applause_enqueue() {
	wp_enqueue_style( 'applause-style', plugin_dir_url( __FILE__ ) . 'applause.css', array(), APPLAUSE_VERSION );
	wp_register_script( 'applause-script', plugin_dir_url( __FILE__ ) . 'applause.js', array(), APPLAUSE_VERSION, true );
	wp_localize_script( 'applause-script', 'applauseData', array(
		'apiUrl' => esc_url_raw( rest_url( 'applause/v1' ) ),
		'nonce'  => wp_create_nonce( 'wp_rest' ),
	) );
	wp_enqueue_script( 'applause-script' );
}

add_action( 'rest_api_init', 'applause_register_routes' );
function applause_register_routes() {
	register_rest_route( 'applause/v1', '/claps', array(
		'methods'             => 'GET',
		'callback'            => 'applause_get_claps',
		'permission_callback' => '__return_true',
		'args'                => array(
			'url' => array(
				'required'          => true,
				'sanitize_callback' => 'esc_url_raw',
			),
		),
	) );
	register_rest_route( 'applause/v1', '/clap', array(
		'methods'             => 'POST',
		'callback'            => 'applause_toggle_clap',
		'permission_callback' => '__return_true',
		'args'                => array(
			'url' => array(
				'required'          => true,
				'sanitize_callback' => 'esc_url_raw',
			),
		),
	) );
}

function applause_url_hash( $url ) {
	return hash( 'sha256', $url );
}

function applause_ip_hash() {
	$ip = '';
	if ( !empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) {
		$ip = sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) );
	} elseif ( !empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
		$parts = explode( ',', sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) );
		$ip    = trim( $parts[0] );
	} elseif ( !empty( $_SERVER['REMOTE_ADDR'] ) ) {
		$ip = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
	}
	return hash( 'sha256', $ip . wp_salt() );
}

function applause_get_claps( WP_REST_Request $request ) {
	global $wpdb;
	$table    = $wpdb->prefix . 'applause_counts';
	$url_hash = applause_url_hash( $request->get_param( 'url' ) );
	$row      = $wpdb->get_row( $wpdb->prepare( "SELECT count FROM $table WHERE url_hash = %s", $url_hash ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table; $table is a trusted prefixed constant, not user input.
	return rest_ensure_response( array( 'count' => $row ? (int) $row->count : 0 ) );
}

function applause_toggle_clap( WP_REST_Request $request ) {
	if ( !wp_verify_nonce( $request->get_header( 'X-WP-Nonce' ), 'wp_rest' ) ) {
		return new WP_Error( 'forbidden', '', array( 'status' => 403 ) );
	}
	global $wpdb;
	$table    = $wpdb->prefix . 'applause_counts';
	$url_hash = applause_url_hash( $request->get_param( 'url' ) );
	$ip_hash  = applause_ip_hash();
	$row      = $wpdb->get_row( $wpdb->prepare( "SELECT count, ip_hashes FROM $table WHERE url_hash = %s", $url_hash ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table; $table is a trusted prefixed constant, not user input.
	$count    = $row ? (int) $row->count : 0;
	$ips      = $row && $row->ip_hashes ? explode( ',', $row->ip_hashes ) : array();
	$clapped  = in_array( $ip_hash, $ips, true );
	if ( $clapped ) {
		$count = max( 0, $count - 1 );
		$ips   = array_values( array_diff( $ips, array( $ip_hash ) ) );
	} else {
		$count++;
		$ips[] = $ip_hash;
	}
	$wpdb->replace( $table, array( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table, no post/meta caching applies.
		'url_hash'  => $url_hash,
		'count'     => $count,
		'ip_hashes' => implode( ',', $ips ),
	) );
	return rest_ensure_response( array( 'count' => $count, 'clapped' => !$clapped ) );
}

add_filter( 'the_content', 'applause_default_placement' );
function applause_default_placement( $content ) {
	if ( is_single() && !is_preview() ) {
		$beforecontent = do_shortcode( '[applause]' );
		$aftercontent  = do_shortcode( '[applause]' );
		$fullcontent   = $beforecontent . $content . $aftercontent;
	} else {
		$fullcontent = $content;
	}
	return $fullcontent;
}

add_shortcode( 'applause', 'applause_shortcode' );
function applause_shortcode( $atts ) {
	$atts = shortcode_atts( array(
		'url'   => esc_url( get_the_permalink() ),
		'color' => 'gray',
	), $atts );
	ob_start();
	echo '<div class="applause"><applause-button url="' . esc_url( $atts['url'] ) . '" color="' . esc_attr( $atts['color'] ) . '"></applause-button></div>';
	echo '<style>applause-button{width:32px;height:32px}applause-button .count-container .count{font-size:14px;color:' . esc_attr( $atts['color'] ) . ';margin:-8px}</style>';
	$output = ob_get_clean();
	return $output;
}