<?php
/**
 * Cloak settings screen: AJAX actions. Every action checks manage_options and the nonce first.
 *
 * @package Clearcomet_Cloak_For_MCP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Read one POST field, sanitised. Only called after the nonce check in blindpig_admin_ajax().
 *
 * @param string $name Field name.
 */
function blindpig_admin_arg( $name ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in blindpig_admin_ajax() before any call.
	return isset( $_POST[ $name ] ) ? sanitize_text_field( wp_unslash( $_POST[ $name ] ) ) : '';
}

/**
 * Fail.
 *
 * @param string $msg Message to show.
 */
function blindpig_admin_fail( $msg ) {
	wp_send_json_error( array( 'msg' => $msg ) );
}

/**
 * Ajax.
 */
function blindpig_admin_ajax() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'msg' => __( 'You are not allowed to do that.', 'clearcomet-cloak-for-mcp' ) ), 403 );
	}
	check_ajax_referer( 'cloak', 'nonce' );
	$op = sanitize_key( blindpig_admin_arg( 'op' ) );
	$s  = blindpig_settings();
	if ( ! isset( $s['guests'] ) || ! is_array( $s['guests'] ) ) {
		$s['guests'] = blindpig_default_guests(); // Fresh install: start from the default guest list.
	}
	$msg   = __( 'Saved.', 'clearcomet-cloak-for-mcp' );
	$extra = array();
	switch ( $op ) {
		case 'pause':
			if ( blindpig_disabled() ) {
				/* translators: %s: constant name, e.g. CLOAK_DISABLED. */
				blindpig_admin_fail( sprintf( __( '%s is set in wp-config.php, so Cloak stays paused.', 'clearcomet-cloak-for-mcp' ), blindpig_const_name( 'DISABLED' ) ) );
			}
			$s['on'] = '1' !== blindpig_admin_arg( 'paused' );
			blindpig_admin_save( $s );
			if ( $s['on'] ) {
				blindpig_clear_setup_pending();
			}
			$msg = $s['on'] ? __( 'Door shut. Your connections are hidden.', 'clearcomet-cloak-for-mcp' ) : __( 'Paused. Your connections are visible.', 'clearcomet-cloak-for-mcp' );
			break;

		case 'door_mode':
		case 'door_add':
			$p    = blindpig_admin_clean_prefix( blindpig_admin_arg( 'prefix' ) );
			$mode = blindpig_admin_arg( 'mode' );
			if ( is_wp_error( $p ) ) {
				blindpig_admin_fail( $p->get_error_message() );
			}
			if ( ! in_array( $mode, array( 'open', 'unlisted', 'lights_out' ), true ) ) {
				blindpig_admin_fail( __( 'Unknown mode.', 'clearcomet-cloak-for-mcp' ) );
			}
			foreach ( blindpig_admin_door_rows() as $row ) {
				if ( $row['prefix'] === $p && $row['locked'] ) {
					blindpig_admin_fail( __( 'This door is set in wp-config.php, so it can’t be changed here.', 'clearcomet-cloak-for-mcp' ) );
				}
			}
			$s['modes']       = isset( $s['modes'] ) && is_array( $s['modes'] ) ? $s['modes'] : array();
			$s['modes'][ $p ] = $mode;
			blindpig_admin_save( $s );
			break;

		case 'door_reset':
			$p = blindpig_norm_route( blindpig_admin_arg( 'prefix' ) );
			if ( isset( $s['modes'][ $p ] ) ) {
				unset( $s['modes'][ $p ] );
				blindpig_admin_save( $s );
			}
			break;

		case 'guest_add':
			$c = blindpig_admin_clean_cidr( blindpig_admin_arg( 'cidr' ) );
			if ( is_wp_error( $c ) ) {
				blindpig_admin_fail( $c->get_error_message() );
			}
			foreach ( blindpig_guest_entries() as $g ) {
				$k = blindpig_guest_key( $g['cidr'] );
				if ( in_array( $k, array( $c, $c . '/32', $c . '/128' ), true ) ) {
					blindpig_admin_fail( __( 'That address is already on the list.', 'clearcomet-cloak-for-mcp' ) );
				}
			}
			$label = blindpig_admin_clean_label( blindpig_admin_arg( 'label' ) );
			$s     = blindpig_admin_add_guest( $s, $c, $label );
			blindpig_admin_save( $s );
			/* translators: %s: helper name. */
			$msg = sprintf( __( '%s can get in now.', 'clearcomet-cloak-for-mcp' ), '' !== $label ? $label : $c );
			break;

		case 'preset_add':
			$id = blindpig_admin_arg( 'preset' );
			if ( ! array_key_exists( $id, blindpig_presets() ) ) {
				blindpig_admin_fail( __( 'Unknown preset.', 'clearcomet-cloak-for-mcp' ) );
			}
			$s   = blindpig_admin_add_preset( $s, $id );
			$msg = sprintf(
				/* translators: %s: preset name, e.g. Anthropic outbound. */
				__( '%s can get in now.', 'clearcomet-cloak-for-mcp' ),
				blindpig_presets()[ $id ]['label']
			);
			blindpig_admin_save( $s );
			break;

		case 'guest_toggle':
		case 'guest_remove':
			$s = blindpig_admin_guest_change( $s, $op, blindpig_guest_key( blindpig_admin_arg( 'cidr' ) ), '1' === blindpig_admin_arg( 'on' ) );
			blindpig_admin_save( $s );
			break;

		case 'access':
			$rule = blindpig_admin_arg( 'rule' );
			if ( ! in_array( $rule, array( 'admins', 'editors', 'app_passwords' ), true ) ) {
				blindpig_admin_fail( __( 'Unknown rule.', 'clearcomet-cloak-for-mcp' ) );
			}
			$s['access']          = isset( $s['access'] ) && is_array( $s['access'] ) ? $s['access'] : array();
			$s['access'][ $rule ] = '1' === blindpig_admin_arg( 'on' );
			blindpig_admin_save( $s );
			break;

		case 'key_generate':
		case 'key_rotate':
		case 'key_home': // Home "Make a key for an app": rotate if there is a key made here, else generate.
			$had    = '' !== blindpig_settings_keys()['hash'];
			$rotate = 'key_rotate' === $op || ( 'key_home' === $op && $had );
			// The new key is sent back this once so the owner can copy it. Only its fingerprint is stored.
			$extra['newKey'] = blindpig_admin_new_key_for( $rotate );
			$msg             = ( $rotate && $had ) ? __( 'New key made. The old key keeps working for 24 hours.', 'clearcomet-cloak-for-mcp' ) : ( $had ? __( 'New key made. The old key stopped working.', 'clearcomet-cloak-for-mcp' ) : __( 'New key made.', 'clearcomet-cloak-for-mcp' ) );
			break;

		case 'key_set': // "Use my own key".
			// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked above; validated against [A-Za-z0-9_-]{20,200} below.
			$own = isset( $_POST['key'] ) ? trim( (string) wp_unslash( $_POST['key'] ) ) : '';
			if ( ! blindpig_admin_valid_own_key( $own ) ) {
				blindpig_admin_fail( __( 'That key won’t work: use at least 20 characters, only letters, digits, “_” and “-”.', 'clearcomet-cloak-for-mcp' ) );
			}
			if ( '' !== blindpig_wpconfig_key() && hash_equals( blindpig_wpconfig_key(), $own ) ) {
				blindpig_admin_fail( __( 'That is already the key set in wp-config.php.', 'clearcomet-cloak-for-mcp' ) );
			}
			blindpig_admin_store_key( $own );
			unset( $own );
			$msg = __( 'Your own key is saved. Any previous key made here stopped working.', 'clearcomet-cloak-for-mcp' );
			break;

		case 'key_off':
			blindpig_admin_save_key_data( array() );
			$msg = blindpig_has_live_key()
				? __( 'Your key is off. The key in wp-config.php still works (it’s locked).', 'clearcomet-cloak-for-mcp' )
				: __( 'Secret key is off.', 'clearcomet-cloak-for-mcp' );
			break;

		case 'knock': // Home chip "Apps with your secret key".
			if ( '1' === blindpig_admin_arg( 'on' ) ) {
				if ( ! blindpig_has_live_key() ) {
					$extra['newKey'] = blindpig_admin_new_key_for( false );
				}
				$msg = __( 'Apps with your secret key can get in.', 'clearcomet-cloak-for-mcp' );
			} else {
				blindpig_admin_save_key_data( array() );
				$msg = blindpig_has_live_key()
					? __( 'Your key is off. The key in wp-config.php still works (it’s locked).', 'clearcomet-cloak-for-mcp' )
					: __( 'Secret key is off.', 'clearcomet-cloak-for-mcp' );
			}
			break;

		case 'ranges_refresh':
			$r = blindpig_admin_refresh_ranges();
			if ( is_wp_error( $r ) ) {
				blindpig_admin_fail( $r->get_error_message() );
			}
			$msg = __( 'Cloudflare’s address list is up to date.', 'clearcomet-cloak-for-mcp' );
			break;

		case 'ranges_reset':
			delete_option( 'blindpig_ranges' );
			$msg = __( 'Back to the Cloudflare list that came with the plugin.', 'clearcomet-cloak-for-mcp' );
			break;

		case 'check':
			$extra['results'] = blindpig_admin_check( true );
			$msg              = '';
			break;

		case 'scan':
			$msg = __( 'Scanned again.', 'clearcomet-cloak-for-mcp' );
			break;

		case 'log_clear':
			delete_option( 'blindpig_log' );
			$msg = __( 'Activity log cleared.', 'clearcomet-cloak-for-mcp' );
			break;

		case 'export':
			$extra['export'] = blindpig_admin_export();
			$msg             = __( 'Exported (no keys included).', 'clearcomet-cloak-for-mcp' );
			break;

		case 'import':
			// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput -- nonce checked above; decoded then run through blindpig_admin_sanitize_settings().
			$raw  = isset( $_POST['json'] ) ? wp_unslash( $_POST['json'] ) : '';
			$data = json_decode( (string) $raw, true );
			if ( ! is_array( $data ) || ! isset( $data['plugin'], $data['settings'] ) || ! in_array( $data['plugin'], array( 'clearcomet-cloak-for-mcp', 'clearcomet-cloak-for-mcp', 'speakeasy-mcp' ), true ) || ! is_array( $data['settings'] ) ) {
				blindpig_admin_fail( __( 'That isn’t a Cloak export file.', 'clearcomet-cloak-for-mcp' ) );
			}
			$in = $data['settings'];
			if ( array_key_exists( 'on', $s ) ) {
				$in['on'] = $s['on']; // Importing never switches protection on or off by itself.
			} else {
				unset( $in['on'] );
			}
			blindpig_admin_save( $in );
			$msg = __( 'Settings imported.', 'clearcomet-cloak-for-mcp' );
			break;

		case 'wizard_skip':
			$state           = blindpig_admin_state();
			$state['wizard'] = 'skipped';
			blindpig_admin_set_state( $state );
			$msg = __( 'Nothing changed. Protection stays as it is.', 'clearcomet-cloak-for-mcp' );
			break;

		case 'wizard_finish':
			$helper = null;
			$addr   = blindpig_admin_arg( 'helper_addr' );
			if ( '' !== $addr ) {
				$helper = blindpig_admin_clean_cidr( $addr );
				if ( is_wp_error( $helper ) ) {
					blindpig_admin_fail( $helper->get_error_message() );
				}
			}
			$s = blindpig_admin_wizard_apply( $s );
			if ( null !== $helper ) {
				$s = blindpig_admin_add_guest( $s, $helper, blindpig_admin_clean_label( blindpig_admin_arg( 'helper_name' ) ) );
			}
			blindpig_admin_save( $s );
			if ( '1' === blindpig_admin_arg( 'knock' ) && ! blindpig_has_live_key() ) {
				$extra['newKey'] = blindpig_admin_new_key_for( false ); // Shown once on the last wizard step.
			}
			blindpig_admin_wizard_done();
			$extra['results'] = blindpig_admin_check( true );
			$extra['hasKey']  = blindpig_has_live_key();
			$msg              = '';
			break;

		default:
			blindpig_admin_fail( __( 'Unknown action.', 'clearcomet-cloak-for-mcp' ) );
	}
	wp_send_json_success(
		array_merge(
			array(
				'msg'   => $msg,
				'parts' => blindpig_admin_parts(),
				'state' => blindpig_admin_js_state(),
			),
			$extra
		)
	);
}

