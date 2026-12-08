<?php

if ( ! defined( 'ABSPATH' ) ) exit;

class Librax_Invoice_Compat {

    public function get_all_item_meta( $item ) {
        $meta = [];

        // Product Add-Ons
        $addons = $this->get_product_addons( $item );
        if ( ! empty( $addons ) ) {
            $meta['addons'] = $addons;
        }

        // YITH Product Add-Ons
        $yith = $this->get_yith_addons( $item );
        if ( ! empty( $yith ) ) {
            $meta['yith_addons'] = $yith;
        }

        // WooCommerce Subscriptions
        $subs = $this->get_subscription_meta( $item );
        if ( ! empty( $subs ) ) {
            $meta['subscription'] = $subs;
        }

        // WooCommerce Bookings
        $booking = $this->get_booking_meta( $item );
        if ( ! empty( $booking ) ) {
            $meta['booking'] = $booking;
        }

        return $meta;
    }

    /**
     * Product Add-Ons
     */
    private function get_product_addons( $item ) {
        $addons = [];

        $meta_data = $item->get_formatted_meta_data();

        foreach ( $meta_data as $meta ) {
            // Excluding WooCommerce default fields
            if ( in_array( $meta->key, [ '_qty', '_tax_class', '_line_total', '_line_tax' ] ) ) {
                continue;
            }

            $addons[] = $meta->display_key . ': ' . $meta->display_value;
        }

        return $addons;
    }


    /**
     * YITH Product Add-Ons
     */
    private function get_yith_addons( $item ) {
        if ( ! class_exists( 'YITH_WAPO' ) ) {
            return [];
        }

        $addons    = [];
        $meta_data = $item->get_meta_data();

        foreach ( $meta_data as $meta ) {
            $data  = $meta->get_data();
            $key   = isset( $data['key'] ) ? $data['key'] : '';
            $value = isset( $data['value'] ) ? $data['value'] : '';

            if ( ! $key || ! $value ) {
                continue;
            }

            if ( strpos( $key, '_ywapo_option_' ) !== false && strpos( $key, '_label_' ) === false ) {

                $label_key = str_replace( '_option_', '_option_label_', $key );
                $label     = $item->get_meta( $label_key );

                if ( $label && $value ) {
                    $addons[] = $label . ': ' . $value;
                }
            }
        }

        return $addons;
    }

    /**
     * WooCommerce Subscriptions
     */
    private function get_subscription_meta( $item ) {
        if ( ! class_exists( 'WC_Subscriptions' ) ) {
            return [];
        }

        $meta = [];

        $start_date = $item->get_meta( '_schedule_start' );
        $trial_end  = $item->get_meta( '_schedule_trial_end' );
        $next_payment = $item->get_meta( '_schedule_next_payment' );

        if ( $start_date ) {
            $meta[] = 'Start Date: ' . wc_format_datetime( new WC_DateTime( $start_date ) );
        }

        if ( $trial_end ) {
            $meta[] = 'Trial Ends: ' . wc_format_datetime( new WC_DateTime( $trial_end ) );
        }

        if ( $next_payment ) {
            $meta[] = 'Next Payment: ' . wc_format_datetime( new WC_DateTime( $next_payment ) );
        }

        return $meta;
    }

    /**
     * WooCommerce Bookings
     */
    private function get_booking_meta( $item ) {
        if ( ! class_exists( 'WC_Bookings' ) ) {
            return [];
        }

        $meta    = [];
        $item_id = $item->get_id();

        $booking_ids = WC_Booking_Data_Store::get_booking_ids_from_order_item_id( $item_id );

        if ( empty( $booking_ids ) ) {
            return [];
        }

        foreach ( $booking_ids as $booking_id ) {

            $booking = new WC_Booking( $booking_id );

            if ( ! $booking ) {
                continue;
            }

            $start = $booking->get_start_date();
            $end   = $booking->get_end_date(); 

            if ( $start && $end ) {
                $meta[] = __( 'Booking', 'librax-invoice' ) . ': ' . $start . ' - ' . $end;
            } elseif ( $start ) {
                $meta[] = __( 'Booking', 'librax-invoice' ) . ': ' . $start;
            }


            $persons = $booking->get_persons();
            if ( ! empty( $persons ) ) {
                foreach ( $persons as $type => $count ) {
                    $meta[] = __( 'Persons', 'librax-invoice' ) . ' (' . $type . '): ' . $count;
                }
            }
        }

        return $meta;
    }

}
