<?php
/*
Plugin Name: Powies Uptime Robot
Plugin URI: https://powie.de/wordpress/powies-uptime-robot/
Description: Powies Uptime Robot Plugin with Shortcode and Widget
Version: 0.9.10
License: GPLv2
Author: Thomas Ehrhardt
Author URI: https://powie.de
Text Domain: powies-uptime-robot
Domain Path: /languages
*/

//Define some stuff
define( 'PUM_PLUGIN_DIR', dirname( plugin_basename( __FILE__ ) ) );
define( 'PUM_PLUGIN_URL', plugins_url( dirname( plugin_basename( __FILE__ ) ) ) );
load_plugin_textdomain( 'powies-uptime-robot', false, dirname( plugin_basename( __FILE__ ) ) . '/languages/' );

//call widgets file
require_once __DIR__ . '/monitor-blocks.php';
include('status-cloud-widget.php');

//CSS
function pum_scripts() {
	wp_enqueue_style('pum', plugins_url('pum.css',__FILE__), array(), 1); //main css
}
add_action( 'wp_enqueue_scripts', 'pum_scripts' );
//Admin Menu
add_action('admin_menu', 'pum_create_menu');
function pum_create_menu() {
	// or create options menu page
	$hook = add_options_page( __( 'Uptime Status Settings', 'powies-uptime-robot' ), __( 'Uptime Status Settings', 'powies-uptime-robot' ), 'manage_options', PUM_PLUGIN_DIR.'/pum_settings.php', 'pum_render_settings' );
	add_action( 'admin_print_styles-' . $hook, 'pum_admin_style' );
}

function pum_render_settings() {
	require __DIR__ . '/pum_settings.php';
}

function pum_admin_style() {
	wp_enqueue_style( 'pum-admin', plugins_url( 'pum-admin.css', __FILE__ ), array(), filemtime( __DIR__ . '/pum-admin.css' ) );
}

//create custom plugin settings menu
//add_action('admin_menu', 'pag_create_menu');

//add_action('wp_head', 'plinks_websnapr_header');
//Shortcode
add_shortcode('pum', 'pum_shortcode');
function pum_render_status_list() { return pum_monitor_output( array(), true ); }
//Hook for Activation
register_activation_hook( __FILE__, 'pum_activate' );
//Hook for Deactivation
register_deactivation_hook( __FILE__, 'pum_deactivate' );

add_action('admin_init', 'pum_register_settings' );
function pum_register_settings() {
	//register settings
	register_setting( 'pum-settings', 'pum-apikey');			//API Key
	register_setting( 'pum-settings', 'pum-cache' );			//Letzte abgefragte Daten
	register_setting( 'pum-settings', 'pum-time' );			    //Timestamp abgefragte Daten
	register_setting( 'pum-settings', 'pum-hidemonitors', array( 'sanitize_callback' => 'sanitize_text_field' ) );		//Liste zu versteckender Monitore
	register_setting( 'pum-settings', 'pum-source', array( 'sanitize_callback' => 'pum_sanitize_source' ) );
	register_setting( 'pum-settings', 'pum-kuma-url', array( 'sanitize_callback' => 'esc_url_raw' ) );
}

function pum_sanitize_source( $source ) { return in_array( $source, array( 'uptimerobot', 'kuma' ), true ) ? $source : 'uptimerobot'; }

function pum_shortcode( $atts ) {
	return pum_monitor_output( $atts, false );
}

