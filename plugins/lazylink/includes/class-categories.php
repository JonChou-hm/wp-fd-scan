<?php
/**
 * LazyLink – link categories. A category's only job is to carry a default
 * link_type (redirect/direct) so that adding a new link only requires
 * picking a category, instead of also choosing cloak behavior every time.
 *
 * lazylink_links.category stays a plain text column (unchanged, backward
 * compatible with existing/migrated data) holding the category's name —
 * categories are a lookup/default mechanism layered on top, not a foreign
 * key relationship.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// This file queries LazyLink's own custom tables directly via $wpdb — there is
// no WordPress object-cache equivalent for arbitrary custom tables the way
// there is for posts/options, and the table name itself is always the fixed,
// internally-built `{$wpdb->prefix}lazylink_categories`/`lazylink_links`
// (never external input).
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

function lazylink_get_categories() {
	global $wpdb;
	return $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}lazylink_categories ORDER BY name ASC" );
}

function lazylink_get_category_by_name( $name ) {
	global $wpdb;
	if ( '' === trim( (string) $name ) ) {
		return null;
	}
	return $wpdb->get_row(
		$wpdb->prepare( "SELECT * FROM {$wpdb->prefix}lazylink_categories WHERE name = %s LIMIT 1", $name )
	);
}

/**
 * The link_type a new link should get by default for a given category
 * name. Falls back to 'redirect' if the category is empty or unknown.
 */
function lazylink_get_category_link_type( $name ) {
	$cat = lazylink_get_category_by_name( $name );
	return ( $cat && 'direct' === $cat->link_type ) ? 'direct' : 'redirect';
}

function lazylink_create_category( $name, $link_type ) {
	global $wpdb;
	$name      = sanitize_text_field( $name );
	$link_type = ( 'direct' === $link_type ) ? 'direct' : 'redirect';

	if ( '' === $name ) {
		return false;
	}

	$slug = sanitize_title( $name );
	if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}lazylink_categories WHERE slug = %s", $slug ) ) ) {
		return false; // already exists
	}

	$wpdb->insert(
		$wpdb->prefix . 'lazylink_categories',
		array(
			'name'       => $name,
			'slug'       => $slug,
			'link_type'  => $link_type,
			'created_at' => current_time( 'mysql' ),
		),
		array( '%s', '%s', '%s', '%s' )
	);

	return (int) $wpdb->insert_id;
}

/**
 * Amazon's Associates program requires an uncloaked, visible destination
 * URL — cloaking one is a program-terms violation, not just a preference —
 * so a category name that's clearly Amazon should default to Direct rather
 * than the usual Cloaked default. Matches "Amazon", "amzn", etc. as a whole
 * word so it doesn't fire on an unrelated name that merely contains those
 * letters.
 */
function lazylink_category_name_suggests_direct( $name ) {
	return (bool) preg_match( '/\b(amazon|amzn)\b/i', $name );
}

/**
 * Scans existing lazylink_links for distinct category names not yet present
 * in lazylink_categories and creates a category row for each — Amazon-like
 * names default to Direct (see lazylink_category_name_suggests_direct()),
 * everything else defaults to Cloaked. Lets an existing install (or a
 * fresh TA import) populate the categories list without retyping every
 * name by hand.
 */
function lazylink_import_categories_from_links() {
	global $wpdb;
	$links_table = $wpdb->prefix . 'lazylink_links';

	$names   = $wpdb->get_col( "SELECT DISTINCT category FROM {$links_table} WHERE category != ''" );
	$created = 0;
	$direct  = 0;

	foreach ( $names as $name ) {
		if ( lazylink_get_category_by_name( $name ) ) {
			continue;
		}
		$link_type = lazylink_category_name_suggests_direct( $name ) ? 'direct' : 'redirect';
		if ( lazylink_create_category( $name, $link_type ) ) {
			$created++;
			if ( 'direct' === $link_type ) {
				$direct++;
			}
		}
	}

	return array(
		'created' => $created,
		'direct'  => $direct,
	);
}

/**
 * Bulk-applies a category's link_type onto every existing lazylink_links row
 * with that category name. Covers e.g. "flag all Amazon links as direct"
 * in one action instead of editing each link individually.
 */
function lazylink_apply_category_type_to_links( $category_id ) {
	global $wpdb;
	$cat = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}lazylink_categories WHERE id = %d", $category_id ) );
	if ( ! $cat ) {
		return 0;
	}

	return (int) $wpdb->update(
		$wpdb->prefix . 'lazylink_links',
		array( 'link_type' => $cat->link_type ),
		array( 'category' => $cat->name ),
		array( '%s' ),
		array( '%s' )
	);
}
