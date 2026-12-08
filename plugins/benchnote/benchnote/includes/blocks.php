<?php
/**
 * Blocks: Project period, Project status, Project facts, Project log, Related projects.
 *
 * All five read the project from the block context, so they work on a project page,
 * in templates and inside Query Loops.
 *
 * @package Benchnote
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register scripts, the stylesheet and the blocks.
 */
function benchnote_register_blocks() {
	wp_register_style( 'benchnote-style', BENCHNOTE_URL . 'assets/style.css', array(), BENCHNOTE_VERSION );
	wp_register_script(
		'benchnote-blocks',
		BENCHNOTE_URL . 'assets/blocks.js',
		array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'wp-i18n' ),
		BENCHNOTE_VERSION,
		true
	);
	wp_set_script_translations( 'benchnote-blocks', 'benchnote' );

	$blocks = array(
		'period'  => 'benchnote_render_period_block',
		'status'  => 'benchnote_render_status_block',
		'facts'   => 'benchnote_render_facts_block',
		'log'     => 'benchnote_render_log_block',
		'related' => 'benchnote_render_related_block',
	);
	foreach ( $blocks as $dir => $callback ) {
		register_block_type( BENCHNOTE_DIR . 'blocks/' . $dir, array( 'render_callback' => $callback ) );
	}
}
add_action( 'init', 'benchnote_register_blocks' );

/**
 * The project a block should show.
 *
 * @param WP_Block|null $block Block instance.
 * @return array|null Project fields, or null outside a project.
 */
function benchnote_block_project( $block ) {
	$post_id = ( $block && isset( $block->context['postId'] ) ) ? (int) $block->context['postId'] : (int) get_the_ID();
	return $post_id ? benchnote_get_project( $post_id ) : null;
}

/**
 * In the editor, a block with no project to show (for example in a template) shows a hint.
 *
 * @param string $name Block name, for the class.
 * @param string $text Hint.
 * @return string
 */
function benchnote_block_hint( $name, $text ) {
	if ( ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return '';
	}
	return '<div ' . get_block_wrapper_attributes( array( 'class' => 'benchnote-hint is-' . $name ) ) . '>' . esc_html( $text ) . '</div>';
}

/**
 * Project period block.
 *
 * @param array    $attributes Attributes.
 * @param string   $content    Content.
 * @param WP_Block $block      Block.
 * @return string
 */
function benchnote_render_period_block( $attributes, $content, $block ) {
	$project = benchnote_block_project( $block );
	if ( ! $project ) {
		return benchnote_block_hint( 'period', __( '2024 – Ongoing (each project shows its own period)', 'benchnote' ) );
	}
	return sprintf(
		'<div %1$s><time datetime="%2$s">%3$s</time></div>',
		get_block_wrapper_attributes(),
		esc_attr( get_the_date( 'c', $project['id'] ) ),
		esc_html( $project['period'] )
	);
}

/**
 * Project status block.
 *
 * @param array    $attributes Attributes.
 * @param string   $content    Content.
 * @param WP_Block $block      Block.
 * @return string
 */
function benchnote_render_status_block( $attributes, $content, $block ) {
	$project = benchnote_block_project( $block );
	if ( ! $project ) {
		return benchnote_block_hint( 'status', __( 'Status (each project shows its own)', 'benchnote' ) );
	}
	if ( '' === $project['status'] ) {
		return '';
	}
	return sprintf(
		'<div %1$s><span class="benchnote-status__dot" aria-hidden="true"></span>%2$s</div>',
		get_block_wrapper_attributes( array( 'class' => 'is-status-' . $project['status'] ) ),
		esc_html( $project['status_label'] )
	);
}

/**
 * Project facts block.
 *
 * @param array    $attributes Attributes.
 * @param string   $content    Content.
 * @param WP_Block $block      Block.
 * @return string
 */