function pum_monitor_output( $atts, $tags ) {
	$source = isset( $atts['source'] ) ? sanitize_key( $atts['source'] ) : get_option( 'pum-source', 'uptimerobot' );
	$kuma = 'kuma' === $source;
	$json = $kuma ? pum_get_kuma_data() : pum_get_data();
	if ( is_wp_error( $json ) || ! is_object( $json ) ) { return ''; }
	$monitors = $kuma ? pum_kuma_monitors( $json ) : ( isset( $json->monitors ) && is_array( $json->monitors ) ? $json->monitors : array() );
	//var_dump($json);
	$sc = $tags ? '<div class="pum-tags">' : '<table class="pum"><tr>
			<th>'.__('Status', 'powies-uptime-robot').'</th>
			<th>'.__('Monitor Name', 'powies-uptime-robot').'</th>
			<th>'.__('Uptime', 'powies-uptime-robot').'</th></tr>';
	foreach ( $monitors as $monitor ) {
		$name = $kuma ? $monitor->name : $monitor->friendly_name;
		$status = $monitor->status;
		$uptime = isset( $monitor->uptime ) ? $monitor->uptime : ( isset( $monitor->all_time_uptime_ratio ) ? $monitor->all_time_uptime_ratio : '' );
		if ( isset( $atts['monitor'] ) ? $name === $atts['monitor'] : pum_hidestatus( $name ) ) {
			$class = $kuma ? ( 1 === (int) $status ? 2 : ( 0 === (int) $status ? 9 : 1 ) ) : (int) $status;
			$label = $kuma ? ( 1 === (int) $status ? __( 'up', 'powies-uptime-robot' ) : ( 0 === (int) $status ? __( 'down', 'powies-uptime-robot' ) : __( 'unknown', 'powies-uptime-robot' ) ) ) : pum_status_type( $status );
			if ( $tags ) {
				$sc .= '<span class="pum-tag stat' . esc_attr( $class ) . '" title="' . esc_attr( $label ) . '">' . esc_html( $name ) . '<span class="screen-reader-text"> (' . esc_html( $label ) . ')</span></span>';
				continue;
			}
			$sc .= '<tr><td><span class="pum stat' . esc_attr( $class ) . '">' . esc_html( $label ) . '</span></td><td>' . esc_html( $name ) . '</td><td>' . ( '' !== $uptime ? esc_html( $uptime ) . ' %' : '&mdash;' ) . '</td></tr>';
		}
	}
	if ( $tags ) { return $sc . '</div>'; }
	$sc.='</table>';
	if ( ! $kuma ) { $sc .= esc_html__( 'Updated at', 'powies-uptime-robot' ) . ' ' . esc_html( get_date_from_gmt( date( 'Y-m-d H:i:s', get_option( 'pum-time' ) ), get_option( 'time_format' ) ) ); }
	//$sc.=__('Updated at', 'pum'). ' '.date_i18n(get_option('time_format'), get_option( 'pum-time' ));
	return $sc;
}

function pum_get_kuma_data() {
	$url = pum_kuma_api_url();
	if ( ! $url ) { return new WP_Error( 'pum_kuma_url', __( 'Enter a valid public Uptime Kuma status page URL.', 'powies-uptime-robot' ) ); }
	$key = 'pum_kuma_' . md5( $url );
	$cached = get_transient( $key );
	if ( false !== $cached ) { return $cached; }
	$response = wp_remote_get( $url, array( 'timeout' => 10 ) );
	if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) { return new WP_Error( 'pum_kuma_request', __( 'Could not load the Uptime Kuma status page.', 'powies-uptime-robot' ) ); }
	$data = json_decode( wp_remote_retrieve_body( $response ) );
	if ( ! is_object( $data ) || empty( $data->publicGroupList ) ) { return new WP_Error( 'pum_kuma_response', __( 'Invalid or unpublished Uptime Kuma status page.', 'powies-uptime-robot' ) ); }
	set_transient( $key, $data, 300 );
	return $data;
}

function pum_kuma_api_url() {
	$url = trim( get_option( 'pum-kuma-url', '' ) );
	if ( ! wp_http_validate_url( $url ) ) { return false; }
	$parts = wp_parse_url( $url );
	$path = isset( $parts['path'] ) ? trim( $parts['path'], '/' ) : '';
	if ( ! preg_match( '#(?:^|/)status/([^/]+)$#', $path, $match ) ) { return false; }
	$base_path = preg_replace( '#/status/[^/]+$#', '', '/' . $path );
	$base = $parts['scheme'] . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' ) . rtrim( $base_path, '/' );
	return $base . '/api/status-page/' . rawurlencode( $match[1] );
}

function pum_kuma_monitors( $data ) {
	$result = array();
	if ( empty( $data->publicGroupList ) || ! is_array( $data->publicGroupList ) ) { return $result; }
	$heartbeat_data = pum_get_kuma_heartbeats();
	foreach ( $data->publicGroupList as $group ) {
		if ( empty( $group->monitorList ) || ! is_array( $group->monitorList ) ) { continue; }
		foreach ( $group->monitorList as $monitor ) {
			$id = isset( $monitor->id ) ? (string) $monitor->id : '';
			$state = isset( $heartbeat_data->heartbeatList->$id[0]->status ) ? (int) $heartbeat_data->heartbeatList->$id[0]->status : -1;
			$uptime = isset( $heartbeat_data->uptimeList->{$id . '_24'} ) ? round( 100 * $heartbeat_data->uptimeList->{$id . '_24'}, 2 ) : '';
			$result[] = (object) array( 'name' => isset( $monitor->name ) ? $monitor->name : '', 'status' => $state, 'uptime' => $uptime );
		}
	}
	return $result;
}

