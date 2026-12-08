<?php
/**
 * Cloak settings screen: validation, saving, door scan, key status and the quick check.
 *
 * @package Clearcomet_Cloak_For_MCP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Clean an IP or CIDR. Returns the normalised form, or a WP_Error with a plain-language reason.
 *
 * @param string $raw Input.
 * @return string|WP_Error
 */
function blindpig_admin_clean_cidr( $raw ) {
	$raw   = strtolower( trim( (string) $raw ) );
	$parts = explode( '/', $raw, 2 );
	if ( '' === $raw || false === filter_var( $parts[0], FILTER_VALIDATE_IP ) ) {
		return new WP_Error( 'blindpig_cidr', __( 'That doesn’t look like an IP address. Use something like 198.51.100.24 or 2001:db8::/48.', 'clearcomet-cloak-for-mcp' ) );
	}
	$ip   = inet_ntop( inet_pton( $parts[0] ) );
	$v6   = false !== strpos( $ip, ':' );
	$max  = $v6 ? 128 : 32;
	$bits = isset( $parts[1] ) ? $parts[1] : '';
	if ( '' !== $bits && ( ! ctype_digit( $bits ) || (int) $bits > $max ) ) {
		return new WP_Error( 'blindpig_cidr', __( 'The part after the slash must be a number of bits (0–32 for IPv4, 0–128 for IPv6).', 'clearcomet-cloak-for-mcp' ) );
	}
	if ( '' !== $bits && (int) $bits < ( $v6 ? 16 : 8 ) ) {
		return new WP_Error( 'blindpig_cidr', __( 'That range is too big: it would let in a large part of the internet.', 'clearcomet-cloak-for-mcp' ) );
	}
	if ( '' === $bits || (int) $bits === $max ) {
		return $ip;
	}
	return $ip . '/' . (int) $bits;
}

/**
 * Clean label.
 *
 * @param string $raw Input.
 */
function blindpig_admin_clean_label( $raw ) {
	$label = sanitize_text_field( (string) $raw );
	return function_exists( 'mb_substr' ) ? mb_substr( $label, 0, 60 ) : substr( $label, 0, 60 );
}

/**
 * Clean a door prefix (a REST route prefix), or WP_Error.
 *
 * @param string $raw Input.
 * @return string|WP_Error
 */
function blindpig_admin_clean_prefix( $raw ) {
	$p = blindpig_norm_route( preg_replace( '#^.*?/wp-json#i', '', trim( (string) $raw ) ) );
	if ( '/' === $p || strlen( $p ) > 100 || ! preg_match( '#^/[a-z0-9_\-./]+$#', $p ) || false !== strpos( $p, '..' ) ) {
		return new WP_Error( 'blindpig_prefix', __( 'Use a REST route prefix such as /astra/v1/mcp.', 'clearcomet-cloak-for-mcp' ) );
	}
	foreach ( array( '/wp/v2', '/batch/v1', '/oembed/1.0', '/wp-site-health/v1', '/wp-block-editor/v1' ) as $core ) {
		if ( $p === $core || 0 === strpos( $core . '/', $p . '/' ) || 0 === strpos( $p, $core . '/' ) ) {
			return new WP_Error( 'blindpig_prefix', __( 'That route belongs to WordPress itself and can’t be hidden.', 'clearcomet-cloak-for-mcp' ) );
		}
	}
	return $p;
}

/**
 * Sanitise a whole settings array (used for every save and for imports). Unknown keys are dropped.
 *
 * @param mixed $in Raw settings.
 * @return array
 */