function benchnote_render_facts_block( $attributes, $content, $block ) {
	$project = benchnote_block_project( $block );
	if ( ! $project ) {
		return benchnote_block_hint( 'facts', __( 'Period, status, role, tools and links of each project appear here.', 'benchnote' ) );
	}
	$fields = isset( $attributes['fields'] ) ? (array) $attributes['fields'] : array( 'period', 'status', 'role', 'tools', 'links' );
	$items  = array();

	foreach ( $fields as $field ) {
		switch ( $field ) {
			case 'period':
				$items[] = array( __( 'Period', 'benchnote' ), esc_html( $project['period'] ) );
				break;
			case 'status':
				if ( '' !== $project['status'] ) {
					$items[] = array( __( 'Status', 'benchnote' ), '<span class="benchnote-status is-status-' . esc_attr( $project['status'] ) . '"><span class="benchnote-status__dot" aria-hidden="true"></span>' . esc_html( $project['status_label'] ) . '</span>' );
				}
				break;
			case 'role':
				if ( '' !== $project['role'] ) {
					$items[] = array( __( 'Role', 'benchnote' ), esc_html( $project['role'] ) );
				}
				break;
			case 'tools':
				if ( '' !== $project['tools'] ) {
					$items[] = array( __( 'Tools', 'benchnote' ), esc_html( $project['tools'] ) );
				}
				break;
			case 'links':
				$links = array();
				foreach ( $project['links'] as $link ) {
					if ( empty( $link['url'] ) ) {
						continue;
					}
					$label   = '' !== $link['label'] ? $link['label'] : preg_replace( '#^https?://(www\.)?#', '', untrailingslashit( $link['url'] ) );
					$links[] = '<a href="' . esc_url( $link['url'] ) . '">' . esc_html( $label ) . '</a>';
				}
				if ( $links ) {
					$items[] = array( __( 'Links', 'benchnote' ), implode( '<br>', $links ) );
				}
				break;
		}
	}
	if ( ! $items ) {
		return '';
	}

	$html = '';
	foreach ( $items as $item ) {
		$html .= '<div class="benchnote-facts__item"><dt>' . esc_html( $item[0] ) . '</dt><dd>' . $item[1] . '</dd></div>';
	}
	return '<dl ' . get_block_wrapper_attributes() . '>' . $html . '</dl>';
}

/**
 * Project log block.
 *
 * @param array    $attributes Attributes.
 * @param string   $content    Content.
 * @param WP_Block $block      Block.
 * @return string
 */
function benchnote_render_log_block( $attributes, $content, $block ) {
	$project = benchnote_block_project( $block );
	if ( ! $project ) {
		return benchnote_block_hint( 'log', __( 'The project log of each project appears here as a timeline.', 'benchnote' ) );
	}
	$log = $project['log'];
	if ( ! $log ) {
		return benchnote_block_hint( 'log', __( 'No log entries yet. Add them in the Project log panel of the post settings.', 'benchnote' ) );
	}
	if ( ! empty( $attributes['newestFirst'] ) ) {
		$log = array_reverse( $log );
	}

	$html = '';
	foreach ( $log as $entry ) {
		$html .= '<li class="benchnote-log__entry">';
		if ( '' !== $entry['date'] ) {
			$html .= '<span class="benchnote-log__date">' . esc_html( $entry['date'] ) . '</span>';
		}
		if ( '' !== $entry['title'] ) {
			$html .= '<strong class="benchnote-log__title">' . esc_html( $entry['title'] ) . '</strong>';
		}
		if ( '' !== $entry['text'] ) {
			$html .= '<p class="benchnote-log__text">' . nl2br( esc_html( $entry['text'] ) ) . '</p>';
		}
		$html .= '</li>';
	}
	return '<ol ' . get_block_wrapper_attributes() . '>' . $html . '</ol>';
}

/**
 * The related projects of a project.
 *
 * Picked by hand when the project says so, otherwise others from the same project
 * category (newest first), topped up with the latest projects.
 *
 * @param int $post_id Project ID.
 * @param int $count   How many.
 * @return WP_Post[]
 */
