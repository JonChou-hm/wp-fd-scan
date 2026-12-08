<?php
/**
 * This file is used to fetch trip extra description using global post.
 *
 * @package WTWidgetsElementor
 */

namespace WTWE\Widgets\Single_Page_Trip_Extra_Price;

/**
 * Trip Extra Price Widget
 *
 * This widget is used to display trip extra prices for trips in the WP Travel Elementor Widgets plugin.
 *
 * @uses elementor widget namespace
 */

use Elementor\Widget_Base;
use Elementor\Controls_Manager;

// Security Note : Blocks direct access to the plugin PHP files.
defined( 'ABSPATH' ) || exit;

/**
 * Class WTWE_Trip_Extra_Price
 * It provides controls for styling and rendering the trip extra pricebased on the WP Travel Pro plugin data.
 *
 * @package WTWidgetsElementor
 * @since 1.0.0
 */
if ( ! class_exists( 'WTWE_Trip_Extra_Price' ) ) {
	/**
	 * WTWE_Trip_Extra_Price
	 *
	 * Registers the Elementor widget for displaying extra trip prices.
	 * Provides controls for customizing the styles, layout, and data of
	 * extra prices dynamically fetched from the WP Travel Pro plugin.
	 *
	 * @package WTWidgetsElementor
	 * @since 1.0.0
	 */
	class WTWE_Trip_Extra_Price extends Widget_Base {
		/**
		 * Constructor for the Trip Extra Price Widget.
		 *
		 * @param array $data Data to initialize the widget.
		 * @param array $args Additional arguments for the widget.
		 */
		public function __construct( $data = array(), $args = array() ) {
			parent::__construct( $data, $args );
		}
		/**
		 * Create widget name.
		 */
		public function get_name() {
			return 'wp-travel-trip-extra-price';
		}

		/** Create title of trip-extra-price widget name. */
		public function get_title() {
			return esc_html__( 'Trip Extra Price', 'wt-widgets-elementor' );
		}

		/** Set icon. */
		public function get_icon() {
			return 'eicon-product-price';
		}

		/** Set widget under the wp-travel category widgets. */
		public function get_categories() {
			return array( 'wp-travel-extras' );
		}

		/**
		 * Register and setup control setting for trip extra price.
		 */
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
						'selector' => '{{WRAPPER}} .wp-tour-extras-detail-pricing .price',
					)
				);
				$this->add_control(
					'trip_extra_price_color',
					array(
						'label'     => esc_html__( 'Color', 'wt-widgets-elementor' ),
						'type'      => \Elementor\Controls_Manager::COLOR,
						'selectors' => array(
							'{{WRAPPER}} .wp-tour-extras-detail-pricing .price' => 'color: {{VALUE}}',
						),
					)
				);
				$this->add_control(
					'trip_extra_price_alignment',
					array(
						'label'     => esc_html__( 'Text Alignment', 'wt-widgets-elementor' ),
						'type'      => Controls_Manager::CHOOSE,
						'options'   => array(
							'left'   => array(
								'title' => esc_html__( 'Left', 'wt-widgets-elementor' ),
								'icon'  => 'eicon-text-align-left',
							),
							'center' => array(
								'title' => esc_html__( 'Center', 'wt-widgets-elementor' ),
								'icon'  => 'eicon-text-align-center',
							),
							'right'  => array(
								'title' => esc_html__( 'Right', 'wt-widgets-elementor' ),
								'icon'  => 'eicon-text-align-right',
							),
						),
						'default'   => 'left',
						'selectors' => array(
							'{{WRAPPER}} .wp-tour-extras-detail-pricing' => 'text-align: {{VALUE}};',
						),
					)
				);

				// Add remaining style controls here.
				$this->end_controls_section();
			} else {
				$this->add_control(
					'trip_extra_price_color',
					array(
						'label'     => esc_html__( 'Color', 'wt-widgets-elementor' ),
						'type'      => \Elementor\Controls_Manager::COLOR,
						'selectors' => array(
							'{{WRAPPER}} .wp-tour-extras-detail-pricing .price' => 'color: {{VALUE}}',
						),
					)
				);
				// Add remaining style controls here.
				$this->end_controls_section();
			}
		}
		/**
		 * Renders the content template for the Trip Extra Price Widget.
		 *
		 * This method checks if the 'wp-travel-pro' plugin is active and if the Elementor editor is in edit mode.
		 * If both conditions are met, it displays the trip extra price widget with a fixed price.
		 * Otherwise, it displays a message indicating that there is no tour extras price.
		 *
		 * @return void
		 */
		protected function _content_template() {
			if ( is_plugin_active( 'wp-travel-pro/wp-travel-pro.php' ) && \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
				?>
				<div class="wptravel-trip-extra-price-widget">
					<div class="wp-tour-extras-detail-pricing">
						<span class="price">$ 20.00 / unit </span>
					</div>
				</div>
				<?php
			} else {
				echo esc_html__( 'No Tour Extras Price', 'wt-widgets-elementor' );
			}
		}

		/**
		 * Renders the Trip Extra Price widget.
		 *
		 * @return void
		 */
		protected function render() {
			// is editor mode?
			if ( \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
				return;
			}

			if ( ! function_exists( 'is_plugin_active' ) ) {
				include_once ABSPATH . 'wp-admin/includes/plugin.php';
			}

			// Check if WP Travel Pro plugin is active.
			if ( is_plugin_active( 'wp-travel-pro/wp-travel-pro.php' ) ) {
				echo $this->wptravel_widget_trip_extra_price_render();
			}
		}

		/**
		 * Function to get and render guide age.
		 */
		private function wptravel_widget_trip_extra_price_render() {
			ob_start();

			$post_id = get_the_ID();

			$trip_extras_data = get_post_meta( $post_id, 'wp_travel_tour_extras_metas', true );
			$trip_extras_data = maybe_unserialize( $trip_extras_data );

			$price      = isset( $trip_extras_data['extras_item_price'] ) && ! empty( $trip_extras_data['extras_item_price'] ) ? $trip_extras_data['extras_item_price'] : false;
			$sale_price = isset( $trip_extras_data['extras_item_sale_price'] ) && ! empty( $trip_extras_data['extras_item_sale_price'] ) ? $trip_extras_data['extras_item_sale_price'] : false;
			$unit       = isset( $trip_extras_data['extras_item_unit'] ) && ! empty( $trip_extras_data['extras_item_unit'] ) ? $trip_extras_data['extras_item_unit'] : false;

			// Multiple Currency Support.
			$price      = apply_filters( 'wp_travel_multiple_currency', $price );
			$sale_price = apply_filters( 'wp_travel_multiple_currency', $sale_price );

			if ( isset( $meta_data['extras_item_description'] ) ) {
				$extras_item_description = $meta_data['extras_item_description'];
			}
			?>

			<div class="wptravel-trip-extra-price-widget">
				<?php

				if ( $trip_extras_data ) {
					?>
					<div class="wp-tour-extras-detail-pricing">
						<?php if ( $price || $sale_price ) : ?>
							<?php if ( $sale_price ) : ?>
								<del>
									<?php echo wp_kses_post( wp_travel_tour_extras_formated_price( $price ) ); ?>
								</del>
								<span class="price">
									<?php echo wp_kses_post( wp_travel_tour_extras_formated_price( $sale_price ) ); ?> / <?php echo esc_html( $unit ); ?>
								</span>
							<?php else : ?>
								<span class="price">
									<?php echo wp_kses_post( wp_travel_tour_extras_formated_price( $price ) ); ?> / <?php echo esc_html( $unit ); ?>
								</span>
							<?php endif; ?>

						<?php endif; ?>
					</div>
					<?php
				} else {
					?>
					<div class="wptravel-trip-extra-price-widget">
						<div class="wp-tour-extras-detail-pricing">
							<del><?php echo esc_html__( '$ 200.00', 'wt-widgets-elementor' ); ?></del>
							<span><?php echo esc_html__( '$ 180.00 / unit', 'wt-widgets-elementor' ); ?></span>
						</div>
					</div>
					<?php
				}

				?>
			</div>

			<?php
			return ob_get_clean();
		}
	}
}
