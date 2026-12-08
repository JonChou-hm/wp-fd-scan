<?php

/**
 * @link       http://southcorner.io/
 * @since      1.0.0
 *
 * @package    Guestofy
 * @subpackage Guestofy/includes
 */

defined( 'ABSPATH' ) || exit;

/**
 * Create a new reservation.
 *
 * @since 1.2.0.
 *
 * @param  array $args
 * @return int   $reservation_id
 */
function guestofy_create_reservation( $args, $status = 'confirmed' )
{
    $defaults = array(
        'event_id'         => 0,
        'room_id'          => 0,
        'wc_order_id'      => 0,
        'people'           => '-',
        'seat_ids'         => array(),
        'customer_email'   => '',
        'customer_name'    => '',
        'customer_phone'   => '',
        'reservation_date' => '',
        'breaks'           => array(),
        'time_slot'        => array(),
    );

    $meta = wp_parse_args( $args, $defaults );

    $reservation_id = wp_insert_post( array(
        'post_title'   => '',
        'post_content' => '',
        'post_status'  => $status,
        'post_type'    => 'reservation',
        'meta_input'   => $meta,
    ) );

    return $reservation_id;
}

/**
 * Get the reservations for a date and (optionally) a room/event.
 *
 * @param  string    $date
 * @param  int       $room_id
 * @param  int       $event_id
 * @return WP_Post[]
 */
function guestofy_get_reservations( $date, $room_id = 0, $event_id = 0, $time_slot = array(), $status = 'confirmed' )
{
    $args = array(
        'post_type'   => 'reservation',
        'numberposts' => -1,
        'meta_query'  => array(
            'relation' => 'AND',
            array(
                'key'   => 'reservation_date',
                'value' => $date,
            ),
        ),
        'post_status' => $status,
    );

    if( $room_id ) {
        $args['meta_query'][] = array(
            'key'   => 'room_id',
            'value' => $room_id,
        );
    }

    if( $event_id ) {
        $args['meta_query'][] = array(
            'key'   => 'event_id',
            'value' => $event_id,
        );
    }

    if( is_array( $time_slot ) && count( $time_slot ) ) {

        $args['meta_query'][] = array(
            'key'   => 'time_slot',
            'compare' => 'LIKE',
            'value' => $time_slot[0],
        );

        $args['meta_query'][] = array(
            'key'   => 'time_slot',
            'compare' => 'LIKE',
            'value' => $time_slot[1],
        );
            
    }

    return get_posts( $args );
}

/**
 * Format the table and seats numbers by room and seat ids in HTML.
 *
 * @param  int    $room_id
 * @param  array  $ids
 * @return array
 */
function guestofy_html_format_table_and_seat_numbers_by_seat_id( $room_id, $ids )
{
    $seat_numbers = guestofy_get_seat_numbers_by_seat_ids( $room_id, $ids );

    // Return formatted HTML.
    return '<ul style="margin:0;">' . '<li>' . implode( '</li><li>', $seat_numbers ) . '</li>' . '</ul>';
}

/**
 * Get the seat numbers for the given seat ids.
 * 
 * @since 2.0.0.
 * 
 * @param  int   $room_id
 * @param  array $ids
 * @return array
 */
function guestofy_get_seat_numbers_by_seat_ids( $room_id, $ids )
{
    // Get the current layout.
    $layout = get_post_meta( $room_id, 'layout', true );

    // Get the tables.
    $tables = json_decode( $layout )->objects;

    $seat_numbers = array();

    foreach ( $tables as $table ) {
        // Don't continue checking for seats if we already have all.
        if ( count( $seat_numbers ) === count( $ids ) ) {
            break;
        }

        if( $table->tableId && in_array( $table->tableId, $ids ) ) {
            $seat_numbers[] = sprintf( __( 'Table %s', 'guestofy-restaurant-reservations' ), $table->tableNumber );
            continue;
        }

        $seats = $table->objects;

        $count = array_reduce( $ids, function($total, $id) use ( $seats ) {
            $seat_index = array_search( $id, array_column( $seats, 'seatId' ) );

            if ( $seat_index !== false ) {
                return $total + 1;
            }

            return $total;
        }, 0 );

        if( $count ) {
            $seat_numbers[] = sprintf( __( 'Table %s - %s People', 'guestofy-restaurant-reservations' ), $table->tableNumber, $count );
        }

    }

    return $seat_numbers;
}

/**
 * Checks if the selected seats have not already been reserved by someone else.
 *
 * @param  string[] $seat_ids
 * @param  string   $date
 * @param  int      $room_id
 * @param  int      $event_id
 * @param  string[] $array
 * @return bool
 */
function guestofy_seats_are_available( $seat_ids, $date, $room_id, $event_id = 0, $breaks = array(), $time_slot = array() )
{
    $reservations = guestofy_get_reservations( $date, $room_id, $event_id, array(), array( 'unconfirmed', 'confirmed' ) );

    if( $time_slot ) {
        $time_slot_start = strtotime( $time_slot[0] );
        $time_slot_end = strtotime( $time_slot[1] );
    }

    foreach ( $reservations as $reservation ) {
        $reservation_seat_ids = get_post_meta( $reservation->ID, 'seat_ids', true );
        $reservation_breaks = get_post_meta( $reservation->ID, 'breaks', true );
        $reservation_time_slot = get_post_meta( $reservation->ID, 'time_slot', true );
        $reservation_time_start = strtotime( $reservation_time_slot[0] );
        $reservation_time_end = strtotime( $reservation_time_slot[1] );

        $is_object_free = true;

        if( $time_slot ) {
            // Object means, either a table or a seat.
            $is_object_free = $time_slot_start <= $reservation_time_start && $time_slot_end <= $reservation_time_start || 
                              $time_slot_start >= $reservation_time_end && $time_slot_end >= $reservation_time_end;
        }

        if (
            array_intersect( $seat_ids, $reservation_seat_ids ) && // If one or more of the seat_ids have already been reserved.
            (
                ! $is_object_free ||
                ( $reservation_breaks && ! $breaks ) || // If the reservation has breaks, but breaks have not been specified in the parameter.
                array_intersect( $breaks, $reservation_breaks ) ) // If the seat was booked for one or more of the breaks.
        ) {
            return false;
        }
    }

    return true;
}