function blindpig_admin_sanitize_settings( $in ) {
	$in  = is_array( $in ) ? $in : array();
	$out = array();
	if ( array_key_exists( 'on', $in ) ) {
		$out['on'] = (bool) $in['on'];
	}
	if ( isset( $in['modes'] ) && is_array( $in['modes'] ) ) {
		foreach ( $in['modes'] as $prefix => $mode ) {
			$p = blindpig_admin_clean_prefix( $prefix );
			if ( ! is_wp_error( $p ) && in_array( $mode, array( 'open', 'unlisted', 'lights_out' ), true ) && count( $out['modes'] ?? array() ) < 50 ) {
				$out['modes'][ $p ] = $mode;
			}
		}
	}
	if ( isset( $in['guests'] ) && is_array( $in['guests'] ) ) {
		$out['guests'] = array(); // Kept even when empty, so a removed default guest stays removed.
		$seen          = array();
		foreach ( $in['guests'] as $g ) {
			if ( ! is_array( $g ) || ! isset( $g['cidr'] ) ) {
				continue;
			}
			$c = blindpig_admin_clean_cidr( $g['cidr'] );
			if ( is_wp_error( $c ) || isset( $seen[ $c ] ) || count( $seen ) >= 100 ) {
				continue;
			}
			$seen[ $c ]      = true;
			$out['guests'][] = array(
				'cidr'  => $c,
				'label' => blindpig_admin_clean_label( $g['label'] ?? '' ),
				'on'    => ! isset( $g['on'] ) || (bool) $g['on'],
				'added' => isset( $g['added'] ) ? absint( $g['added'] ) : time(),
			);
			$preset          = blindpig_preset_for( $c );
			if ( '' !== $preset ) {
				$out['guests'][ count( $out['guests'] ) - 1 ]['preset'] = $preset;
			}
		}
	}
	if ( isset( $in['access'] ) && is_array( $in['access'] ) ) {
		foreach ( array( 'admins', 'editors', 'app_passwords' ) as $rule ) {
			if ( isset( $in['access'][ $rule ] ) ) {
				$out['access'][ $rule ] = (bool) $in['access'][ $rule ];
			}
		}
	}
	return $out;
}

/**
 * Save.
 *
 * @param array $settings Settings.
 */
function blindpig_admin_save( array $settings ) {
	update_option( 'blindpig_settings', blindpig_admin_sanitize_settings( $settings ), true );
}

/**
 * A new random key: 48 letters and digits.
 */
function blindpig_admin_new_key() {
	$chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';
	$key   = '';
	for ( $i = 0; $i < 48; $i++ ) {
		$key .= $chars[ random_int( 0, 61 ) ];
	}
	return $key;
}

/**
 * Save the knock key as a fingerprint only (salted HMAC-SHA256). The plain key is never stored, so it can't be shown
 * again later: the screen shows it once, right after it is made.
 *
 * @param string $key        New plain key ('' for none).
 * @param string $prev       Plain previous key that keeps working until $prev_until ('' for none).
 * @param int    $prev_until Grace end time.
 */
function blindpig_admin_store_key( $key, $prev = '', $prev_until = 0 ) {
	$data = array();
	if ( '' !== (string) $key ) {
		$data['hash'] = blindpig_hash_key( $key );
		$data['len']  = strlen( $key );
		$data['hint'] = substr( $key, -4 );
		$data['set']  = time();
	}
	if ( '' !== (string) $prev && (int) $prev_until > time() ) {
		$data['prev_hash']  = blindpig_hash_key( $prev );
		$data['prev_until'] = (int) $prev_until;
	}
	blindpig_admin_save_key_data( $data );
}

/**
 * Write the key option (fingerprints only), or delete it when empty.
 *
 * @param array $data hash, len, hint, set, prev_hash, prev_until.
 */
function blindpig_admin_save_key_data( array $data ) {
	if ( empty( $data['hash'] ) && empty( $data['prev_hash'] ) ) {
		delete_option( 'blindpig_key' );
		return;
	}
	update_option( 'blindpig_key', $data, false ); // Not autoloaded: read only when someone knocks.
}

/**
 * Door prefix a registered route would belong to if it looks like an MCP/abilities door, else ''.
 *
 * @param string $route REST route.
 */
