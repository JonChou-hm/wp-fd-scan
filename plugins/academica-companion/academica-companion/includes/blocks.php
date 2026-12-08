<?php
/**
 * School Kit: dynamic blocks (no build step; plain JS editor UI).
 *
 * @package Academica_Companion
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the editor script and the blocks.
 */
function academica_school_kit_register_blocks() {
	wp_register_script(
		'academica-school-kit-editor',
		ACADEMICA_SCHOOL_KIT_URI . '/assets/blocks-editor.js',
		array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'wp-data', 'wp-core-data', 'wp-html-entities', 'wp-i18n' ),
		ACADEMICA_SCHOOL_KIT_VERSION,
		true
	);
	if ( function_exists( 'wp_set_script_translations' ) ) {
		wp_set_script_translations( 'academica-school-kit-editor', 'academica-companion', ACADEMICA_SCHOOL_KIT_DIR . '/languages' );
	}

	register_block_type(
		ACADEMICA_SCHOOL_KIT_DIR . '/blocks/upcoming-events',
		array( 'render_callback' => 'academica_school_kit_render_upcoming_events_block' )
	);
	register_block_type(
		ACADEMICA_SCHOOL_KIT_DIR . '/blocks/people-directory',
		array( 'render_callback' => 'academica_school_kit_render_staff_directory_block' )
	);
	register_block_type(
		ACADEMICA_SCHOOL_KIT_DIR . '/blocks/events-calendar',
		array( 'render_callback' => 'academica_school_kit_render_events_calendar_block' )
	);
}
add_action( 'init', 'academica_school_kit_register_blocks', 20 );

/**
 * "Academica School" block inserter category.
 *
 * @param array $categories Categories.
 * @return array
 */
function academica_school_kit_block_category( $categories ) {
	foreach ( $categories as $category ) {
		if ( 'academica-school' === $category['slug'] ) {
			return $categories;
		}
	}
	array_unshift(
		$categories,
		array(
			'slug'  => 'academica-school',
			'title' => __( 'Academica', 'academica-companion' ),
			'icon'  => null,
		)
	);
	return $categories;
}
add_filter( 'block_categories_all', 'academica_school_kit_block_category' );

/**
 * Server render: Upcoming Events.
 *
 * @param array $attributes Block attributes.
 * @return string
 */
function academica_school_kit_render_upcoming_events_block( $attributes ) {
	$count    = isset( $attributes['count'] ) ? max( 1, min( 24, (int) $attributes['count'] ) ) : 3;
	$category = isset( $attributes['category'] ) ? sanitize_title( $attributes['category'] ) : '';
	$layout   = ( isset( $attributes['layout'] ) && 'grid' === $attributes['layout'] ) ? 'grid' : 'list';
	$excerpt  = ! empty( $attributes['showExcerpt'] );
	$view_all = ! isset( $attributes['showViewAll'] ) || ! empty( $attributes['showViewAll'] );

	$query = academica_school_kit_query_events(
		array(
			'count'    => $count,
			'category' => $category,
		)
	);

	$wrapper = get_block_wrapper_attributes( array( 'class' => 'ask-upcoming-events ask-layout-' . $layout ) );
	$archive = get_post_type_archive_link( 'academica_event' );
	if ( $category ) {
		$term = get_term_by( 'slug', $category, 'academica_event_category' );
		if ( $term ) {
			$archive = get_term_link( $term );
		}
	}

	ob_start();
	echo '<div ' . $wrapper . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core-escaped wrapper attributes.

	if ( $query->have_posts() ) {
		echo '<div class="ask-event-list">';
		foreach ( $query->posts as $post ) {
			echo academica_school_kit_render_event_card( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in function.
				$post->ID,
				array(
					'show_excerpt'  => $excerpt,
					'heading_level' => 3,
				)
			);
		}
		echo '</div>';
	} else {
		echo '<p class="ask-empty">' . esc_html__( 'No upcoming events right now. Check back soon!', 'academica-companion' ) . '</p>';
	}

	if ( $view_all && $archive && ! is_wp_error( $archive ) ) {
		echo '<p class="ask-view-all"><a href="' . esc_url( $archive ) . '">' . esc_html__( 'View full calendar', 'academica-companion' ) . ' <span aria-hidden="true">&rarr;</span></a></p>';
	}

	echo '</div>';
	return ob_get_clean();
}

/**
 * Server render: Staff Directory.
 *
 * @param array $attributes Block attributes.
 * @return string
 */
function academica_school_kit_render_staff_directory_block( $attributes ) {
	$html = academica_school_kit_render_staff_directory(
		array(
			'department' => isset( $attributes['department'] ) ? $attributes['department'] : '',
			'columns'    => isset( $attributes['columns'] ) ? $attributes['columns'] : 3,
			'showSearch' => ! isset( $attributes['showSearch'] ) || ! empty( $attributes['showSearch'] ),
			'showFilter' => ! isset( $attributes['showFilter'] ) || ! empty( $attributes['showFilter'] ),
		)
	);
	return '<div ' . get_block_wrapper_attributes( array( 'class' => 'ask-staff-block' ) ) . '>' . $html . '</div>';
}
