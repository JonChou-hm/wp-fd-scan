<?php
/**
 * Plugin Name:       ClearComet Cloak for MCP
 * Plugin URI:        https://clearcomet.com
 * Description:       Hides MCP Adapter and Abilities API routes from the public REST index. Strangers get a 404. A logged-in browser that sends the REST nonce still gets in. Other apps need a secret key, a guest address, or Unlisted mode.
 * Version:           4.0.8
 * Requires at least: 6.9
 * Requires PHP:      8.3
 * Author:            ClearComet Ventures, LLC
 * Author URI:        https://stealth.systems
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       clearcomet-cloak-for-mcp
 *
 * @package Clearcomet_Cloak_For_MCP
 */

defined( 'ABSPATH' ) || exit;

const BLINDPIG_VERSION = '4.0.8';
const BLINDPIG_FILE    = __FILE__;

/*
 * THE SECRET KNOCK HEADER. Apps send the key in X-Cloak-Key (X-BlindPig-Key also works).
 * Sites moving over from SpeakEasy MCP: the old X-Speakeasy-Key header keeps working for a transition period
 * (90 days from the first time Cloak runs). Use of the old header is logged so owners can see which apps
 * still need updating. Filters: blindpig_legacy_header_days (length) and blindpig_accept_legacy_header (yes/no).
 */
const BLINDPIG_HEADER             = 'X-Cloak-Key';
const BLINDPIG_HEADER_COMPAT      = 'X-BlindPig-Key';
const BLINDPIG_LEGACY_HEADER      = 'X-Speakeasy-Key';
const BLINDPIG_LEGACY_HEADER_DAYS = 90;

/*
 * GUEST PRESETS: optional address lists the owner can add from the guest screen. Nothing here is active until
 * it is saved as a normal, removable guest.
 * One bundled preset. The id stays "claude" so older filters and saved guest rows still match. The label is
 * "Anthropic outbound". Ranges are that provider's published outbound addresses (MCP calls to other servers),
 * checked at https://platform.claude.com/docs/en/api/ip-addresses on 2026-11-11:
 *   160.79.104.0/21 and 153.61.208.0/20.
 * Inbound ranges on that page are not guest ranges. There is no second provider preset.
 * A filter may pass cidr (one string) or cidrs (a list). cloak_presets runs after blindpig_presets.
 */
const BLINDPIG_BUNDLED_PRESETS = array(
	'claude' => array(
		'label' => 'Anthropic outbound',
		'cidrs' => array(
			'160.79.104.0/21',
			'153.61.208.0/20',
		),
	),
);

/**
 * Valid CIDRs on a preset entry, in order. Accepts cidrs (list) and cidr (one string). Drops bad ranges.
 *
 * @param mixed $preset Preset array from the catalog or a filter.
 * @return string[]
 */
function blindpig_preset_collect_cidrs( $preset ) {
	$list = array();
	if ( is_array( $preset ) && isset( $preset['cidrs'] ) && is_array( $preset['cidrs'] ) ) {
		foreach ( $preset['cidrs'] as $cidr ) {
			if ( is_string( $cidr ) ) {
				$list[] = trim( $cidr );
			}
		}
	}
	if ( is_array( $preset ) && isset( $preset['cidr'] ) && is_string( $preset['cidr'] ) ) {
		$list[] = trim( $preset['cidr'] );
	}
	$out  = array();
	$seen = array();
	foreach ( $list as $cidr ) {
		$parts = explode( '/', $cidr, 2 );
		if ( '' === $cidr || false === blindpig_ip_bin( $parts[0] ) ) {
			continue;
		}
		$key = blindpig_guest_key( $cidr );
		if ( isset( $seen[ $key ] ) ) {
			continue;
		}
		$seen[ $key ] = true;
		$out[]        = $cidr;
	}
	return $out;
}

/**
 * One normalized preset: label, cidrs, and cidr (the first range, for older readers).
 *
 * @param array $preset Raw preset.
 * @return array|null
 */
function blindpig_preset_normalize( array $preset ) {
	if ( ! isset( $preset['label'] ) || ! is_string( $preset['label'] ) || '' === $preset['label'] ) {
		return null;
	}
	$cidrs = blindpig_preset_collect_cidrs( $preset );
	if ( ! $cidrs ) {
		return null;
	}
	return array(
		'label' => $preset['label'],
		'cidrs' => $cidrs,
		'cidr'  => $cidrs[0],
	);
}

/**
 * Guest presets after the blindpig_presets filter. Invalid entries are dropped. The bundled preset id
 * "claude" always exists (the bundled ranges are used if a filter removes or breaks it).
 *
 * @return array[] id => array( label, cidrs, cidr ).
 */
function blindpig_presets() {
	$in  = function_exists( 'apply_filters' ) ? apply_filters( 'cloak_presets', apply_filters( 'blindpig_presets', BLINDPIG_BUNDLED_PRESETS ) ) : BLINDPIG_BUNDLED_PRESETS; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- public cloak_ developer hook; the blindpig_ hook still runs first.
	$out = array();
	foreach ( is_array( $in ) ? $in : array() as $id => $preset ) {
		if ( ! is_string( $id ) || ! is_array( $preset ) ) {
			continue;
		}
		$clean = blindpig_preset_normalize( $preset );
		if ( null !== $clean ) {
			$out[ $id ] = $clean;
		}
	}
	$bundled = blindpig_preset_normalize( BLINDPIG_BUNDLED_PRESETS['claude'] );
	if ( ! isset( $out['claude'] ) && null !== $bundled ) {
		$out['claude'] = $bundled;
	}
	return $out;
}

/*
 * WHERE SETTINGS COME FROM (strongest first):
 *   1. Optional wp-config.php constants: CLOAK_KEY, CLOAK_GUESTS, CLOAK_MODES, CLOAK_DISABLED (older BLINDPIG_ names still work).
 *      For sites moving over from SpeakEasy MCP the older names still work as fallbacks, checked in this order:
 *      BLINDPIG_*, then SPEAKEASY_MCP_*, then SPEAKEASY_*. The first one that is defined wins.
 *      The matching field is locked on the settings screen.
 *   2. The settings screen (option blindpig_settings, plus the key fingerprint in blindpig_key).
 * No address list is switched on by itself. The "on" value is stored explicitly.
 * A new install is paused (on = false) until the owner turns it on. A site updated from
 * before 4.0.8 keeps the state it already had: a missing "on" on those sites meant on.
 * CLOAK_DISABLED always pauses, whatever is saved.
 */