function blindpig_admin_candidate_prefix( $route ) {
	$n = blindpig_norm_route( $route );
	if ( '/mcp' === $n || 0 === strpos( $n, '/mcp/' ) ) {
		return '/mcp';
	}
	if ( preg_match( '#^/wp-abilities/v\d+#', $n, $m ) ) {
		return $m[0];
	}
	if ( preg_match( '#^(/[a-z0-9_\-./]*?/mcp)(/|$)#', $n, $m ) ) {
		return $m[1];
	}
	return '';
}

/**
 * Registered routes that look like doors, grouped by prefix.
 */
function blindpig_admin_scan() {
	$found = array();
	if ( ! function_exists( 'rest_get_server' ) ) {
		return $found;
	}
	$all = array_keys( rest_get_server()->get_routes() );
	foreach ( $all as $route ) {
		$p = blindpig_admin_candidate_prefix( $route );
		if ( '' !== $p && count( $found[ $p ] ?? array() ) < 12 ) {
			$found[ $p ][] = $route;
		}
	}
	// A configured door inside a found group (e.g. /mcp/mcp-oauth-server) gets its own row.
	foreach ( array_keys( blindpig_doors() ) as $door ) {
		$door = blindpig_norm_route( $door );
		if ( isset( $found[ $door ] ) ) {
			continue;
		}
		foreach ( $all as $r ) {
			$nr = blindpig_norm_route( $r );
			if ( $nr === $door || 0 === strpos( $nr, $door . '/' ) ) {
				$found[ $door ][] = $r;
			}
		}
	}
	return $found;
}

/**
 * Friendly name and owner for a door.
 *
 * @param string $prefix Door prefix.
 */
function blindpig_admin_door_names( $prefix ) {
	$known = array(
		'/mcp'                  => array( __( 'Site AI connection', 'clearcomet-cloak-for-mcp' ), __( 'MCP Adapter plugin', 'clearcomet-cloak-for-mcp' ) ),
		'/mcp/mcp-oauth-server' => array( __( 'AI sign-in (MCP OAuth)', 'clearcomet-cloak-for-mcp' ), __( 'MCP OAuth plugin', 'clearcomet-cloak-for-mcp' ) ),
		'/wp-abilities/v1'      => array( __( 'Site abilities', 'clearcomet-cloak-for-mcp' ), __( 'WordPress core', 'clearcomet-cloak-for-mcp' ) ),
		'/astra/v1/mcp'         => array( __( 'Astra design assistant', 'clearcomet-cloak-for-mcp' ), __( 'Astra theme', 'clearcomet-cloak-for-mcp' ) ),
	);
	if ( isset( $known[ $prefix ] ) ) {
		return $known[ $prefix ];
	}
	$ns = explode( '/', trim( $prefix, '/' ) );
	/* translators: %s: plugin or theme slug guessed from the route, e.g. "acme". */
	return array( $prefix, sprintf( __( '%s (plugin or theme)', 'clearcomet-cloak-for-mcp' ), $ns[0] ) );
}

/**
 * Every door to show: configured doors plus detected ones that aren't covered yet.
 *
 * @return array[] prefix, name, by, mode, src (wpconfig|default|settings|detected), locked, changed, routes, present.
 */
