<?php
defined( 'ABSPATH' ) || exit;
class Zeventra_EB_Booking_Payment_Metabox {

    public function __construct() {

        add_action(
            'save_post_zozo_booking',
            array( $this, 'save_metabox' )
        );
    }

    public function save_metabox( $post_id ) {

        if (
            ! isset( $_POST['zozo_payment_status_nonce'] ) ||
            ! wp_verify_nonce(
                sanitize_text_field(
                    wp_unslash(
                        $_POST['zozo_payment_status_nonce']
                    )
                ),
                'zozo_payment_status_nonce'
            )
        ) {
            return;
        }

        if (
            defined( 'DOING_AUTOSAVE' ) &&
            DOING_AUTOSAVE
        ) {
            return;
        }

        if ( ! current_user_can( 'edit_post', $post_id ) ) {
            return;
        }

        if ( ! isset( $_POST['zozo_payment_status'] ) ) {
            return;
        }

        $previous_payment_status = get_post_meta(
            $post_id,
            '_zozo_payment_status',
            true
        );

        $new_payment_status = sanitize_key(
            wp_unslash(
                $_POST['zozo_payment_status']
            )
        );

        if (
            class_exists( 'Zeventra_EB_Booking_Payment' ) &&
            Zeventra_EB_Booking_Payment::is_fully_refund_locked( $post_id )
        ) {
            Zeventra_EB_Booking_Payment::maybe_restore_full_refund_state( $post_id );
            return;
        }

        if (
            class_exists( 'Zeventra_EB_Booking_Payment' ) &&
            Zeventra_EB_Booking_Payment::is_refund_locked( $post_id ) &&
            'paid' === $new_payment_status
        ) {
            return;
        }

        update_post_meta(
            $post_id,
            '_zozo_payment_status',
            $new_payment_status
        );

        /*
         * When admin marks Manual Payment as paid via this metabox,
         * reuse the same gateway sync routine (mark_paid).
         */
        if (
            'paid' === $new_payment_status &&
            'paid' !== $previous_payment_status &&
            'free' !== $previous_payment_status &&
            ! in_array(
                get_post_status( $post_id ),
                array( 'confirmed' ),
                true
            ) &&
            class_exists( 'Zeventra_EB_Booking_Payment' )
        ) {

            $existing_txn = get_post_meta(
                $post_id,
                '_zozo_transaction_id',
                true
            );

            // Undo the meta write above so mark_paid() owns the paid transition under lock.
            update_post_meta(
                $post_id,
                '_zozo_payment_status',
                $previous_payment_status
            );

            if ( Zeventra_EB_Booking_Payment::mark_paid(
                $post_id,
                ! empty( $existing_txn )
                    ? $existing_txn
                    : 'MANUAL-' . time()
            ) ) {
                update_post_meta(
                    $post_id,
                    '_zozo_booking_status',
                    'approved'
                );
            }
        }
    }
}

// new Zeventra_EB_Booking_Payment_Metabox();
