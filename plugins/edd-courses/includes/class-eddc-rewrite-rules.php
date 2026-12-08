<?php

/**
 * Rewrite Rules for EDD Courses.
 */

if ( ! defined( 'ABSPATH' ) ) { return; }

class EDDC_Rewrite_Rules {
    
    /**
     * Constructor
     */
    public function __construct() {
        add_filter( 'generate_rewrite_rules', array( $this, 'generate_rules' ) );
        add_filter( 'post_type_link', array( $this, 'change_link' ), 10, 2 );
        add_action( 'template_redirect', array( $this, 'redirect_on_item_complete' ) );
    }

    /**
     * Redirect on Item Complete.
     *
     * @return void
     */
    public function redirect_on_item_complete() {
        $types = eddc_get_course_item_types();

        if ( ! is_singular( $types ) ) {
            return;
        }

        if ( isset( $_GET['eddc-complete'] ) && absint( $_GET['eddc-complete'] ) ) {
            $id   = absint( $_GET['eddc-complete'] );
            $item = eddc_get_course_item( $id );
            if ( $item->is_available() ) {
                $student = new EDDC_Student();
                $marked  = $student->mark_complete( $item );
                if ( $marked ) {
                    $next_item = $item->get_next_item();
                    if ( false !== $next_item ) {
                        wp_redirect( get_permalink( $next_item->get_id() ) );
                        exit();
                    }
                }
            }
        }
    }

    /**
     * Changing the Post Type Link
     *
     * @param string $permalink
     * @param WP_Post $post
     * @return void
     */
    public function change_link( $permalink, $post ) {
    
        if( 'lesson' === get_post_type( $post ) ) {

            $lesson = new EDDC_Lesson( $post );
            $course = $lesson->get_course();

            if ( false !== $course ) {
                $link = trailingslashit( get_permalink( $course->get_id() ) );
                $link .= $this->get_lesson_slug();
                $link .= '/' . $lesson->get_slug();
                $permalink = $link;
            }
        }
        return $permalink;
    
    }

    /**
     * Generating Rules for Courses
     *
     * @param WP_Rewrite $wp_rewrite
     * @return void
     */
    public function generate_rules( $wp_rewrite ) {
        $rules = array();

        $courses_slug = $this->get_courses_slug();
        $lesson_slug  = $this->get_lesson_slug();
        $rules[ $courses_slug . '/([^/]*)/' . $lesson_slug . '/([^/]*)$'] = 'index.php?post_type=lesson&name=$matches[2]&course=$matches[1]';
    
        // merge with global rules
        $wp_rewrite->rules = $rules + $wp_rewrite->rules;
    }

    /**
     * Return 'courses' programmatically.
     *
     * @return void
     */
    private function get_courses_slug() {
        return $this->get_slug( 'courses' );
    }

    /**
     * Return 'lesson' programmatically.
     *
     * @return void
     */
    private function get_lesson_slug() {
        return $this->get_slug( 'lesson' );
    }

    /**
     * Return a slug programmatically.
     *
     * @return void
     */
    private function get_slug( $post_type ) {
        $post_link     = get_post_type_archive_link( $post_type );
        $post_link_arr = array_filter( explode( '/', $post_link ) );
        $slug     = end( $post_link_arr );
        return $slug;
    }
}