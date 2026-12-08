<?php
/**
 * Functions related to Downloads
 */

/**
 * Get the Course ID by download.
*
* @param integer $download_id
* @return void
*/
function eddc_get_course_id_by_download( $download_id ) {
    return absint( get_post_meta( $download_id, '_course_id', true ) );
}

/**
 * Get the Download ID by course.
 *
 * @param integer $course_id
 * @return void
 */
function eddc_get_download_id_by_course( $course_id ) {
    return absint( get_post_meta( $course_id, '_download_id', true ) );
}