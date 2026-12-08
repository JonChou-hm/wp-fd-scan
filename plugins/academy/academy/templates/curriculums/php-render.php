<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- legacy hook names kept for backward compatibility
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template/local variables use conventional names (course_id, lesson_id, etc.) for override compatibility
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

	global $wp_query;

	$academy_args = array(
		'name'        => get_option( 'academy_current_course_name' ),
		'post_type'   => 'academy_courses',
		'post_status' => 'publish',
		'numberposts' => 1
	);
	$academy_course = current( get_posts( $academy_args ) );
	$academy_course_id = $academy_course->ID;

		$academy_lesson_page = get_post( \Academy\Helper::get_settings( 'lessons_page' ) );
	if ( $academy_lesson_page ) {
		$academy_content = apply_filters( 'the_content', $academy_lesson_page->post_content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core hook.
		echo \Academy\Helper::kses_rendered( $academy_content ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped with wp_kses() in kses_rendered().
	}