function blindpig_admin_door_rows() {
	$found    = blindpig_admin_scan();
	$doors    = blindpig_doors();
	$defaults = array();
	foreach ( blindpig_base_doors() as $p => $m ) {
		$defaults[ blindpig_norm_route( $p ) ] = blindpig_mode( $m );
	}
	$from_wpc = array();
	foreach ( array_keys( blindpig_const_modes() ) as $p ) {
		$from_wpc[] = blindpig_norm_route( $p );
	}
	$rows = array();
	foreach ( $doors as $p => $mode ) {
		$n   = blindpig_norm_route( $p );
		$src = 'settings';
		if ( isset( $defaults[ $n ] ) ) {
			$src = in_array( $n, $from_wpc, true ) ? 'wpconfig' : 'default';
		}
		$names      = blindpig_admin_door_names( $n );
		$rows[ $n ] = array(
			'prefix'  => $n,
			'name'    => $names[0],
			'by'      => $names[1],
			'mode'    => blindpig_mode( $mode ),
			'src'     => $src,
			'locked'  => 'wpconfig' === $src,
			'changed' => isset( $defaults[ $n ] ) && blindpig_mode( $mode ) !== $defaults[ $n ],
			'routes'  => array(),
			'present' => false,
		);
	}
	foreach ( $found as $p => $routes ) {
		if ( ! isset( $rows[ $p ] ) ) {
			$covered = blindpig_door_config( $p );
			if ( $covered && isset( $rows[ $covered[0] ] ) ) {
				$rows[ $covered[0] ]['routes']  = array_values( array_unique( array_merge( $rows[ $covered[0] ]['routes'], $routes ) ) );
				$rows[ $covered[0] ]['present'] = true;
				continue;
			}
			$names      = blindpig_admin_door_names( $p );
			$rows[ $p ] = array(
				'prefix'  => $p,
				'name'    => $names[0],
				'by'      => $names[1],
				'mode'    => 'open',
				'src'     => 'detected',
				'locked'  => false,
				'changed' => false,
				'routes'  => array(),
				'present' => true,
			);
		}
		$rows[ $p ]['routes']  = array_values( array_unique( array_merge( $rows[ $p ]['routes'], $routes ) ) );
		$rows[ $p ]['present'] = true;
	}
	return array_values( $rows );
}

/**
 * The route a live check should visit for a door: its first plain (non-pattern) route.
 *
 * @param array $row One door row.
 */
function blindpig_admin_probe_route( array $row ) {
	foreach ( array( true, false ) as $skip_index ) {
		foreach ( $row['routes'] as $r ) {
			if ( false === strpos( $r, '(' ) && ( ! $skip_index || blindpig_norm_route( $r ) !== $row['prefix'] ) ) {
				return $r;
			}
		}
	}
	return '';
}

/**
 * Key status for the screen. Never includes the key itself.
 */
function blindpig_admin_key_info() {
	$keys = blindpig_settings_keys();
	$wpc  = blindpig_wpconfig_key();
	return array(
		'wpc_exists'    => '' !== $wpc,
		'wpc_len'       => strlen( $wpc ),
		'wpc_name'      => blindpig_const_name( 'KEY' ),
		'settings_live' => '' !== $keys['hash'],
		'settings_len'  => $keys['len'],
		'settings_hint' => $keys['hint'],
		'prev_until'    => '' !== $keys['prev_hash'] ? $keys['prev_until'] : 0,
		'any'           => blindpig_has_live_key(),
	);
}

/**
 * True if a pasted key is acceptable: 20 to 200 characters from A-Z, a-z, 0-9, underscore and hyphen.
 *
 * @param string $key Knock the visitor sends ('' for none).
 */
function blindpig_admin_valid_own_key( $key ) {
	return is_string( $key ) && 1 === preg_match( '/^[A-Za-z0-9_-]{20,200}$/', $key );
}

/**
 * Guest decision for a pretend visitor, using the real rules (no login involved).
 *
 * @param string $ip  Visitor IP.
 * @param string $key Knock they send ('' for none).
 * @return string Reason, or '' for a stranger.
 */
function blindpig_admin_simulate( $ip, $key = '' ) {
	if ( '' !== $key && '' !== blindpig_knock_match( $key ) ) {
		return 'key';
	}
	foreach ( blindpig_guest_entries() as $g ) {
		if ( $g['on'] && blindpig_ip_in_cidr( $ip, $g['cidr'] ) ) {
			return 'guest:' . $g['label'];
		}
	}
	return '';
}

/**
 * Build one check result.
 *
 * @param bool|null $ok True, false or null (information).
 * @param string    $text Plain-language result.
 * @param string    $detail Technical detail.
 */
