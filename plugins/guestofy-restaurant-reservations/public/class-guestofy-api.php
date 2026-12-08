<?php

/**
 * @link       http://southcorner.io/
 * @since      1.0.0
 *
 * @package    Guestofy
 * @subpackage Guestofy/public
 */

defined( 'ABSPATH' ) || exit;

/**
 * @package    Guestofy
 * @subpackage Guestofy/public
 * @author     Southcorner Web Development <mike@southcorner.io>
 */
class Guestofy_API
{

    /**
     * @return void
     */
    public function register_experience_meta_fields()
    {

        register_meta( 'post', 'reserved_seats',
            array(
                'object_subtype' => 'room',
                'single'         => true,
                'type'           => 'array',
                'show_in_rest'   => array(
                    'schema' => array(
                        'items' => array(
                            'type'       => 'object',
                            'properties' => array(
                                'date'    => array(
                                    'type' => 'string',
                                ),
                                'seat_id' => array(
                                    'type' => 'string',
                                ),
                            ),
                        ),
                    ),
                ),
            )
        );

        register_meta( 'post', 'layout', array(
            'object_subtype' => 'room',
            'single'         => true,
            'show_in_rest'   => true,
            'type'           => 'string',
        ) );
    }

    /**
     * Register custom rest routes.
     *
     * @return void
     */
    public function register_custom_rest_routes()
    {
        register_rest_route( 'reservations/v1', '/woocommerce-reservation', array(
            'methods'  => 'POST',
            'callback' => array( $this, 'woocommerce_reservation' ),
        ) );

        register_rest_route( 'reservations/v1', '/email-reservation', array(
            'methods'  => 'POST',
            'callback' => array( $this, 'email_reservation' ),
        ) );

        register_rest_route( 'reservations/v1', '/products', array(
            'methods'  => 'GET',
            'callback' => array( $this, 'products' ),
        ) );

        register_rest_route( 'reservations/v1', '/reservations', array(
            'methods'  => 'GET',
            'callback' => array( $this, 'reservations' ),
            'args'     => array(
                'room_id'  => array(
                    'required' => true,
                    'type'     => 'number',
                ),
                'event_id' => array(
                    'required' => false,
                    'type'     => 'number',
                    'default'  => 0,
                ),
                'date'     => array(
                    'required' => true,
                    'type'     => 'string',
                ),
                'time_slot'    => array(
                    'required' => false,
                    'type'     => 'array|string',
                    'default'  => array(),
                ),
            ),
        ) );

        register_rest_route( 'reservations/v1', '/products/categories', array(
            'methods'  => 'GET',
            'callback' => array( $this, 'products_categories' ),
        ) );

        register_rest_route( 'reservations/v1', '/time-slots/(?P<date>[\S]+)', array(
            'methods'  => 'GET',
            'callback' => array( $this, 'time_slots' ),
        ) );
    }

    /**
     * Return the time slots for a specific date.
     * 
     * @since 1.0.0.
     * 
     * @return void
     */
    public function time_slots( $data )
    {
        $time_slot_entries    = json_decode( get_option( 'rv_time_slots', array() ) );
        $time_slot_exceptions = get_option( 'rv_time_slot_exceptions', array() );
        
        $date_is_today            = strtotime( date( 'Y-m-d' ) ) === strtotime( $data['date'] );
        $time                     = $date_is_today ? current_time('H:i') : '00:00';
        $current_time             = strtotime( $time, strtotime( $data['date'] ) );
        $day_index                = date( 'N', $current_time );

        $time_slots = array();

        foreach ( $time_slot_entries as $time_slot ) {

            if( in_array( $day_index, $time_slot->days ) ) { // Find the time slot with for the date.

                foreach ( $time_slot->times as $time ) { // Loop over all the times in the time slot.

                    $use_time_slot = apply_filters( 'use_time_slot', true, $time[0], $current_time );

                    if( ! $use_time_slot ) continue;

                    if( ! $time_slot_exceptions ) { // If there are no exceptions we can skip checking for them and just add it right away.
                        $time_slots[] = $time;
                        continue;
                    }

                    foreach( $time_slot_exceptions as $time_slot_exception ) { // Go over all time slot exceptions.

                        $exception_start_date = strtotime( '00:00', strtotime( $time_slot_exception['dateRange'][0] ) );
                        $exception_end_date = strtotime( '23:59', strtotime( $time_slot_exception['dateRange'][1] ) );

                        // If the exception applies to the selected date.
                        if( $current_time >= $exception_start_date && $current_time <= $exception_end_date ) {
                            // We add and substract the one milisecond to avoid disabling both timeslots when they have overlapping start/end times.
                            $exception_start = strtotime( $time_slot_exception['timeRange'][0], $current_time ) + 1; // Get the start of the exception.
                            $exception_end = strtotime( $time_slot_exception['timeRange'][1], $current_time ) - 1; // Get the end of the exception.

                            if( 
                                ( strtotime( $time[0], $current_time ) >= $exception_start && strtotime( $time[0], $current_time ) <= $exception_end) ||
                                ( strtotime( $time[1], $current_time ) >= $exception_start && strtotime( $time[1], $current_time ) <= $exception_end) || 
                                ( strtotime( $time[0], $current_time ) <= $exception_start && strtotime( $time[1], $current_time ) >= $exception_end)
                            ) {
                                continue 2;
                            }
                        }
                    }

                    $time_slots[] = $time;
                }

                break;
            }

        }

        return $time_slots;
    }

