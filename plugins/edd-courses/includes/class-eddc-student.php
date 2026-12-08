<?php

/**
 * Student Class extended from EDD Customer
 */

if ( ! defined( 'ABSPATH' ) ) {
    return;
}

class EDDC_Student {
    
    /**
     * User ID
     *
     * @var integer
     */
    private $id = 0;

    /**
     * Constructor
     */
    public function __construct( $user_id = 0 ) {
        if ( $user_id ) {
            $this->id = $user_id;
        } else {
            $this->id = get_current_user_id();
        }
    }

    /**
     * Is this student just a visitor?
     *
     * @return boolean
     */
    public function is_visitor() {
        return $this->get_id() === 0;
    }

    /**
     * Get ID
     *
     * @return void
     */
    public function get_id() {
        return $this->id;
    }

    /**
     * Set ID
     *
     * @param integer $id
     * @return void
     */
    public function set_id( $id ) {
        $this->id = $id;
    }

    /**
     * Return if this student has access or not.
     * 
     * @return boolean
     */
    public function has_access_to_course( $course_id ) {
        $course      = new EDDC_Course( $course_id );
        $download_id = $course->get_download_id();
        // No Download? Then it's a free one.
        if ( ! $download_id ) {
            return true;
        }

        return apply_filters( 'eddc_has_access_to_course', edd_has_user_purchased( $this->get_id(), $download_id ), $course_id, $download_id, $this );
    }

    /**
     * Mark the Item as Completed.
     *
     * @param EDDC_Course_Item $item
     * @return void
     */
    public function mark_complete( EDDC_Course_Item $item ) {
        $course_id = $item->get_course_id();

        if ( ! $this->has_access_to_course( $course_id ) ) {
            return false;
        }

        $progress  = $this->get_course_progress( $course_id );
        if ( ! $progress ) {
            $progress = array();
        }

        $progress[] = $item->get_id();
        $this->set_course_progress( $course_id, $progress );

        if( $this->has_completed_course( $course_id ) ) {
            do_action( 'edd_course_completed', $course_id, $this );
        }

        return true;
    }

    /**
     * Return if the student has completed a course.
     *
     * @param  integer $course_id
     * @return boolean
     */
    public function has_completed_course( $course_id ) {
        $course = eddc_get_course( $course_id );
        if ( ! $course ) { return false; }

        $course_items = array_unique( $course->get_trackable_items() );
        $progress     = array_unique( $this->get_course_progress() );
        return !array_diff( $course_items, $progress );
    }

    /**
     * Return if the student has completed a course.
     *
     * @param  integer $course_id
     * @return boolean
     */
    public function has_completed_item( $item_id, $course_id = 0 ) {
        if ( ! $course_id ) {
            $item = new EDDC_Course_Item( $item_id );
            $course_id = $item->get_course_id();
        }
        $progress = array_unique( $this->get_course_progress( $course_id ) );
        return in_array( $item_id, $progress );
    }

    /**
     * Return the complete count
     *
     * @param integer $course_id
     * @return void
     */
    public function completed_count( $course_id ) {
        return count( array_unique( $this->get_course_progress( $course_id ) ) );
    }

    /**
     * Get the Course Progress
     *
     * @param integer $course_id
     * @return array
     */
    public function get_course_progress( $course_id ) {
        $progress = get_user_meta( $this->get_id(), '_course_' . $course_id, true );
        if ( ! $progress ) {
            $progress = array();
        }
        return $progress;
    }

    /**
     * Set the Course Progress
     *
     * @param integer $course_id
     * @return mixed
     */
    public function set_course_progress( $course_id, $progress = array() ) {
        $progress = array_unique( $progress );
        return update_user_meta( $this->get_id(), '_course_' . $course_id, $progress );
    }

    /**
     * Get all available courses.
     *
     * @return void
     */
    public function get_available_courses() {
        if ( $this->is_visitor() ) { return array(); }

        $customer = new EDD_Customer( $this->get_id(), true );
        $payments = $customer->get_payments();
    }

    /**
     * Get meta data from user
     *
     * @param string $meta_key
     * @param boolean $single
     * @return void
     */
    public function get_meta( $meta_key, $single = true ) {
        return get_user_meta( $this->get_id(), $meta_key, $single );
    }

    /**
     * Add Meta to User
     *
     * @param string $meta_key
     * @param mixed $meta_value
     * @return void
     */
    public function add_meta( $meta_key, $meta_value ) {
        return add_user_meta( $this->get_id(), $meta_key, $meta_value );
    }

    /**
     * Update Meta to User
     *
     * @param string $meta_key
     * @param mixed $meta_value
     * @return void
     */
    public function update_meta( $meta_key, $meta_value ) {
        return update_user_meta( $this->get_id(), $meta_key, $meta_value );
    }

    /**
     * Enroll the student to an ID
     * This can be used to enroll a user to a single lesson if needed.
     *
     * @param integer $post_id
     * @return void
     */
    public function enroll_to( $post_id ) {
        if ( $this->is_visitor() ) {
            return false;
        }

        $post_id = absint( $post_id );
        if ( ! $post_id ) { return false; }

        $added = $this->add_meta( '_eddc_enrolled', $post_id );
        if ( $added ) {
            do_action( 'eddc_student_enrolled', $post_id, $this->get_id(), $this );
        }
        return $added;
    }

    /**
     * Returns if the student is enrolled or not.
     *
     * @param integer $post_id
     * @return boolean
     */
    public function is_enrolled_to( $post_id ) {
        if ( $this->is_visitor() ) {
            return false;
        }

        // Getting an array of all enrolled IDs.
        $enrolled = array_unique( $this->get_meta( '_eddc_enrolled', false ) );

        if ( ! $enrolled ) { return false; }

        if ( ! in_array( $post_id, $enrolled ) ) {
            return false;
        }

        return true;
    }

    /**
     * Returns all enrolled IDs
     *
     * @param integer $post_id
     * @return boolean
     */
    public function get_enrolled_ids() {
        if ( $this->is_visitor() ) {
            return array();
        }

        // Getting an array of all enrolled IDs.
        return array_unique( $this->get_meta( '_eddc_enrolled', false ) );
    }
}