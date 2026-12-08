<?php

/**
 * Guide Featured Trip class.
 *
 * @category   Class
 * @package    WTWidgetsElementor
 * @author     WP Travel
 * @license    https://opensource.org/licenses/GPL-2.0 GPL-2.0-only
 * @since      1.0.0
 * php version 7.4
 */

namespace WTWE\Widgets\Travel_Guide\Single_Travel_Guide_Featured_trip;

use Elementor\Widget_Base;
use Elementor\Controls_Manager;
use WTWE\Helper\WTWE_Helper;
use WP_Travel_Helpers_Trip_Dates;
use WP_Travel_Helpers_Trips;
use WP_Travel_Helpers_Pricings;
// Security Note: Blocks direct access to the plugin PHP files.
defined( 'ABSPATH' ) || exit;

/**
 * Guide Featured Trip widget class.
 *
 * @since 1.0.0
 */
if ( ! class_exists( 'WTWE_Guide_Featured_trip' ) ) {
	class WTWE_Guide_Featured_trip extends Widget_Base {

		public function __construct( $data = array(), $args = null ) {
			parent::__construct( $data, $args );
			$prefixed = defined( WP_DEBUG ) ? '.min' : '';
			wp_register_style( 'guide-featured-trip', plugins_url( 'assets/css/guide-featured-trip.css', WTWE_PLUGIN_FILE ), array() );
		}

		public function get_name() {
			return 'wp-travel-guide-featured-trip';
		}

		public function get_title() {
			return esc_html__( 'Guide Featured Trip', 'wt-widgets-elementor' );
		}

		public function get_icon() {
			return 'eicon-star';
		}

		public function get_categories() {
			return array( 'wp-travel-guide' );
		}

			/**
			 * Enqueue styles.
			 */
		public function get_style_depends() {
			return array( 'guide-featured-trip' );
		}

		protected function _register_controls() {
			$this->start_controls_section(
				'content_section',
				array(
					'label' => __( 'Content', 'wt-widgets-elementor' ),
					'tab'   => Controls_Manager::TAB_CONTENT,
				)
			);

			$this->add_control(
				'column',
				array(
					'label'   => __( 'Columns', 'wt-widgets-elementor' ),
					'type'    => Controls_Manager::SELECT,
					'default' => 'col-3',
					'options' => array(
						'col-1' => __( '1 Column', 'wt-widgets-elementor' ),
						'col-2' => __( '2 Columns', 'wt-widgets-elementor' ),
						'col-3' => __( '3 Columns', 'wt-widgets-elementor' ),
						'col-4' => __( '4 Columns', 'wt-widgets-elementor' ),
					),
					'condition' => array(
						'card_layout' => 'grid-view',
					),
				)
			);

			

			$this->add_control(
				'layout_type',
				array(
					'label'   => __( 'Layout Type', 'wt-widgets-elementor' ),
					'type'    => Controls_Manager::SELECT,
					'default' => 'default-layout',
					'options' => array(
						'default-layout' => __( 'Default Layout', 'wt-widgets-elementor' ),
						'custom-layout' => __( 'Custom Layout', 'wt-widgets-elementor' ),
						// Add more layout options as needed
					),
				)
			);

			$this->add_control(
				'template_id',
				array(
					'label'       => __( 'Elementor Template ID', 'wt-widgets-elementor' ),
					'type'        => Controls_Manager::TEXTAREA,
					'placeholder' => __( 'Enter Elementor template ID', 'wt-widgets-elementor' ),
					'condition'   => array(
						'layout_type' => 'custom-layout',
					),
					'description' => __( 'Enter the Elementor template ID.', 'wt-widgets-elementor' ),
				)
			);

			$this->add_control(
				'card_layout',
				array(
					'label'   => __( 'Card Layout', 'wt-widgets-elementor' ),
					'type'    => Controls_Manager::SELECT,
					'default' => 'grid-view',
					'options' => array(
						'grid-view' => __( 'Grid View', 'wt-widgets-elementor' ),
					),
				)
			);

			$this->end_controls_section();
		}

		protected function render() {
			// Check if in editor mode, exit early if so.
			

			$settings = $this->get_settings_for_display();

			// Check if required plugin is active.
			if ( is_plugin_active( 'wp-travel-pro/wp-travel-pro.php' ) ) {
				$guide_data = get_user_by( 'login', get_the_title() )->data;

				$layout_type = isset( $settings['layout_type'] ) ? $settings['layout_type'] : 'default-layout';
				$card_layout = isset( $settings['card_layout'] ) ? $settings['card_layout'] : 'grid-view';
				$column      = isset( $settings['column'] ) ? $settings['column'] : 'col-3';
				?>
			
				<div id="wptravel-widget-trips-list" class="wptravel-widget-wrapper wptravel-guide-featured-trips wptravel-widget-preview <?php echo $layout_type . ' ' . 'widget-id-' . hash( 'sha256', json_encode( $settings ) ); ?> <?php echo esc_attr( $column ); ?>">
					<div class="wp-travel-itinerary-items">
						<?php

						
							$trip_list = get_user_meta($guide_data->ID, 'trip_list', true);
						
							
							if ( \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
								$random_trips = new \WP_Query(
									array(
										'post_type'      => 'itineraries',
										'post_status'    => 'publish',
										'posts_per_page' => 6,
										'orderby'        => 'rand',
										'fields'         => 'ids',
									)
								);

								$trip_list = $random_trips->posts;

								wp_reset_postdata();
							}
							if (empty($trip_list) || ! is_array($trip_list)) {
								echo esc_html__('No trips assigned.', 'wt-widgets-elementor');
								return;
							}
							$args = array(
								'post_type' 	=> 'itineraries',
								'post__in'		=> $trip_list,
								'posts_per_page'=> -1,
								'orderby'		=> 'post__in',
							);

							$query = new \WP_Query( $args );

							if ( $query->have_posts() ) {
								?>
								<div class="wp-travel-itinerary-items wptravel-archive-wrapper  <?php echo $layout_type == 'default-layout' ? 'grid-view' : esc_attr( $card_layout ); ?>">
								<?php
								while ( $query->have_posts() ) {
									$query->the_post();
									$trip_id          = get_the_ID();
									$is_featured_trip = get_post_meta( $trip_id, 'wp_travel_featured', true );

									if ( class_exists( 'WP_Travel_Helpers_Trip_Dates' ) && method_exists( 'WP_Travel_Helpers_Trip_Dates', 'is_fixed_departure' ) ) {
										$is_fixed_departure = WP_Travel_Helpers_Trip_Dates::is_fixed_departure( $trip_id );
									}

									$is_fixed_departure = WP_Travel_Helpers_Trip_Dates::is_fixed_departure( $trip_id );
									$trip_locations     = get_the_terms( $trip_id, 'travel_locations' );
									$location_name      = '';
									$location_link      = '';
									$group_size         = wptravel_get_group_size( $trip_id );
									$trip_url           = get_the_permalink();

									if ( $trip_locations && is_array( $trip_locations ) ) {
										$first_location = array_shift( $trip_locations );
										$location_name  = $first_location->name;
										$location_link  = get_term_link( $first_location->term_id, 'travel_locations' );
									}

									$args                             = $args_regular = array( 'trip_id' => $trip_id );
									$trip_price                       = WP_Travel_Helpers_Pricings::get_price( $args );
									$args_regular['is_regular_price'] = true;
									$regular_price                    = WP_Travel_Helpers_Pricings::get_price( $args_regular );
									$is_enable_sale                   = WP_Travel_Helpers_Trips::is_sale_enabled(
										array(
											'trip_id' => $trip_id,
											'from_price_sale_enable' => true,
										)
									);

									if ( $card_layout == 'grid-view' ) {
										/**
										 *
										 */
										if ( $layout_type == 'default-layout' ) {
											wptravel_get_block_template_part( 'v2/content', 'archive-itineraries' );
										} 

										if ( 'custom-layout' === $layout_type ) {

											$template_id = absint( $settings['template_id'] );

											if ( $template_id ) {

												// Load Elementor template CSS.
												if ( class_exists( '\Elementor\Core\Files\CSS\Post' ) ) {
													$css_file = new \Elementor\Core\Files\CSS\Post( $template_id );
													$css_file->enqueue();
												}

												// Render Elementor template with CSS.
												echo \Elementor\Plugin::instance()
													->frontend
													->get_builder_content_for_display( $template_id, true );
											}
										}
									}

									if ( $card_layout == 'list-view' ) {
										// For future

									}
								}
								?>
							</div>
								<?php
								wp_reset_postdata();
							} else {
								echo esc_html__( 'No featured trips found..', 'wt-widgets-elementor' );
							}
						
						?>
						
					</div>
				</div>
				<style>
					/* For Future */
				</style>
				<?php
			}
		}

	}
}
