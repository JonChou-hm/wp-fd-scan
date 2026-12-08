<?php
/**
 * LazyLink – [lazylink slug="..."] shortcode.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// This file queries LazyLink's own custom tables directly via $wpdb — there is
// no WordPress object-cache equivalent for arbitrary custom tables the way
// there is for posts/options, and the table name itself is always the fixed,
// internally-built `{$wpdb->prefix}lazylink_links` (never external input).
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

add_action( 'init', function () {
	add_shortcode( 'lazylink', 'lazylink_shortcode' );

	// 'traxio' is kept as a permanent alias, not a deprecated stopgap: the
	// live site's existing post content already has [traxio ...] shortcodes
	// baked in, and there's no content-rewrite step for shortcodes (unlike
	// the <ta> -> <tx> tag conversion this plugin runs for ThirstyAffiliates
	// content) — removing this would silently break every one of them.
	add_shortcode( 'traxio', 'lazylink_shortcode' );
} );

function lazylink_shortcode( $atts ) {
	$atts = shortcode_atts(
		array(
			'slug'   => '',
			'text'   => '',
			'class'  => '',
			'target' => '',
			'rel'    => '',
		),
		$atts,
		'lazylink'
	);

	if ( empty( $atts['slug'] ) ) {
		return '';
	}

	// Per-request memoization: shortcodes resolve one at a time (unlike the
	// <tx> content-tag filter, which sees the whole post body up front and
	// can batch), so a post with several [lazylink] occurrences of the same
	// slug would otherwise re-run the same query per occurrence.
	static $cache = array();

	if ( ! array_key_exists( $atts['slug'], $cache ) ) {
		global $wpdb;
		$links_table = $wpdb->prefix . 'lazylink_links';
		$cache[ $atts['slug'] ] = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$links_table} WHERE slug = %s LIMIT 1", $atts['slug'] )
		);
	}

	$link = $cache[ $atts['slug'] ];

	if ( ! $link ) {
		return '';
	}

	return lazylink_render_link_anchor( $link, $atts['text'], $atts['class'], $atts['target'], $atts['rel'] );
}

/**
 * Shared anchor-tag builder used by both the shortcode and the <tx>
 * content-tag expansion filter, so their output stays identical.
 *
 * $target/$rel, if passed, override both the link's own stored rel/target
 * (set per-link during ThirstyAffiliates migration) and the global Settings
 * default. Pass '' to fall through to the link's value, then the global
 * default.
 */
function lazylink_render_link_anchor( $link, $text = '', $class = '', $target = '', $rel = '' ) {
	$href = lazylink_get_link_url( $link );
	$text = ! empty( $text ) ? $text : $link->name;

	// NULL means "no per-link override, use the global default"; an empty
	// string is a deliberate override (e.g. a migrated link whose TA
	// no_follow flag was explicitly off) and must NOT fall through to the
	// default, or that link would silently regain a rel attribute it
	// shouldn't have.
	if ( '' === $rel ) {
		$rel = property_exists( $link, 'rel' ) && null !== $link->rel ? $link->rel : lazylink_get_default_rel();
	}
	if ( '' === $target ) {
		$target = property_exists( $link, 'target' ) && null !== $link->target ? $link->target : lazylink_get_default_target();
	}

	$out = '<a href="' . esc_url( $href ) . '"';
	if ( ! empty( $class ) ) {
		$out .= ' class="' . esc_attr( $class ) . '"';
	}
	if ( '' !== $target ) {
		$out .= ' target="' . esc_attr( $target ) . '"';
	}
	if ( '' !== $rel ) {
		$out .= ' rel="' . esc_attr( $rel ) . '"';
	}
	// Direct links skip the /go/ redirect, so PHP never sees the click —
	// tag them so assets/track.js can report it from the browser instead.
	if ( 'direct' === $link->link_type ) {
		$out .= ' data-lazylink-id="' . (int) $link->id . '"';
		lazylink_enqueue_click_tracker();
	}
	if ( ! empty( $link->name ) ) {
		$out .= ' title="' . esc_attr( $link->name ) . '"';
	}
	$out .= '>' . wp_kses_post( $text ) . '</a>';

	return $out;
}
