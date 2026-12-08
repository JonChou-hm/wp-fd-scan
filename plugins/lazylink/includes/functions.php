<?php
/**
 * LazyLink – shared helpers.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function lazylink_get_prefix() {
	return sanitize_key( get_option( 'lazylink_prefix', 'go' ) ) ?: 'go';
}

function lazylink_get_redirect_type() {
	$type = (int) get_option( 'lazylink_redirect_type', '302' );
	return in_array( $type, array( 301, 302 ), true ) ? $type : 302;
}

function lazylink_get_default_rel() {
	$rel = get_option( 'lazylink_default_rel', 'nofollow' );
	return $rel !== '' ? $rel : 'nofollow';
}

function lazylink_get_default_target() {
	$target = get_option( 'lazylink_default_target', '_blank' );
	return $target !== '' ? $target : '_blank';
}

function lazylink_get_retention_months() {
	$months = (int) get_option( 'lazylink_retention_months', 3 );
	return $months > 0 ? $months : 3;
}

function lazylink_exclude_admins() {
	return '1' === get_option( 'lazylink_exclude_admins', '1' );
}

/**
 * Curated whitelist of editor keyboard shortcuts for opening the "Insert
 * Affiliate Link" dialog. Deliberately a fixed list of combos (rather than a
 * free-text key-capture field) so a saved value can never collide with a
 * core Gutenberg format shortcut (Ctrl/Cmd+B/I/U/K, etc.) or land on
 * something a browser already owns (e.g. Ctrl/Cmd+L focuses the address bar).
 * Keys are "{RichTextShortcut type}+{character}" — passed straight through
 * to wp.blockEditor.RichTextShortcut in the editor.
 */
function lazylink_get_shortcut_choices() {
	return array(
		''               => 'Off (no keyboard shortcut)',
		'primaryShift+a' => 'Ctrl/Cmd + Shift + A',
		'primaryShift+l' => 'Ctrl/Cmd + Shift + L',
		'primaryAlt+a'   => 'Ctrl/Cmd + Alt + A',
		'primaryAlt+l'   => 'Ctrl/Cmd + Alt + L',
	);
}

function lazylink_get_shortcut() {
	$value = get_option( 'lazylink_shortcut', 'primaryShift+a' );
	return array_key_exists( $value, lazylink_get_shortcut_choices() ) ? $value : 'primaryShift+a';
}

/**
 * Build the public URL for a link, respecting link_type and category.
 */
function lazylink_get_link_url( $link ) {
	if ( 'direct' === $link->link_type ) {
		return $link->destination_url;
	}

	$prefix = lazylink_get_prefix();
	if ( ! empty( $link->category ) ) {
		return home_url( '/' . $prefix . '/' . sanitize_title( $link->category ) . '/' . $link->slug . '/' );
	}

	return home_url( '/' . $prefix . '/' . $link->slug . '/' );
}

/**
 * Static blocklist bot/crawler check. Not exhaustive by design — see
 * project non-goals. Returns true if the current request looks like a bot
 * or has no user-agent at all.
 */
function lazylink_is_bot_request() {
	$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';

	if ( '' === trim( $ua ) ) {
		return true;
	}

	return (bool) preg_match( '/bot|crawl|spider|slurp|facebookexternalhit|headless|preview/i', $ua );
}

function lazylink_current_request_should_track() {
	if ( lazylink_exclude_admins() && is_user_logged_in() && current_user_can( 'manage_options' ) ) {
		return false;
	}

	if ( lazylink_is_bot_request() ) {
		return false;
	}

	return true;
}

/**
 * sprintf-free date helpers using site time.
 */
function lazylink_now_mysql() {
	return current_time( 'mysql' );
}

function lazylink_days_ago_mysql( $days ) {
	return gmdate( 'Y-m-d H:i:s', strtotime( "-{$days} days", strtotime( lazylink_now_mysql() ) ) );
}

function lazylink_days_ago_date( $days ) {
	return gmdate( 'Y-m-d', strtotime( "-{$days} days", strtotime( lazylink_now_mysql() ) ) );
}
