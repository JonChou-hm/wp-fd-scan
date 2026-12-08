<?php

/**
 * Functions related to Lessons
 */

if ( ! defined( 'ABSPATH' ) ) {
    return;
}

/**
 * Return if the lesson is free for preview.
 *
 * @param void $lesson_id
 * @return boolean
 */
function eddc_is_lesson_free_for_preview( $lesson_id ) {
    $lesson = new EDDC_Lesson( $lesson_id );
    return $lesson->is_free_for_preview();
}

/**
 * Return the instantiated object
 *
 * @param integer|WP_Post $lesson
 * @return void
 */
function eddc_get_lesson( $lesson ) {
    if ( 'lesson' !== get_post_type( $lesson ) ) {
        return false;
    }

    return new EDDC_Lesson( $lesson );
}