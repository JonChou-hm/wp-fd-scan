<?php
/**
 * Plugin Name:       EDZNET Geolocation
 * Plugin URI:        https://edznet.dev/
 * Description:       IP geolocation, visitor logging, country blocking, login protection and location-based content (shortcodes, block, Elementor and Divi) powered by the EDZNET Geo API.
 * Version:           1.8.2
 * Requires at least: 5.6
 * Requires PHP:      7.4
 * Author:            EDZNET
 * License:           GPL-2.0-or-later
 * Text Domain:       edznet-geolocation
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'EDZNET_GEO_VERSION', '1.8.2' );
define( 'EDZNET_GEO_FILE', __FILE__ );
define( 'EDZNET_GEO_URL', plugin_dir_url( __FILE__ ) );
define( 'EDZNET_GEO_API_URL', 'https://edznet.io/api/geo/v1/lookup' );
define( 'EDZNET_GEO_CACHE_TTL', DAY_IN_SECONDS * 30 );
define( 'EDZNET_GEO_DB_VERSION', '1.2' );
define( 'EDZNET_GEO_RATE_GLOBAL_LIMIT', 60 );
define( 'EDZNET_GEO_MAX_CACHE_ENTRIES', 2000 );

require_once plugin_dir_path( __FILE__ ) . 'includes/class-debug.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-api.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-admin.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-shortcode.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-logger.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-blocker.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-login-guard.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-usage.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-widget.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-comments.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-builders.php';
require_once plugin_dir_path( __FILE__ ) . 'blocks/block.php';

register_activation_hook( __FILE__, 'edznet_geo_activate' );
register_deactivation_hook( __FILE__, 'edznet_geo_deactivate' );
add_action( 'plugins_loaded', 'edznet_geo_init' );
add_action( 'wp_initialize_site', 'edznet_geo_initialize_site', 200 );
add_filter( 'wp_drop_tables', 'edznet_geo_drop_site_tables', 10, 2 );

/**
 * Whether the plugin is network-activated on a Multisite network.
 *
 * In that mode the API key, the API plan/usage figures, the low-credit alert
 * settings and the IP lookup cache are shared by every site on the network;
 * everything else (visitor log, blocking rules, logging, debug) stays per site.
 * Single-site installs and per-site activations on a network return false and
 * keep storing everything in the site's own options, exactly as before.
 *
 * @return bool
 */
function edznet_geo_is_network_active() {
	if ( ! is_multisite() ) {
		return false;
	}
	$plugins = get_site_option( 'active_sitewide_plugins', array() );
	return is_array( $plugins ) && isset( $plugins[ plugin_basename( EDZNET_GEO_FILE ) ] );
}

/**
 * Read a setting that is network-wide when the plugin is network-activated.
 *
 * @param string $name     Option name.
 * @param mixed  $fallback Value when the option is not set.
 * @return mixed
 */
function edznet_geo_get_shared_option( $name, $fallback = false ) {
	if ( edznet_geo_is_network_active() ) {
		return get_site_option( $name, $fallback );
	}
	return get_option( $name, $fallback );
}

/**
 * Write a setting that is network-wide when the plugin is network-activated.
 *
 * @param string $name  Option name.
 * @param mixed  $value Value.
 * @return bool
 */
function edznet_geo_update_shared_option( $name, $value ) {
	if ( edznet_geo_is_network_active() ) {
		return update_site_option( $name, $value );
	}
	return update_option( $name, $value );
}

/**
 * Transients for data that does not depend on the site (IP lookups, the API
 * plan refresh, the cache trim): network transients when network-activated,
 * so one lookup serves every site on the network.
 *
 * @param string $name Transient name.
 * @return mixed
 */
function edznet_geo_get_shared_transient( $name ) {
	if ( edznet_geo_is_network_active() ) {
		return get_site_transient( $name );
	}
	return get_transient( $name );
}

/**
 * @param string $name       Transient name.
 * @param mixed  $value      Value.
 * @param int    $expiration Seconds.
 * @return bool
 */