/**
 * Switch a guest on/off or remove it. wp-config.php guests are locked.
 *
 * @param array  $s  Settings.
 * @param string $op guest_toggle|guest_remove.
 * @param string $c  Guest key.
 * @param bool   $on New state.
 */
function blindpig_admin_guest_change( array $s, $op, $c, $on ) {
	$entry = null;
	foreach ( blindpig_guest_entries() as $g ) {
		if ( blindpig_guest_key( $g['cidr'] ) === $c ) {
			$entry = $g;
		}
	}
	if ( ! $entry ) {
		blindpig_admin_fail( __( 'That helper isn’t on the list.', 'clearcomet-cloak-for-mcp' ) );
	}
	if ( $entry['locked'] ) {
		blindpig_admin_fail( __( 'This one is set in wp-config.php, so it can’t be changed here.', 'clearcomet-cloak-for-mcp' ) );
	}
	if ( 'settings' === $entry['src'] ) {
		foreach ( $s['guests'] as $i => $g ) {
			if ( blindpig_guest_key( $g['cidr'] ) === $c ) {
				if ( 'guest_remove' === $op ) {
					unset( $s['guests'][ $i ] );
				} else {
					$s['guests'][ $i ]['on'] = $on;
				}
			}
		}
		$s['guests'] = array_values( $s['guests'] );
	}
	return $s;
}

