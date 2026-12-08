<?php
/**
 * Lessons View in Courses
 */

$course_id = $data['post_id'];
$post_type = $data['post_type'];
if ( 'download' === $post_type ) {
    $courses = eddc_get_courses();
    if ( ! $courses ) {
        echo '<p>' . esc_html_e( 'Create a Course to connect it to a Download', 'edd-courses' ) . '</p>';
    } else {
        echo '<p>';
        echo '<select name="_course_id">';
        echo '<option value="0" ' . selected( 0, absint( $course_id ) ) . '>' . __( 'Select a Course', 'edd-courses' ) . '</option>'; 
        foreach ( $courses as $course ) {
            echo '<option value="' . $course->ID . '" ' . selected( $course->ID, absint( $course_id ) ) . '>' . $course->post_title . '</option>'; 
        }
        echo '</select>';
        echo '<em class="description">' . __( 'Select a course and save the Download to render the Course Curriculum', 'edd-courses' ) . ' </em>';
        echo '</p>';
    }
}
?>
<div class="course-content" id="eddCourseBuilder"></div>