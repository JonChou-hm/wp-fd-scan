<?php

/**
 * Cart Integration with EDD and the whole Checkout flow.
 */

if ( ! defined( 'ABSPATH' ) ) {
    return;
}

class EDDC_Cart {
    
    /**
     * Constructor
     */
    public function __construct() {
        add_filter( 'edd_add_to_cart_item', array( $this, 'add_to_cart_item' ) );
        add_action( 'edd_update_payment_status', array( $this, 'enroll_student_on_status_change' ), 20, 3 );
    }

    /**
     * Enroll Student
     * 
     * @todo Enroll only once. Maybe move this to Attach or Insert.
     *
     * @param integer     $payment_id
     * @param EDD_Payment $payment
     * @return void
     */
    public function enroll_student_on_status_change( $payment_id, $status, $old_status ) {
        if ( 'publish' === $status ) {
            $payment = new EDD_Payment( $payment_id );
            $user_id = $payment->user_id;
            if ( $user_id ) {
                $student = new EDDC_Student( $user_id );
                $cart_details = $payment->cart_details;
                if ( ! $cart_details || ! is_array( $cart_details ) ) { return; }

                foreach ( $cart_details as $item ) {

                    $options = isset( $item['item_number']['options'] ) ? $item['item_number']['options'] : array();
        
                    if ( isset( $options['course_id'] ) && is_numeric( $options['course_id'] ) ) {
                        $student->enroll_to( $options['course_id'] );
                    }
                }
            }
        }
    }

    /**
     * Add the Course ID to the item.
     *
     * @param array $item
     * @return void
     */
    public function add_to_cart_item( $item ) {
        $course_id = eddc_get_course_id_by_download( $item['id'] );
        if ( $course_id ) {
            $item['options']['course_id'] = $course_id;
        }
        return $item;
    }
}