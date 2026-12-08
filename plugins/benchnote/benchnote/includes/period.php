<?php
/**
 * The period of a project: "2025", "2023 – 2025" or "2024 – Ongoing".
 *
 * Wherever a Post Date block shows a project, it shows the period instead.
 *
 * @package Benchnote
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The period of a project as plain text. Falls back to the publish year.
 *
 * @param int|WP_Post $post Project.
 * @return string Not escaped.
 */
function benchnote_period_text( $post ) {
	$post = get_post( $post );
	if ( ! $post ) {
		return '';
	}
	$start   = (int) get_post_meta( $post->ID, 'benchnote_start', true );
	$end     = (int) get_post_meta( $post->ID, 'benchnote_end', true );
	$ongoing = (bool) get_post_meta( $post->ID, 'benchnote_ongoing', true );

	if ( ! $start ) {
		$start = (int) get_the_date( 'Y', $post );
	}
	if ( $ongoing ) {
		/* translators: %s: start year. */
		return sprintf( __( '%s – Ongoing', 'benchnote' ), $start );
	}
	if ( $end && $end !== $start ) {
		/* translators: 1: start year, 2: end year. */
		return sprintf( __( '%1$s – %2$s', 'benchnote' ), min( $start, $end ), max( $start, $end ) );
	}
	return (string) $start;
}

/**
 * Post Date blocks show a project's period instead of its date.
 *
 * Keeps the link and the machine-readable datetime, and leaves "last modified" alone.
 *
 * @param string   $content  Rendered block.
 * @param array    $block    Parsed block.
 * @param WP_Block $instance Block instance.
 * @return string
 */
function benchnote_render_post_date( $content, $block, $instance ) {
	if ( '' === $content || ( isset( $block['attrs']['displayType'] ) && 'modified' === $block['attrs']['displayType'] ) ) {
		return $content;
	}
	$post_id = isset( $instance->context['postId'] ) ? (int) $instance->context['postId'] : get_the_ID();
	if ( ! $post_id || BENCHNOTE_POST_TYPE !== get_post_type( $post_id ) ) {
		return $content;
	}
	$text = esc_html( benchnote_period_text( $post_id ) );

	return preg_replace_callback(
		'#(<time\b[^>]*>)(.*?)(</time>)#s',
		static function ( $m ) use ( $text ) {
			$inner = preg_match( '#^(\s*<a\b[^>]*>).*?(</a>\s*)$#s', $m[2], $link ) ? $link[1] . $text . $link[2] : $text;
			return $m[1] . $inner . $m[3];
		},
		$content,
		1
	);
}
add_filter( 'render_block_core/post-date', 'benchnote_render_post_date', 10, 3 );

/**
 * Block bindings: any Paragraph or Heading can show a project field.
 *
 * Source "benchnote/field", argument "key": period, status, role or tools.
 */
function benchnote_register_binding() {
	if ( ! function_exists( 'register_block_bindings_source' ) ) {
		return;
	}
	register_block_bindings_source(
		'benchnote/field',
		array(
			'label'              => __( 'Project field', 'benchnote' ),
			'uses_context'       => array( 'postId' ),
			'get_value_callback' => static function ( $args, $block ) {
				$post_id = isset( $block->context['postId'] ) ? (int) $block->context['postId'] : get_the_ID();
				$project = $post_id ? benchnote_get_project( $post_id ) : null;
				$key     = isset( $args['key'] ) ? $args['key'] : 'period';
				if ( ! $project ) {
					return '';
				}
				$map = array(
					'period' => $project['period'],
					'status' => $project['status_label'],
					'role'   => $project['role'],
					'tools'  => $project['tools'],
				);
				return isset( $map[ $key ] ) ? $map[ $key ] : '';
			},
		)
	);
}
add_action( 'init', 'benchnote_register_binding' );
