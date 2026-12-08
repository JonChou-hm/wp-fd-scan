<?php
/**
 * Class for handling a single Course Item
 */

 if ( ! defined( 'ABSPATH' ) ) { return; }

/**
 * Course Item Class
 */
class EDDC_Course_Item extends EDDC_Post_Type {

    /**
     * Get related Course ID
     *
     * @return mixed
     */
    public function get_course_id() {
        return $this->get_meta( '_course_id' );
    }

    /**
     * Return the Course object
     *
     * @return false|EDDC_Course
     */
    public function get_course() {
        $course_id = $this->get_course_id();
        if ( ! $course_id ) {
            return false;
        }

        return new EDDC_Course( $course_id );
    }

    /**
     * Return the Next Item
     *
     * @return EDDC_Course_Item|false
     */
    public function get_next_item() {
        $course = $this->get_course();
        if ( ! $course ) {
            return false;
        }

        return $course->get_next_item( $this->get_id() );
    }

    /**
     * Return if the lesson is free for preview.
     *
     * @return boolean
     */
    public function is_free_for_preview() {
        return (bool) $this->get_meta( '_free_preview' );
    }

    /**
     * Is this available for the current viewer?
     *
     * @return boolean
     */
    public function is_available() {
        if ( $this->is_free_for_preview() ) {
            return true;
        }

        $course_id = $this->get_course_id();
        if ( ! $course_id ) { return false; }

        $student = new EDDC_Student();
        // This is not for preview :)
        if ( $student->is_visitor() ) { return false; }

        if ( ! $student->has_access_to_course( $course_id ) ) {
            return false;
        }

        return true;
    }

    /**
     * Course Item Content
     *
     * @return void
     */
    public function content( $content ) {
        if ( ! $this->is_available() ) {
            edd_get_template_part( 'course-item', 'unavailable' );
            return;
        }

        $this->available_content( $content );
        $this->complete_button();
    }

    /**
     * Complete Button
     *
     * @return void
     */
    public function complete_button() {
        $student = new EDDC_Student();
        // This is not for preview :)
        if ( $student->is_visitor() ) { return false; }

        if ( ! $student->has_access_to_course( $this->get_course_id() ) ) {
            return false;
        }

        $url = get_permalink( $this->get_id() );
        $url = add_query_arg( 'eddc-complete', $this->get_id(), $url );
        $url = add_query_arg( 'security', wp_create_nonce( 'edd-course-item' ), $url );
        echo '<a class="button blue edd-submit edd-course-complete" href="' . esc_attr( $url ) . '">' . __( 'Complete', 'edd-courses' ) . '</a>';
    }

    /**
     * Available Content
     *
     * @return void
     */
    public function available_content( $content = '' ) {
        echo $content;
    }
}