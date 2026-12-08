<?php
/**
 * Class to define the AJAX for Courses
 */

 class EDDC_Courses_AJAX {

    /**
     * Constructor method
     */
    public function __construct() {
        $actions = array(
            'eddc_save_item_lesson' => false,
            'eddc_save_item_module' => false,
            'eddc_get_items'        => false,
            'eddc_unlink_item_lesson' => false,
            'eddc_unlink_item_module' => false,
            'eddc_delete_item_module' => false,
            'eddc_delete_item_lesson' => false,
            'eddc_preview_item_lesson' => false,
        );

        foreach( $actions as $action => $nopriv ) {
            add_action( 'wp_ajax_' . $action, array( $this, $action ) );

            if ( $nopriv ) {
                add_action( 'wp_ajax_nopriv_' . $action, array( $this, $action ) );
            }
        }
    }

    /**
     * Toggle lesson preview
     *
     * @return void
     */
    public function eddc_preview_item_lesson() {
        $this->check_ajax();

        $item_id = isset( $_REQUEST['id'] ) ? absint( $_REQUEST['id'] ) : 0;

        if ( ! $item_id ) {
            $this->send_error( __( 'No Lesson.', 'edd-courses' ) );
        }

        $lesson  = new EDDC_Lesson( $item_id );
        $preview = $lesson->is_free_for_preview();

        if ( $preview ) {
            $lesson->delete_meta( '_free_preview' );
        } else {
            $lesson->update_meta( '_free_preview', 1 );
        }

        $item_data = array(
            'id'      => $item_id,
            'preview' => $preview ? false : true,
        );

        wp_send_json_success( array( 'item' => $item_data ) );
        wp_die();
    }

    /**
     * Unlink the lesson.
     *
     * @return void
     */
    public function eddc_unlink_item_lesson() {
        $this->check_ajax();

        $course_id = isset( $_REQUEST['course'] ) ? absint( $_REQUEST['course'] ) : 0;

        if ( ! $course_id ) {
            $this->send_error( __( 'No Course.', 'edd-courses' ) );
        }

        $item_id = isset( $_REQUEST['item'] ) ? absint( $_REQUEST['item'] ) : 0;
        $result  = delete_post_meta( $item_id, '_course_id', $course_id );

        if ( $result ) {
            wp_send_json_success();
        } else {
            $this->send_error( __( 'Something went wrong. Could not unlink the Lesson.', 'edd-courses' ) );
        }
        
        wp_die();
    }

    /**
     * Delete the Lesson.
     *
     * @return void
     */
    public function eddc_delete_item_lesson() {
        $this->check_ajax();

        $course_id = isset( $_REQUEST['course'] ) ? absint( $_REQUEST['course'] ) : 0;

        if ( ! $course_id ) {
            $this->send_error( __( 'No Course.', 'edd-courses' ) );
        }

        $item_id = isset( $_REQUEST['item'] ) ? absint( $_REQUEST['item'] ) : 0;
        $result  = wp_delete_post( $item_id, true );

        if ( false !== $result ) {
            wp_send_json_success();
        } else {
            $this->send_error( __( 'Something went wrong. Lesson Could not be deleted', 'edd-courses' ) );
        }
        
        wp_die();
    }

    /**
     * Unlink the module.
     *
     * @return void
     */
    public function eddc_unlink_item_module() {
        $this->check_ajax();

        $course_id = isset( $_REQUEST['course'] ) ? absint( $_REQUEST['course'] ) : 0;

        if ( ! $course_id ) {
            $this->send_error( __( 'No Course.', 'edd-courses' ) );
        }

        $item_id = isset( $_REQUEST['item'] ) ? absint( $_REQUEST['item'] ) : 0;
        $result  = delete_term_meta( $item_id, '_course_id', $course_id );

        if ( $result ) {
            wp_send_json_success();
        } else {
            $this->send_error( __( 'Something went wrong. Could not unlink the Module.', 'edd-courses' ) );
        }
        
        wp_die();
    }

    /**
     * Delete the module.
     *
     * @return void
     */
    public function eddc_delete_item_module() {
        $this->check_ajax();

        $course_id = isset( $_REQUEST['course'] ) ? absint( $_REQUEST['course'] ) : 0;

        if ( ! $course_id ) {
            $this->send_error( __( 'No Course.', 'edd-courses' ) );
        }

        $item_id = isset( $_REQUEST['item'] ) ? absint( $_REQUEST['item'] ) : 0;
        $result  = wp_delete_term( $item_id, 'module' );

        if ( ! is_wp_error( $result ) ) {
            wp_send_json_success();
        } else {
            $this->send_error( $result->get_error_message() );
        }
        
        wp_die();
    }

    /**
     * Get all the items of the course
     *
     * @return void
     */
    public function eddc_get_items() {
        $this->check_ajax();

        $course_id = isset( $_REQUEST['course'] ) ? absint( $_REQUEST['course'] ) : 0;

        if ( ! $course_id ) {
            $this->send_error( __( 'No Course.', 'edd-courses' ) );
        }

        $course = new EDDC_Course( $course_id );
        $items  = $course->get_prepared_items( true );

        wp_send_json_success( $items );
        wp_die();
    }

    
    /**
     * Create a Module or Update
     *
     * @return void
     */
    public function eddc_save_item_module() {
        $this->check_ajax();

        $item = isset( $_REQUEST['item'] ) ? $_REQUEST['item'] : false;

        if ( ! $item ) {
            $this->send_error( __( 'No Item given', 'edd-courses' ) );
        }

        $type = isset( $item['type'] ) ? $item['type'] : false;

        if ( ! $type ) {
            $this->send_error( __( 'No Item Type Provided', 'edd-courses' ) );
        }

        $course_id = isset( $_REQUEST['course'] ) ? absint( $_REQUEST['course'] ) : 0;

        if ( ! $course_id ) {
            $this->send_error( __( 'No Course.', 'edd-courses' ) );
        }

        $module_id = isset( $item['id'] ) ? absint( $item['id'] ) : 0;
        
        if ( ! $module_id ) {
            $term = wp_insert_term( $item['text'], 'module' );
            
            if ( is_wp_error( $term ) ) {
                $this->send_error( $term->get_error_message() );
            }

            $module_id = absint( $term['term_id'] );
        } else {
            $term = wp_update_term( $module_id, 'module', array( 'name' => $item['text'] ) );

            if ( is_wp_error( $term ) ) {
                $this->send_error( $term->get_error_message() );
            }
        }

        $parent_id = isset( $item['parent_id'] ) ? absint( $item['parent_id'] ) : 0;

        $item_data = [
            'id' => $module_id,
            'text' => $item['text'],
        ];

        if ( $course_id ) {
            update_term_meta( $module_id, '_course_id', $course_id );
        }

        if ( $parent_id ) {
            wp_update_term( $module_id, 'module', array( 'parent' => $parent_id ) );
        }

        wp_send_json_success( array( 'item' => $item_data ) );
        wp_die();
    }

    /**
     * Create a Lesson
     *
     * @return void
     */
    public function eddc_save_item_lesson() {
        $this->check_ajax();

        $item = isset( $_REQUEST['item'] ) ? $_REQUEST['item'] : false;

        if ( ! $item ) {
            $this->send_error( __( 'No Item given', 'edd-courses' ) );
        }

        $type = isset( $item['type'] ) ? $item['type'] : false;

        if ( ! $type ) {
            $this->send_error( __( 'No Item Type Provided', 'edd-courses' ) );
        }

        $course_id = isset( $_REQUEST['course'] ) ? absint( $_REQUEST['course'] ) : 0;

        if ( ! $course_id ) {
            $this->send_error( __( 'No Course.', 'edd-courses' ) );
        }

        $lesson_id = isset( $item['id'] ) ? absint( $item['id'] ) : 0;
        
        if ( ! $lesson_id ) {
            $lesson_id = wp_insert_post([
                'post_status' => 'publish',
                'post_type'   => 'lesson',
                'post_title'  => $item['text'],
            ],
            true );

            if ( is_wp_error( $lesson_id ) ) {
                $this->send_error( $lesson_id->get_error_message() );
            }
        } else {

            if ( 'lesson' !== get_post_type( $lesson_id ) ) {
                $this->send_error( __( 'Provided Item is not a Lesson', 'edd-courses' ) );
            }

            wp_update_post([
                'ID' => $lesson_id,
                'post_title' => $item['text']
            ]);
        }

        $parent_id = isset( $item['parent_id'] ) ? absint( $item['parent_id'] ) : 0;

        $item_data = [
            'id' => $lesson_id,
            'text' => get_the_title( $lesson_id ),
        ];

        if ( $course_id ) {
            update_post_meta( $lesson_id, '_course_id', $course_id );
        }

        if ( $parent_id ) {
            wp_set_post_terms( $lesson_id, array( $parent_id ), 'module', true );
        }

        wp_send_json_success( array( 'item' => $item_data ) );
        wp_die();
    }

    /**
     * Check the AJAX request for the nonce.
     *
     * @return void
     */
    public function check_ajax() {
        check_ajax_referer( 'eddc-admin', 'nonce', true );
    }

    /**
     * Send a JSON error
     *
     * @param string $error
     * @return void
     */
    public function send_error( $error ) {
        wp_send_json_error( $error );
        wp_die();
    }
 }

 new EDDC_Courses_AJAX();