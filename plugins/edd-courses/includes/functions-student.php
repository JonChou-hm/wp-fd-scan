<?php

/**
 * Functions related to a student.
 */

if ( ! defined( 'ABSPATH' ) ) {
    return;
}

/**
 * Return the instantiated object
 *
 * @param integer $user_id
 * @return void
 */
function eddc_get_student( $user_id = 0 ) {
    return new EDDC_Student( $user_id );
}

/**
 * Show Available Courses
 *
 * @return void
 */
function eddc_available_courses_html() {
    global $courses, $post, $student;
    $student  = eddc_get_student();
    if ( $student->is_visitor() ) {
        return edd_login_form( get_permalink( $post ) );
    }

    $enrolled = $student->get_enrolled_ids();
    $courses  = array();
    if ( $enrolled ) {
        $courses = get_posts(array(
            'post_type' => 'any',
            'post__in'  => $enrolled
        ));
    }
    ob_start();
    edd_get_template_part( 'student', 'courses' );
    return ob_get_clean();
}
add_shortcode( 'eddc_available_courses', 'eddc_available_courses_html' );