/**
 * Add one guest (already validated) to a settings array, unless it is already there.
 *
 * @param array  $s     Settings.
 * @param string $cidr  Clean CIDR.
 * @param string $label Clean label ('' for a default).
 */
function blindpig_admin_add_guest( array $s, $cidr, $label ) {
	$s['guests'] = isset( $s['guests'] ) && is_array( $s['guests'] ) ? array_values( $s['guests'] ) : array();
	foreach ( blindpig_guest_entries() as $g ) {
		if ( blindpig_guest_key( $g['cidr'] ) === blindpig_guest_key( $cidr ) ) {
			return $s;
		}
	}
	$preset        = blindpig_preset_for( $cidr );
	$s['guests'][] = array(
		'cidr'   => $cidr,
		'label'  => '' !== $label ? $label : ( '' !== $preset ? blindpig_presets()[ $preset ]['label'] : __( 'Helper', 'clearcomet-cloak-for-mcp' ) ),
		'on'     => true,
		'preset' => $preset,
		'added'  => time(),
	);
	return $s;
}

/**
 * Add (or switch back on) every range in a preset. Each range is saved as a normal, removable guest.
 * Ranges already on the list are switched on and not duplicated. Nothing is added until this runs.
 *
 * @param array  $s  Settings.
 * @param string $id Preset id. The bundled id remains "claude".
 */