function benchnote_related_projects( $post_id, $count ) {
	$mode  = (string) get_post_meta( $post_id, 'benchnote_related_mode', true );
	$count = max( 1, min( 12, (int) $count ) );
	if ( 'off' === $mode ) {
		return array();
	}

	if ( 'manual' === $mode ) {
		$ids = array_values( array_diff( (array) get_post_meta( $post_id, 'benchnote_related', true ), array( $post_id ) ) );
		if ( ! $ids ) {
			return array();
		}
		return get_posts(
			array(
				'post_type'      => BENCHNOTE_POST_TYPE,
				'post__in'       => array_slice( $ids, 0, $count ),
				'orderby'        => 'post__in',
				'posts_per_page' => $count,
			)
		);
	}

	// Fetch a few extra and drop the current project in PHP, which is faster than post__not_in.
	$terms   = wp_get_object_terms( $post_id, 'benchnote_category', array( 'fields' => 'ids' ) );
	$related = array();
	if ( $terms && ! is_wp_error( $terms ) ) {
		$related = get_posts(
			array(
				'post_type'      => BENCHNOTE_POST_TYPE,
				'posts_per_page' => $count + 1,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- A small, bounded query.
				'tax_query'      => array(
					array(
						'taxonomy' => 'benchnote_category',
						'terms'    => $terms,
					),
				),
			)
		);
	}
	$related = benchnote_without_posts( $related, array( $post_id ), $count );
	if ( count( $related ) < $count ) {
		$latest  = get_posts(
			array(
				'post_type'      => BENCHNOTE_POST_TYPE,
				'posts_per_page' => $count * 2 + 1,
			)
		);
		$related = array_merge(
			$related,
			benchnote_without_posts( $latest, array_merge( array( $post_id ), wp_list_pluck( $related, 'ID' ) ), $count - count( $related ) )
		);
	}
	return $related;
}

/**
 * Remove some posts from a list and keep at most a number of them.
 *
 * @param WP_Post[] $posts Posts.
 * @param int[]     $skip  Post IDs to leave out.
 * @param int       $limit Most posts to keep.
 * @return WP_Post[]
 */
function benchnote_without_posts( $posts, $skip, $limit ) {
	$kept = array();
	foreach ( $posts as $post ) {
		if ( count( $kept ) >= $limit ) {
			break;
		}
		if ( ! in_array( (int) $post->ID, array_map( 'intval', $skip ), true ) ) {
			$kept[] = $post;
		}
	}
	return $kept;
}

/**
 * Related projects block.
 *
 * @param array    $attributes Attributes.
 * @param string   $content    Content.
 * @param WP_Block $block      Block.
 * @return string
 */
function benchnote_render_related_block( $attributes, $content, $block ) {
	$project = benchnote_block_project( $block );
	if ( ! $project ) {
		return benchnote_block_hint( 'related', __( 'Related projects appear here on each project.', 'benchnote' ) );
	}
	$related = benchnote_related_projects( $project['id'], isset( $attributes['count'] ) ? $attributes['count'] : 3 );
	if ( ! $related ) {
		return '';
	}
	$show_image = ! isset( $attributes['showImage'] ) || $attributes['showImage'];
	$heading    = isset( $attributes['heading'] ) && '' !== trim( $attributes['heading'] ) ? $attributes['heading'] : __( 'More projects', 'benchnote' );

	$cards = '';
	foreach ( $related as $post ) {
		$cards .= '<li class="benchnote-related__item"><a class="benchnote-related__link" href="' . esc_url( get_permalink( $post ) ) . '">';
		if ( $show_image && has_post_thumbnail( $post ) ) {
			$cards .= '<span class="benchnote-related__image">' . get_the_post_thumbnail( $post, 'medium_large', array( 'alt' => '' ) ) . '</span>';
		}
		$cards .= '<span class="benchnote-related__title">' . esc_html( get_the_title( $post ) ) . '</span>';
		$cards .= '<span class="benchnote-related__period">' . esc_html( benchnote_period_text( $post ) ) . '</span>';
		$cards .= '</a></li>';
	}

	return sprintf(
		'<section %1$s><h2 class="benchnote-related__heading">%2$s</h2><ul class="benchnote-related__list" style="--benchnote-columns:%3$d">%4$s</ul></section>',
		get_block_wrapper_attributes(),
		esc_html( $heading ),
		(int) min( 3, count( $related ) ),
		$cards
	);
}
