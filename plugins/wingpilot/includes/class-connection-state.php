<?php

namespace WPPilot;

defined( 'ABSPATH' ) || exit;

/**
 * The one connection state the WPPilot admin page renders.
 *
 * 2026-10-08, wptech.group: a site paired with a different backend showed
 * "Setup incomplete", "Connection needs attention … Reconnect" and "WPPilot is
 * watching — Active" on the same screen. Each panel asked its own question at
 * a different moment — the page chose the connected layout from a local
 * option, then the summary fetch inside it discovered the rejection — so the
 * screen contradicted itself. The page now asks once, here, and renders only
 * the panel for the answer.
 *
 * Precedence, highest first:
 *
 *   not_connected      — this site never paired, or was disconnected.
 *   needs_reconnect    — the backend refused the pairing (secret exchange 401,
 *                        or the summary's own 401 after a fresh token), repeated
 *                        delivery refusals stopped activity sending, or the
 *                        stored secret is gone.
 *   unreachable        — the backend did not answer just now. Silence is not a
 *                        verdict either way, and a last-known summary is shown
 *                        as last-known, never as a current "Connected".
 *   connected          — the backend confirms a WPPilot account owns the site.
 *   connected_unlinked — paired, but no account is linked (yet). Anything other
 *                        than an explicit confirmation lands here, never in
 *                        `connected`.
 */
final class Connection_State {

	public const NOT_CONNECTED      = 'not_connected';
	public const NEEDS_RECONNECT    = 'needs_reconnect';
	public const UNREACHABLE        = 'unreachable';
	public const CONNECTED_UNLINKED = 'connected_unlinked';
	public const CONNECTED          = 'connected';

	/**
	 * The state that local facts alone decide, or null when only the backend
	 * can answer. Lets the page skip a backend round trip that could not change
	 * the outcome.
	 *
	 * @param bool $locally_connected The plugin's record of a completed pairing.
	 * @param bool $has_secret        Whether a per-site secret is stored.
	 * @param bool $needs_reconnect   Connection::needs_reconnect().
	 */
	public static function local( bool $locally_connected, bool $has_secret, bool $needs_reconnect ): ?string {
		if ( ! $locally_connected ) {
			return self::NOT_CONNECTED;
		}
		if ( $needs_reconnect || ! $has_secret ) {
			return self::NEEDS_RECONNECT;
		}
		return null;
	}

	/**
	 * Derive the single state from local facts and the summary fetch.
	 *
	 * @param bool   $locally_connected The plugin's record of a completed pairing.
	 * @param bool   $has_secret        Whether a per-site secret is stored.
	 * @param bool   $needs_reconnect   Connection::needs_reconnect().
	 * @param string $summary_state     Site_Summary::get()['state']: ok, stale,
	 *                                  rejected or unavailable; '' when not
	 *                                  fetched.
	 * @param bool   $account_linked    True only on the backend's explicit word.
	 * @return string One of the class constants.
	 */
	public static function derive( bool $locally_connected, bool $has_secret, bool $needs_reconnect, string $summary_state, bool $account_linked ): string {
		$local = self::local( $locally_connected, $has_secret, $needs_reconnect );
		if ( null !== $local ) {
			return $local;
		}
		if ( 'rejected' === $summary_state ) {
			return self::NEEDS_RECONNECT;
		}
		// 'stale' is the last answer kept from before the backend stopped
		// answering: worth showing, but not evidence the site is connected now.
		if ( 'ok' !== $summary_state ) {
			return self::UNREACHABLE;
		}
		return $account_linked ? self::CONNECTED : self::CONNECTED_UNLINKED;
	}
}
