<?php
/**
 * Project fields, stored as post meta and edited in the block editor's sidebar.
 *
 * @package Benchnote
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The project statuses, slug => label.
 *
 * @return array<string,string>
 */
function benchnote_statuses() {
	/**
	 * Filters the available project statuses.
	 *
	 * @param array<string,string> $statuses Status slug => label.
	 */
	return apply_filters(
		'benchnote_statuses',
		array(
			'idea'     => __( 'Idea', 'benchnote' ),
			'building' => __( 'Building', 'benchnote' ),
			'shipped'  => __( 'Shipped', 'benchnote' ),
			'retired'  => __( 'Retired', 'benchnote' ),
		)
	);
}

/**
 * Register every project field.
 */
function benchnote_register_fields() {
	$auth = static function ( $allowed, $meta_key, $post_id ) {
		return current_user_can( 'edit_post', $post_id );
	};
	$year = array(
		'type'              => 'integer',
		'single'            => true,
		'default'           => 0,
		'show_in_rest'      => true,
		'sanitize_callback' => 'benchnote_sanitize_year',
		'auth_callback'     => $auth,
	);
	$text = array(
		'type'              => 'string',
		'single'            => true,
		'default'           => '',
		'show_in_rest'      => true,
		'sanitize_callback' => 'sanitize_text_field',
		'auth_callback'     => $auth,
	);

	register_post_meta( BENCHNOTE_POST_TYPE, 'benchnote_start', $year );
	register_post_meta( BENCHNOTE_POST_TYPE, 'benchnote_end', $year );
	register_post_meta(
		BENCHNOTE_POST_TYPE,
		'benchnote_ongoing',
		array(
			'type'              => 'boolean',
			'single'            => true,
			'default'           => false,
			'show_in_rest'      => true,
			'sanitize_callback' => 'rest_sanitize_boolean',
			'auth_callback'     => $auth,
		)
	);
	register_post_meta( BENCHNOTE_POST_TYPE, 'benchnote_status', array_merge( $text, array( 'sanitize_callback' => 'benchnote_sanitize_status' ) ) );
	register_post_meta( BENCHNOTE_POST_TYPE, 'benchnote_role', $text );
	register_post_meta( BENCHNOTE_POST_TYPE, 'benchnote_tools', $text );

	register_post_meta(
		BENCHNOTE_POST_TYPE,
		'benchnote_links',
		array(
			'type'              => 'array',
			'single'            => true,
			'default'           => array(),
			'sanitize_callback' => 'benchnote_sanitize_links',
			'auth_callback'     => $auth,
			'show_in_rest'      => array(
				'schema' => array(
					'type'  => 'array',
					'items' => array(
						'type'       => 'object',
						'properties' => array(
							'label' => array( 'type' => 'string' ),
							'url'   => array( 'type' => 'string' ),
						),
					),
				),
			),
		)
	);

	register_post_meta(
		BENCHNOTE_POST_TYPE,
		'benchnote_log',
		array(
			'type'              => 'array',
			'single'            => true,
			'default'           => array(),
			'sanitize_callback' => 'benchnote_sanitize_log',
			'auth_callback'     => $auth,
			'show_in_rest'      => array(
				'schema' => array(
					'type'  => 'array',
					'items' => array(
						'type'       => 'object',
						'properties' => array(
							'date'  => array( 'type' => 'string' ),
							'title' => array( 'type' => 'string' ),
							'text'  => array( 'type' => 'string' ),
						),
					),
				),
			),
		)
	);

	register_post_meta(
		BENCHNOTE_POST_TYPE,
		'benchnote_related_mode',
		array_merge(
			$text,
			array(
				'default'           => 'auto',
				'sanitize_callback' => static function ( $value ) {
					return in_array( $value, array( 'auto', 'manual', 'off' ), true ) ? $value : 'auto';
				},
			)
		)
	);
	register_post_meta(
		BENCHNOTE_POST_TYPE,
		'benchnote_related',
		array(
			'type'              => 'array',
			'single'            => true,
			'default'           => array(),
			'sanitize_callback' => static function ( $value ) {
				return array_values( array_filter( array_map( 'absint', (array) $value ) ) );
			},
			'auth_callback'     => $auth,
			'show_in_rest'      => array(
				'schema' => array(
					'type'  => 'array',
					'items' => array( 'type' => 'integer' ),
				),
			),
		)
	);
}
add_action( 'init', 'benchnote_register_fields', 20 );

