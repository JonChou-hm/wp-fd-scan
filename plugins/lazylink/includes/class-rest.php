<?php
/**
 * LazyLink – REST API for the Gutenberg link-insertion format type.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// This file queries LazyLink's own custom tables directly via $wpdb — there is
// no WordPress object-cache equivalent for arbitrary custom tables the way
// there is for posts/options, and the table name itself is always the fixed,
// internally-built `{$wpdb->prefix}lazylink_links` (never external input).
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

add_action( 'rest_api_init', 'lazylink_register_rest_routes' );
function lazylink_register_rest_routes() {
	register_rest_route(
		'lazylink/v1',
		'/search',
		array(
			'methods'             => 'GET',
			'callback'            => 'lazylink_rest_search',
			'permission_callback' => function () {
				return current_user_can( 'edit_posts' );
			},
			'args'                => array(
				'q' => array(
					'type'              => 'string',
					'default'           => '',
					'sanitize_callback' => 'sanitize_text_field',
				),
			),
		)
	);

	register_rest_route(
		'lazylink/v1',
		'/create',
		array(
			'methods'             => 'POST',
			'callback'            => 'lazylink_rest_create',
			// Writes a new affiliate link (arbitrary destination URL,
			// rendered site-wide) — every other write path in the plugin
			// requires manage_options, so this must too. edit_posts (any
			// Contributor/Author) would let non-admins create links that
			// show up as if the site owner made them, and is also what
			// makes wp_redirect()'s by-design open redirect reachable by
			// non-admins.
			'permission_callback' => function () {
				return current_user_can( 'manage_options' );
			},
		)
	);

	register_rest_route(
		'lazylink/v1',
		'/categories',
		array(
			'methods'             => 'GET',
			'callback'            => 'lazylink_rest_categories',
			'permission_callback' => function () {
				return current_user_can( 'edit_posts' );
			},
		)
	);

	register_rest_route(
		'lazylink/v1',
		'/resolve',
		array(
			'methods'             => 'GET',
			'callback'            => 'lazylink_rest_resolve',
			// Read-only lookup of where a <tx> tag actually goes, used for
			// the block editor's hover tooltip — same access level as
			// /search and /categories.
			'permission_callback' => function () {
				return current_user_can( 'edit_posts' );
			},
			'args'                => array(
				'ids' => array(
					'type'    => 'string',
					'default' => '',
				),
			),
		)
	);
}

/**
 * Resolves a comma-separated list of link IDs to the URL each one actually
 * points at (respecting per-link type/category, same as lazylink_get_link_url()
 * used at render time), for the editor's hover tooltip.
 */
function lazylink_rest_resolve( WP_REST_Request $request ) {
	global $wpdb;
	$links_table = $wpdb->prefix . 'lazylink_links';

	$ids = array_filter( array_unique( array_map( 'intval', explode( ',', (string) $request->get_param( 'ids' ) ) ) ) );
	if ( empty( $ids ) ) {
		return rest_ensure_response( array() );
	}

	$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
	$rows         = $wpdb->get_results(
		// $placeholders is a fixed-length run of %d built from count($ids), one per
		// element; $ids is passed as prepare()'s single args array and substituted
		// positionally, so this is fully parameterized despite the sniff not being
		// able to see literal placeholders in the query string.
		// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$wpdb->prepare( "SELECT * FROM {$links_table} WHERE id IN ({$placeholders})", $ids ),
		OBJECT_K
	);

	$out = array();
	foreach ( $rows as $id => $row ) {
		$out[ $id ] = lazylink_get_link_url( $row );
	}

	return rest_ensure_response( $out );
}

function lazylink_rest_categories() {
	$categories = lazylink_get_categories();
	$results    = array();
	foreach ( $categories as $cat ) {
		$results[] = array(
			'id'        => (int) $cat->id,
			'name'      => $cat->name,
			'link_type' => $cat->link_type,
		);
	}
	return rest_ensure_response( $results );
}

function lazylink_rest_search( WP_REST_Request $request ) {
	global $wpdb;
	$links_table = $wpdb->prefix . 'lazylink_links';

	$q = trim( (string) $request->get_param( 'q' ) );

	if ( '' === $q ) {
		$rows = $wpdb->get_results(
			"SELECT id, name, slug, category, link_type FROM {$links_table} ORDER BY name ASC LIMIT 20"
		);
	} else {
		$like = '%' . $wpdb->esc_like( $q ) . '%';
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, name, slug, category, link_type FROM {$links_table}
				 WHERE name LIKE %s ORDER BY name ASC LIMIT 20",
				$like
			)
		);
	}

	$results = array();
	foreach ( $rows as $row ) {
		$results[] = array(
			'id'        => (int) $row->id,
			'name'      => $row->name,
			'slug'      => $row->slug,
			'category'  => $row->category,
			'link_type' => $row->link_type,
		);
	}

	return rest_ensure_response( $results );
}

function lazylink_rest_create( WP_REST_Request $request ) {
	$params = $request->get_json_params();
	if ( ! is_array( $params ) ) {
		$params = array();
	}

	$name            = isset( $params['name'] ) ? sanitize_text_field( $params['name'] ) : '';
	$destination_url = isset( $params['destination_url'] ) ? esc_url_raw( $params['destination_url'] ) : '';
	$category        = isset( $params['category'] ) ? sanitize_text_field( $params['category'] ) : '';
	$link_type       = lazylink_get_category_link_type( $category );
	$slug            = isset( $params['slug'] ) && '' !== $params['slug']
		? sanitize_title( $params['slug'] )
		: sanitize_title( $name );

	if ( '' === $name || '' === $destination_url || '' === $slug ) {
		return new WP_Error( 'lazylink_invalid', 'Name, slug, and destination URL are required.', array( 'status' => 400 ) );
	}

	global $wpdb;
	$links_table = $wpdb->prefix . 'lazylink_links';

	$exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$links_table} WHERE slug = %s", $slug ) );
	if ( $exists ) {
		$slug = $slug . '-' . wp_generate_password( 4, false, false );
	}

	$inserted = $wpdb->insert(
		$links_table,
		array(
			'name'            => $name,
			'slug'            => $slug,
			'destination_url' => $destination_url,
			'category'        => $category,
			'link_type'       => $link_type,
			'created_at'      => current_time( 'mysql' ),
		),
		array( '%s', '%s', '%s', '%s', '%s', '%s' )
	);

	if ( ! $inserted ) {
		return new WP_Error( 'lazylink_db_error', 'Could not create the link.', array( 'status' => 500 ) );
	}

	return rest_ensure_response(
		array(
			'id'   => (int) $wpdb->insert_id,
			'slug' => $slug,
		)
	);
}