function edznet_geo_set_shared_transient( $name, $value, $expiration ) {
	if ( edznet_geo_is_network_active() ) {
		return set_site_transient( $name, $value, $expiration );
	}
	return set_transient( $name, $value, $expiration );
}

/**
 * Low-credit alert recipient: the saved address, else the site (or, when
 * network-activated, the network) admin email.
 *
 * @return string
 */
function edznet_geo_alert_email() {
	if ( edznet_geo_is_network_active() ) {
		return get_site_option( 'edznet_geo_alert_email', get_site_option( 'admin_email' ) );
	}
	return get_option( 'edznet_geo_alert_email', get_option( 'admin_email' ) );
}

/**
 * @param bool $network_wide True when network-activated on Multisite.
 */
function edznet_geo_activate( $network_wide = false ) {
	if ( is_multisite() && $network_wide ) {
		// Carry the activating site's key over so a site that already had one keeps working.
		$site_key = get_option( 'edznet_geo_api_key', '' );
		if ( '' === (string) get_site_option( 'edznet_geo_api_key', '' ) && ! empty( $site_key ) ) {
			update_site_option( 'edznet_geo_api_key', $site_key );
		}
		foreach ( edznet_geo_get_site_ids() as $site_id ) {
			switch_to_blog( $site_id );
			edznet_geo_setup_site();
			restore_current_blog();
		}
		return;
	}
	edznet_geo_setup_site();
}

/**
 * @param bool $network_wide True when network-deactivated on Multisite.
 */
function edznet_geo_deactivate( $network_wide = false ) {
	if ( is_multisite() && $network_wide ) {
		foreach ( edznet_geo_get_site_ids() as $site_id ) {
			switch_to_blog( $site_id );
			wp_clear_scheduled_hook( 'edznet_geo_daily_check' );
			restore_current_blog();
		}
		return;
	}
	wp_clear_scheduled_hook( 'edznet_geo_daily_check' );
}

/**
 * Per-site setup: the visitor log table and the daily usage check.
 */
function edznet_geo_setup_site() {
	edznet_geo_create_log_table();
	if ( ! wp_next_scheduled( 'edznet_geo_daily_check' ) ) {
		wp_schedule_event( time(), 'daily', 'edznet_geo_daily_check' );
	}
}

/**
 * IDs of every site on the current network.
 *
 * @return int[]
 */
function edznet_geo_get_site_ids() {
	return get_sites(
		array(
			'fields'     => 'ids',
			'number'     => 0,
			'network_id' => get_current_network_id(),
		)
	);
}

/**
 * Set up sites created after the plugin was network-activated.
 *
 * @param WP_Site $site New site.
 */
function edznet_geo_initialize_site( $site ) {
	if ( ! edznet_geo_is_network_active() ) {
		return;
	}
	switch_to_blog( (int) $site->blog_id );
	edznet_geo_setup_site();
	restore_current_blog();
}

/**
 * Drop a deleted site's visitor log table along with core's tables.
 *
 * @param string[] $tables  Tables core is about to drop.
 * @param int      $site_id Site being deleted.
 * @return string[]
 */
function edznet_geo_drop_site_tables( $tables, $site_id ) {
	global $wpdb;
	$tables[] = $wpdb->get_blog_prefix( $site_id ) . 'edznet_geo_log';
	return $tables;
}

function edznet_geo_create_log_table() {
	global $wpdb;
	$table_name = $wpdb->prefix . 'edznet_geo_log';
	$charset    = $wpdb->get_charset_collate();

	$sql = "CREATE TABLE $table_name (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		ip varchar(45) NOT NULL DEFAULT '',
		country varchar(100) NOT NULL DEFAULT '',
		country_code varchar(4) NOT NULL DEFAULT '',
		city varchar(200) NOT NULL DEFAULT '',
		region varchar(200) NOT NULL DEFAULT '',
		isp varchar(200) NOT NULL DEFAULT '',
		lat decimal(10,6) DEFAULT NULL,
		lon decimal(10,6) DEFAULT NULL,
		flag_url varchar(500) NOT NULL DEFAULT '',
		continent varchar(4) NOT NULL DEFAULT '',
		user_id bigint(20) unsigned DEFAULT NULL,
		action varchar(50) NOT NULL DEFAULT '',
		created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
		PRIMARY KEY (id),
		KEY ip (ip),
		KEY user_id (user_id),
		KEY action (action),
		KEY created_at (created_at)
	) $charset;";

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( $sql );
}