/**
 * The name of the constant that sets an override, or '' if none is defined.
 *
 * @param string $name Short name: KEY, GUESTS, MODES or DISABLED.
 */
function blindpig_const_name( $name ) {
	foreach ( array( 'CLOAK_', 'BLINDPIG_', 'SPEAKEASY_MCP_', 'SPEAKEASY_' ) as $prefix ) {
		if ( defined( $prefix . $name ) ) {
			return $prefix . $name;
		}
	}
	return '';
}

/**
 * The value of an override constant (new name first, then the SpeakEasy names), or null.
 *
 * @param string $name Short name: KEY, GUESTS, MODES or DISABLED.
 * @return mixed
 */
function blindpig_const( $name ) {
	$c = blindpig_const_name( $name );
	return '' === $c ? null : constant( $c );
}

/**
 * True if this override is set in code (only wp-config.php or another plugin can set it). Locked in the UI.
 *
 * @param string $name Short name: KEY, GUESTS, MODES or DISABLED.
 */
function blindpig_from_wpconfig( $name ) {
	return '' !== blindpig_const_name( $name );
}

/**
 * Names of the override constants currently set, as written in wp-config.php.
 */
function blindpig_wpconfig_constants() {
	return array_values( array_filter( array_map( 'blindpig_const_name', array( 'KEY', 'GUESTS', 'MODES', 'DISABLED' ) ) ) );
}

/**
 * The emergency off switch (BLINDPIG_DISABLED, or an older SpeakEasy name) is on.
 */
function blindpig_disabled() {
	return (bool) blindpig_const( 'DISABLED' );
}

/**
 * MODES override from code, or array().
 */
function blindpig_const_modes() {
	$m = blindpig_const( 'MODES' );
	return is_array( $m ) ? $m : array();
}

/**
 * Saved settings (one small autoloaded option). An explicit "on" key is written on install and on upgrade.
 */
function blindpig_settings() {
	$s = function_exists( 'get_option' ) ? get_option( 'blindpig_settings', array() ) : array();
	return is_array( $s ) ? $s : array();
}

/**
 * One access rule.
 *
 * @param string $rule Rule name: admins, editors or app_passwords.
 */
function blindpig_access( $rule ) {
	$defaults = array(
		'admins'        => true,  // Logged-in admins in wp-admin (cookie + REST nonce): the block editor uses the abilities door.
		'editors'       => true,  // Logged-in non-admins who can edit posts.
		'app_passwords' => false, // An app password alone is not a guest pass; it's the second lock.
	);
	$s        = blindpig_settings();
	if ( isset( $s['access'] ) && is_array( $s['access'] ) && isset( $s['access'][ $rule ] ) ) {
		return (bool) $s['access'][ $rule ];
	}
	return isset( $defaults[ $rule ] ) ? $defaults[ $rule ] : false;
}

/**
 * Protection is on when the saved "on" value is truthy.
 * A new install stores false. A pre-4.0.8 site that never stored "on" was protected; that case stays on
 * until the upgrade routine writes the explicit value.
 */
function blindpig_is_on() {
	$s = blindpig_settings();
	if ( array_key_exists( 'on', $s ) ) {
		return ! empty( $s['on'] );
	}
	$state = blindpig_state();
	if ( isset( $state['version'] ) && '' !== (string) $state['version'] && version_compare( (string) $state['version'], '4.0.8', '<' ) ) {
		return true;
	}
	return false;
}

/**
 * Nothing is hidden when BLINDPIG_DISABLED is set or while the door slot is paused.
 */
function blindpig_paused() {
	if ( blindpig_disabled() ) {
		return true;
	}
	return ! blindpig_is_on();
}

/**
 * 1. DOORS. Key = REST route prefix, value = mode:
 *    open       = unchanged.
 *    unlisted   = hidden from /wp-json/ listings, but still works at its exact address (login still required).
 *    lights_out = acts like it doesn't exist (WordPress's own 404), except for guests (see 2 and 3).
 * These defaults apply while protection is on. The Doors page can change them. Missing settings do not turn them off.
 */
function blindpig_default_doors() {
	return array(
		'/mcp'             => 'lights_out', // MCP Adapter: /mcp/mcp-adapter-default-server (whole "mcp" namespace).
		'/wp-abilities/v1' => 'lights_out', // Core Abilities REST API.
	);
}

/**
 * Doors before screen changes: the defaults plus any MODES override from wp-config.php.
 */
function blindpig_base_doors() {
	return array_merge( blindpig_default_doors(), blindpig_const_modes() );
}

/**
 * Effective doors: defaults, then mode changes and extra doors from the settings screen (wp-config.php doors stay locked).
 */
function blindpig_doors() {
	$doors = blindpig_base_doors();
	$s     = blindpig_settings();
	if ( empty( $s['modes'] ) || ! is_array( $s['modes'] ) ) {
		return $doors;
	}
	$locked = array();
	foreach ( array_keys( blindpig_const_modes() ) as $p ) {
		$locked[] = blindpig_norm_route( $p );
	}
	$by_norm = array();
	foreach ( array_keys( $doors ) as $p ) {
		$by_norm[ blindpig_norm_route( $p ) ] = $p;
	}
	foreach ( $s['modes'] as $prefix => $mode ) {
		$norm = blindpig_norm_route( $prefix );
		if ( '/' === $norm || in_array( $norm, $locked, true ) ) {
			continue;
		}
		$doors[ isset( $by_norm[ $norm ] ) ? $by_norm[ $norm ] : $norm ] = (string) $mode;
	}
	return $doors;
}

/**
 * Valid mode, or lights_out (typos fail closed).
 *
 * @param string $mode Mode to check.
 */
function blindpig_mode( $mode ) {
	return in_array( $mode, array( 'open', 'unlisted', 'lights_out' ), true ) ? $mode : 'lights_out';
}

// 2. GUEST LIST: client IPs/ranges that may use lights_out doors.

/**
 * Lowercase, trimmed form used to compare guest entries (a single address and its /32 or /128 compare equal).
 *
 * @param string $cidr IP or CIDR.
 */
function blindpig_guest_key( $cidr ) {
	$k = strtolower( trim( (string) $cidr ) );
	if ( false === strpos( $k, ':' ) ? '/32' === substr( $k, -3 ) : '/128' === substr( $k, -4 ) ) {
		$k = substr( $k, 0, strrpos( $k, '/' ) );
	}
	return $k;
}

/**
 * Every guest with where it came from: wp-config.php overrides (locked) first, then the settings screen.
 *
 * @return array[] Each: cidr, label, src (wpconfig|settings), on, locked, preset ('' or a preset id), added.
 */
