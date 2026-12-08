<?php
/**
 * LazyLink – rewrite rules and the /go/{slug}/ and /go/{category}/{slug}/
 * redirect handler.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// This file queries LazyLink's own custom tables directly via $wpdb — there is
// no WordPress object-cache equivalent for arbitrary custom tables the way
// there is for posts/options, and the table name itself is always the fixed,
// internally-built `{$wpdb->prefix}lazylink_links` (never external input).
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

function lazylink_register_rewrite_rules() {
	$prefix = preg_quote( lazylink_get_prefix(), '/' );

	// Category-aware form first (mirrors ThirstyAffiliates' URL structure).
	add_rewrite_rule(
		'^' . $prefix . '/([^/]+)/([^/]+)/?$',
		'index.php?lazylink_category=$matches[1]&lazylink_slug=$matches[2]',
		'top'
	);

	// Backward-compatible form for links without a category.
	add_rewrite_rule(
		'^' . $prefix . '/([^/]+)/?$',
		'index.php?lazylink_slug=$matches[1]',
		'top'
	);
}

add_action( 'init', 'lazylink_rewrite_init' );
function lazylink_rewrite_init() {
	add_rewrite_tag( '%lazylink_slug%', '([^/]+)' );
	add_rewrite_tag( '%lazylink_category%', '([^/]+)' );
	lazylink_register_rewrite_rules();
}

/**
 * Looks up a /go/ slug and, if it resolves to a link, logs the click and
 * redirects. Shared by the early ('plugins_loaded') and late ('parse_request')
 * handlers below. Returns false (does nothing) when the slug doesn't resolve,
 * so each caller can decide how to handle "not found" for where it runs.
 */
function lazylink_redirect_if_found( $slug ) {
	global $wpdb;
	$links_table = $wpdb->prefix . 'lazylink_links';

	// Slug is globally unique, so lookup by slug alone is authoritative.
	// The category URL segment (if present) is cosmetic/vanity — kept for
	// URL-compatibility with the migrated ThirstyAffiliates structure, but
	// a mismatch is not treated as a 404 so that renamed/miscategorized
	// links never silently break a live, revenue-earning affiliate link.
	// Only id/destination_url are selected — this is the hot path and the
	// row's destination_url is the only field actually used.
	$link = $wpdb->get_row(
		$wpdb->prepare( "SELECT id, destination_url FROM {$links_table} WHERE slug = %s LIMIT 1", $slug )
	);

	if ( ! $link ) {
		return false;
	}

	lazylink_log_click( $link->id );

	// A redirect response is a legitimate cache target for any page/reverse
	// proxy cache sitting in front of WP — once cached, clicks stop being
	// logged and a changed destination URL stops propagating. Explicitly
	// mark it uncacheable.
	nocache_headers();
	// DONOTCACHEPAGE is a documented WP-core-recognized constant read by most
	// caching plugins to skip caching a response — it must keep this exact
	// name, not a plugin-prefixed one, or caching plugins won't recognize it.
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound
		define( 'DONOTCACHEPAGE', true );
	}

	// wp_safe_redirect() is deliberately NOT used here: it rejects any host
	// not on the allowed-redirect-hosts list and silently falls back to
	// home_url() instead — which would break every single link, since
	// sending visitors to an arbitrary external destination_url is this
	// plugin's entire purpose, not an open-redirect vulnerability. That
	// destination is only ever set by an authenticated manage_options user
	// (see tab-links.php / class-rest.php), never derived from the request.
	// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
	wp_redirect( $link->destination_url, lazylink_get_redirect_type() );
	exit;
}

/**
 * Fast path: matches the raw request URI against /{prefix}/[category/]slug/
 * by hand and redirects immediately, without waiting for WordPress's rewrite
 * engine (which needs the full init/wp_loaded chain to run first). Hooked on
 * 'plugins_loaded' — the earliest point every active plugin has finished
 * loading — so a matching request skips setup_theme, after_setup_theme,
 * init and wp_loaded entirely (and every other plugin's/theme's callbacks on
 * those hooks) instead of paying for all of it before redirecting. This is
 * what actually accounts for a visibly slow /go/ link on a normal WP install
 * with more than a couple of plugins active.
 *
 * Only ever short-circuits the "link found" case. A miss (unknown slug) is
 * deliberately left alone here and falls through to lazylink_handle_redirect()
 * on 'parse_request' below, since a proper themed 404 needs the theme to have
 * loaded (get_query_template()) — which hasn't happened yet at this point.
 */
add_action( 'plugins_loaded', 'lazylink_maybe_early_redirect', 1 );
function lazylink_maybe_early_redirect() {
	if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
		return;
	}
	if ( empty( $_SERVER['REQUEST_METHOD'] ) || ! in_array( $_SERVER['REQUEST_METHOD'], array( 'GET', 'HEAD' ), true ) ) {
		return;
	}
	if ( empty( $_SERVER['REQUEST_URI'] ) ) {
		return;
	}

	$request_uri = sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) );
	$path        = wp_parse_url( $request_uri, PHP_URL_PATH );
	if ( ! $path ) {
		return;
	}

	// Strip the site's own sub-path first, so this also works when WP is
	// installed in a subdirectory (e.g. example.com/blog/go/slug/).
	$home_path = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
	if ( '/' !== $home_path && 0 === strpos( $path, $home_path ) ) {
		$path = substr( $path, strlen( $home_path ) - 1 );
	}

	$prefix = preg_quote( lazylink_get_prefix(), '#' );

	// Category-aware form first, mirroring the rewrite rule order.
	if ( preg_match( '#^/' . $prefix . '/[^/]+/([^/]+)/?$#', $path, $m ) ) {
		$slug = $m[1];
	} elseif ( preg_match( '#^/' . $prefix . '/([^/]+)/?$#', $path, $m ) ) {
		$slug = $m[1];
	} else {
		return;
	}

	// lazylink_redirect_if_found() exit()s on success; a false return here
	// (unknown slug) just falls through to the normal WP request lifecycle.
	lazylink_redirect_if_found( $slug );
}

// Fallback for everything the early handler above doesn't take care of: an
// unknown slug (needs the theme loaded to render a real 404) and any request
// shape the manual URI match doesn't cover. Hooked on parse_request (before
// WP_Query runs) rather than template_redirect, so a miss doesn't also pay
// for a full (and, for this pseudo-route, always-empty) main query.
add_action( 'parse_request', 'lazylink_handle_redirect' );
function lazylink_handle_redirect( $wp ) {
	$slug = isset( $wp->query_vars['lazylink_slug'] ) ? $wp->query_vars['lazylink_slug'] : '';
	if ( empty( $slug ) ) {
		return;
	}

	// lazylink_redirect_if_found() exit()s on success. A false return here
	// means the slug is genuinely unknown (the early handler already tried
	// and fell through), so force the 404 that WP's own routing wouldn't:
	// the rewrite maps to index.php with only a custom (unrecognized) query
	// var, and WP_Query treats a query with no recognized vars as the home
	// page, not a 404.
	if ( ! lazylink_redirect_if_found( $slug ) ) {
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
		include get_query_template( '404' );
		exit;
	}
}