function blindpig_admin_result( $ok, $text, $detail ) {
	return array(
		'ok'     => $ok,
		'text'   => $text,
		'detail' => $detail,
	);
}

/**
 * Run the quick check with the real decision rules, plus (optionally) one real loopback request.
 *
 * @param bool $live Also make a real loopback request.
 * @return array[] Each: ok (true|false|null), text (plain words), detail (technical words).
 */
function blindpig_admin_check( $live = true ) {
	$out     = array();
	$rows    = blindpig_admin_door_rows();
	$present = array_filter(
		$rows,
		function ( $r ) {
			return $r['present'];
		}
	);
	$hidden  = array_filter(
		$present,
		function ( $r ) {
			return 'lights_out' === $r['mode'];
		}
	);
	$visible = array_filter(
		$present,
		function ( $r ) {
			return 'open' === $r['mode'];
		}
	);
	if ( blindpig_paused() && ! array_key_exists( 'on', blindpig_settings() ) && ! blindpig_disabled() ) {
		$out[] = blindpig_admin_result( false, __( 'Protection is off', 'clearcomet-cloak-for-mcp' ), __( 'No doors are hidden. Turn the switch on when you want the 404 back.', 'clearcomet-cloak-for-mcp' ) );
	} elseif ( blindpig_paused() ) {
		$out[] = blindpig_admin_result( false, __( 'Paused: hidden routes answer normally right now', 'clearcomet-cloak-for-mcp' ), __( 'The master switch is paused (or CLOAK_DISABLED is set); no doors are hidden.', 'clearcomet-cloak-for-mcp' ) );
	} elseif ( array() === $present ) {
		$out[] = blindpig_admin_result( null, __( 'No AI connections found on this site yet', 'clearcomet-cloak-for-mcp' ), __( 'No registered routes look like MCP or abilities doors.', 'clearcomet-cloak-for-mcp' ) );
	} elseif ( '' !== blindpig_admin_simulate( '203.0.113.9', 'not-the-key-0000000000000000' ) ) {
		$out[] = blindpig_admin_result( false, __( 'Strangers get in: your guest list is too wide', 'clearcomet-cloak-for-mcp' ), __( 'Test address 203.0.113.9 with a wrong key matched the guest list.', 'clearcomet-cloak-for-mcp' ) );
	} elseif ( array() !== $visible ) {
		/* translators: %s: list of connection names. */
		$out[] = blindpig_admin_result( false, sprintf( __( 'Strangers can still see: %s', 'clearcomet-cloak-for-mcp' ), implode( ', ', wp_list_pluck( $visible, 'name' ) ) ), __( 'These doors are set to Open.', 'clearcomet-cloak-for-mcp' ) );
	} elseif ( count( $hidden ) < count( $present ) ) {
		$out[] = blindpig_admin_result( true, __( 'Unlisted doors stay off the index ✓', 'clearcomet-cloak-for-mcp' ), __( 'Some doors are Unlisted: gone from /wp-json/, but the address itself answers, so an OAuth client can see 401 instead of 404.', 'clearcomet-cloak-for-mcp' ) );
	} else {
		$out[] = blindpig_admin_result( true, __( 'Lights-out doors answer 404 ✓', 'clearcomet-cloak-for-mcp' ), __( 'Test address 203.0.113.9 with a wrong key is not a guest, so every lights-out door gets rest_no_route 404. .well-known OAuth files are not hidden.', 'clearcomet-cloak-for-mcp' ) );
	}
	$out[] = blindpig_has_live_key()
		? blindpig_admin_result( true, __( 'Your secret key is set ✓', 'clearcomet-cloak-for-mcp' ), __( 'Apps that send it in the X-Cloak-Key header get through. Only a fingerprint of the key is stored, so the check can’t try the key itself.', 'clearcomet-cloak-for-mcp' ) )
		: blindpig_admin_result( null, __( 'No secret key yet, so apps elsewhere can’t knock', 'clearcomet-cloak-for-mcp' ), __( 'No live X-Cloak-Key.', 'clearcomet-cloak-for-mcp' ) );
	if ( $live ) {
		$out[] = blindpig_admin_loopback( $hidden );
	}
	return $out;
}