function edznet_geo_maybe_upgrade_db() {
	if ( get_option( 'edznet_geo_db_version' ) === EDZNET_GEO_DB_VERSION ) {
		return;
	}

	$old_version = get_option( 'edznet_geo_db_version', '1.0' );
	if ( version_compare( $old_version, '1.1', '<' ) ) {
		edznet_geo_add_continent_column();
	}
	if ( version_compare( $old_version, '1.2', '<' ) ) {
		edznet_geo_remove_promo_data();
	}

	edznet_geo_create_log_table();
	update_option( 'edznet_geo_db_version', EDZNET_GEO_DB_VERSION );
}

function edznet_geo_add_continent_column() {
	global $wpdb;
	$table = $wpdb->prefix . 'edznet_geo_log';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is derived from $wpdb->prefix, not user input.
	$col   = $wpdb->get_results( "SHOW COLUMNS FROM $table LIKE 'continent'" );
	if ( empty( $col ) ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange, PluginCheck.Security.DirectDB.UnescapedDBParameter -- one-time schema upgrade; $table is derived from $wpdb->prefix, not user input.
		$wpdb->query( "ALTER TABLE $table ADD continent varchar(4) NOT NULL DEFAULT '' AFTER flag_url" );
	}
}

/**
 * The "link back & win" dashboard promotion was removed in 1.4.3; drop what it stored.
 */
function edznet_geo_remove_promo_data() {
	delete_option( 'edznet_geo_promo_entries' );
	delete_metadata( 'user', 0, 'edznet_geo_promo_dismissed', '', true );
	delete_metadata( 'user', 0, 'edznet_geo_promo_submitted', '', true );
}

/**
 * Schedules the daily check on a network-activated site that is missing it.
 */
function edznet_geo_heal_schedule() {
	if ( edznet_geo_is_network_active() && ! wp_next_scheduled( 'edznet_geo_daily_check' ) ) {
		wp_schedule_event( time(), 'daily', 'edznet_geo_daily_check' );
	}
}

function edznet_geo_init() {
	edznet_geo_maybe_upgrade_db();

	// Network activation schedules every site; this heals any site it missed.
	// On init, not here: scheduling builds the cron schedule list, and other plugins'
	// schedule names may not be translatable before init (WordPress 6.7 notice).
	add_action( 'init', 'edznet_geo_heal_schedule' );

	$api    = new EDZNET_Geo_API();
	$admin  = new EDZNET_Geo_Admin( $api );
	$short  = new EDZNET_Geo_Shortcode( $api );
	$logger = new EDZNET_Geo_Logger( $api );
	$block  = new EDZNET_Geo_Blocker( $api );
	new EDZNET_Geo_Login_Guard( $api, $block );
	$usage  = new EDZNET_Geo_Usage( $api );
	$comments = new EDZNET_Geo_Comments();
	EDZNET_Geo_Builders::init();

	add_action( 'widgets_init', function() {
		register_widget( 'EDZNET_Geo_Widget' );
	} );

	add_action( 'edznet_geo_daily_check', array( $usage, 'daily_check' ) );
}

/**
 * Cloudflare's published edge ranges (https://www.cloudflare.com/ips/).
 *
 * @return string[]
 */
function edznet_geo_cloudflare_ranges() {
	return array(
		'173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18',
		'108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17',
		'162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
		'2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32',
		'2a06:98c0::/29', '2c0f:f248::/32',
	);
}

/**
 * True for an address on the public internet (not private, loopback or reserved).
 *
 * @param string $ip IP address.
 * @return bool
 */
function edznet_geo_is_public_ip( $ip ) {
	return (bool) filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
}

/**
 * Whether an IP is in any of the given IPs / CIDR ranges (IPv4 and IPv6).
 *
 * @param string   $ip     IP address.
 * @param string[] $ranges IPs or CIDR ranges.
 * @return bool
 */