function pum_get_kuma_heartbeats() {
	$api_url = pum_kuma_api_url();
	if ( ! $api_url ) { return null; }
	$url = preg_replace( '#/api/status-page/([^/]+)$#', '/api/status-page/heartbeat/$1', $api_url );
	$key = 'pum_kuma_hb_' . md5( $url );
	$cached = get_transient( $key );
	if ( false !== $cached ) { return $cached; }
	$response = wp_remote_get( $url, array( 'timeout' => 10, 'redirection' => 2 ) );
	if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) { return null; }
	$data = json_decode( wp_remote_retrieve_body( $response ) );
	if ( ! is_object( $data ) ) { return null; }
	set_transient( $key, $data, 300 );
	return $data;
}

//Activate
function pum_activate() {
	//do not generate any output here
	//add_option('postfield-rows',5);
	//add_option('after-post-msg', __('Thanks for your post. We will review your post befor publication.','pag'));
}

//Deactivate
function pum_deactivate() {
	// do not generate any output here
}

function pum_status_type($status){
	switch ($status) {
		case 0:
			$r = __('paused', 'powies-uptime-robot');
			break;
		case 1:
			$r = __('not checked yet', 'powies-uptime-robot');
			break;
		case 2:
			$r = __('up', 'powies-uptime-robot');
			break;
		case 8:
			$r = __('seems down', 'powies-uptime-robot');
			break;
		case 9:
			$r = __('down', 'powies-uptime-robot');
			break;
		default:
			$r = __('unknown', 'powies-uptime-robot');
	} // switch
	return $r;
}

function pum_get_data() {
	// check for cached copy
	$cache = get_option( 'pum-cache' );

	if ( is_array( $cache ) && ! empty( $cache['umdata'] ) && ! empty( $cache['timestamp'] ) && time() < $cache['timestamp'] + 600 ) { // cache is < 10 minutes old. use it.
		$json = json_decode($cache['umdata']);
		//$json = $cache['data'];
	}
	else { // cache is stale
		// set up request
		$api_key = get_option( 'pum-apikey' ); // My Settings > API Information > Monitor-specific API keys > Select a Monitor > Click to Create One
		//$url = "https://api.uptimerobot.com/v2/getMonitors?api_key=" . $api_key . "&logs=1&showTimezone=1&format=json&noJsonCallback=1";

		// request via cURL
		if ( empty( $api_key ) || ! function_exists( 'curl_init' ) ) { return null; }
		$curl = curl_init();
		curl_setopt_array($curl, array(
  			CURLOPT_URL => "https://api.uptimerobot.com/v2/getMonitors",
  			CURLOPT_RETURNTRANSFER => true,
  			CURLOPT_ENCODING => "",
  			CURLOPT_MAXREDIRS => 10,
  			CURLOPT_TIMEOUT => 30,
  			CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
  			CURLOPT_CUSTOMREQUEST => "POST",
			CURLOPT_POSTFIELDS => http_build_query( array( 'api_key' => $api_key, 'format' => 'json', 'logs' => 0, 'all_time_uptime_ratio' => 1 ) ),
  			CURLOPT_HTTPHEADER => array(
    			"cache-control: no-cache",
    			"content-type: application/x-www-form-urlencoded"
  			),
		));
		$responseJSON = curl_exec($curl);
		$json = json_decode($responseJSON);
		// don't cache if there's a failure
		if ( $json !== NULL && isset( $json->stat ) && $json->stat !== 'fail' ) {
			// save to cached  option
			//update_option('pum-cache', array ( 'data' => $json, 'timestamp' => time()));
			update_option('pum-cache', array ( 'umdata' => $responseJSON, 'timestamp' => time()));
			update_option('pum-time', time() );
		}
		curl_close($curl);
	}
	//var_dump($json);
	return $json;
}

function pum_hidestatus($name) {
	$list = array_map( 'trim', explode( ',', (string) get_option( 'pum-hidemonitors', '' ) ) );
	if ( in_array( $name, $list, true ) ) {
		return false;
	} else {
		return true;
	}
}
?>