/**
 * A year between 1900 and 2200, or 0 for "not set".
 *
 * @param mixed $value Raw value.
 * @return int
 */
function benchnote_sanitize_year( $value ) {
	$year = absint( $value );
	return ( $year >= 1900 && $year <= 2200 ) ? $year : 0;
}

/**
 * A known status slug, or ''.
 *
 * @param mixed $value Raw value.
 * @return string
 */
function benchnote_sanitize_status( $value ) {
	$value = sanitize_key( (string) $value );
	return isset( benchnote_statuses()[ $value ] ) ? $value : '';
}

/**
 * Links: a list of label + URL pairs. Empty rows are dropped.
 *
 * @param mixed $value Raw value.
 * @return array
 */
function benchnote_sanitize_links( $value ) {
	$out = array();
	foreach ( (array) $value as $link ) {
		$link  = (array) $link;
		$url   = isset( $link['url'] ) ? esc_url_raw( trim( (string) $link['url'] ) ) : '';
		$label = isset( $link['label'] ) ? sanitize_text_field( (string) $link['label'] ) : '';
		if ( '' !== $url || '' !== $label ) {
			$out[] = array(
				'label' => $label,
				'url'   => $url,
			);
		}
	}
	return array_slice( $out, 0, 12 );
}

/**
 * Log entries: date (free text such as "2025-03" or "Spring 2024"), title and text.
 *
 * @param mixed $value Raw value.
 * @return array
 */
function benchnote_sanitize_log( $value ) {
	$out = array();
	foreach ( (array) $value as $entry ) {
		$entry = (array) $entry;
		$row   = array(
			'date'  => isset( $entry['date'] ) ? sanitize_text_field( (string) $entry['date'] ) : '',
			'title' => isset( $entry['title'] ) ? sanitize_text_field( (string) $entry['title'] ) : '',
			'text'  => isset( $entry['text'] ) ? sanitize_textarea_field( (string) $entry['text'] ) : '',
		);
		if ( '' !== $row['date'] || '' !== $row['title'] || '' !== $row['text'] ) {
			$out[] = $row;
		}
	}
	return array_slice( $out, 0, 60 );
}

/**
 * All fields of a project, ready to display.
 *
 * @param int|WP_Post $post Project.
 * @return array|null
 */
function benchnote_get_project( $post ) {
	$post = get_post( $post );
	if ( ! $post || BENCHNOTE_POST_TYPE !== $post->post_type ) {
		return null;
	}
	$status = (string) get_post_meta( $post->ID, 'benchnote_status', true );
	$labels = benchnote_statuses();
	$links  = get_post_meta( $post->ID, 'benchnote_links', true );
	$log    = get_post_meta( $post->ID, 'benchnote_log', true );

	return array(
		'id'           => $post->ID,
		'period'       => benchnote_period_text( $post ),
		'status'       => isset( $labels[ $status ] ) ? $status : '',
		'status_label' => isset( $labels[ $status ] ) ? $labels[ $status ] : '',
		'role'         => (string) get_post_meta( $post->ID, 'benchnote_role', true ),
		'tools'        => (string) get_post_meta( $post->ID, 'benchnote_tools', true ),
		'links'        => is_array( $links ) ? $links : array(),
		'log'          => is_array( $log ) ? $log : array(),
	);
}
