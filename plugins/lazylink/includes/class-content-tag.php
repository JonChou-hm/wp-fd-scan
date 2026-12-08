<?php
/**
 * LazyLink – expands <tx linkid="X">text</tx> pseudo-tags in post content
 * into real <a> tags at render time. This is the LazyLink equivalent of
 * ThirstyAffiliates' <ta href="..." linkid="X">text</ta> tag, deliberately
 * using a non-HTML element name ("tx") so it can never collide with the
 * real <tr> table-row element or get mangled by the block editor parser.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// This file queries LazyLink's own custom table directly via $wpdb — there is
// no WordPress object-cache equivalent for arbitrary custom tables the way
// there is for posts/options, and the table name itself is always the fixed,
// internally-built `{$wpdb->prefix}lazylink_links` (never external input).
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

add_filter( 'the_content', 'lazylink_expand_content_tags', 20 );
function lazylink_expand_content_tags( $content ) {
	if ( false === strpos( $content, '<tx ' ) && false === strpos( $content, '<tx>' ) ) {
		return $content;
	}

	static $cache = array();

	$matches = array();
	preg_match_all( '/<tx\s+linkid="(\d+)"[^>]*>(.*?)<\/tx>/is', $content, $matches );

	$ids_needed = array();
	foreach ( $matches[1] as $id ) {
		$id = (int) $id;
		if ( ! array_key_exists( $id, $cache ) ) {
			$ids_needed[ $id ] = true;
		}
	}

	// One batched query for every not-yet-seen linkid in this request,
	// instead of one query per <tx> tag — a review post with 15 affiliate
	// links previously meant 15 extra queries on every uncached page view.
	// IDs come from a \d+ regex capture, so they're already digit-only.
	if ( $ids_needed ) {
		global $wpdb;
		$links_table = $wpdb->prefix . 'lazylink_links';
		$ids         = array_map( 'intval', array_keys( $ids_needed ) );
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$rows = $wpdb->get_results(
			// $placeholders is a fixed-length run of %d built from count($ids), one per
			// element; $ids is passed as prepare()'s single args array and substituted
			// positionally, so this is fully parameterized despite the sniff not being
			// able to see literal placeholders in the query string.
			// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
			$wpdb->prepare( "SELECT * FROM {$links_table} WHERE id IN ({$placeholders})", $ids ),
			OBJECT_K
		);

		foreach ( $ids as $id ) {
			$cache[ $id ] = isset( $rows[ $id ] ) ? $rows[ $id ] : null;
		}
	}

	return preg_replace_callback(
		'/<tx\s+linkid="(\d+)"[^>]*>(.*?)<\/tx>/is',
		function ( $m ) use ( $cache ) {
			return lazylink_expand_content_tag_callback( $m, $cache );
		},
		$content
	);
}

function lazylink_expand_content_tag_callback( $matches, $cache ) {
	$link_id = (int) $matches[1];
	$text    = $matches[2];
	$link    = $cache[ $link_id ] ?? null;

	if ( ! $link ) {
		// Link was deleted — render as plain text rather than a dead/broken
		// tag so a removed link doesn't leave visibly broken markup.
		return wp_kses_post( $text );
	}

	return lazylink_render_link_anchor( $link, $text );
}