function edznet_geo_ip_in_ranges( $ip, $ranges ) {
	$ip_bin = filter_var( $ip, FILTER_VALIDATE_IP ) ? inet_pton( $ip ) : false;
	if ( false === $ip_bin || ! is_array( $ranges ) ) {
		return false;
	}
	foreach ( $ranges as $range ) {
		$range = trim( (string) $range );
		if ( '' === $range ) {
			continue;
		}
		$parts  = explode( '/', $range, 2 );
		$subnet = $parts[0];
		if ( ! filter_var( $subnet, FILTER_VALIDATE_IP ) ) {
			continue;
		}
		$sub_bin = inet_pton( $subnet );
		if ( strlen( $sub_bin ) !== strlen( $ip_bin ) ) {
			continue;
		}
		$max  = strlen( $ip_bin ) * 8;
		$bits = isset( $parts[1] ) ? (int) $parts[1] : $max;
		if ( $bits < 0 || $bits > $max ) {
			continue;
		}
		$bytes = intdiv( $bits, 8 );
		if ( substr( $ip_bin, 0, $bytes ) !== substr( $sub_bin, 0, $bytes ) ) {
			continue;
		}
		$rest = $bits % 8;
		if ( 0 === $rest ) {
			return true;
		}
		$mask = ( 0xFF << ( 8 - $rest ) ) & 0xFF;
		if ( ( ord( $ip_bin[ $bytes ] ) & $mask ) === ( ord( $sub_bin[ $bytes ] ) & $mask ) ) {
			return true;
		}
	}
	return false;
}

/**
 * The visitor's real IP, for blocking, logging, login protection and the location
 * shortcodes. Forwarding headers (X-Real-IP, X-Forwarded-For, CF-Connecting-IP) can be
 * sent by anyone, so they are only believed when the request really came through a
 * proxy: a Cloudflare edge, a private/local address (the server's own reverse proxy)
 * or an address listed under "Trusted proxies" on the Blocking page. Otherwise the
 * connecting address (REMOTE_ADDR) is used. Worked out once per request.
 *
 * @param bool $refresh Work it out again (tests).
 * @return string
 */
function edznet_geo_visitor_ip( $refresh = false ) {
	static $cache = null;
	if ( null !== $cache && ! $refresh ) {
		return $cache;
	}
	$remote = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	if ( ! filter_var( $remote, FILTER_VALIDATE_IP ) ) {
		$remote = '127.0.0.1';
	}
	$ip = $remote;

	$trusted = get_option( 'edznet_geo_trusted_proxies', array() );
	if ( isset( $_SERVER['HTTP_CF_CONNECTING_IP'] ) && edznet_geo_ip_in_ranges( $remote, edznet_geo_cloudflare_ranges() ) ) {
		$cf = sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) );
		if ( filter_var( $cf, FILTER_VALIDATE_IP ) ) {
			$ip = $cf;
		}
	} elseif ( ! edznet_geo_is_public_ip( $remote ) || edznet_geo_ip_in_ranges( $remote, $trusted ) ) {
		foreach ( array( 'HTTP_X_REAL_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_CF_CONNECTING_IP' ) as $h ) {
			if ( empty( $_SERVER[ $h ] ) ) {
				continue;
			}
			$value = sanitize_text_field( wp_unslash( $_SERVER[ $h ] ) );
			if ( 'HTTP_X_FORWARDED_FOR' === $h ) {
				// The right-most entry was added by the trusted proxy; earlier ones are the client's own claim.
				$parts = array_map( 'trim', explode( ',', $value ) );
				$value = end( $parts );
			}
			if ( filter_var( $value, FILTER_VALIDATE_IP ) ) {
				$ip = $value;
				break;
			}
		}
	}

	/**
	 * Filters the visitor IP used by EDZNET Geolocation.
	 *
	 * @param string $ip     IP that will be used.
	 * @param string $remote The connecting address (REMOTE_ADDR).
	 */
	$filtered = apply_filters( 'edznet_geo_visitor_ip', $ip, $remote );
	$cache    = filter_var( $filtered, FILTER_VALIDATE_IP ) ? $filtered : $ip;
	return $cache;
}