function blindpig_admin_add_preset( array $s, $id ) {
	$presets = blindpig_presets();
	if ( ! isset( $presets[ $id ] ) ) {
		return $s;
	}
	$p           = $presets[ $id ];
	$ranges      = isset( $p['cidrs'] ) && is_array( $p['cidrs'] ) ? $p['cidrs'] : array( $p['cidr'] );
	$s['guests'] = isset( $s['guests'] ) && is_array( $s['guests'] ) ? array_values( $s['guests'] ) : array();
	foreach ( $ranges as $cidr ) {
		if ( ! is_string( $cidr ) || '' === $cidr ) {
			continue;
		}
		$found = false;
		foreach ( $s['guests'] as $i => $g ) {
			if ( is_array( $g ) && isset( $g['cidr'] ) && blindpig_guest_key( $g['cidr'] ) === blindpig_guest_key( $cidr ) ) {
				$s['guests'][ $i ]['on']     = true;
				$s['guests'][ $i ]['preset'] = $id;
				$found                       = true;
				break;
			}
		}
		if ( ! $found ) {
			$s = blindpig_admin_add_guest( $s, $cidr, $p['label'] );
		}
	}
	return $s;
}

/**
 * Make a new key on this screen and store only its fingerprint. Rotate keeps the old key working for 24 hours;
 * otherwise it stops right away. A wp-config.php key is never touched.
 *
 * @param bool $rotate Rotate (grace) instead of generate.
 * @return string The new plain key, to show the owner once.
 */
function blindpig_admin_new_key_for( $rotate ) {
	$keys = blindpig_settings_keys();
	$key  = blindpig_admin_new_key();
	$data = array(
		'hash' => blindpig_hash_key( $key ),
		'len'  => strlen( $key ),
		'hint' => substr( $key, -4 ),
		'set'  => time(),
	);
	if ( $rotate && '' !== $keys['hash'] ) {
		$data['prev_hash']  = $keys['hash'];
		$data['prev_until'] = time() + DAY_IN_SECONDS;
	}
	blindpig_admin_save_key_data( $data );
	return $key;
}

/**
 * Wizard done.
 */
function blindpig_admin_wizard_done() {
	$state           = blindpig_admin_state();
	$state['wizard'] = 'done';
	blindpig_admin_set_state( $state );
}

/**
 * Apply wizard answers to a settings array: doors to hide and "You when logged in". Switches protection on.
 * Does not turn preset guests off. A preset is added only when the request explicitly asks for it.
 *
 * @param array $s Settings.
 */
function blindpig_admin_wizard_apply( array $s ) {
	$s['on']    = true;
	$hide       = array_filter( array_map( 'blindpig_norm_route', explode( ',', blindpig_admin_arg( 'doors' ) ) ), 'strlen' );
	$s['modes'] = isset( $s['modes'] ) && is_array( $s['modes'] ) ? $s['modes'] : array();
	foreach ( blindpig_admin_door_rows() as $row ) {
		if ( $row['locked'] || ! $row['present'] ) {
			continue;
		}
		$keep                         = isset( $s['modes'][ $row['prefix'] ] ) && 'unlisted' === $s['modes'][ $row['prefix'] ];
		$s['modes'][ $row['prefix'] ] = in_array( $row['prefix'], $hide, true ) ? ( $keep ? 'unlisted' : 'lights_out' ) : 'open';
	}
	$s['access']           = isset( $s['access'] ) && is_array( $s['access'] ) ? $s['access'] : array();
	$s['access']['admins'] = '1' === blindpig_admin_arg( 'admins' );
	if ( '1' === blindpig_admin_arg( 'claude' ) ) {
		$s = blindpig_admin_add_preset( $s, 'claude' );
	}
	return $s;
}
