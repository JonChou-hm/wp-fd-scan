<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * WordPress-standard list table for EventQora bookings.
 */

if ( ! class_exists( 'WP_List_Table' ) ) {
    require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

class EVQRA_Booking_List_Table extends WP_List_Table {

    private $manager;

    public function __construct( $manager ) {
        $this->manager = $manager;

        parent::__construct(
            [
                'singular' => 'evqra_booking',
                'plural'   => 'evqra_bookings',
                'ajax'     => false,
            ]
        );
    }

    public function get_columns() {
        return [
            'id'       => __( 'ID', 'eventqora' ),
            'customer' => __( 'Customer', 'eventqora' ),
            'event'    => __( 'Event', 'eventqora' ),
            'ticket'   => __( 'Ticket', 'eventqora' ),
            'quantity' => __( 'Qty', 'eventqora' ),
            'amount'   => __( 'Amount', 'eventqora' ),
            'status'   => __( 'Status', 'eventqora' ),
            'date'     => __( 'Booked', 'eventqora' ),
            'details'  => __( 'Details', 'eventqora' ),
        ];
    }

    protected function get_primary_column_name() {
        return 'customer';
    }

    protected function get_sortable_columns() {
        return [
            'id'       => [ 'id', false ],
            'customer' => [ 'name', false ],
            'amount'   => [ 'amount', false ],
            'status'   => [ 'status', false ],
            'date'     => [ 'date', true ],
        ];
    }

    public function prepare_items() {
        $filters = $this->manager->booking_filters();
        $args    = $this->manager->booking_query_args( $filters, true );

        $per_page = $this->get_items_per_page( 'evqra_bookings_per_page', 20 );
        $paged    = $this->get_pagenum();

        $args['posts_per_page'] = $per_page;
        $args['paged']          = $paged;

        $query = new WP_Query( $args );

        $this->items = $query->posts;

        $this->set_pagination_args(
            [
                'total_items' => (int) $query->found_posts,
                'per_page'    => $per_page,
                'total_pages' => (int) $query->max_num_pages,
            ]
        );

        $this->_column_headers = [
            $this->get_columns(),
            [],
            $this->get_sortable_columns(),
            $this->get_primary_column_name(),
        ];
    }

    public function no_items() {
        echo '<div class="evqra-bookings-empty"><span class="dashicons dashicons-search"></span><h3>' .
            esc_html__( 'No bookings found', 'eventqora' ) .
            '</h3><p>' .
            esc_html__( 'Try changing the search or filters.', 'eventqora' ) .
            '</p></div>';
    }

    protected function column_default( $item, $column_name ) {
        $booking_id = $item->ID;

        switch ( $column_name ) {
            case 'id':
                return '<strong>#' . esc_html( $booking_id ) . '</strong>';

            case 'customer':
                $name  = get_post_meta( $booking_id, '_evqra_booking_name', true );
                $email = get_post_meta( $booking_id, '_evqra_booking_email', true );

                return '<div class="evqra-booking-customer"><strong>' .
                    esc_html( $name ?: __( 'Guest', 'eventqora' ) ) .
                    '</strong><a href="mailto:' . esc_attr( $email ) . '">' .
                    esc_html( $email ) .
                    '</a></div>';

            case 'event':
                $event_id = absint( get_post_meta( $booking_id, '_evqra_booking_event_id', true ) );

                if ( ! $event_id ) {
                    return esc_html__( 'Event removed', 'eventqora' );
                }

                $event_link = get_edit_post_link( $event_id );
                $event_name = get_the_title( $event_id );

                if ( ! $event_link ) {
                    return esc_html( $event_name );
                }

                return '<a href="' . esc_url( $event_link ) . '">' . esc_html( $event_name ) . '</a>';

            case 'ticket':
                $ticket = get_post_meta( $booking_id, '_evqra_booking_ticket', true );
                return esc_html( $ticket ?: '—' );

            case 'quantity':
                return '<span class="evqra-booking-quantity">' .
                    esc_html( max( 1, absint( get_post_meta( $booking_id, '_evqra_booking_quantity', true ) ) ) ) .
                    '</span>';

            case 'amount':
                $total    = $this->manager->get_booking_total( $booking_id );
                $currency = strtoupper(
                    sanitize_text_field(
                        get_post_meta( $booking_id, '_evqra_currency', true ) ?: get_option( 'evqra_currency', 'USD' )
                    )
                );

                return '<strong>' . esc_html( $currency . ' ' . number_format_i18n( $total, 2 ) ) . '</strong>';

            case 'status':
                $status = sanitize_key( get_post_meta( $booking_id, '_evqra_booking_status', true ) ?: 'pending' );

                $labels = [
                    'pending'         => __( 'Pending', 'eventqora' ),
                    'pending_payment' => __( 'Awaiting payment', 'eventqora' ),
                    'confirmed'       => __( 'Confirmed', 'eventqora' ),
                    'payment_review'  => __( 'Payment review', 'eventqora' ),
                    'cancelled'       => __( 'Cancelled', 'eventqora' ),
                    'expired'         => __( 'Expired', 'eventqora' ),
                    'refunded'        => __( 'Refunded', 'eventqora' ),
                ];

                return '<span class="evqra-booking-status evqra-status-' .
                    esc_attr( sanitize_html_class( $status ) ) .
                    '">' .
                    esc_html( $labels[ $status ] ?? ucwords( str_replace( '_', ' ', $status ) ) ) .
                    '</span>';

            case 'date':
                return '<span class="evqra-booking-date">' .
                    esc_html(
                        wp_date(
                            get_option( 'date_format' ) . ' ' . get_option( 'time_format' ),
                            get_post_time( 'U', true, $booking_id ),
                            wp_timezone()
                        )
                    ) .
                    '</span>';

            case 'details':
                return '<button type="button" class="button view-booking-details" data-id="' .
                    esc_attr( $booking_id ) .
                    '">' .
                    esc_html__( 'View', 'eventqora' ) .
                    '</button>';
        }

        return '';
    }
}