function blindpig_guest_entries() {
	$s       = blindpig_settings();
	$seen    = array();
	$out     = array();
	$presets = blindpig_presets();
	$fixed   = blindpig_const( 'GUESTS' );
	if ( is_array( $fixed ) ) {
		foreach ( $fixed as $cidr ) {
			$k = blindpig_guest_key( $cidr );
			if ( '' === $k || ! is_string( $cidr ) || isset( $seen[ $k ] ) ) {
				continue;
			}
			$seen[ $k ] = true;
			$out[]      = array(
				'cidr'   => trim( $cidr ),
				'label'  => blindpig_preset_label( $cidr ),
				'src'    => 'wpconfig',
				'on'     => true,
				'locked' => true,
				'preset' => blindpig_preset_for( $cidr ),
				'added'  => 0,
			);
		}
	}
	$saved = ( isset( $s['guests'] ) && is_array( $s['guests'] ) ) ? $s['guests'] : blindpig_default_guests();
	if ( ! empty( $saved ) ) {
		foreach ( $saved as $g ) {
			if ( ! is_array( $g ) || empty( $g['cidr'] ) || ! is_string( $g['cidr'] ) ) {
				continue;
			}
			$k = blindpig_guest_key( $g['cidr'] );
			if ( isset( $seen[ $k ] ) ) {
				continue;
			}
			$seen[ $k ] = true;
			$out[]      = array(
				'cidr'   => $g['cidr'],
				'label'  => isset( $g['label'] ) ? (string) $g['label'] : '',
				'src'    => 'settings',
				'on'     => ! isset( $g['on'] ) || (bool) $g['on'],
				'locked' => false,
				'preset' => ( isset( $g['preset'] ) && is_string( $g['preset'] ) && array_key_exists( $g['preset'], $presets ) ) ? $g['preset'] : '',
				'added'  => isset( $g['added'] ) ? (int) $g['added'] : 0,
			);
		}
	}
	return $out;
}

/**
 * Guests on a fresh install (before the guest list is ever saved): none.
 *
 * @return array[]
 */
function blindpig_default_guests() {
	return array(); // Fresh installs start with an empty guest list.
}

/**
 * The preset id whose range is exactly this CIDR, or ''.
 *
 * @param string $cidr IP or CIDR.
 */
function blindpig_preset_for( $cidr ) {
	foreach ( blindpig_presets() as $id => $p ) {
		$ranges = isset( $p['cidrs'] ) && is_array( $p['cidrs'] ) ? $p['cidrs'] : array( isset( $p['cidr'] ) ? $p['cidr'] : '' );
		foreach ( $ranges as $range ) {
			if ( is_string( $range ) && '' !== $range && blindpig_guest_key( $range ) === blindpig_guest_key( $cidr ) ) {
				return $id;
			}
		}
	}
	return '';
}

/**
 * The preset label for this CIDR, or ''.
 *
 * @param string $cidr IP or CIDR.
 */
function blindpig_preset_label( $cidr ) {
	$id = blindpig_preset_for( $cidr );
	return '' === $id ? '' : blindpig_presets()[ $id ]['label'];
}

/**
 * Effective guest list (CIDRs that are switched on). Empty until the owner adds someone.
 */
function blindpig_guest_list() {
	$cidrs = array();
	foreach ( blindpig_guest_entries() as $g ) {
		if ( $g['on'] ) {
			$cidrs[] = $g['cidr'];
		}
	}
	return $cidrs;
}

/*
 * Cloudflare edge ranges. Only when the request comes FROM one of these do we believe CF-Connecting-IP.
 * Bundled copy of Cloudflare's published ranges (https://api.cloudflare.com/client/v4/ips, fetched 2026-10-06).
 * Owners can refresh it from Cloudflare on the Guest list page (stored in option blindpig_ranges), and code can
 * change it with the blindpig_cf_ranges filter.
 */
const BLINDPIG_BUNDLED_CF_RANGES = array(
	'173.245.48.0/20',
	'103.21.244.0/22',
	'103.22.200.0/22',
	'103.31.4.0/22',
	'141.101.64.0/18',
	'108.162.192.0/18',
	'190.93.240.0/20',
	'188.114.96.0/20',
	'197.234.240.0/22',
	'198.41.128.0/17',
	'162.158.0.0/15',
	'104.16.0.0/13',
	'104.24.0.0/14',
	'172.64.0.0/13',
	'131.0.72.0/22',
	'2400:cb00::/32',
	'2606:4700::/32',
	'2803:f800::/32',
	'2405:b500::/32',
	'2405:8100::/32',
	'2a06:98c0::/29',
	'2c0f:f248::/32',
);

/**
 * Where the Cloudflare list in use comes from: array( 'source' => bundled|cloudflare, 'fetched' => time or 0 ).
 */
function blindpig_cf_ranges_info() {
	$saved = function_exists( 'get_option' ) ? get_option( 'blindpig_ranges', array() ) : array();
	if ( is_array( $saved ) && ! empty( $saved['cf'] ) && is_array( $saved['cf'] ) ) {
		return array(
			'source'  => 'cloudflare',
			'fetched' => isset( $saved['fetched'] ) ? (int) $saved['fetched'] : 0,
			'ranges'  => array_values( array_filter( $saved['cf'], 'is_string' ) ),
		);
	}
	return array(
		'source'  => 'bundled',
		'fetched' => 0,
		'ranges'  => BLINDPIG_BUNDLED_CF_RANGES,
	);
}

/**
 * Cloudflare ranges in use: a refreshed list if the owner fetched one, else the bundled list; then the blindpig_cf_ranges filter.
 */
