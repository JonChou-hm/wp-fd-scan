<?php

/**
 * This file use to fetch trip code using global post
 */

namespace WTWE\Widgets\Single_Page_Trip_Code;

/**
 * @uses elementor widget namespace
 */

use Elementor\Widget_Base;
use Elementor\Controls_Manager;

// Security Note : Blocks direct access to the plugin PHP files.
defined( 'ABSPATH' ) || exit;
/**
 * Create class for register widget
 */
if ( ! class_exists( 'WTWE_Trip_Booking_Count' ) ) {
	class WTWE_Trip_Booking_Count extends Widget_Base {

		public function __construct( $data = array(), $args = array() ) {
			parent::__construct( $data, $args );
		}

		// create widge name
		public function get_name() {
			return 'wp-travel-trip-booking-count';
		}
		// create title of trip booking count widget name
		public function get_title() {
			return esc_html__( 'Trip Booking Count', 'wt-widgets-elementor' );
		}
		// set icon
		public function get_icon() {
			return 'eicon-counter';
		}
		// set widget under the wp-travel category widgets
		public function get_categories() {
			return array( 'wp-travel-single' );
		}
		// Register and setup control setting for trip code
		public function _register_controls() {

			$this->start_controls_section(
				'section_style',
				array(
					'label' => esc_html__( 'Style', 'wt-widgets-elementor' ),
					'tab'   => Controls_Manager::TAB_STYLE,
				)
			);
			if ( is_plugin_active( 'wp-travel-pro/wp-travel-pro.php' ) ) {
				$this->add_group_control(
					\Elementor\Group_Control_Typography::get_type(),
					array(
						'name'     => 'content_typography',
						'selector' => '{{WRAPPER}} .wtwe-trip-booking-count',
					)
				);
				$this->add_control(
					'trip-booking-count_color',
					array(
						'label'     => esc_html__( 'Color', 'wt-widgets-elementor' ),
						'type'      => \Elementor\Controls_Manager::COLOR,
						'selectors' => array(
							'{{WRAPPER}} .wtwe-trip-booking-count' => 'color:{{VALUE}}',
						),
					)
				);
				// Add remaining style controls here
				$this->end_controls_section();
			}
		}
		protected function content_template() {
			global $post;
			$trip_id = get_the_ID();
			?>
			<div class="wtwe-trip-booking-count-wrapper">
				<span class="wtwe-trip-booking-count"><?php echo esc_html__( '2 peoples have booked this trip.', 'wt-widgets-elementor' ); ?></span>
			</div>
			<?php
		}
		// Show content on frontend trip single page
		protected function render() {
				global $post;
				$trip_id               = get_the_ID();

				$settings = wptravel_get_settings();
				// Default booking count from DB
				$booking_count = absint( get_post_meta( $trip_id, 'wp_travel_booking_count', true ) );

				if ( $settings['enable_custom_booking_count'] == 'yes' ){
					// Allow override via filter
					$custom_counts = apply_filters( 'wp_travel_custom_trip_booking_count', [] );

					if ( isset( $custom_counts[ $trip_id ] ) ) {
						$booking_count = absint( $custom_counts[ $trip_id ] );
					}
				}

				$booking_count_label = $settings['book_count_label'];
				$booking_count_label_non_booked = $settings['book_count_label_with_zero_booking'];
				if ( $post && 'itineraries' === $post->post_type ) {
				?>
					<div class="wtwe-trip-booking-count-wrapper">
						<div class="wtwe-trip-booking-count">
						<?php if ( $booking_count > 0 ) : 

							echo esc_html( str_replace(
								['{count}'],
								[$booking_count],
								$booking_count_label
							) );

						else : 

							echo esc_html( $booking_count_label_non_booked );

						endif; ?>
						</div>
					</div>
				<?php
			}
		}
	}
}