    public function reservations( $request )
    {
        $reservations = guestofy_get_reservations(
            $request->get_param( 'date' ),
            $request->get_param( 'room_id' ),
            $request->get_param( 'event_id' ),
            $request->get_param( 'time_slot' ),
            array('unconfirmed', 'confirmed', 'trash'),
        );

        $data = array();

        foreach ( $reservations as $index => $reservation ) {
            $data[$index]['id'] = $reservation->ID;
            $data[$index]['seat_ids'] = $reservation->seat_ids;
            $data[$index]['breaks'] = $reservation->breaks;
            $data[$index]['time_slot'] = $reservation->time_slot;
            $data[$index]['status'] = $reservation->post_status;

            // If the current user has manage_options capabilities.
            if( current_user_can( 'manage_options' ) ) {
                $data[$index]['name'] = $reservation->customer_name;
                $data[$index]['email'] = $reservation->customer_email;
                $data[$index]['phone'] = $reservation->customer_phone;
                $data[$index]['room'] = get_the_title( $reservation->room_id );
                $data[$index]['time_slot'] = $reservation->time_slot;
                $data[$index]['people'] = $reservation->people;
                $data[$index]['objects'] = guestofy_html_format_table_and_seat_numbers_by_seat_id( $reservation->room_id, $reservation->seat_ids );
            }

            if( current_user_can( 'manage_options' ) && $reservation->wc_order_id ) {
                $order = new WC_Order( $reservation->wc_order_id );

                $data[$index]['products'] = array();

                foreach ( $order->get_items() as $order_item ) {
                    $break_key = $order_item->get_meta( __( 'Break', 'guestofy-restaurant-reservations' ) );
                    $data[$index]['products'][$break_key][] = array( 'id' => $order_item->get_product_id(), 'qty' => $order_item->get_quantity(), 'name' => $order_item->get_name() );
                }
            }
        }

        // Sort the reservations by table number.
        usort( $data, function($a, $b)
        {
            return strcmp( $a['objects'], $b['objects'] );
        } );

        return $data;

    }

    /**
     * Get the product categories.
     *
     * @return array
     */
    public function products_categories()
    {
        $data = array();
        $categories = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false ) );

        foreach ( $categories as $index => $category ) {
            $data[$index]['slug'] = $category->slug;
            $data[$index]['name'] = $category->name;
        }

        return $data;
    }

    /**
     * Upade the reserved seats and notify the customer by email.
     *
     * @param  WP_REST_Request $request
     * @return bool|WP_Error
     */
    public function email_reservation( WP_REST_Request $request )
    {
        $room_id = $request->get_param( 'room_id' );
        $selected_seats = $request->get_param( 'selected_seats' );
        $date = $request->get_param( 'date' );
        $time_slot = $request->get_param( 'time_slot' );

        // Check if the seats are available for reservation.
        if ( ! guestofy_seats_are_available( $selected_seats, $date, $room_id, 0, array(), $time_slot ) ) {
            return new WP_Error( 'seat_taken', __( 'One or more of the chosen seats have already been taken. Please refresh the page.' ), array( 'status' => 403 ) );
        }

        // Create a new reservation.
        $reservation_id = guestofy_create_reservation( array(
            'room_id'          => $room_id,
            'seat_ids'         => $selected_seats,
            'customer_email'   => sanitize_text_field( $request->get_param( 'email' ) ),
            'customer_name'    => sanitize_text_field( $request->get_param( 'name' ) ),
            'reservation_date' => $date,
            'time_slot'        => $time_slot,
            'customer_phone'   => sanitize_text_field( $request->get_param( 'phone' ) ),
            'people'           => sanitize_text_field( $request->get_param( 'people' ) ),
        ), 'unconfirmed' );

        $reservations = guestofy_get_reservations( $request->get_param( 'date' ), $room_id, 0, array(), array( 'unconfirmed', 'confirmed' ) );

        $data = array();

        foreach ( $reservations as $index => $reservation ) {
            $data[$index]['id'] = $reservation->ID;
            $data[$index]['seat_ids'] = $reservation->seat_ids;
            $data[$index]['breaks'] = $reservation->breaks;
            $data[$index]['time_slot'] = $reservation->time_slot;
            $data[$index]['status'] = $reservation->post_status;

            // If the current user has manage_options capabilities.
            if( current_user_can( 'manage_options' ) ) {
                $data[$index]['name'] = $reservation->customer_name;
                $data[$index]['email'] = $reservation->customer_email;
                $data[$index]['room'] = get_the_title( $reservation->room_id );
                $data[$index]['time_slot'] = $reservation->time_slot;
                $data[$index]['people'] = $reservation->people;
                $data[$index]['objects'] = guestofy_html_format_table_and_seat_numbers_by_seat_id( $reservation->room_id, $reservation->seat_ids );
            }
        }

        return $data;
    }

    /**
     * Generate the output for the product endpoint.
     *
     * @param  WP_REST_Request  $request
     * @return WP_REST_Response $response
     */
    public function products( WP_REST_Request $request )
    {
        $products = wc_get_products( array(
            'page'     => $request->get_param( 'page' ),
            'paginate' => true,
            'limit'    => $request->get_param( 'per_page' ),
            'type'     => 'simple',
            'category' => $request->get_param( 'category' ),
        ) );

        $data = array();

        foreach ( $products->products as $index => $product ) {
            $data[$index]['id'] = $product->get_id();
            $data[$index]['name'] = $product->get_name();
            $data[$index]['image_url'] = wp_get_attachment_image_url( $product->get_image_id() );
            $data[$index]['price_html'] = $product->get_price_html();
            $data[$index]['short_description'] = $product->get_short_description();
        }

        $response = new WP_REST_Response( $data );

        $response->header( 'X-WP-Total', $products->total );
        $response->header( 'X-WP-TotalPages', $products->max_num_pages );

        return $response;
    }

}