function blindpig_cf_ranges() {
	$ranges = blindpig_cf_ranges_info()['ranges'];
	if ( function_exists( 'apply_filters' ) ) {
		$ranges = apply_filters( 'cloak_cf_ranges', apply_filters( 'blindpig_cf_ranges', $ranges ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- public cloak_ developer hook; the blindpig_ hook still runs first.
	}
	return is_array( $ranges ) ? array_values( array_filter( $ranges, 'is_string' ) ) : BLINDPIG_BUNDLED_CF_RANGES;
}

/**
 * Valid IP in packed binary form (IPv4-mapped IPv6 folded to IPv4), or false.
 *
 * @param string $ip IP address.
 */
function blindpig_ip_bin( $ip ) {
	$ip = trim( (string) $ip );
	if ( false === filter_var( $ip, FILTER_VALIDATE_IP ) ) {
		return false;
	}
	$bin = inet_pton( $ip );
	return ( 16 === strlen( $bin ) && 0 === strncmp( $bin, str_repeat( "\0", 10 ) . "\xff\xff", 12 ) ) ? substr( $bin, 12 ) : $bin;
}

/**
 * True if $ip is inside $cidr (IPv4 or IPv6; a bare IP means a single address).
 *
 * @param string $ip IP address.
 * @param string $cidr IP or CIDR.
 */
function blindpig_ip_in_cidr( $ip, $cidr ) {
	$parts = explode( '/', trim( (string) $cidr ), 2 );
	$ip    = blindpig_ip_bin( $ip );
	$net   = blindpig_ip_bin( $parts[0] );
	if ( false === $ip || false === $net || strlen( $ip ) !== strlen( $net ) ) {
		return false;
	}
	$max  = strlen( $ip ) * 8;
	$bits = isset( $parts[1] ) ? $parts[1] : (string) $max;
	if ( ! ctype_digit( $bits ) || (int) $bits > $max ) {
		return false;
	}
	$bytes = intdiv( (int) $bits, 8 );
	$rem   = (int) $bits % 8;
	if ( 0 !== strncmp( $ip, $net, $bytes ) ) {
		return false;
	}
	if ( 0 === $rem ) {
		return true;
	}
	$mask = chr( ( 0xFF << ( 8 - $rem ) ) & 0xFF );
	return ( $ip[ $bytes ] & $mask ) === ( $net[ $bytes ] & $mask );
}

/**
 * True if $ip is inside any of the ranges.
 *
 * @param string   $ip     IP address.
 * @param string[] $ranges IPs or CIDRs.
 */
function blindpig_ip_in_list( $ip, $ranges ) {
	foreach ( (array) $ranges as $cidr ) {
		if ( blindpig_ip_in_cidr( $ip, $cidr ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Real client IP. CF-Connecting-IP is used only when the direct peer is a Cloudflare edge. X-Forwarded-For is never used.
 * Sites behind another trusted proxy can supply the address with the blindpig_client_ip filter (it must return a valid IP).
 */
function blindpig_client_ip() {
	// phpcs:disable WordPress.Security.ValidatedSanitizedInput -- validated as an IP address below; never output unescaped.
	$remote = isset( $_SERVER['REMOTE_ADDR'] ) ? trim( (string) $_SERVER['REMOTE_ADDR'] ) : '';
	$ip     = $remote;
	if ( isset( $_SERVER['HTTP_CF_CONNECTING_IP'] ) && blindpig_ip_in_list( $remote, blindpig_cf_ranges() ) ) {
		$cf = trim( (string) $_SERVER['HTTP_CF_CONNECTING_IP'] );
		if ( false !== blindpig_ip_bin( $cf ) ) {
			$ip = $cf;
		}
	}
	// phpcs:enable
	if ( function_exists( 'apply_filters' ) ) {
		$filtered = apply_filters( 'cloak_client_ip', apply_filters( 'blindpig_client_ip', $ip, $remote ), $remote ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- public cloak_ developer hook; the blindpig_ hook still runs first.
		$ip       = ( is_string( $filtered ) && false !== blindpig_ip_bin( $filtered ) ) ? trim( $filtered ) : $ip;
	}
	return $ip;
}

// 3. SECRET KNOCK.

/**
 * The KEY override from wp-config.php, if it is set and at least 20 characters. Always on (locked).
 */
function blindpig_wpconfig_key() {
	$k = blindpig_const( 'KEY' );
	return ( is_string( $k ) && strlen( $k ) >= 20 ) ? $k : '';
}

/**
 * A stored key fingerprint: "salt:hmac". Keys made on the settings screen are never stored, only this.
 *
 * @param string $key Plain key.
 */
function blindpig_hash_key( $key ) {
	$salt = bin2hex( random_bytes( 16 ) );
	return $salt . ':' . hash_hmac( 'sha256', (string) $key, $salt );
}

/**
 * True if a stored "salt:hmac" fingerprint is well formed.
 *
 * @param string $h Stored fingerprint.
 */
function blindpig_is_key_hash( $h ) {
	return is_string( $h ) && 1 === preg_match( '/^[0-9a-f]{32}:[0-9a-f]{64}$/', $h );
}

/**
 * Constant-time check of a sent key against one stored fingerprint.
 *
 * @param string $stored "salt:hmac".
 * @param string $sent   Key the visitor sent.
 */
function blindpig_key_matches( $stored, $sent ) {
	if ( ! blindpig_is_key_hash( $stored ) ) {
		return false;
	}
	list( $salt, $mac ) = explode( ':', $stored, 2 );
	return hash_equals( $mac, hash_hmac( 'sha256', (string) $sent, $salt ) );
}

/**
 * Key fingerprints made on the settings screen (not autoloaded; read only when someone actually knocks).
 */
function blindpig_settings_keys() {
	$k    = function_exists( 'get_option' ) ? get_option( 'blindpig_key', array() ) : array();
	$k    = is_array( $k ) ? $k : array();
	$live = isset( $k['hash'] ) && blindpig_is_key_hash( $k['hash'] );
	$prev = isset( $k['prev_hash'], $k['prev_until'] ) && blindpig_is_key_hash( $k['prev_hash'] ) && (int) $k['prev_until'] > time();
	return array(
		'hash'       => $live ? $k['hash'] : '',
		'len'        => $live && isset( $k['len'] ) ? (int) $k['len'] : 0,
		'hint'       => $live && isset( $k['hint'] ) && is_string( $k['hint'] ) ? $k['hint'] : '',
		'prev_hash'  => $prev ? $k['prev_hash'] : '',
		'prev_until' => $prev ? (int) $k['prev_until'] : 0,
	);
}

/**
 * Which key a sent knock matches: 'wpconfig', 'settings', 'previous' or '' (none). Constant-time compare per key.
 *
 * @param string $sent Key the visitor sent.
 */
function blindpig_knock_match( $sent ) {
	$sent = (string) $sent;
	if ( strlen( $sent ) < 20 ) {
		return ''; // Keys shorter than 20 characters never count.
	}
	$fixed = blindpig_wpconfig_key();
	if ( '' !== $fixed && hash_equals( $fixed, $sent ) ) {
		return 'wpconfig';
	}
	$keys = blindpig_settings_keys();
	if ( '' !== $keys['hash'] && blindpig_key_matches( $keys['hash'], $sent ) ) {
		return 'settings';
	}
	if ( '' !== $keys['prev_hash'] && blindpig_key_matches( $keys['prev_hash'], $sent ) ) {
		return 'previous';
	}
	return '';
}

/**
 * Plugin-private state (not autoloaded): version, wizard status, first run (start of the old-header transition).
 */
function blindpig_state() {
	$s = function_exists( 'get_option' ) ? get_option( 'blindpig_state', array() ) : array();
	return is_array( $s ) ? $s : array();
}

/**
 * When the old X-Speakeasy-Key header stops being accepted (90 days after Cloak first ran, unless filtered).
 */
function blindpig_legacy_header_until() {
	$state = blindpig_state();
	$since = isset( $state['first'] ) ? (int) $state['first'] : 0;
	$since = $since > 0 ? $since : time(); // Not recorded yet (first run still to come): the window starts now.
	$days  = function_exists( 'apply_filters' ) ? (int) apply_filters( 'cloak_legacy_header_days', apply_filters( 'blindpig_legacy_header_days', BLINDPIG_LEGACY_HEADER_DAYS ) ) : BLINDPIG_LEGACY_HEADER_DAYS; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- public cloak_ developer hook; the blindpig_ hook still runs first.
	return $since + max( 0, $days ) * 86400;
}

/**
 * True while the old X-Speakeasy-Key header is still accepted. The blindpig_accept_legacy_header filter can end the
 * transition early (return false) or keep it going (return true).
 *
 * @param int|null $now Time (tests).
 */
function blindpig_legacy_header_ok( $now = null ) {
	$now   = null === $now ? time() : (int) $now;
	$until = blindpig_legacy_header_until();
	$ok    = $now < $until;
	if ( empty( blindpig_state()['migrated_from'] ) ) {
		$ok = false; // Only sites that actually moved over from the older plugin accept the old header.
	}
	return function_exists( 'apply_filters' ) ? (bool) apply_filters( 'cloak_accept_legacy_header', apply_filters( 'blindpig_accept_legacy_header', $ok, $until ), $until ) : $ok; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- public cloak_ developer hook; the blindpig_ hook still runs first.
}

/**
 * Why the knock headers let this request in: 'key' (X-BlindPig-Key), 'legacy_key' (the old X-Speakeasy-Key, during
 * the transition) or '' (no valid knock).
 */
function blindpig_knock_reason() {
	// phpcs:disable WordPress.Security.ValidatedSanitizedInput -- compared in constant time only; never stored, logged or shown.
	$new    = isset( $_SERVER['HTTP_X_CLOAK_KEY'] ) ? (string) $_SERVER['HTTP_X_CLOAK_KEY'] : '';
	$compat = isset( $_SERVER['HTTP_X_BLINDPIG_KEY'] ) ? (string) $_SERVER['HTTP_X_BLINDPIG_KEY'] : '';
	$old    = isset( $_SERVER['HTTP_X_SPEAKEASY_KEY'] ) ? (string) $_SERVER['HTTP_X_SPEAKEASY_KEY'] : '';
	// phpcs:enable
	if ( '' !== $new && '' !== blindpig_knock_match( $new ) ) {
		return 'key';
	}
	if ( '' !== $compat && '' !== blindpig_knock_match( $compat ) ) {
		return 'key';
	}
	if ( '' !== $old && blindpig_legacy_header_ok() && '' !== blindpig_knock_match( $old ) ) {
		return 'legacy_key';
	}
	return '';
}

/**
 * True if the request carries a valid knock (new header, or the old header during the transition).
 */
function blindpig_knock_ok() {
	return '' !== blindpig_knock_reason();
}

/**
 * True if any knock key is live (for status lines).
 */
function blindpig_has_live_key() {
	if ( '' !== blindpig_wpconfig_key() ) {
		return true;
	}
	$k = blindpig_settings_keys();
	return '' !== $k['hash'] || '' !== $k['prev_hash'];
}

/**
 * A logged-in user in wp-admin (cookie + valid REST nonce, not an app password), subject to the access rules.
 */
function blindpig_admin_browser() {
	if ( ! is_user_logged_in() || ! current_user_can( 'edit_posts' ) ) {
		return false;
	}
	if ( function_exists( 'rest_get_authenticated_app_password' ) && rest_get_authenticated_app_password() ) {
		return false; // App-password clients must be on the guest list or knock (unless the app-password rule is on).
	}
	// phpcs:disable WordPress.Security.NonceVerification -- this IS the nonce check.
	$nonce = isset( $_SERVER['HTTP_X_WP_NONCE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_WP_NONCE'] ) ) : ( isset( $_REQUEST['_wpnonce'] ) && is_string( $_REQUEST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ) : '' );
	// phpcs:enable
	if ( ! is_string( $nonce ) || '' === $nonce || false === wp_verify_nonce( $nonce, 'wp_rest' ) ) {
		return false;
	}
	return current_user_can( 'manage_options' ) ? blindpig_access( 'admins' ) : blindpig_access( 'editors' );
}

/**
 * App-password rule (off by default): a request signed with a valid app password counts as a guest.
 */
function blindpig_app_password_guest() {
	return blindpig_access( 'app_passwords' ) && is_user_logged_in()
		&& function_exists( 'rest_get_authenticated_app_password' ) && rest_get_authenticated_app_password();
}

/**
 * Whether a user WordPress has already authenticated (not an application password, not a cookie
 * session) may pass a lights-out door. Default true. Return false to keep requiring a Cloak key,
 * a guest address, or a browser nonce. Does not read the Authorization header.
 *
 * The blindpig_allow_authenticated_users filter still runs first.
 */
function blindpig_allow_authenticated_users() {
	$allow = true;
	if ( function_exists( 'apply_filters' ) ) {
		$allow = (bool) apply_filters( 'cloak_allow_authenticated_users', apply_filters( 'blindpig_allow_authenticated_users', true ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- public cloak_ developer hook; the blindpig_ hook still runs first.
	}
	return $allow;
}

/**
 * This REST request's user was logged in by an application password.
 */
function blindpig_rest_user_is_app_password() {
	return function_exists( 'rest_get_authenticated_app_password' ) && rest_get_authenticated_app_password();
}

/**
 * This REST request's user was logged in by a WordPress auth cookie.
 * Cookie sessions still need a valid wp_rest nonce (see blindpig_admin_browser()).
 * A cookie with no nonce is cleared by core before this runs, so the user is logged out.
 */
function blindpig_rest_user_is_cookie_session() {
	global $wp_rest_auth_cookie;
	return true === $wp_rest_auth_cookie;
}

/**
 * Live decision: WordPress has a user for this REST request, and the login is not an application
 * password and not a cookie session. Call only after determine_current_user has finished.
 */
function blindpig_authenticated_rest_user_now() {
	if ( ! blindpig_allow_authenticated_users() ) {
		return false;
	}
	if ( ! defined( 'REST_REQUEST' ) || ! REST_REQUEST ) {
		return false;
	}
	if ( function_exists( 'wp_get_current_user' ) ) {
		wp_get_current_user();
	}
	if ( ! is_user_logged_in() ) {
		return false;
	}
	if ( blindpig_rest_user_is_app_password() || blindpig_rest_user_is_cookie_session() ) {
		return false;
	}
	return true;
}

/**
 * Decision taken at the end of REST authentication, once every determine_current_user callback has run.
 * Falls back to a live check if that moment has not happened yet.
 */
function blindpig_authenticated_rest_user() {
	if ( ! empty( $GLOBALS['blindpig_rest_auth_ready'] ) ) {
		return ! empty( $GLOBALS['blindpig_rest_auth_allow'] );
	}
	return blindpig_authenticated_rest_user_now();
}

/**
 * Why this request is a guest: 'key', 'legacy_key', 'guest:<label or cidr>', 'login', 'app_password',
 * 'authenticated', or '' (stranger). 'authenticated' is a user WordPress already logged in by some
 * method other than an application password or a cookie. A bare Bearer header is not consulted.
 */
function blindpig_guest_reason() {
	$knock = blindpig_knock_reason();
	if ( '' !== $knock ) {
		return $knock;
	}
	$ip = blindpig_client_ip();
	foreach ( blindpig_guest_entries() as $g ) {
		if ( $g['on'] && blindpig_ip_in_cidr( $ip, $g['cidr'] ) ) {
			return 'guest:' . ( '' !== $g['label'] ? $g['label'] : $g['cidr'] );
		}
	}
	if ( blindpig_admin_browser() ) {
		return 'login';
	}
	if ( blindpig_app_password_guest() ) {
		return 'app_password';
	}
	if ( blindpig_authenticated_rest_user() ) {
		return 'authenticated';
	}
	return '';
}

/**
 * Is guest.
 */
function blindpig_is_guest() {
	return '' !== blindpig_guest_reason();
}

/**
 * Lowercase, single slashes, leading slash, no trailing slash.
 *
 * @param string $route REST route.
 */
function blindpig_norm_route( $route ) {
	$route = strtolower( preg_replace( '#/+#', '/', '/' . trim( (string) $route ) ) );
	return '/' === $route ? '/' : rtrim( $route, '/' );
}

/**
 * The door a route belongs to, as array( prefix, configured mode ) before any guest check, or null. Longest prefix wins.
 *
 * @param string $route REST route.
 */
function blindpig_door_config( $route ) {
	$route = blindpig_norm_route( $route );
	$best  = null;
	foreach ( blindpig_doors() as $prefix => $mode ) {
		$prefix = blindpig_norm_route( $prefix );
		if ( $route !== $prefix && 0 !== strpos( $route, $prefix . '/' ) ) {
			continue;
		}
		if ( null === $best || strlen( $prefix ) > strlen( $best[0] ) ) {
			$best = array( $prefix, blindpig_mode( $mode ) );
		}
	}
	return $best;
}

/**
 * The door a route belongs to, as array( prefix, effective mode ), or null. Guests see lights_out doors as open.
 *
 * @param string    $route Route.
 * @param bool|null $guest Precomputed guest decision (null = work it out).
 */
function blindpig_door( $route, $guest = null ) {
	$door = blindpig_door_config( $route );
	if ( $door && 'lights_out' === $door[1] && ( null === $guest ? blindpig_is_guest() : $guest ) ) {
		$door[1] = 'open';
	}
	return $door;
}

/**
 * Read-only one-line summary for the Plugins screen. Never shows the key.
 */
function blindpig_status_text() {
	if ( blindpig_disabled() ) {
		return sprintf( 'Cloak is OFF (%s is set): all doors are back to normal', blindpig_const_name( 'DISABLED' ) );
	}
	if ( blindpig_paused() ) {
		return 'Cloak is PAUSED (Settings > Cloak for MCP): all doors are back to normal';
	}
	$parts = array();
	foreach ( blindpig_doors() as $prefix => $mode ) {
		$parts[] = preg_replace( '#/v\d+$#', '', trim( $prefix, '/' ) ) . ': ' . str_replace( '_', ' ', blindpig_mode( $mode ) );
	}
	$parts[] = 'key: ' . ( blindpig_has_live_key() ? 'set' : 'not set' );
	$parts[] = 'guests: ' . count( array_unique( blindpig_guest_list() ) );
	return implode( ' · ', $parts );
}

add_filter(
	'plugin_row_meta',
	function ( $meta, $file ) {
		if ( plugin_basename( __FILE__ ) === $file && current_user_can( 'manage_options' ) ) {
			$meta[] = '<span class="cloak-status">' . esc_html( blindpig_status_text() ) . '</span>';
		}
		return $meta;
	},
	10,
	2
);

/*
 * Record the second-hop decision after every other REST authentication callback, including
 * determine_current_user hooks from other plugins. This does not read the Authorization header.
 * A wrong or expired token leaves the user logged out, so the door stays a 404.
 */
add_filter(
	'rest_authentication_errors',
	static function ( $result ) {
		if ( function_exists( 'wp_get_current_user' ) ) {
			wp_get_current_user();
		}
		$GLOBALS['blindpig_rest_auth_ready'] = true;
		$GLOBALS['blindpig_rest_auth_allow'] = blindpig_authenticated_rest_user_now();
		return $result;
	},
	PHP_INT_MAX
);

/*
 * lights_out: remove the route from WordPress's route table for this request only. WordPress then answers
 * exactly as for a route that never existed (rest_no_route 404, empty OPTIONS, no listing), for both
 * /wp-json/... and ?rest_route=..., any letter case, trailing slashes, and batch requests.
 * unlisted: also remove a whole namespace's own index page (e.g. /wp-json/mcp) so it can't be browsed.
 * Only real HTTP REST requests are touched; cron, WP-CLI and internal server-side calls are not.
 * Paused (master switch or BLINDPIG_DISABLED): nothing is touched.
 */
add_filter(
	'rest_endpoints',
	function ( $endpoints ) {
		if ( ! defined( 'REST_REQUEST' ) || ! REST_REQUEST || blindpig_paused() ) {
			return $endpoints;
		}
		$guest = null; // Worked out once, only if a lights_out door is present.
		foreach ( $endpoints as $route => $handlers ) {
			$door = blindpig_door_config( $route );
			if ( ! $door || 'open' === $door[1] ) {
				continue;
			}
			if ( 'lights_out' === $door[1] ) {
				if ( null === $guest ) {
					$guest = blindpig_is_guest();
				}
				if ( $guest ) {
					continue;
				}
			}
			$h0          = ( is_array( $handlers ) && isset( $handlers[0] ) && is_array( $handlers[0] ) ) ? $handlers[0] : array();
			$is_ns_index = blindpig_norm_route( $route ) === $door[0] && isset( $h0['callback'] ) && is_array( $h0['callback'] )
				&& 'get_namespace_index' === ( $h0['callback'][1] ?? '' );
			if ( 'lights_out' === $door[1] || $is_ns_index ) {
				unset( $endpoints[ $route ] );
			}
		}
		return $endpoints;
	},
	999
);

// Listings: drop non-open doors from /wp-json/ and per-namespace indexes (both use this filter).
add_filter(
	'rest_route_data',
	function ( $available ) {
		if ( blindpig_paused() ) {
			return $available;
		}
		$guest = null;
		foreach ( array_keys( $available ) as $route ) {
			$door = blindpig_door_config( $route );
			if ( ! $door || 'open' === $door[1] ) {
				continue;
			}
			if ( 'lights_out' === $door[1] ) {
				if ( null === $guest ) {
					$guest = blindpig_is_guest();
				}
				if ( $guest ) {
					continue;
				}
			}
			unset( $available[ $route ] );
		}
		return $available;
	},
	999
);

// Listings: drop whole hidden namespaces (e.g. "mcp", "wp-abilities/v1") from the "namespaces" list in /wp-json/.
add_filter(
	'rest_index',
	function ( $response ) {
		if ( blindpig_paused() ) {
			return $response;
		}
		$data = $response->get_data();
		if ( isset( $data['namespaces'] ) && is_array( $data['namespaces'] ) ) {
			$guest              = null;
			$data['namespaces'] = array_values(
				array_filter(
					$data['namespaces'],
					function ( $ns ) use ( &$guest ) {
						$door = blindpig_door_config( '/' . $ns );
						if ( ! $door || 'open' === $door[1] ) {
							return true;
						}
						if ( 'lights_out' === $door[1] ) {
							if ( null === $guest ) {
								$guest = blindpig_is_guest();
							}
							return $guest;
						}
						return false;
					}
				)
			);
			$response->set_data( $data );
		}
		return $response;
	},
	999
);

/*
 * ACTIVITY LOG: only requests aimed at a lights_out door are considered (never other site traffic).
 * Cheap by design: one non-autoloaded option, the same IP + door + result is written at most once a minute,
 * at most 30 writes a minute overall, a 200-entry ring buffer, and hourly/daily counters. No headers, no keys.
 */
add_filter(
	'rest_post_dispatch',
	function ( $result, $server = null, $request = null ) {
		if ( ! defined( 'REST_REQUEST' ) || ! REST_REQUEST || ! is_object( $request ) || ! method_exists( $request, 'get_route' ) || blindpig_paused() ) {
			return $result;
		}
		$door = blindpig_door_config( $request->get_route() );
		if ( $door && 'lights_out' === $door[1] ) {
			$why = blindpig_guest_reason();
			$ip  = blindpig_client_ip();
			blindpig_log_hit( $ip, $request->get_route(), '' === $why ? 'blocked' : 'allowed', '' === $why ? 'stranger' : $why );
			if ( 'legacy_key' === $why ) {
				blindpig_note_legacy( $ip );
			}
		}
		return $result;
	},
	999,
	3
);

/**
 * Record one door visit (throttled). Returns true if it was written.
 *
 * @param string   $ip     Client IP.
 * @param string   $route  Route asked for.
 * @param string   $result blocked|allowed.
 * @param string   $why    stranger|key|legacy_key|guest:<label>|login|app_password|authenticated.
 * @param int|null $now    Time (tests).
 */
function blindpig_log_hit( $ip, $route, $result, $why, $now = null ) {
	$now   = null === $now ? time() : (int) $now;
	$route = substr( blindpig_norm_route( $route ), 0, 120 );
	$ip    = false !== blindpig_ip_bin( $ip ) ? (string) $ip : 'unknown';
	$log   = get_option( 'blindpig_log', null );
	$isnew = ! is_array( $log );
	$log   = $isnew ? array() : $log;
	$e     = ( isset( $log['e'] ) && is_array( $log['e'] ) ) ? $log['e'] : array();
	$last  = ( isset( $log['last'] ) && is_array( $log['last'] ) ) ? $log['last'] : array();
	$sig   = substr( md5( $ip . '|' . $route . '|' . $result ), 0, 12 );
	if ( isset( $last[ $sig ] ) && $now - (int) $last[ $sig ] < 60 ) {
		return false; // Same visitor, same door, same answer within a minute: already logged.
	}
	$recent = 0;
	foreach ( $last as $k => $t ) {
		if ( $now - (int) $t >= 60 ) {
			unset( $last[ $k ] );
		} else {
			++$recent;
		}
	}
	if ( $recent >= 30 ) {
		return false; // Flood guard: at most 30 writes a minute.
	}
	$last[ $sig ] = $now;
	$e[]          = array( $now, $ip, $route, $result, substr( (string) $why, 0, 80 ) );
	if ( count( $e ) > 200 ) {
		$e = array_slice( $e, -200 );
	}
	$col                  = 'blocked' === $result ? 0 : 1;
	$hours                = ( isset( $log['h'] ) && is_array( $log['h'] ) ) ? $log['h'] : array();
	$days                 = ( isset( $log['d'] ) && is_array( $log['d'] ) ) ? $log['d'] : array();
	$hk                   = gmdate( 'YmdH', $now );
	$dk                   = gmdate( 'Ymd', $now );
	$hours[ $hk ]         = isset( $hours[ $hk ] ) ? $hours[ $hk ] : array( 0, 0 );
	$days[ $dk ]          = isset( $days[ $dk ] ) ? $days[ $dk ] : array( 0, 0 );
	$hours[ $hk ][ $col ] = (int) $hours[ $hk ][ $col ] + 1;
	$days[ $dk ][ $col ]  = (int) $days[ $dk ][ $col ] + 1;
	foreach ( array_keys( $hours ) as $k ) {
		if ( (string) $k < gmdate( 'YmdH', $now - 48 * 3600 ) ) {
			unset( $hours[ $k ] );
		}
	}
	foreach ( array_keys( $days ) as $k ) {
		if ( (string) $k < gmdate( 'Ymd', $now - 30 * 86400 ) ) {
			unset( $days[ $k ] );
		}
	}
	$log = array(
		'e'    => $e,
		'last' => $last,
		'h'    => $hours,
		'd'    => $days,
	);
	if ( $isnew ) {
		add_option( 'blindpig_log', $log, '', false );
	} else {
		update_option( 'blindpig_log', $log, false );
	}
	return true;
}

/**
 * Counts for the last 24 hours: array( blocked, allowed ).
 *
 * @param int|null $now Time (tests).
 */
function blindpig_log_24h( $now = null ) {
	$now  = null === $now ? time() : (int) $now;
	$log  = get_option( 'blindpig_log', array() );
	$out  = array( 0, 0 );
	$from = gmdate( 'YmdH', $now - 23 * 3600 );
	if ( is_array( $log ) && isset( $log['h'] ) && is_array( $log['h'] ) ) {
		foreach ( $log['h'] as $k => $c ) {
			if ( (string) $k >= $from && is_array( $c ) ) {
				$out[0] += (int) ( $c[0] ?? 0 );
				$out[1] += (int) ( $c[1] ?? 0 );
			}
		}
	}
	return $out;
}

/**
 * Remember which addresses still knock with the old X-Speakeasy-Key header, so the owner can update those apps.
 * One small non-autoloaded option: at most 20 addresses, each written at most once an hour. No keys are recorded.
 *
 * @param string   $ip  Client IP.
 * @param int|null $now Time (tests).
 * @return bool True if it was written.
 */
function blindpig_note_legacy( $ip, $now = null ) {
	$now  = null === $now ? time() : (int) $now;
	$ip   = false !== blindpig_ip_bin( $ip ) ? (string) $ip : 'unknown';
	$seen = get_option( 'blindpig_legacy', null );
	$new  = ! is_array( $seen );
	$seen = $new ? array() : $seen;
	if ( isset( $seen[ $ip ] ) && is_array( $seen[ $ip ] ) && $now - (int) ( $seen[ $ip ][1] ?? 0 ) < 3600 ) {
		return false;
	}
	$first       = isset( $seen[ $ip ][0] ) ? (int) $seen[ $ip ][0] : $now;
	$count       = isset( $seen[ $ip ][2] ) ? (int) $seen[ $ip ][2] : 0;
	$seen[ $ip ] = array( $first, $now, $count + 1 );
	if ( count( $seen ) > 20 ) {
		uasort(
			$seen,
			function ( $a, $b ) {
				return (int) $b[1] - (int) $a[1];
			}
		);
		$seen = array_slice( $seen, 0, 20, true );
	}
	if ( $new ) {
		add_option( 'blindpig_legacy', $seen, '', false );
	} else {
		update_option( 'blindpig_legacy', $seen, false );
	}
	return true;
}

/**
 * True when an option row exists. These options are arrays, never a stored false.
 *
 * @param string $name Option name.
 */
function blindpig_option_exists( $name ) {
	if ( ! function_exists( 'get_option' ) ) {
		return false;
	}
	return false !== get_option( $name, false );
}

/**
 * Remember that the owner has turned protection on, and show the dismissible "Cloak is on" notice once.
 */
function blindpig_clear_setup_pending() {
	$state                  = blindpig_state();
	$state['setup_pending'] = false;
	if ( empty( $state['on_notice_dismissed'] ) ) {
		$state['on_notice'] = true;
	}
	update_option( 'blindpig_state', $state, false );
}

/**
 * Version check on every load, including a file update that never fires the activation hook.
 * A site already on this version is left alone, so deactivate + reactivate does not pause it.
 * A brand-new site (no settings, no key, no older version) is stored as paused.
 * Any older Cloak data keeps its effective on/off value. A pre-4.0.8 site with no settings row
 * was protected, because a missing "on" meant on, so this writes on = true.
 */
function blindpig_maybe_upgrade() {
	if ( ! function_exists( 'get_option' ) || ! function_exists( 'update_option' ) ) {
		return;
	}
	$state  = blindpig_state();
	$stored = isset( $state['version'] ) ? (string) $state['version'] : '';
	if ( BLINDPIG_VERSION === $stored ) {
		return;
	}

	if ( '' === $stored && ! function_exists( 'blindpig_admin_migrate_speakeasy' ) ) {
		$bring = blindpig_option_exists( 'speakeasy_mcp_settings' ) || blindpig_option_exists( 'speakeasy_mcp_key' ) || blindpig_option_exists( 'speakeasy_mcp_state' );
		if ( $bring && is_readable( __DIR__ . '/includes/admin.php' ) ) {
			require_once __DIR__ . '/includes/admin.php';
		}
	}
	if ( '' === $stored && function_exists( 'blindpig_admin_migrate_speakeasy' ) ) {
		$state = blindpig_admin_migrate_speakeasy( $state );
	}

	$existing = '' !== $stored
		|| blindpig_option_exists( 'blindpig_settings' )
		|| blindpig_option_exists( 'blindpig_key' )
		|| blindpig_option_exists( 'blindpig_log' )
		|| blindpig_option_exists( 'blindpig_legacy' )
		|| blindpig_option_exists( 'blindpig_ranges' )
		|| ! empty( $state['migrated_from'] );

	if ( ! $existing ) {
		update_option( 'blindpig_settings', array( 'on' => false ), true );
		$state['setup_pending'] = true;
		$state['on_notice']     = false;
		if ( ! isset( $state['wizard'] ) ) {
			$state['wizard'] = 'pending';
		}
	} else {
		$settings = get_option( 'blindpig_settings', false );
		if ( ! is_array( $settings ) ) {
			update_option( 'blindpig_settings', array( 'on' => true ), true );
		} elseif ( ! array_key_exists( 'on', $settings ) ) {
			$settings['on'] = true;
			update_option( 'blindpig_settings', $settings, true );
		}
		$now   = get_option( 'blindpig_settings', array() );
		$is_on = is_array( $now ) && array_key_exists( 'on', $now ) ? ! empty( $now['on'] ) : true;
		if ( $is_on && ! array_key_exists( 'on_notice', $state ) ) {
			$state['on_notice'] = true;
		}
	}

	if ( ! isset( $state['first'] ) ) {
		$state['first'] = time();
	}
	$state['version'] = BLINDPIG_VERSION;
	update_option( 'blindpig_state', $state, false );
}

blindpig_maybe_upgrade();

// Settings screen (admin only; nothing extra loads on the front end or REST path).
if ( function_exists( 'is_admin' ) && is_admin() && is_readable( __DIR__ . '/includes/admin.php' ) && ! function_exists( 'blindpig_admin_menu' ) ) {
	require_once __DIR__ . '/includes/admin.php';
}