/**
 * An address inside a range, for checks (IPv4: network address + 10).
 *
 * @param string $cidr IP or CIDR.
 */
function blindpig_admin_sample_ip( $cidr ) {
	$net = explode( '/', $cidr )[0];
	$bin = blindpig_ip_bin( $net );
	if ( false === $bin || 4 !== strlen( $bin ) ) {
		return $net;
	}
	return long2ip( ( ip2long( $net ) + 10 ) & 0xFFFFFFFF );
}

/**
 * A real request to one hidden door from this server, with no key, cookie or password. Expect WordPress's own 404.
 *
 * @param array $hidden Hidden door rows.
 */
function blindpig_admin_loopback( array $hidden ) {
	$route = '';
	foreach ( $hidden as $row ) {
		$route = blindpig_admin_probe_route( $row );
		if ( '' !== $route ) {
			break;
		}
	}
	if ( blindpig_paused() || '' === $route ) {
		return blindpig_admin_result( null, __( 'Live visit skipped: nothing is hidden right now', 'clearcomet-cloak-for-mcp' ), __( 'No lights-out door with a plain route to visit.', 'clearcomet-cloak-for-mcp' ) );
	}
	$url  = rest_url( ltrim( $route, '/' ) );
	$resp = wp_remote_get(
		$url,
		array(
			'timeout'     => 8,
			'redirection' => 0,
			'headers'     => array( 'Accept' => 'application/json' ),
			'cookies'     => array(),
		)
	);
	if ( is_wp_error( $resp ) ) {
		/* translators: %s: error message. */
		$text = sprintf( __( 'Couldn’t make a live visit from this server (%s). The results above use Cloak’s real rules.', 'clearcomet-cloak-for-mcp' ), $resp->get_error_message() );
		/* translators: %s: URL. */
		return blindpig_admin_result( null, $text, sprintf( __( 'Loopback GET %s failed.', 'clearcomet-cloak-for-mcp' ), $url ) );
	}
	$code = (int) wp_remote_retrieve_response_code( $resp );
	$body = (string) wp_remote_retrieve_body( $resp );
	if ( 404 === $code && false !== strpos( $body, 'rest_no_route' ) ) {
		/* translators: %s: URL. */
		return blindpig_admin_result( true, __( 'A real visit with no key got “not found” ✓', 'clearcomet-cloak-for-mcp' ), sprintf( __( 'Loopback GET %s with no key, cookie or password: 404 rest_no_route.', 'clearcomet-cloak-for-mcp' ), $url ) );
	}
	/* translators: %d: HTTP status code. */
	$text = sprintf( __( 'A real visit from this server got HTTP %d instead of “not found”', 'clearcomet-cloak-for-mcp' ), $code );
	/* translators: %s: URL. */
	return blindpig_admin_result( false, $text, sprintf( __( 'Loopback GET %s. Expected if this server’s own address is on your guest list; otherwise check caching or security plugins.', 'clearcomet-cloak-for-mcp' ), $url ) );
}

/**
 * Export: the settings-screen choices only. Never any key.
 */
function blindpig_admin_export() {
	$s = blindpig_admin_sanitize_settings( blindpig_settings() );
	return array(
		'plugin'   => 'clearcomet-cloak-for-mcp',
		'version'  => BLINDPIG_VERSION,
		'exported' => gmdate( 'c' ),
		'site'     => home_url( '/' ),
		'note'     => 'Keys are never exported. wp-config.php overrides are not included.',
		'settings' => $s,
	);
}

