<?php

/**
 * Course Related Functions
 */

if ( ! defined( 'ABPSPATH' ) ) { return; }

/**
 * Get the courses
 *
 * @param array $args
 * @return void
 */
function eddc_get_courses( $args = array() ) {
    $default_args = array(
        'post_type' => 'courses', 
        'post_status' => 'publish',
        'posts_per_page' => -1,
    );

    $args = wp_parse_args( $args, $default_args );
    return get_posts( $args );
}

/**
 * Return the instantiated object
 *
 * @param integer|WP_Post $course
 * @return void
 */
function eddc_get_course( $course ) {
    if ( 'course' !== get_post_type( $course ) ) {
        return false;
    }

    return new EDDC_Course( $course );
}

/**
 * Get an item
 *
 * @param integer|WP_Post $item
 * @return void
 */
function eddc_get_course_item( $item ) {
    $ret = EDDC_Course_Item_Factory::get_item( $item );

    return $ret;
}

/**
 * Return all Course Item Types
 *
 * @return void
 */
function eddc_get_course_item_types() {
    return apply_filters( 'eddc_get_course_item_types', array(
        'lesson',
    ));
}