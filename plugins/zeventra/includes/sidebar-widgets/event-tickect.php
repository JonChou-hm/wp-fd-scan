<?php
/**
 * Event Search Sidebar Widget
 */

namespace Zeventra\WP_Sidebar\Widgets;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use WP_Widget;
use Zeventra_EB_Booking_CPT;
use Zeventra_EB_Booking_Functions;
use Zeventra_EB_Booking_Pages;

class Event_Booking extends WP_Widget {

		public function __construct() {

			parent::__construct(
				'zozo_eb_ticket_booking_widget',
				esc_html__( 'Zeventra Ticket Booking', 'zeventra' ),
				array(
					'description' => esc_html__(
						'Display event ticket booking information.',
						'zeventra'
					),
				)
			);
		}

		/**
		 * Frontend Output.
		 */
		public function widget( $args, $instance ) {

			if ( ! is_singular( 'zozo_event' ) ) {
				return;
			}

			$event_id = get_the_ID();

            $enable_booking = (
				class_exists( 'Zeventra_EB_Booking_Functions' ) &&
				Zeventra_EB_Booking_Functions::is_booking_enabled( $event_id )
			);

            if ( ! $enable_booking ) {

                echo wp_kses_post( $args['before_widget'] );

                if ( ! empty( $instance['title'] ) ) {

                    echo wp_kses_post( $args['before_title'] );
                    echo esc_html( $instance['title'] );
                    echo wp_kses_post( $args['after_title'] );
                }
                ?>

                <div class="zozo-booking-disabled">

                    <div class="zozo-booking-disabled-icon">
                        <span class="dashicons dashicons-tickets-alt"></span>
                    </div>

                    <h4>
                        <?php esc_html_e(
                            'Booking Not Available',
                            'zeventra'
                        ); ?>
                    </h4>

                    <p>
                        <?php esc_html_e(
                            'Online ticket booking is disabled for this event. Please contact the organizer for more information.',
                            'zeventra'
                        ); ?>
                    </p>

                </div>

                <?php

                echo wp_kses_post( $args['after_widget'] );

                return;
            }

			$price = (float) get_post_meta(
				$event_id,
				'_zozo_ticket_price',
				true
			);

			$capacity = absint(
				get_post_meta(
					$event_id,
					'_zozo_event_capacity',
					true
				)
			);

            $max_tickets = get_post_meta(
                $event_id,
                '_zozo_max_tickets',
                true
            );

            $booked = Zeventra_EB_Booking_CPT::get_booked_count(
                $event_id
            );

            $available = max(
                0,
                $capacity - $booked
            );

            if ( '' === $max_tickets ) {

                $max_tickets = ( $capacity > 0 )
                    ? min( 10, $capacity )
                    : 10;

            } else {

                $max_tickets = absint( $max_tickets );

                if ( $capacity > 0 ) {
                    $max_tickets = min( $max_tickets, $capacity );
                }
            }

            $max_tickets = min(
                $max_tickets,
                $available
            );

            if ( $available > 0 && $max_tickets < 1 ) {
                $max_tickets = 1;
            }

            $percentage = $capacity > 0
            ? min( 100, ( $booked / $capacity ) * 100 )
            : 0;

            $currency = get_post_meta(
                $event_id,
                '_zozo_currency',
                true
            );

            $symbols = array(
                'USD' => '$',
                'EUR' => '€',
                'GBP' => '£',
                'INR' => '₹',
                'AUD' => 'A$',
                'CAD' => 'C$',
            );

            $symbol = isset( $symbols[ $currency ] )
                ? $symbols[ $currency ]
                : '$';

			echo wp_kses_post( $args['before_widget'] );

			if ( ! empty( $instance['title'] ) ) {

				echo wp_kses_post(
					$args['before_title']
				);

				echo esc_html(
					$instance['title']
				);

				echo wp_kses_post(
					$args['after_title']
				);
			}
			?>

			<div
				class="zozo-ticket-booking-content"
				data-price="<?php echo esc_attr( $price ); ?>"
			>

				<div class="zozo-ticket-row">
					<span>
						<?php esc_html_e(
							'Price',
							'zeventra'
						); ?>
					</span>

                    <strong>
                        <?php
                        echo $price > 0
                            ? esc_html(
                                $symbol .
                                number_format_i18n(
                                    $price,
                                    2
                                )
                            )
                            : esc_html__(
                                'Free',
                                'zeventra'
                            );
                        ?>
                    </strong>
				</div>

				<div class="zozo-ticket-row">
					<span>
						<?php esc_html_e(
							'Available Tickets',
							'zeventra'
						); ?>
					</span>

					<strong>
						<?php echo esc_html( $available ); ?>
					</strong>
				</div>

                <div class="zozo-ticket-progress">
                    <div class="zozo-ticket-progress-bar">
                        <div
                            class="zozo-ticket-progress-fill"
                            style="width: <?php echo esc_attr( $percentage ); ?>%;"
                        ></div>
                    </div>
                </div>

                <div class="zozo-ticket-booking-widget">

                    <?php if ( $available > 0 ) : ?>

                        <div class="zozo-ticket-qty-wrap"
                            data-price="<?php echo esc_attr($price); ?>">

                            <button type="button" class="zozo-ticket-minus"><i class="fas fa-minus"></i></button>

                            <input
                                type="number"
                                class="zozo-ticket-qty"
                                value="1"
                                min="1"
                                max="<?php echo esc_attr($max_tickets); ?>"
                            />

                            <button type="button" class="zozo-ticket-plus"><i class="fas fa-plus"></i></button>

                        </div>

                        <div class="zozo-ticket-row">
                            <span><?php esc_html_e('Subtotal','zeventra'); ?></span>

                            <strong
                                class="zozo-ticket-subtotal"
                                data-symbol="<?php echo esc_attr( $symbol ); ?>"
                            >
                                <?php
                                echo esc_html(
                                    $symbol .
                                    number_format_i18n(
                                        $price,
                                        2
                                    )
                                );
                                ?>
                            </strong>
                        </div>

                        <div class="book-ticket-btn-wrapper">
                            <?php
                            $zozo_eb_booking_url = '';
                            if ( class_exists( 'Zeventra_EB_Booking_Pages' ) ) {
                                $zozo_eb_booking_url = Zeventra_EB_Booking_Pages::get_booking_form_url(
                                    $event_id,
                                    1
                                );
                            }
                            if ( '' === $zozo_eb_booking_url ) {
                                $zozo_eb_booking_url = add_query_arg(
                                    array(
                                        'event_id' => $event_id,
                                        'qty'      => 1,
                                    ),
                                    home_url( '/' )
                                );
                            }
                            ?>  
                                  
                            <a href="<?php echo esc_url( $zozo_eb_booking_url ); ?>"
                            class="zozo-book-ticket-btn">
                                Get Tickets
                            </a>
                        </div>



                    <?php else : ?>

                        <button class="zozo-sold-out-btn" disabled>Sold Out</button>

                    <?php endif; ?>

                </div>

            </div>  

			<?php
            

			echo wp_kses_post(
				$args['after_widget']
			);
		}

		/**
		 * Widget Settings.
		 */
		public function form( $instance ) {

			$title = ! empty( $instance['title'] )
				? $instance['title']
				: esc_html__(
					'Book Tickets',
					'zeventra'
				);
			?>

			<p>
				<label
					for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>"
				>
					<?php esc_html_e(
						'Title:',
						'zeventra'
					); ?>
				</label>

				<input
					class="widefat"
					id="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>"
					name="<?php echo esc_attr( $this->get_field_name( 'title' ) ); ?>"
					type="text"
					value="<?php echo esc_attr( $title ); ?>"
				/>
			</p>

			<?php
		}

		/**
		 * Save Widget Settings.
		 */
		public function update(
			$new_instance,
			$old_instance
		) {

			$instance = array();

			$instance['title'] = sanitize_text_field(
				$new_instance['title']
			);

			return $instance;
		}
}

/**
 * Register the sidebar widget.
 */

add_action( 'widgets_init', function () {
	register_widget( 'Zeventra\WP_Sidebar\Widgets\Event_Booking' );
} );