/** Cloudflare's official, public, no-login IP list endpoint (JSON: result.ipv4_cidrs and result.ipv6_cidrs). */
const BLINDPIG_CF_API_URL = 'https://api.cloudflare.com/client/v4/ips';

/**
 * Parse one Cloudflare list. Every line must be a valid range; anything odd rejects the whole list.
 *
 * @param string $body   Response body.
 * @param bool   $is_v6  Expect IPv6.
 * @return string[]|WP_Error
 */
function blindpig_admin_parse_ranges( $body, $is_v6 ) {
	$out = array();
	foreach ( preg_split( '/\r\n|\r|\n/', trim( (string) $body ) ) as $line ) {
		$line = trim( $line );
		if ( '' === $line ) {
			continue;
		}
		$c = blindpig_admin_clean_cidr( $line );
		if ( is_wp_error( $c ) || false === strpos( $c, '/' ) || ( false !== strpos( $c, ':' ) ) !== $is_v6 ) {
			return new WP_Error( 'blindpig_ranges', __( 'Cloudflare’s list didn’t look right, so the current list was kept.', 'clearcomet-cloak-for-mcp' ) );
		}
		$out[] = $c;
	}
	if ( count( $out ) < 3 || count( $out ) > 100 ) {
		return new WP_Error( 'blindpig_ranges', __( 'Cloudflare’s list didn’t look right, so the current list was kept.', 'clearcomet-cloak-for-mcp' ) );
	}
	return $out;
}

/**
 * Fetch Cloudflare's current ranges (certificate checked as normal) and keep them in option blindpig_ranges.
 * On any failure the list in use stays as it was (a refreshed list, or the bundled one).
 *
 * @return true|WP_Error
 */
function blindpig_admin_refresh_ranges() {
	$bad  = new WP_Error( 'blindpig_ranges', __( 'Cloudflare’s list didn’t look right, so the current list was kept.', 'clearcomet-cloak-for-mcp' ) );
	$resp = wp_remote_get(
		BLINDPIG_CF_API_URL,
		array(
			'timeout'     => 10,
			'redirection' => 2,
		)
	);
	if ( is_wp_error( $resp ) ) {
		/* translators: %s: error message. */
		return new WP_Error( 'blindpig_ranges', sprintf( __( 'Couldn’t reach Cloudflare (%s), so the current list was kept.', 'clearcomet-cloak-for-mcp' ), $resp->get_error_message() ) );
	}
	if ( 200 !== (int) wp_remote_retrieve_response_code( $resp ) ) {
		/* translators: %d: HTTP status code. */
		return new WP_Error( 'blindpig_ranges', sprintf( __( 'Cloudflare answered HTTP %d, so the current list was kept.', 'clearcomet-cloak-for-mcp' ), (int) wp_remote_retrieve_response_code( $resp ) ) );
	}
	$json = json_decode( (string) wp_remote_retrieve_body( $resp ), true );
	if ( ! is_array( $json ) || empty( $json['success'] ) || ! isset( $json['result']['ipv4_cidrs'], $json['result']['ipv6_cidrs'] ) || ! is_array( $json['result']['ipv4_cidrs'] ) || ! is_array( $json['result']['ipv6_cidrs'] ) ) {
		return $bad;
	}
	$all = array();
	foreach ( array(
		'ipv4_cidrs' => false,
		'ipv6_cidrs' => true,
	) as $field => $is_v6 ) {
		$lines = array_filter( $json['result'][ $field ], 'is_string' );
		if ( count( $lines ) !== count( $json['result'][ $field ] ) ) {
			return $bad;
		}
		$ranges = blindpig_admin_parse_ranges( implode( "\n", $lines ), $is_v6 );
		if ( is_wp_error( $ranges ) ) {
			return $ranges;
		}
		$all = array_merge( $all, $ranges );
	}
	update_option(
		'blindpig_ranges',
		array(
			'cf'      => $all,
			'fetched' => time(),
		),
		true
	);
	return true;
}
